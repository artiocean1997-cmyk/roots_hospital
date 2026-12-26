<?php
require_once __DIR__ . '/../../config/db.php';
check_report_access('treatments');

$pageTitle = 'Patients for a Treatment';

$isValidDate = fn($d) => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false;
$fromDate = trim($_GET['from_date'] ?? date('Y-m-01'));
$toDate = trim($_GET['to_date'] ?? date('Y-m-d'));
if (!$isValidDate($fromDate)) $fromDate = date('Y-m-01');
if (!$isValidDate($toDate)) $toDate = date('Y-m-d');
if ($fromDate > $toDate) [$fromDate, $toDate] = [$toDate, $fromDate];
$datePreset = trim($_GET['date_preset'] ?? '');

$doctorFilter = intval($_GET['doctor_id'] ?? 0);
$treatmentFilter = intval($_GET['treatment_id'] ?? 0);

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

$treatments = [];
$tRes = @mysqli_query($conn, "SELECT id, name FROM treatments WHERE is_active = 1 ORDER BY name ASC");
if ($tRes) {
    while ($t = mysqli_fetch_assoc($tRes)) $treatments[intval($t['id'])] = trim($t['name']);
}
if ($treatmentFilter > 0 && !isset($treatments[$treatmentFilter])) $treatmentFilter = 0;
$treatmentName = $treatmentFilter > 0 ? $treatments[$treatmentFilter] : '';

$rows = [];
if ($treatmentFilter > 0) {
    $fromEsc = clean_input($conn, $fromDate);
    $toEsc = clean_input($conn, $toDate);
    $visitSql = "SELECT v.id, v.patient_id, v.doctor_id, v.visit_date, v.treatment_done, v.package_details,
                        pt.name, pt.middle_name, pt.surname, pt.patient_code, pt.source_type,
                        fv.first_visit, fv.last_visit
                 FROM patient_visits v
                 INNER JOIN patients pt ON pt.id = v.patient_id
                 LEFT JOIN (SELECT patient_id, MIN(visit_date) AS first_visit, MAX(visit_date) AS last_visit
                            FROM patient_visits GROUP BY patient_id) fv ON fv.patient_id = v.patient_id
                 WHERE v.visit_date BETWEEN '$fromEsc' AND '$toEsc'
                 ORDER BY v.visit_date ASC, v.id ASC";

    $matchesTreatment = function (array $item) use ($treatmentFilter, $treatmentName) {
        if (!empty($item['treatment_id'])) return intval($item['treatment_id']) === $treatmentFilter;
        return strcasecmp(trim($item['treatment_name'] ?? ''), $treatmentName) === 0;
    };

    $addRow = function (array $v, array $item) use (&$rows, $doctorNames, $doctorFilter) {
        $docId = intval(!empty($item['doctor_id']) ? $item['doctor_id'] : $v['doctor_id']);
        if ($doctorFilter > 0 && $docId !== $doctorFilter) return;

        $price = floatval($item['price'] ?? $item['charges'] ?? 0);
        $units = floatval($item['units'] ?? $item['qty'] ?? 1) ?: 1;
        $net = floatval($item['net_amount'] ?? $item['charges'] ?? ($price * $units));
        $gross = $price * $units;
        $disc = isset($item['disc']) ? floatval($item['disc']) : max(0.0, $gross - $net);
        $name = preg_replace('/\s+/', ' ', trim(($v['name'] ?? '') . ' ' . ($v['middle_name'] ?? '') . ' ' . ($v['surname'] ?? '')));
        $code = trim($v['patient_code'] ?? '');

        $rows[] = [
            'patient_id' => intval($v['patient_id']),
            'date_raw' => $v['visit_date'],
            'date' => date('j M, Y', strtotime($v['visit_date'])),
            'tooth' => trim((string) ($item['tooth'] ?? '')),
            'name' => $name . ($code !== '' ? " ($code)" : ''),
            'is_new' => !empty($v['first_visit']) && $v['first_visit'] === $v['visit_date'],
            'source' => trim($v['source_type'] ?? ''),
            'doctor' => $doctorNames[$docId] ?? '',
            'units' => $units,
            'gross' => $gross,
            'discount' => $disc,
            'net' => $net,
            'invoice_no' => !empty($item['is_billed']) ? trim((string) ($item['invoice_no'] ?? '')) : '',
            'last_visit_raw' => $v['last_visit'] ?? '',
            'last_visit' => !empty($v['last_visit']) ? date('j M, Y', strtotime($v['last_visit'])) : '',
        ];
    };

    $vRes = @mysqli_query($conn, $visitSql);
    if ($vRes) {
        while ($v = mysqli_fetch_assoc($vRes)) {
            foreach (json_decode($v['treatment_done'] ?? '[]', true) ?: [] as $item) {
                if (is_array($item) && $matchesTreatment($item)) $addRow($v, $item);
            }
            foreach (json_decode($v['package_details'] ?? '[]', true) ?: [] as $package) {
                if (!is_array($package) || !is_array($package['items'] ?? null)) continue;
                foreach ($package['items'] as $item) {
                    if (is_array($item) && $matchesTreatment($item)) $addRow($v, $item);
                }
            }
        }
    }
}

$amountKeys = ['units', 'gross', 'discount', 'net'];
$totals = array_fill_keys($amountKeys, 0.0);
foreach ($rows as $r) {
    foreach ($amountKeys as $k) $totals[$k] += $r[$k];
}

$periodLabel = date('j M, Y', strtotime($fromDate)) . ' - ' . date('j M, Y', strtotime($toDate));
$qtyFmt = fn($n) => rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');

if (($_GET['export'] ?? '') === 'excel' && $treatmentFilter > 0) {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="Patients_for_Treatment_' . str_replace('-', '', $fromDate) . '_' . str_replace('-', '', $toDate) . '.csv"');
    header('Pragma: no-cache');
    header('Expires: 0');
    $output = fopen('php://output', 'w');
    fputs($output, "\xEF\xBB\xBF");
    fputcsv($output, ['Treatment: ' . $treatmentName]);
    fputcsv($output, ['DATE', 'TEETH', 'PATIENT NAME (ID)', 'NEW PATIENT', 'SOURCE TYPE', 'DOCTOR', 'QTY', 'GROSS AMOUNT', 'DISCOUNT', 'NET AMOUNT', 'STATUS', 'INVOICE', 'RETURN INVOICE', 'PATIENT LAST VISIT DATE']);
    $money = fn($n) => number_format($n, 2, '.', '');
    foreach ($rows as $r) {
        fputcsv($output, [$r['date'], $r['tooth'], $r['name'], $r['is_new'] ? 'Yes' : 'No', $r['source'], $r['doctor'], $qtyFmt($r['units']),
            $money($r['gross']), $money($r['discount']), $money($r['net']), 'Completed', $r['invoice_no'], '', $r['last_visit']]);
    }
    fputcsv($output, ['Total : ' . count($rows), '', '', '', '', '', $qtyFmt($totals['units']),
        $money($totals['gross']), $money($totals['discount']), $money($totals['net'])]);
    fclose($output);
    exit();
}

$baseQuery = [
    'from_date' => $fromDate, 'to_date' => $toDate, 'date_preset' => $datePreset,
    'doctor_id' => $doctorFilter ?: '', 'treatment_id' => $treatmentFilter ?: '',
];
$pageUrl = BASE_URL . '/patients-for-treatment';
$fmt = fn($n) => number_format($n, 2);

require_once __DIR__ . '/../../includes/header.php';
?>
<style>
    .pft-filter-row { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 10px; }
    .pft-filter-row .form-label { font-size: 0.7rem; color: #334155; margin-bottom: 2px; }
    .pft-filter-row .form-select { min-width: 130px; }
    .pft-filter-row .pft-doctor { min-width: 220px; }
    .pft-filter-row .pft-treatment { min-width: 240px; }
    .pft-filter-row input[type="date"] { width: 140px; }
    .pft-label { font-size: 0.85rem; color: #334155; padding-bottom: 5px; }
    .pft-table, .pft-table table { width: 100%; }
    .pft-table th { white-space: nowrap; font-size: 0.68rem; }
    .pft-table td { font-size: 0.82rem; }
    .pft-table td.pft-name a { color: var(--theme-primary); text-decoration: none; }
    .pft-table tfoot td { background: #e5e7eb; font-weight: 600; }
    .pft-empty { text-align: center; color: #9ca3af; font-size: 1.6rem; padding: 120px 0; }
    .pft-col-btn { background: none; border: 0; padding: 0 0 0 6px; color: #334155; font-size: 0.75rem; cursor: pointer; }
    .pft-col-btn.active { color: var(--theme-primary); }
    .pft-filter-pop { position: absolute; z-index: 20; background: #fff; border: 1px solid #e2e8f0; border-radius: 6px; padding: 8px; box-shadow: 0 6px 16px rgba(15, 23, 42, .12); min-width: 180px; }
    .pft-print-header { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; }
    .pft-print-clinic { text-align: right; color: var(--theme-primary); font-size: 0.9rem; }
    @media print {
        @page { size: A4 landscape; margin: 10mm; }
        .pft-col-btn { display: none !important; }
    }
</style>

<div class="container-fluid py-3">
    <div class="d-flex align-items-start justify-content-between mb-3">
        <div>
            <h4 class="mb-2 fw-semibold text-primary">Patients for a Treatment</h4>
            <form method="GET" action="" class="pft-filter-row no-print">
                <span class="pft-label">From</span>
                <input type="date" name="from_date" id="pftFromDate" class="form-control form-control-sm" value="<?php echo htmlspecialchars($fromDate); ?>" onchange="document.getElementById('pftDatePreset').value = ''">
                <span class="pft-label">to</span>
                <input type="date" name="to_date" id="pftToDate" class="form-control form-control-sm" value="<?php echo htmlspecialchars($toDate); ?>" onchange="document.getElementById('pftDatePreset').value = ''">
                <div>
                    <label class="form-label d-block">Date</label>
                    <select name="date_preset" id="pftDatePreset" class="form-select form-select-sm" onchange="applyPftDatePreset(this.value)">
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
                    <select name="doctor_id" class="form-select form-select-sm pft-doctor">
                        <option value="">All</option>
                        <?php foreach ($doctors as $d): ?>
                            <option value="<?php echo $d['id']; ?>" <?php echo $doctorFilter === $d['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($d['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="form-label d-block">Treatment <span class="text-danger">*</span></label>
                    <select name="treatment_id" class="form-select form-select-sm pft-treatment" required>
                        <option value="">Select Treatment</option>
                        <?php foreach ($treatments as $tId => $tName): ?>
                            <option value="<?php echo $tId; ?>" <?php echo $treatmentFilter === $tId ? 'selected' : ''; ?>><?php echo htmlspecialchars($tName); ?></option>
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
                <a href="javascript:void(0);" onclick="downloadTableAsPDF('.pft-table-box', 'Patients_for_Treatment.pdf', <?php echo htmlspecialchars(json_encode('Patients for a Treatment - ' . $treatmentName . ' (' . $periodLabel . ')'), ENT_QUOTES); ?>)" class="export-icon-btn export-pdf" title="Download PDF">
                    <i class="fa-solid fa-file-pdf"></i>
                </a>
                <a href="javascript:void(0);" onclick="printTableAsPDF('.pft-table-box', 'Patients_for_Treatment.pdf', <?php echo htmlspecialchars(json_encode('Patients for a Treatment - ' . $treatmentName . ' (' . $periodLabel . ')'), ENT_QUOTES); ?>)" class="export-icon-btn export-print" title="Print">
                    <i class="fa-solid fa-print"></i>
                </a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($treatmentFilter <= 0): ?>
        <div class="pft-empty">Please select a treatment and click View</div>
    <?php elseif (empty($rows)): ?>
        <div class="pft-empty">Looks like there's nothing to show here</div>
    <?php else: ?>
        <div class="pft-table-box printable-area">
            <div class="print-only-title d-none">
                <div class="pft-print-header">
                    <div>
                        <h3>Patients for a Treatment</h3>
                        <div><?php echo htmlspecialchars($treatmentName); ?></div>
                        <div><?php echo htmlspecialchars($periodLabel); ?></div>
                    </div>
                    <div class="pft-print-clinic">
                        <div class="fw-bold"><?php echo htmlspecialchars($clinicTitle); ?></div>
                        <?php if ($clinicPhone !== ''): ?><div class="text-dark"><?php echo htmlspecialchars($clinicPhone); ?></div><?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="operatory-table-box table-responsive mb-0 pft-table">
                <table class="operatory-table" id="pftTable">
                    <thead>
                        <tr>
                            <th>DATE <button type="button" class="pft-col-btn" data-sort-key="date_raw" title="Sort"><i class="fa-solid fa-arrow-down-up-across-line"></i></button></th>
                            <th>TEETH</th>
                            <th>PATIENT NAME (ID) <button type="button" class="pft-col-btn" data-filter-key="name" title="Filter"><i class="fa-solid fa-filter"></i></button></th>
                            <th>NEW PATIENT <button type="button" class="pft-col-btn" data-filter-key="is_new" title="Filter"><i class="fa-solid fa-filter"></i></button></th>
                            <th>SOURCE TYPE <button type="button" class="pft-col-btn" data-filter-key="source" title="Filter"><i class="fa-solid fa-filter"></i></button></th>
                            <th>DOCTOR <button type="button" class="pft-col-btn" data-sort-key="doctor" title="Sort"><i class="fa-solid fa-arrow-down-up-across-line"></i></button><button type="button" class="pft-col-btn" data-filter-key="doctor" title="Filter"><i class="fa-solid fa-filter"></i></button></th>
                            <th class="text-center">QTY</th>
                            <th class="text-end">GROSS AMOUNT</th>
                            <th class="text-end">DISCOUNT</th>
                            <th class="text-end">NET AMOUNT</th>
                            <th>STATUS <button type="button" class="pft-col-btn" data-filter-key="status" title="Filter"><i class="fa-solid fa-filter"></i></button></th>
                            <th>INVOICE</th>
                            <th>RETURN INVOICE</th>
                            <th>PATIENT LAST VISIT DATE <button type="button" class="pft-col-btn" data-sort-key="last_visit" title="Sort"><i class="fa-solid fa-arrow-down-up-across-line"></i></button></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r): ?>
                            <tr class="pft-row"
                                data-date-raw="<?php echo htmlspecialchars($r['date_raw']); ?>"
                                data-name="<?php echo htmlspecialchars(strtolower($r['name'])); ?>"
                                data-is-new="<?php echo $r['is_new'] ? 'yes' : 'no'; ?>"
                                data-source="<?php echo htmlspecialchars(strtolower($r['source'])); ?>"
                                data-doctor="<?php echo htmlspecialchars(strtolower($r['doctor'])); ?>"
                                data-status="completed"
                                data-last-visit="<?php echo htmlspecialchars($r['last_visit_raw']); ?>"
                                data-units="<?php echo $r['units']; ?>" data-gross="<?php echo $r['gross']; ?>"
                                data-discount="<?php echo $r['discount']; ?>" data-net="<?php echo $r['net']; ?>">
                                <td class="text-nowrap"><?php echo htmlspecialchars($r['date']); ?></td>
                                <td><?php echo htmlspecialchars($r['tooth']); ?></td>
                                <td class="pft-name"><a href="<?php echo BASE_URL; ?>/patients/view?id=<?php echo $r['patient_id']; ?>"><?php echo htmlspecialchars($r['name']); ?></a></td>
                                <td class="<?php echo $r['is_new'] ? 'text-success' : 'text-danger'; ?>"><?php echo $r['is_new'] ? 'Yes' : 'No'; ?></td>
                                <td><?php echo htmlspecialchars($r['source']); ?></td>
                                <td><?php echo htmlspecialchars($r['doctor']); ?></td>
                                <td class="text-center"><?php echo $qtyFmt($r['units']); ?></td>
                                <td class="text-end"><?php echo $fmt($r['gross']); ?></td>
                                <td class="text-end"><?php echo $fmt($r['discount']); ?></td>
                                <td class="text-end"><?php echo $fmt($r['net']); ?></td>
                                <td>Completed</td>
                                <td><?php echo htmlspecialchars($r['invoice_no']); ?></td>
                                <td></td>
                                <td class="text-nowrap"><?php echo htmlspecialchars($r['last_visit']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="6">Total : <span id="pftCount"><?php echo count($rows); ?></span></td>
                            <td class="text-center" data-total-key="units"><?php echo $qtyFmt($totals['units']); ?></td>
                            <td class="text-end" data-total-key="gross"><?php echo $fmt($totals['gross']); ?></td>
                            <td class="text-end" data-total-key="discount"><?php echo $fmt($totals['discount']); ?></td>
                            <td class="text-end" data-total-key="net"><?php echo $fmt($totals['net']); ?></td>
                            <td colspan="4"></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>

<script>
    function applyPftDatePreset(preset) {
        const fromEl = document.getElementById('pftFromDate');
        const toEl = document.getElementById('pftToDate');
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
        const table = document.getElementById('pftTable');
        if (!table) return;
        const tbody = table.querySelector('tbody');
        const countEl = document.getElementById('pftCount');
        const money = n => n.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        const filters = {};
        const sortDir = {};
        let openPop = null;
        const dataKey = key => key.replace(/_([a-z])/g, (_, c) => c.toUpperCase());

        function applyFilters() {
            let visible = 0;
            const sums = {};
            tbody.querySelectorAll('tr.pft-row').forEach(tr => {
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
                const k = td.dataset.totalKey;
                td.textContent = k === 'units' ? String(+(sums[k] || 0).toFixed(2)) : money(sums[k] || 0);
            });
        }

        table.querySelectorAll('[data-sort-key]').forEach(btn => {
            btn.addEventListener('click', () => {
                const key = dataKey(btn.dataset.sortKey);
                sortDir[key] = !sortDir[key];
                const asc = sortDir[key];
                const rows = Array.from(tbody.querySelectorAll('tr.pft-row'));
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
                pop.className = 'pft-filter-pop';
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
