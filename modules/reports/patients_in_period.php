<?php
require_once __DIR__ . '/../../config/db.php';
check_report_access('patients');

$pageTitle = 'Patients in a Period';

$isValidDate = fn($d) => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false;
$hasDates = isset($_GET['from_date']) || isset($_GET['to_date']);
$fromDate = trim($_GET['from_date'] ?? date('Y-m-01'));
$toDate = trim($_GET['to_date'] ?? date('Y-m-d'));
if (!$isValidDate($fromDate)) $fromDate = date('Y-m-01');
if (!$isValidDate($toDate)) $toDate = date('Y-m-d');
if ($fromDate > $toDate) [$fromDate, $toDate] = [$toDate, $fromDate];
$datePreset = trim($_GET['date_preset'] ?? ($hasDates ? '' : 'this_month'));

$clinicTitle = 'Roots dental clinic';
$clinicPhone = '';
$clinicRes = @mysqli_query($conn, "SELECT clinic_name, phone FROM clinic_settings ORDER BY id ASC LIMIT 1");
if ($clinicRes && ($c = mysqli_fetch_assoc($clinicRes))) {
    $clinicTitle = $c['clinic_name'] ?: $clinicTitle;
    $clinicPhone = trim($c['phone'] ?? '');
}

$fromEsc = clean_input($conn, $fromDate);
$toEsc = clean_input($conn, $toDate);
$visitSql = "SELECT v.patient_id, v.treatment_done, v.package_details,
                    pt.name, pt.middle_name, pt.surname, pt.patient_code, pt.phone, pt.patient_group, pt.price_list, pt.created_at,
                    (SELECT COALESCE(SUM(i.due_amount), 0) FROM invoices i WHERE i.patient_id = pt.id AND i.due_amount > 0) AS amount_due
             FROM patient_visits v
             INNER JOIN patients pt ON pt.id = v.patient_id
             WHERE v.visit_date BETWEEN '$fromEsc' AND '$toEsc'
             ORDER BY v.visit_date ASC, v.id ASC";

$patients = [];
$addAmounts = function (array $v, float $gross, float $net, float $tax) use (&$patients, $fromDate, $toDate) {
    $pid = intval($v['patient_id']);
    if (!isset($patients[$pid])) {
        $createdDate = substr((string) ($v['created_at'] ?? ''), 0, 10);
        $phone = trim($v['phone'] ?? '');
        if (preg_match('/^\d{10}$/', $phone)) $phone = '+91 ' . $phone;
        $group = trim($v['patient_group'] ?? '');
        $patients[$pid] = [
            'id' => $pid,
            'code' => trim($v['patient_code'] ?? ''),
            'name' => preg_replace('/\s+/', ' ', trim(($v['name'] ?? '') . ' ' . ($v['middle_name'] ?? '') . ' ' . ($v['surname'] ?? ''))),
            'is_new' => $createdDate !== '' && $createdDate >= $fromDate && $createdDate <= $toDate,
            'phone' => $phone,
            'group' => $group !== '' ? $group : 'None',
            'ratecard' => trim($v['price_list'] ?? '') ?: 'Standard',
            'charges' => 0.0, 'discount' => 0.0, 'net' => 0.0, 'tax' => 0.0, 'total' => 0.0,
            'due' => round(floatval($v['amount_due'] ?? 0), 2),
        ];
    }
    $p = &$patients[$pid];
    $p['charges'] += $gross;
    $p['discount'] += max(0.0, $gross - $net);
    $p['net'] += $net;
    $p['tax'] += $tax;
    $p['total'] += $net + $tax;
    unset($p);
};
$itemTax = fn(array $item) => floatval($item['tax'] ?? $item['tax_amount'] ?? 0);

$vRes = @mysqli_query($conn, $visitSql);
if ($vRes) {
    while ($v = mysqli_fetch_assoc($vRes)) {
        $doneItems = json_decode($v['treatment_done'] ?? '[]', true);
        foreach (is_array($doneItems) ? $doneItems : [] as $item) {
            if (!is_array($item) || trim($item['treatment_name'] ?? '') === '') continue;
            $units = floatval($item['units'] ?? $item['qty'] ?? 1) ?: 1;
            $gross = isset($item['price']) ? floatval($item['price']) * $units : floatval($item['charges'] ?? 0);
            $net = floatval($item['net_amount'] ?? $item['total'] ?? $item['charges'] ?? $gross);
            $addAmounts($v, $gross, $net, $itemTax($item));
        }

        $packageBlocks = json_decode($v['package_details'] ?? '[]', true);
        foreach (is_array($packageBlocks) ? $packageBlocks : [] as $package) {
            $pkgItems = (is_array($package) && is_array($package['items'] ?? null)) ? $package['items'] : [];
            $pkgItems = array_values(array_filter($pkgItems, fn($it) => is_array($it) && trim($it['treatment_name'] ?? '') !== ''));
            if (!$pkgItems) continue;
            $grossSum = array_sum(array_map(fn($it) => floatval($it['price'] ?? 0) * (floatval($it['units'] ?? $it['qty'] ?? 1) ?: 1), $pkgItems));
            $pkgNet = isset($package['net_amount']) ? floatval($package['net_amount']) : $grossSum;
            $addAmounts($v, $grossSum, $pkgNet, $itemTax($package));
        }
    }
}

if ($patients) {
    $idList = implode(',', array_map('intval', array_keys($patients)));
    $allVisitsRes = @mysqli_query($conn, "SELECT patient_id, treatment_done, package_details FROM patient_visits WHERE patient_id IN ($idList)");
    if ($allVisitsRes) {
        while ($av = mysqli_fetch_assoc($allVisitsRes)) {
            $pid = intval($av['patient_id']);
            foreach (json_decode($av['treatment_done'] ?? '[]', true) ?: [] as $item) {
                if (!is_array($item) || empty($item['treatment_name']) || !empty($item['is_billed'])) continue;
                $patients[$pid]['due'] += floatval($item['total'] ?? $item['charges'] ?? 0);
            }
            foreach (json_decode($av['package_details'] ?? '[]', true) ?: [] as $package) {
                $pkgItems = is_array($package) && is_array($package['items'] ?? null) ? $package['items'] : [];
                foreach ($pkgItems as $item) {
                    if (!is_array($item) || empty($item['treatment_name']) || !empty($item['is_billed'])) continue;
                    $patients[$pid]['due'] += floatval($item['total'] ?? $item['price'] ?? 0);
                }
            }
        }
    }
}

$rows = array_values($patients);
usort($rows, fn($a, $b) => strcasecmp($a['name'], $b['name']));

$amountKeys = ['charges', 'discount', 'net', 'tax', 'total', 'due'];
$totals = array_fill_keys($amountKeys, 0.0);
foreach ($rows as $r) {
    foreach ($amountKeys as $k) $totals[$k] += $r[$k];
}

$periodLabel = date('d M, Y', strtotime($fromDate)) . ' - ' . date('d M, Y', strtotime($toDate));

if (($_GET['export'] ?? '') === 'excel') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="Patients_In_Period_' . str_replace('-', '', $fromDate) . '_' . str_replace('-', '', $toDate) . '.csv"');
    header('Pragma: no-cache');
    header('Expires: 0');
    $output = fopen('php://output', 'w');
    fputs($output, "\xEF\xBB\xBF");
    fputcsv($output, ['PATIENT ID', 'PATIENT NAME', 'NEW', 'MOBILE', 'GROUP', 'RATE CARD', 'CHARGES', 'DISCOUNT', 'NET AMOUNT', 'TAX', 'TOTAL', 'AMOUNT DUE']);
    $money = fn($n) => number_format($n, 2, '.', '');
    foreach ($rows as $r) {
        fputcsv($output, [$r['code'], $r['name'], $r['is_new'] ? 'Yes' : 'No', $r['phone'], $r['group'], $r['ratecard'],
            $money($r['charges']), $money($r['discount']), $money($r['net']), $money($r['tax']), $money($r['total']), $money($r['due'])]);
    }
    fputcsv($output, ['Count: ' . count($rows), '', '', '', '', '',
        $money($totals['charges']), $money($totals['discount']), $money($totals['net']), $money($totals['tax']), $money($totals['total']), $money($totals['due'])]);
    fclose($output);
    exit();
}

$baseQuery = ['from_date' => $fromDate, 'to_date' => $toDate, 'date_preset' => $datePreset];
$pageUrl = BASE_URL . '/patients-in-period';
$fmt = fn($n) => number_format($n, 2);

require_once __DIR__ . '/../../includes/header.php';
?>
<style>
    .pip-filter-row { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 8px; }
    .pip-filter-row .pip-label { font-size: 0.85rem; color: #334155; padding-bottom: 6px; }
    .pip-filter-row .form-label { font-size: 0.7rem; color: #334155; margin-bottom: 2px; }
    .pip-filter-row input[type="date"] { width: 140px; }
    .pip-filter-row .form-select { min-width: 140px; }
    .pip-table, .pip-table table { width: 100%; }
    .pip-table th { white-space: nowrap; font-size: 0.68rem; }
    .pip-table td { font-size: 0.82rem; }
    .pip-table .pip-num { text-align: right; }
    .pip-table .pip-center { text-align: center; }
    .pip-table td.pip-name a { color: var(--theme-primary); text-decoration: none; }
    .pip-table tfoot td { background: #e5e7eb; font-weight: 500; }
    .pip-col-btn { background: none; border: 0; padding: 0 0 0 6px; color: #334155; font-size: 0.75rem; cursor: pointer; }
    .pip-col-btn.active { color: var(--theme-primary); }
    .pip-menu-btn { background: none; border: 0; padding: 0 4px; color: #475569; cursor: pointer; }
    .pip-filter-pop { position: absolute; z-index: 20; background: #fff; border: 1px solid #e2e8f0; border-radius: 6px; padding: 8px; box-shadow: 0 6px 16px rgba(15, 23, 42, .12); min-width: 180px; }
    .pip-print-header { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; }
    .pip-print-clinic { text-align: right; color: var(--theme-primary); font-size: 0.9rem; }
    @media print {
        @page { size: A4 landscape; margin: 10mm; }
        .pip-col-btn, .pip-menu-col { display: none !important; }
    }
</style>

<div class="container-fluid py-3">
    <div class="d-flex align-items-start justify-content-between mb-3">
        <div>
            <h4 class="mb-2 fw-semibold text-primary">Patients in a Period</h4>
            <form method="GET" action="" class="pip-filter-row no-print">
                <span class="pip-label">From</span>
                <input type="date" name="from_date" id="pipFromDate" class="form-control form-control-sm" value="<?php echo htmlspecialchars($fromDate); ?>" onchange="document.getElementById('pipDatePreset').value = ''">
                <span class="pip-label">to</span>
                <input type="date" name="to_date" id="pipToDate" class="form-control form-control-sm" value="<?php echo htmlspecialchars($toDate); ?>" onchange="document.getElementById('pipDatePreset').value = ''">
                <div>
                    <label class="form-label d-block">Date</label>
                    <select name="date_preset" id="pipDatePreset" class="form-select form-select-sm" onchange="applyPipDatePreset(this.value)">
                        <option value="">Select</option>
                        <option value="today" <?php echo $datePreset === 'today' ? 'selected' : ''; ?>>Today</option>
                        <option value="yesterday" <?php echo $datePreset === 'yesterday' ? 'selected' : ''; ?>>Yesterday</option>
                        <option value="this_month" <?php echo $datePreset === 'this_month' ? 'selected' : ''; ?>>Current Month</option>
                        <option value="last_month" <?php echo $datePreset === 'last_month' ? 'selected' : ''; ?>>Last Month</option>
                        <option value="this_year" <?php echo $datePreset === 'this_year' ? 'selected' : ''; ?>>Current Year</option>
                    </select>
                </div>
                <button type="submit" class="btn btn-primary btn-sm px-4">View</button>
                <a href="<?php echo htmlspecialchars($pageUrl); ?>" class="btn btn-secondary btn-sm px-4">Reset</a>
            </form>
        </div>
        <div class="d-flex gap-2 no-print">
            <?php if (can_export_report()): ?>
            <a href="<?php echo htmlspecialchars($pageUrl . '?' . http_build_query(array_merge($baseQuery, ['export' => 'excel']))); ?>" class="export-icon-btn export-excel" title="Export Excel">
                <i class="fa-solid fa-file-excel"></i>
            </a>
            <a href="javascript:void(0);" onclick="downloadTableAsPDF('.pip-table-box', 'Patients_In_Period.pdf', 'Patients in a Period (<?php echo htmlspecialchars($periodLabel); ?>)')" class="export-icon-btn export-pdf" title="Download PDF">
                <i class="fa-solid fa-file-pdf"></i>
            </a>
            <a href="javascript:void(0);" onclick="printTableAsPDF('.pip-table-box', 'Patients_In_Period.pdf', 'Patients in a Period (<?php echo htmlspecialchars($periodLabel); ?>)')" class="export-icon-btn export-print" title="Print">
                <i class="fa-solid fa-print"></i>
            </a>
            <?php endif; ?>
        </div>
    </div>

    <div class="pip-table-box printable-area">
        <div class="print-only-title d-none">
            <div class="pip-print-header">
                <div>
                    <h3>Patients in a Period</h3>
                    <div class="small text-muted"><?php echo htmlspecialchars($periodLabel); ?></div>
                </div>
                <div class="pip-print-clinic">
                    <div class="fw-bold"><?php echo htmlspecialchars($clinicTitle); ?></div>
                    <?php if ($clinicPhone !== ''): ?><div class="text-dark"><?php echo htmlspecialchars($clinicPhone); ?></div><?php endif; ?>
                </div>
            </div>
        </div>

        <div class="operatory-table-box table-responsive mb-0 pip-table">
            <table class="operatory-table" id="pipTable">
                <thead>
                    <tr>
                        <th class="pip-menu-col no-print"></th>
                        <th>PATIENT ID</th>
                        <th>
                            PATIENT NAME
                            <button type="button" class="pip-col-btn" id="pipSortBtn" title="Sort"><i class="fa-solid fa-arrow-down-up-across-line"></i></button>
                            <button type="button" class="pip-col-btn" data-filter-key="name" title="Filter"><i class="fa-solid fa-filter"></i></button>
                        </th>
                        <th class="pip-center">NEW <button type="button" class="pip-col-btn" data-filter-key="new" title="Filter"><i class="fa-solid fa-filter"></i></button></th>
                        <th>MOBILE <button type="button" class="pip-col-btn" data-filter-key="phone" title="Filter"><i class="fa-solid fa-filter"></i></button></th>
                        <th>GROUP <button type="button" class="pip-col-btn" data-filter-key="group" title="Filter"><i class="fa-solid fa-filter"></i></button></th>
                        <th>RATE CARD <button type="button" class="pip-col-btn" data-filter-key="ratecard" title="Filter"><i class="fa-solid fa-filter"></i></button></th>
                        <th class="pip-num">CHARGES</th>
                        <th class="pip-num">DISCOUNT</th>
                        <th class="pip-num">NET AMOUNT</th>
                        <th class="pip-num">TAX</th>
                        <th class="pip-num">TOTAL</th>
                        <th class="pip-num">AMOUNT DUE</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($rows)): ?>
                        <tr><td colspan="13" class="text-center text-muted py-4">No patients treated in the selected period.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($rows as $r): ?>
                        <tr class="pip-row"
                            data-name="<?php echo htmlspecialchars(strtolower($r['name'])); ?>"
                            data-new="<?php echo $r['is_new'] ? 'yes' : 'no'; ?>"
                            data-phone="<?php echo htmlspecialchars(strtolower($r['phone'])); ?>"
                            data-group="<?php echo htmlspecialchars(strtolower($r['group'])); ?>"
                            data-ratecard="<?php echo htmlspecialchars(strtolower($r['ratecard'])); ?>"
                            data-values="<?php echo htmlspecialchars(json_encode(array_map(fn($k) => round($r[$k], 2), $amountKeys))); ?>">
                            <td class="pip-menu-col no-print">
                                <div class="dropdown">
                                    <button type="button" class="pip-menu-btn" data-bs-toggle="dropdown" aria-expanded="false"><i class="fa-solid fa-ellipsis-vertical"></i></button>
                                    <ul class="dropdown-menu dropdown-menu-start shadow-sm">
                                        <li><a class="dropdown-item small" href="<?php echo BASE_URL; ?>/patients/view?id=<?php echo $r['id']; ?>">View Patient</a></li>
                                    </ul>
                                </div>
                            </td>
                            <td><?php echo htmlspecialchars($r['code']); ?></td>
                            <td class="pip-name"><a href="<?php echo BASE_URL; ?>/patients/view?id=<?php echo $r['id']; ?>"><?php echo htmlspecialchars($r['name']); ?></a></td>
                            <td class="pip-center <?php echo $r['is_new'] ? 'text-success' : 'text-danger'; ?>"><?php echo $r['is_new'] ? 'Yes' : 'No'; ?></td>
                            <td><?php echo htmlspecialchars($r['phone']); ?></td>
                            <td><?php echo htmlspecialchars($r['group']); ?></td>
                            <td><?php echo htmlspecialchars($r['ratecard']); ?></td>
                            <td class="pip-num"><?php echo $fmt($r['charges']); ?></td>
                            <td class="pip-num"><?php echo $fmt($r['discount']); ?></td>
                            <td class="pip-num"><?php echo $fmt($r['net']); ?></td>
                            <td class="pip-num"><?php echo $fmt($r['tax']); ?></td>
                            <td class="pip-num"><?php echo $fmt($r['total']); ?></td>
                            <td class="pip-num"><?php echo $fmt($r['due']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <?php if (!empty($rows)): ?>
                    <tfoot>
                        <tr id="pipTotalRow">
                            <td class="pip-menu-col no-print"></td>
                            <td colspan="6">Count: <span data-total="rows"><?php echo count($rows); ?></span></td>
                            <?php foreach ($amountKeys as $i => $k): ?>
                                <td class="pip-num" data-total="<?php echo $i; ?>"><?php echo $fmt($totals[$k]); ?></td>
                            <?php endforeach; ?>
                        </tr>
                    </tfoot>
                <?php endif; ?>
            </table>
        </div>
    </div>
</div>

<script>
    function applyPipDatePreset(preset) {
        const fromEl = document.getElementById('pipFromDate');
        const toEl = document.getElementById('pipToDate');
        if (!preset) return;
        const now = new Date();
        const fmt = d => d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
        let from = now, to = now;
        if (preset === 'yesterday') {
            from = to = new Date(now.getFullYear(), now.getMonth(), now.getDate() - 1);
        } else if (preset === 'this_month') {
            from = new Date(now.getFullYear(), now.getMonth(), 1);
        } else if (preset === 'last_month') {
            from = new Date(now.getFullYear(), now.getMonth() - 1, 1);
            to = new Date(now.getFullYear(), now.getMonth(), 0);
        } else if (preset === 'this_year') {
            from = new Date(now.getFullYear(), 0, 1);
            to = new Date(now.getFullYear(), 11, 31);
        }
        fromEl.value = fmt(from);
        toEl.value = fmt(to);
    }

    (function() {
        const tbody = document.querySelector('#pipTable tbody');
        const sortBtn = document.getElementById('pipSortBtn');
        const money = n => n.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        const filters = {};
        let sortAsc = true;
        let openPop = null;

        function applyFilters() {
            const sums = [0, 0, 0, 0, 0, 0];
            let visible = 0;
            tbody.querySelectorAll('tr.pip-row').forEach(tr => {
                const show = Object.entries(filters).every(([key, text]) => !text || tr.dataset[key].includes(text));
                tr.style.display = show ? '' : 'none';
                if (!show) return;
                visible++;
                JSON.parse(tr.dataset.values).forEach((v, i) => { sums[i] += Number(v); });
            });
            const footer = document.getElementById('pipTotalRow');
            if (!footer) return;
            footer.querySelector('[data-total="rows"]').textContent = visible;
            sums.forEach((v, i) => { footer.querySelector('[data-total="' + i + '"]').textContent = money(v); });
        }

        sortBtn.addEventListener('click', () => {
            sortAsc = !sortAsc;
            const rows = Array.from(tbody.querySelectorAll('tr.pip-row'));
            rows.sort((a, b) => sortAsc ? a.dataset.name.localeCompare(b.dataset.name) : b.dataset.name.localeCompare(a.dataset.name));
            rows.forEach(tr => tbody.appendChild(tr));
            sortBtn.classList.add('active');
        });

        document.querySelectorAll('#pipTable [data-filter-key]').forEach(btn => {
            btn.addEventListener('click', e => {
                e.stopPropagation();
                const wasOpenFor = openPop && openPop.dataset.key;
                if (openPop) { openPop.remove(); openPop = null; }
                const key = btn.dataset.filterKey;
                if (wasOpenFor === key) return;
                const pop = document.createElement('div');
                pop.className = 'pip-filter-pop';
                pop.dataset.key = key;
                pop.innerHTML = '<input type="text" class="form-control form-control-sm" placeholder="Filter..."><div class="d-flex justify-content-end mt-2"><button type="button" class="btn btn-link btn-sm p-0">Clear</button></div>';
                const rect = btn.getBoundingClientRect();
                pop.style.top = (rect.bottom + window.scrollY + 4) + 'px';
                pop.style.left = (rect.left + window.scrollX) + 'px';
                document.body.appendChild(pop);
                openPop = pop;
                const input = pop.querySelector('input');
                input.value = filters[key] || '';
                input.focus();
                input.addEventListener('input', () => {
                    filters[key] = input.value.trim().toLowerCase();
                    btn.classList.toggle('active', !!filters[key]);
                    applyFilters();
                });
                pop.querySelector('button').addEventListener('click', () => {
                    input.value = '';
                    input.dispatchEvent(new Event('input'));
                });
                pop.addEventListener('click', ev => ev.stopPropagation());
            });
        });
        document.addEventListener('click', () => { if (openPop) { openPop.remove(); openPop = null; } });
    })();
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
