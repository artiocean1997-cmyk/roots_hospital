<?php
require_once __DIR__ . '/../../config/db.php';
check_report_access('treatments');

$pageTitle = 'Treatment Plans';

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
$where = "WHERE v.visit_date BETWEEN '$fromEsc' AND '$toEsc' AND v.treatment_plan IS NOT NULL AND v.treatment_plan NOT IN ('', '[]')";
if ($groupFilter !== '') $where .= " AND pt.patient_group = '" . clean_input($conn, $groupFilter) . "'";
if ($rateCardFilter !== '') $where .= " AND pt.price_list = '" . clean_input($conn, $rateCardFilter) . "'";

$visitSql = "SELECT v.id, v.patient_id, v.doctor_id, v.visit_date, v.treatment_plan,
                    pt.name, pt.middle_name, pt.surname, pt.patient_code, pt.created_at
             FROM patient_visits v
             INNER JOIN patients pt ON pt.id = v.patient_id
             $where
             ORDER BY v.visit_date ASC, v.id ASC";

$rows = [];
$addRow = function (array $v, array $item, string $planName) use (&$rows, $doctorNames, $doctorFilter, $fromDate, $toDate) {
    $docId = intval(!empty($item['doctor_id']) ? $item['doctor_id'] : $v['doctor_id']);
    if ($doctorFilter > 0 && $docId !== $doctorFilter) return;

    $price = floatval($item['price'] ?? $item['charges'] ?? 0);
    $units = floatval($item['units'] ?? $item['qty'] ?? 1) ?: 1;
    $gross = $price * $units;
    $net = floatval($item['net_amount'] ?? $item['charges'] ?? $gross);
    $createdDate = substr((string) ($v['created_at'] ?? ''), 0, 10);

    $rows[] = [
        'patient_id' => intval($v['patient_id']),
        'date_raw' => $v['visit_date'],
        'date' => date('j M, Y', strtotime($v['visit_date'])),
        'code' => trim($v['patient_code'] ?? ''),
        'name' => preg_replace('/\s+/', ' ', trim(($v['name'] ?? '') . ' ' . ($v['middle_name'] ?? '') . ' ' . ($v['surname'] ?? ''))),
        'is_new' => $createdDate !== '' && $createdDate >= $fromDate && $createdDate <= $toDate,
        'plan' => $planName,
        'tooth' => trim((string) ($item['tooth'] ?? '')),
        'treatment' => trim($item['treatment_name']),
        'doctor' => $doctorNames[$docId] ?? '',
        'price' => $price,
        'units' => $units,
        'gross' => $gross,
        'net' => $net,
        'notes' => trim((string) ($item['notes'] ?? '')),
    ];
};

$vRes = @mysqli_query($conn, $visitSql);
if ($vRes) {
    while ($v = mysqli_fetch_assoc($vRes)) {
        foreach (json_decode($v['treatment_plan'] ?? '[]', true) ?: [] as $planBlock) {
            if (!is_array($planBlock)) continue;
            if (is_array($planBlock['items'] ?? null)) {
                $planName = trim($planBlock['plan_name'] ?? '') ?: 'Treatment Plan';
                foreach ($planBlock['items'] as $item) {
                    if (!is_array($item) || trim($item['treatment_name'] ?? '') === '') continue;
                    $addRow($v, $item, $planName);
                }
            } elseif (trim($planBlock['treatment_name'] ?? '') !== '') {
                $addRow($v, $planBlock, 'Treatment Plan');
            }
        }
    }
}

$amountKeys = ['units', 'net'];
$totals = array_fill_keys($amountKeys, 0.0);
foreach ($rows as $r) {
    foreach ($amountKeys as $k) $totals[$k] += $r[$k];
}

$periodLabel = date('j M, Y', strtotime($fromDate)) . ' - ' . date('j M, Y', strtotime($toDate));
$qtyFmt = fn($n) => rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');

if (($_GET['export'] ?? '') === 'excel') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="Treatment_Plans_' . str_replace('-', '', $fromDate) . '_' . str_replace('-', '', $toDate) . '.csv"');
    header('Pragma: no-cache');
    header('Expires: 0');
    $output = fopen('php://output', 'w');
    fputs($output, "\xEF\xBB\xBF");
    fputcsv($output, ['DATE', 'PATIENT ID', 'PATIENT NAME', 'NEW', 'PLAN NAME', 'TOOTH', 'TREATMENT NAME', 'DOCTOR', 'PRICE', 'QTY', 'NET AMOUNT', 'PLAN NOTES']);
    $money = fn($n) => number_format($n, 2, '.', '');
    foreach ($rows as $r) {
        fputcsv($output, [$r['date'], $r['code'], $r['name'], $r['is_new'] ? 'Yes' : 'No', $r['plan'], $r['tooth'], $r['treatment'], $r['doctor'],
            $money($r['price']), $qtyFmt($r['units']), $money($r['net']), $r['notes']]);
    }
    fputcsv($output, ['Count: ' . count($rows), '', '', '', '', '', '', '', '', $qtyFmt($totals['units']),
        $money($totals['net'])]);
    fclose($output);
    exit();
}

$baseQuery = [
    'from_date' => $fromDate, 'to_date' => $toDate, 'date_preset' => $datePreset, 'doctor_id' => $doctorFilter ?: '',
    'patient_group' => $groupFilter, 'rate_card' => $rateCardFilter,
];
$pageUrl = BASE_URL . '/treatment-plans';
$fmt = fn($n) => number_format($n, 2);

require_once __DIR__ . '/../../includes/header.php';
?>
<style>
    .tpr-filter-row { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 10px; }
    .tpr-filter-row .form-label { font-size: 0.7rem; color: #334155; margin-bottom: 2px; }
    .tpr-filter-row .form-select { min-width: 130px; }
    .tpr-filter-row .tpr-doctor { min-width: 220px; }
    .tpr-filter-row input[type="date"] { width: 140px; }
    .tpr-label { font-size: 0.85rem; color: #334155; padding-bottom: 5px; }
    .tpr-table, .tpr-table table { width: 100%; }
    .tpr-table th { white-space: nowrap; font-size: 0.68rem; }
    .tpr-table td { font-size: 0.82rem; }
    .tpr-table td.tpr-name a { color: var(--theme-primary); text-decoration: none; }
    .tpr-table tfoot td { background: #e5e7eb; font-weight: 600; }
    .tpr-empty { text-align: center; color: #9ca3af; font-size: 1.6rem; padding: 120px 0; }
    .tpr-col-btn { background: none; border: 0; padding: 0 0 0 6px; color: #334155; font-size: 0.75rem; cursor: pointer; }
    .tpr-col-btn.active { color: var(--theme-primary); }
    .tpr-filter-pop { position: absolute; z-index: 20; background: #fff; border: 1px solid #e2e8f0; border-radius: 6px; padding: 8px; box-shadow: 0 6px 16px rgba(15, 23, 42, .12); min-width: 180px; }
    .tpr-print-header { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; }
    .tpr-print-clinic { text-align: right; color: var(--theme-primary); font-size: 0.9rem; }
    @media print {
        @page { size: A4 landscape; margin: 10mm; }
        .tpr-col-btn { display: none !important; }
    }
</style>

<div class="container-fluid py-3">
    <div class="d-flex align-items-start justify-content-between mb-3">
        <div>
            <h4 class="mb-2 fw-semibold text-primary">Treatment Plans</h4>
            <form method="GET" action="" class="tpr-filter-row no-print">
                <span class="tpr-label">From</span>
                <input type="date" name="from_date" id="tprFromDate" class="form-control form-control-sm" value="<?php echo htmlspecialchars($fromDate); ?>" onchange="document.getElementById('tprDatePreset').value = ''">
                <span class="tpr-label">to</span>
                <input type="date" name="to_date" id="tprToDate" class="form-control form-control-sm" value="<?php echo htmlspecialchars($toDate); ?>" onchange="document.getElementById('tprDatePreset').value = ''">
                <div>
                    <label class="form-label d-block">Date</label>
                    <select name="date_preset" id="tprDatePreset" class="form-select form-select-sm" onchange="applyTprDatePreset(this.value)">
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
                    <select name="doctor_id" class="form-select form-select-sm tpr-doctor">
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
                <a href="javascript:void(0);" onclick="downloadTableAsPDF('.tpr-table-box', 'Treatment_Plans.pdf', 'Treatment Plans (<?php echo htmlspecialchars($periodLabel); ?>)')" class="export-icon-btn export-pdf" title="Download PDF">
                    <i class="fa-solid fa-file-pdf"></i>
                </a>
                <a href="javascript:void(0);" onclick="printTableAsPDF('.tpr-table-box', 'Treatment_Plans.pdf', 'Treatment Plans (<?php echo htmlspecialchars($periodLabel); ?>)')" class="export-icon-btn export-print" title="Print">
                    <i class="fa-solid fa-print"></i>
                </a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <?php if (empty($rows)): ?>
        <div class="tpr-empty">Looks like there's nothing to show here</div>
    <?php else: ?>
        <div class="tpr-table-box printable-area">
            <div class="print-only-title d-none">
                <div class="tpr-print-header">
                    <div>
                        <h3>Treatment Plans</h3>
                        <div><?php echo htmlspecialchars($periodLabel); ?></div>
                    </div>
                    <div class="tpr-print-clinic">
                        <div class="fw-bold"><?php echo htmlspecialchars($clinicTitle); ?></div>
                        <?php if ($clinicPhone !== ''): ?><div class="text-dark"><?php echo htmlspecialchars($clinicPhone); ?></div><?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="operatory-table-box table-responsive mb-0 tpr-table">
                <table class="operatory-table" id="tprTable">
                    <thead>
                        <tr>
                            <th>DATE <button type="button" class="tpr-col-btn" data-sort-key="date_raw" title="Sort"><i class="fa-solid fa-arrow-down-up-across-line"></i></button></th>
                            <th>PATIENT ID</th>
                            <th>PATIENT NAME <button type="button" class="tpr-col-btn" data-filter-key="name" title="Filter"><i class="fa-solid fa-filter"></i></button></th>
                            <th>NEW <button type="button" class="tpr-col-btn" data-filter-key="new" title="Filter"><i class="fa-solid fa-filter"></i></button></th>
                            <th>PLAN NAME</th>
                            <th>TOOTH</th>
                            <th>TREATMENT NAME <button type="button" class="tpr-col-btn" data-filter-key="treatment" title="Filter"><i class="fa-solid fa-filter"></i></button></th>
                            <th>DOCTOR <button type="button" class="tpr-col-btn" data-filter-key="doctor" title="Filter"><i class="fa-solid fa-filter"></i></button></th>
                            <th class="text-end">PRICE</th>
                            <th class="text-center">QTY</th>
                            <th class="text-end">NET AMOUNT</th>
                            <th>PLAN NOTES</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r): ?>
                            <tr class="tpr-row"
                                data-date-raw="<?php echo htmlspecialchars($r['date_raw']); ?>"
                                data-name="<?php echo htmlspecialchars(strtolower($r['name'] . ' ' . $r['code'])); ?>"
                                data-new="<?php echo $r['is_new'] ? 'yes' : 'no'; ?>"
                                data-doctor="<?php echo htmlspecialchars(strtolower($r['doctor'])); ?>"
                                data-treatment="<?php echo htmlspecialchars(strtolower($r['treatment'] . ' ' . $r['plan'])); ?>"
                                data-units="<?php echo $r['units']; ?>" data-net="<?php echo $r['net']; ?>">
                                <td class="text-nowrap"><?php echo htmlspecialchars($r['date']); ?></td>
                                <td><?php echo htmlspecialchars($r['code']); ?></td>
                                <td class="tpr-name"><a href="<?php echo BASE_URL; ?>/patients/view?id=<?php echo $r['patient_id']; ?>"><?php echo htmlspecialchars($r['name']); ?></a></td>
                                <td class="<?php echo $r['is_new'] ? 'text-success' : 'text-danger'; ?>"><?php echo $r['is_new'] ? 'Yes' : 'No'; ?></td>
                                <td><?php echo htmlspecialchars($r['plan']); ?></td>
                                <td><?php echo htmlspecialchars($r['tooth']); ?></td>
                                <td><?php echo htmlspecialchars($r['treatment']); ?></td>
                                <td><?php echo htmlspecialchars($r['doctor']); ?></td>
                                <td class="text-end"><?php echo $fmt($r['price']); ?></td>
                                <td class="text-center"><?php echo $qtyFmt($r['units']); ?></td>
                                <td class="text-end"><?php echo $fmt($r['net']); ?></td>
                                <td><?php echo nl2br(htmlspecialchars($r['notes'])); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="9">Count: <span id="tprCount"><?php echo count($rows); ?></span></td>
                            <td class="text-center" data-total-key="units" data-total-format="qty"><?php echo $qtyFmt($totals['units']); ?></td>
                            <td class="text-end" data-total-key="net"><?php echo $fmt($totals['net']); ?></td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>

<script>
    function applyTprDatePreset(preset) {
        const fromEl = document.getElementById('tprFromDate');
        const toEl = document.getElementById('tprToDate');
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
        const table = document.getElementById('tprTable');
        if (!table) return;
        const tbody = table.querySelector('tbody');
        const countEl = document.getElementById('tprCount');
        const money = n => n.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        const qty = n => String(Math.round(n * 100) / 100);
        const filters = {};
        const sortDir = {};
        let openPop = null;
        const dataKey = key => key.replace(/_([a-z])/g, (_, c) => c.toUpperCase());

        function applyFilters() {
            let visible = 0;
            const sums = {};
            tbody.querySelectorAll('tr.tpr-row').forEach(tr => {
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
            table.querySelectorAll('tfoot [data-total-key]').forEach(td => {
                const sum = sums[td.dataset.totalKey] || 0;
                td.textContent = td.dataset.totalFormat === 'qty' ? qty(sum) : money(sum);
            });
        }

        table.querySelectorAll('[data-sort-key]').forEach(btn => {
            btn.addEventListener('click', () => {
                const key = dataKey(btn.dataset.sortKey);
                sortDir[key] = !sortDir[key];
                const asc = sortDir[key];
                const rows = Array.from(tbody.querySelectorAll('tr.tpr-row'));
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
                pop.className = 'tpr-filter-pop';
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
