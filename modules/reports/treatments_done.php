<?php
require_once __DIR__ . '/../../config/db.php';
check_report_access('treatments');

$pageTitle = 'Treatments Done';

$isValidDate = fn($d) => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false;
$hasDates = isset($_GET['from_date']) || isset($_GET['to_date']);
$fromDate = trim($_GET['from_date'] ?? date('Y-m-d'));
$toDate = trim($_GET['to_date'] ?? date('Y-m-d'));
if (!$isValidDate($fromDate)) $fromDate = date('Y-m-d');
if (!$isValidDate($toDate)) $toDate = date('Y-m-d');
if ($fromDate > $toDate) [$fromDate, $toDate] = [$toDate, $fromDate];
$datePreset = trim($_GET['date_preset'] ?? ($hasDates ? '' : 'today'));

$doctorFilter = intval($_GET['doctor_id'] ?? 0);
$groupFilter = trim($_GET['patient_group'] ?? '');
$rateCardFilter = trim($_GET['rate_card'] ?? '');
$billedFilter = trim($_GET['billed'] ?? '');
if (!in_array($billedFilter, ['', 'billed', 'unbilled'], true)) $billedFilter = '';

$clinicTitle = 'Roots dental clinic';
$clinicPhone = '';
$clinicRes = @mysqli_query($conn, "SELECT clinic_name, phone FROM clinic_settings ORDER BY id ASC LIMIT 1");
if ($clinicRes && ($c = mysqli_fetch_assoc($clinicRes))) {
    $clinicTitle = $c['clinic_name'] ?: $clinicTitle;
    $clinicPhone = trim($c['phone'] ?? '');
}

$doctors = get_active_doctors($conn);
$doctorNames = [];
$dRes = @mysqli_query($conn, "SELECT id, title, first_name, middle_name, surname, short_name FROM doctors");
if ($dRes) {
    while ($d = mysqli_fetch_assoc($dRes)) $doctorNames[intval($d['id'])] = format_doctor_display_name($d);
}

$patientGroups = [];
$gRes = @mysqli_query($conn, "SELECT group_name FROM patient_groups WHERE is_active = 1 ORDER BY group_name ASC");
if ($gRes) {
    while ($g = mysqli_fetch_assoc($gRes)) $patientGroups[] = $g['group_name'];
}
$rateCards = [];
$rcRes = @mysqli_query($conn, "SELECT name FROM rate_cards WHERE is_active = 1 ORDER BY name ASC");
if ($rcRes) {
    while ($rc = mysqli_fetch_assoc($rcRes)) $rateCards[] = $rc['name'];
}

$fromEsc = clean_input($conn, $fromDate);
$toEsc = clean_input($conn, $toDate);
$where = "WHERE v.visit_date BETWEEN '$fromEsc' AND '$toEsc'";
if ($groupFilter !== '') $where .= " AND pt.patient_group = '" . clean_input($conn, $groupFilter) . "'";
if ($rateCardFilter !== '') $where .= " AND pt.price_list = '" . clean_input($conn, $rateCardFilter) . "'";

$visitSql = "SELECT v.id, v.patient_id, v.doctor_id, v.visit_date, v.treatment_done, v.package_details,
                    pt.name, pt.middle_name, pt.surname, pt.patient_code, pt.phone
             FROM patient_visits v
             INNER JOIN patients pt ON pt.id = v.patient_id
             $where
             ORDER BY v.visit_date ASC, v.id ASC";

$rows = [];
$addRow = function (array $v, array $item, string $package) use (&$rows, $doctorNames, $doctorFilter, $billedFilter) {
    $docId = intval(!empty($item['doctor_id']) ? $item['doctor_id'] : $v['doctor_id']);
    if ($doctorFilter > 0 && $docId !== $doctorFilter) return;
    $isBilled = !empty($item['is_billed']);
    if ($billedFilter === 'billed' && !$isBilled) return;
    if ($billedFilter === 'unbilled' && $isBilled) return;

    $price = floatval($item['price'] ?? $item['charges'] ?? 0);
    $units = floatval($item['units'] ?? $item['qty'] ?? 1) ?: 1;
    $net = floatval($item['net_amount'] ?? $item['charges'] ?? ($price * $units));
    $total = floatval($item['total'] ?? $net);
    $disc = isset($item['disc']) ? floatval($item['disc']) : max(0.0, $price * $units - $net);
    $phone = trim($v['phone'] ?? '');
    if (preg_match('/^\d{10}$/', $phone)) $phone = '+91 ' . $phone;

    $rows[] = [
        'patient_id' => intval($v['patient_id']),
        'date_raw' => $v['visit_date'],
        'date' => date('j M, Y', strtotime($v['visit_date'])),
        'code' => trim($v['patient_code'] ?? ''),
        'name' => preg_replace('/\s+/', ' ', trim(($v['name'] ?? '') . ' ' . ($v['middle_name'] ?? '') . ' ' . ($v['surname'] ?? ''))),
        'phone' => $phone,
        'doctor' => $doctorNames[$docId] ?? '',
        'tooth' => trim((string) ($item['tooth'] ?? '')),
        'treatment' => trim($item['treatment_name']),
        'package' => $package,
        'price' => $price,
        'units' => $units,
        'discount' => $disc,
        'net' => $net,
        'tax' => max(0.0, round($total - $net, 2)),
        'total' => $total,
        'billed' => $isBilled,
        'invoice_no' => trim((string) ($item['invoice_no'] ?? '')),
    ];
};

$vRes = @mysqli_query($conn, $visitSql);
if ($vRes) {
    while ($v = mysqli_fetch_assoc($vRes)) {
        foreach (json_decode($v['treatment_done'] ?? '[]', true) ?: [] as $item) {
            if (!is_array($item) || trim($item['treatment_name'] ?? '') === '') continue;
            $addRow($v, $item, '');
        }
        foreach (json_decode($v['package_details'] ?? '[]', true) ?: [] as $package) {
            if (!is_array($package) || !is_array($package['items'] ?? null)) continue;
            $pkgName = trim($package['package_name'] ?? 'Package');
            foreach ($package['items'] as $item) {
                if (!is_array($item) || trim($item['treatment_name'] ?? '') === '') continue;
                $addRow($v, $item, $pkgName);
            }
        }
    }
}

$amountKeys = ['price', 'discount', 'total'];
$totals = array_fill_keys($amountKeys, 0.0);
foreach ($rows as $r) {
    foreach ($amountKeys as $k) $totals[$k] += $k === 'price' ? $r['price'] * $r['units'] : $r[$k];
}

$periodLabel = date('j M, Y', strtotime($fromDate)) . ' - ' . date('j M, Y', strtotime($toDate));

if (($_GET['export'] ?? '') === 'excel') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="Treatments_Done_' . str_replace('-', '', $fromDate) . '_' . str_replace('-', '', $toDate) . '.csv"');
    header('Pragma: no-cache');
    header('Expires: 0');
    $output = fopen('php://output', 'w');
    fputs($output, "\xEF\xBB\xBF");
    fputcsv($output, ['DATE', 'PATIENT ID', 'PATIENT NAME', 'MOBILE', 'DOCTOR', 'TOOTH', 'TREATMENT', 'PACKAGE', 'PRICE', 'UNITS', 'DISCOUNT', 'TOTAL', 'BILLED', 'INVOICE NO']);
    $money = fn($n) => number_format($n, 2, '.', '');
    foreach ($rows as $r) {
        fputcsv($output, [$r['date'], $r['code'], $r['name'], $r['phone'], $r['doctor'], $r['tooth'], $r['treatment'], $r['package'],
            $money($r['price']), $r['units'], $money($r['discount']), $money($r['total']),
            $r['billed'] ? 'Billed' : 'Unbilled', $r['invoice_no']]);
    }
    fputcsv($output, ['Count: ' . count($rows), '', '', '', '', '', '', '', $money($totals['price']), '',
        $money($totals['discount']), $money($totals['total'])]);
    fclose($output);
    exit();
}

$baseQuery = [
    'from_date' => $fromDate, 'to_date' => $toDate, 'date_preset' => $datePreset, 'doctor_id' => $doctorFilter ?: '',
    'patient_group' => $groupFilter, 'rate_card' => $rateCardFilter, 'billed' => $billedFilter,
];
$pageUrl = BASE_URL . '/treatments-done';
$fmt = fn($n) => number_format($n, 2);

require_once __DIR__ . '/../../includes/header.php';
?>
<style>
    .tdr-filter-row { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 10px; }
    .tdr-filter-row .form-label { font-size: 0.7rem; color: #334155; margin-bottom: 2px; }
    .tdr-filter-row .form-select { min-width: 130px; }
    .tdr-filter-row .tdr-doctor { min-width: 220px; }
    .tdr-filter-row input[type="date"] { width: 140px; }
    .tdr-label { font-size: 0.85rem; color: #334155; padding-bottom: 5px; }
    .tdr-table, .tdr-table table { width: 100%; }
    .tdr-table th { white-space: nowrap; font-size: 0.68rem; }
    .tdr-table td { font-size: 0.82rem; }
    .tdr-table td.tdr-name a { color: var(--theme-primary); text-decoration: none; }
    .tdr-table tfoot td { background: #e5e7eb; font-weight: 600; }
    .tdr-empty { text-align: center; color: #9ca3af; font-size: 1.6rem; padding: 120px 0; }
    .tdr-col-btn { background: none; border: 0; padding: 0 0 0 6px; color: #334155; font-size: 0.75rem; cursor: pointer; }
    .tdr-col-btn.active { color: var(--theme-primary); }
    .tdr-filter-pop { position: absolute; z-index: 20; background: #fff; border: 1px solid #e2e8f0; border-radius: 6px; padding: 8px; box-shadow: 0 6px 16px rgba(15, 23, 42, .12); min-width: 180px; }
    .tdr-print-header { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; }
    .tdr-print-clinic { text-align: right; color: var(--theme-primary); font-size: 0.9rem; }
    @media print {
        @page { size: A4 landscape; margin: 10mm; }
        .tdr-col-btn { display: none !important; }
    }
</style>

<div class="container-fluid py-3">
    <div class="d-flex align-items-start justify-content-between mb-3">
        <div>
            <h4 class="mb-2 fw-semibold text-primary">Treatments Done</h4>
            <form method="GET" action="" class="tdr-filter-row no-print">
                <span class="tdr-label">From</span>
                <input type="date" name="from_date" id="tdrFromDate" class="form-control form-control-sm" value="<?php echo htmlspecialchars($fromDate); ?>" onchange="document.getElementById('tdrDatePreset').value = ''">
                <span class="tdr-label">to</span>
                <input type="date" name="to_date" id="tdrToDate" class="form-control form-control-sm" value="<?php echo htmlspecialchars($toDate); ?>" onchange="document.getElementById('tdrDatePreset').value = ''">
                <div>
                    <label class="form-label d-block">Date</label>
                    <select name="date_preset" id="tdrDatePreset" class="form-select form-select-sm" onchange="applyTdrDatePreset(this.value)">
                        <option value="">Select</option>
                        <option value="today" <?php echo $datePreset === 'today' ? 'selected' : ''; ?>>Today</option>
                        <option value="yesterday" <?php echo $datePreset === 'yesterday' ? 'selected' : ''; ?>>Yesterday</option>
                        <option value="this_month" <?php echo $datePreset === 'this_month' ? 'selected' : ''; ?>>Current Month</option>
                        <option value="last_month" <?php echo $datePreset === 'last_month' ? 'selected' : ''; ?>>Last Month</option>
                        <option value="this_year" <?php echo $datePreset === 'this_year' ? 'selected' : ''; ?>>Current Year</option>
                    </select>
                </div>
                <div>
                    <label class="form-label d-block">Doctor</label>
                    <select name="doctor_id" class="form-select form-select-sm tdr-doctor">
                        <option value="">All</option>
                        <?php foreach ($doctors as $d): ?>
                            <option value="<?php echo $d['id']; ?>" <?php echo $doctorFilter === $d['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($d['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="form-label d-block">Patient Group</label>
                    <select name="patient_group" class="form-select form-select-sm">
                        <option value="">All</option>
                        <?php foreach ($patientGroups as $g): ?>
                            <option value="<?php echo htmlspecialchars($g); ?>" <?php echo $groupFilter === $g ? 'selected' : ''; ?>><?php echo htmlspecialchars($g); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="form-label d-block">Ratecard</label>
                    <select name="rate_card" class="form-select form-select-sm">
                        <option value="">All</option>
                        <?php foreach ($rateCards as $rc): ?>
                            <option value="<?php echo htmlspecialchars($rc); ?>" <?php echo $rateCardFilter === $rc ? 'selected' : ''; ?>><?php echo htmlspecialchars($rc); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="form-label d-block">Billed/Unbilled</label>
                    <select name="billed" class="form-select form-select-sm">
                        <option value="">All</option>
                        <option value="billed" <?php echo $billedFilter === 'billed' ? 'selected' : ''; ?>>Billed</option>
                        <option value="unbilled" <?php echo $billedFilter === 'unbilled' ? 'selected' : ''; ?>>Unbilled</option>
                    </select>
                </div>
                <button type="submit" class="btn btn-primary btn-sm px-4">View</button>
                <a href="<?php echo htmlspecialchars($pageUrl); ?>" class="btn btn-secondary btn-sm px-4">Reset</a>
            </form>
        </div>
        <?php if (!empty($rows)): ?>
            <div class="d-flex gap-2 no-print">
                <?php if (can_export_report()): ?>
                <a href="<?php echo htmlspecialchars($pageUrl . '?' . http_build_query(array_merge($baseQuery, ['export' => 'excel']))); ?>" class="export-icon-btn export-excel" title="Export Excel">
                    <i class="fa-solid fa-file-excel"></i>
                </a>
                <a href="javascript:void(0);" onclick="downloadTableAsPDF('.tdr-table-box', 'Treatments_Done.pdf', 'Treatments Done (<?php echo htmlspecialchars($periodLabel); ?>)')" class="export-icon-btn export-pdf" title="Download PDF">
                    <i class="fa-solid fa-file-pdf"></i>
                </a>
                <a href="javascript:void(0);" onclick="printTableAsPDF('.tdr-table-box', 'Treatments_Done.pdf', 'Treatments Done (<?php echo htmlspecialchars($periodLabel); ?>)')" class="export-icon-btn export-print" title="Print">
                    <i class="fa-solid fa-print"></i>
                </a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <?php if (empty($rows)): ?>
        <div class="tdr-empty">Looks like there's nothing to show here</div>
    <?php else: ?>
        <div class="tdr-table-box printable-area">
            <div class="print-only-title d-none">
                <div class="tdr-print-header">
                    <div>
                        <h3>Treatments Done</h3>
                        <div><?php echo htmlspecialchars($periodLabel); ?></div>
                    </div>
                    <div class="tdr-print-clinic">
                        <div class="fw-bold"><?php echo htmlspecialchars($clinicTitle); ?></div>
                        <?php if ($clinicPhone !== ''): ?><div class="text-dark"><?php echo htmlspecialchars($clinicPhone); ?></div><?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="operatory-table-box table-responsive mb-0 tdr-table">
                <table class="operatory-table" id="tdrTable">
                    <thead>
                        <tr>
                            <th>DATE <button type="button" class="tdr-col-btn" data-sort-key="date_raw" title="Sort"><i class="fa-solid fa-arrow-down-up-across-line"></i></button></th>
                            <th>PATIENT ID</th>
                            <th>PATIENT NAME <button type="button" class="tdr-col-btn" data-filter-key="name" title="Filter"><i class="fa-solid fa-filter"></i></button></th>
                            <th>MOBILE</th>
                            <th>DOCTOR <button type="button" class="tdr-col-btn" data-filter-key="doctor" title="Filter"><i class="fa-solid fa-filter"></i></button></th>
                            <th>TOOTH</th>
                            <th>TREATMENT <button type="button" class="tdr-col-btn" data-filter-key="treatment" title="Filter"><i class="fa-solid fa-filter"></i></button></th>
                            <th>PACKAGE</th>
                            <th class="text-end">PRICE</th>
                            <th class="text-center">UNITS</th>
                            <th class="text-end">DISCOUNT</th>
                            <th class="text-end">TOTAL</th>
                            <th>BILLED</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r): ?>
                            <tr class="tdr-row"
                                data-date-raw="<?php echo htmlspecialchars($r['date_raw']); ?>"
                                data-name="<?php echo htmlspecialchars(strtolower($r['name'] . ' ' . $r['code'])); ?>"
                                data-doctor="<?php echo htmlspecialchars(strtolower($r['doctor'])); ?>"
                                data-treatment="<?php echo htmlspecialchars(strtolower($r['treatment'] . ' ' . $r['package'])); ?>"
                                data-price="<?php echo $r['price'] * $r['units']; ?>" data-discount="<?php echo $r['discount']; ?>"
                                data-total="<?php echo $r['total']; ?>">
                                <td class="text-nowrap"><?php echo htmlspecialchars($r['date']); ?></td>
                                <td><?php echo htmlspecialchars($r['code']); ?></td>
                                <td class="tdr-name"><a href="<?php echo BASE_URL; ?>/patients/view?id=<?php echo $r['patient_id']; ?>"><?php echo htmlspecialchars($r['name']); ?></a></td>
                                <td class="text-nowrap"><?php echo htmlspecialchars($r['phone']); ?></td>
                                <td><?php echo htmlspecialchars($r['doctor']); ?></td>
                                <td><?php echo htmlspecialchars($r['tooth']); ?></td>
                                <td><?php echo htmlspecialchars($r['treatment']); ?></td>
                                <td><?php echo htmlspecialchars($r['package']); ?></td>
                                <td class="text-end"><?php echo $fmt($r['price']); ?></td>
                                <td class="text-center"><?php echo rtrim(rtrim(number_format($r['units'], 2, '.', ''), '0'), '.'); ?></td>
                                <td class="text-end"><?php echo $fmt($r['discount']); ?></td>
                                <td class="text-end"><?php echo $fmt($r['total']); ?></td>
                                <td class="<?php echo $r['billed'] ? 'text-success' : 'text-danger'; ?>">
                                    <?php echo $r['billed'] ? 'Billed' . ($r['invoice_no'] !== '' ? ' (' . htmlspecialchars($r['invoice_no']) . ')' : '') : 'Unbilled'; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="8">Count: <span id="tdrCount"><?php echo count($rows); ?></span></td>
                            <td class="text-end" data-total-key="price"><?php echo $fmt($totals['price']); ?></td>
                            <td></td>
                            <td class="text-end" data-total-key="discount"><?php echo $fmt($totals['discount']); ?></td>
                            <td class="text-end" data-total-key="total"><?php echo $fmt($totals['total']); ?></td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>

<script>
    function applyTdrDatePreset(preset) {
        const fromEl = document.getElementById('tdrFromDate');
        const toEl = document.getElementById('tdrToDate');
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
        const table = document.getElementById('tdrTable');
        if (!table) return;
        const tbody = table.querySelector('tbody');
        const countEl = document.getElementById('tdrCount');
        const money = n => n.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        const filters = {};
        const sortDir = {};
        let openPop = null;
        const dataKey = key => key.replace(/_([a-z])/g, (_, c) => c.toUpperCase());

        function applyFilters() {
            let visible = 0;
            const sums = {};
            tbody.querySelectorAll('tr.tdr-row').forEach(tr => {
                const show = Object.entries(filters).every(([key, text]) => !text || (tr.dataset[dataKey(key)] || '').includes(text));
                tr.style.display = show ? '' : 'none';
                if (!show) return;
                visible++;
                table.querySelectorAll('tfoot [data-total-key]').forEach(td => {
                    const k = td.dataset.totalKey;
                    sums[k] = (sums[k] || 0) + parseFloat(tr.dataset[k] || 0);
                });
            });
            if (countEl) countEl.textContent = visible;
            table.querySelectorAll('tfoot [data-total-key]').forEach(td => { td.textContent = money(sums[td.dataset.totalKey] || 0); });
        }

        table.querySelectorAll('[data-sort-key]').forEach(btn => {
            btn.addEventListener('click', () => {
                const key = dataKey(btn.dataset.sortKey);
                sortDir[key] = !sortDir[key];
                const asc = sortDir[key];
                const rows = Array.from(tbody.querySelectorAll('tr.tdr-row'));
                rows.sort((a, b) => {
                    const cmp = (a.dataset[key] || '').localeCompare(b.dataset[key] || '');
                    return asc ? cmp : -cmp;
                });
                rows.forEach(tr => tbody.appendChild(tr));
                btn.classList.add('active');
            });
        });

        table.querySelectorAll('[data-filter-key]').forEach(btn => {
            btn.addEventListener('click', e => {
                e.stopPropagation();
                const wasOpenFor = openPop && openPop.dataset.key;
                if (openPop) { openPop.remove(); openPop = null; }
                const key = btn.dataset.filterKey;
                if (wasOpenFor === key) return;
                const pop = document.createElement('div');
                pop.className = 'tdr-filter-pop';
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
