<?php
require_once __DIR__ . '/../../config/db.php';
check_report_access('summary');
ensure_refunds_table($conn);

$pageTitle = 'D.A.R.T Report';

$isValidDate = fn($d) => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d);
$fromDate = trim($_GET['from_date'] ?? date('Y-m-01'));
$toDate = trim($_GET['to_date'] ?? date('Y-m-d'));
if (!$isValidDate($fromDate)) $fromDate = date('Y-m-01');
if (!$isValidDate($toDate)) $toDate = date('Y-m-d');
if ($fromDate > $toDate) [$fromDate, $toDate] = [$toDate, $fromDate];
$datePreset = trim($_GET['date_preset'] ?? '');

$clinicSettingRes = @mysqli_query($conn, "SELECT clinic_name, center_name, phone FROM clinic_settings LIMIT 1");
$clinicSetting = $clinicSettingRes ? mysqli_fetch_assoc($clinicSettingRes) : null;
$clinicTitle = !empty($clinicSetting['clinic_name']) ? $clinicSetting['clinic_name'] : 'Roots dental clinic';
$clinicPhone = trim($clinicSetting['phone'] ?? '');
$centerName = trim($clinicSetting['center_name'] ?? '') ?: 'Roots dental clinic';

$doctorNames = [];
$docRes = @mysqli_query($conn, "SELECT id, first_name, middle_name, surname FROM doctors");
if ($docRes) {
    while ($d = mysqli_fetch_assoc($docRes)) {
        $doctorNames[intval($d['id'])] = preg_replace('/\s+/', ' ', trim(($d['first_name'] ?? '') . ' ' . ($d['middle_name'] ?? '') . ' ' . ($d['surname'] ?? '')));
    }
}

$formatName = function (array $p): string {
    $title = trim($p['title'] ?? '');
    $baseName = preg_replace('/\s+/', ' ', trim(($p['name'] ?? '') . ' ' . ($p['middle_name'] ?? '') . ' ' . ($p['surname'] ?? '')));
    $titleBare = rtrim($title, '.');
    if ($titleBare !== '' && preg_match('/^' . preg_quote($titleBare, '/') . '\.?(\s|$)/i', $baseName)) {
        $title = '';
    }
    return trim($title . ' ' . $baseName);
};

$fromEsc = clean_input($conn, $fromDate);
$toEsc = clean_input($conn, $toDate);
$patientCols = "pt.title, pt.name, pt.middle_name, pt.surname, pt.patient_code, pt.source_type";

// One row per patient per day, merging appointments, treatments done and payments.
$rows = [];
$touch = function (string $date, array $p) use (&$rows, $formatName): string {
    $pid = intval($p['patient_id']);
    $key = $date . '|' . $pid;
    if (!isset($rows[$key])) {
        $code = trim($p['patient_code'] ?? '');
        $rows[$key] = [
            'date' => $date,
            'patient_id' => $pid,
            'code' => $code !== '' ? $code : (string) $pid,
            'name' => $formatName($p),
            'source' => trim($p['source_type'] ?? ''),
            'apt_times' => [],
            'apt_doctor' => 0,
            'treat_doctor' => 0,
            'pay_doctor' => 0,
            'treatments' => [],
            'amount' => 0.0,
            'paid' => 0.0,
        ];
    }
    return $key;
};

$appointmentCount = 0;
$res = @mysqli_query($conn, "SELECT a.patient_id, a.doctor_id, a.appointment_date, a.start_time, $patientCols
                             FROM appointments a
                             INNER JOIN patients pt ON pt.id = a.patient_id
                             WHERE a.appointment_date BETWEEN '$fromEsc' AND '$toEsc'
                             ORDER BY a.appointment_date ASC, a.start_time ASC, a.id ASC");
if ($res) {
    while ($a = mysqli_fetch_assoc($res)) {
        $key = $touch($a['appointment_date'], $a);
        $rows[$key]['apt_times'][] = $a['start_time'];
        if (!$rows[$key]['apt_doctor']) $rows[$key]['apt_doctor'] = intval($a['doctor_id']);
        $appointmentCount++;
    }
}

$res = @mysqli_query($conn, "SELECT pv.patient_id, pv.doctor_id, pv.visit_date, pv.treatment_done, pv.package_details, $patientCols
                             FROM patient_visits pv
                             INNER JOIN patients pt ON pt.id = pv.patient_id
                             WHERE pv.visit_date BETWEEN '$fromEsc' AND '$toEsc'
                             ORDER BY pv.visit_date ASC, pv.id ASC");
if ($res) {
    while ($v = mysqli_fetch_assoc($res)) {
        $items = [];
        $dones = json_decode($v['treatment_done'] ?? '[]', true);
        foreach (is_array($dones) ? $dones : [] as $item) {
            if (is_array($item)) $items[] = [$item, floatval($item['total'] ?? $item['charges'] ?? 0)];
        }
        $packages = json_decode($v['package_details'] ?? '[]', true);
        foreach (is_array($packages) ? $packages : [] as $pkg) {
            foreach ((is_array($pkg) && is_array($pkg['items'] ?? null)) ? $pkg['items'] : [] as $item) {
                if (is_array($item)) $items[] = [$item, floatval($item['total'] ?? $item['price'] ?? 0)];
            }
        }
        foreach ($items as [$item, $amount]) {
            if (empty($item['treatment_name'])) continue;
            $key = $touch($v['visit_date'], $v);
            $rows[$key]['treatments'][] = $item['treatment_name'];
            $rows[$key]['amount'] += $amount;
            if (!$rows[$key]['treat_doctor']) {
                $rows[$key]['treat_doctor'] = intval(!empty($item['doctor_id']) ? $item['doctor_id'] : $v['doctor_id']);
            }
        }
    }
}

$res = @mysqli_query($conn, "SELECT p.patient_id, p.amount, p.payment_date AS vdate, COALESCE(NULLIF(p.doctor_id, 0), i.doctor_id) AS doc_id, $patientCols
                             FROM payments p
                             INNER JOIN patients pt ON pt.id = p.patient_id
                             LEFT JOIN invoices i ON i.id = p.invoice_id
                             WHERE p.payment_date BETWEEN '$fromEsc' AND '$toEsc'");
if ($res) {
    while ($p = mysqli_fetch_assoc($res)) {
        $key = $touch($p['vdate'], $p);
        $rows[$key]['paid'] += floatval($p['amount']);
        if (!$rows[$key]['pay_doctor']) $rows[$key]['pay_doctor'] = intval($p['doc_id']);
    }
}

$res = @mysqli_query($conn, "SELECT rf.patient_id, rf.amount, rf.refund_date AS vdate, i.doctor_id AS doc_id, $patientCols
                             FROM refunds rf
                             INNER JOIN patients pt ON pt.id = rf.patient_id
                             LEFT JOIN invoices i ON i.id = rf.invoice_id
                             WHERE rf.refund_date BETWEEN '$fromEsc' AND '$toEsc'");
if ($res) {
    while ($r = mysqli_fetch_assoc($res)) {
        $key = $touch($r['vdate'], $r);
        $rows[$key]['paid'] -= floatval($r['amount']);
        if (!$rows[$key]['pay_doctor']) $rows[$key]['pay_doctor'] = intval($r['doc_id']);
    }
}

// Current balance per patient = invoice dues + completed treatments not yet billed.
$balanceDue = [];
$patientIds = array_unique(array_column($rows, 'patient_id'));
$idList = $patientIds ? implode(',', array_map('intval', $patientIds)) : '0';
$bRes = @mysqli_query($conn, "SELECT patient_id, COALESCE(SUM(due_amount), 0) AS due FROM invoices WHERE patient_id IN ($idList) GROUP BY patient_id");
if ($bRes) {
    while ($b = mysqli_fetch_assoc($bRes)) $balanceDue[intval($b['patient_id'])] = floatval($b['due']);
}
$vRes = $patientIds ? @mysqli_query($conn, "SELECT patient_id, treatment_done, package_details FROM patient_visits WHERE patient_id IN ($idList)") : false;
if ($vRes) {
    while ($visit = mysqli_fetch_assoc($vRes)) {
        $unbilled = 0.0;
        $doneItems = json_decode($visit['treatment_done'] ?? '[]', true);
        foreach (is_array($doneItems) ? $doneItems : [] as $item) {
            if (is_array($item) && !empty($item['treatment_name']) && empty($item['is_billed'])) {
                $unbilled += floatval($item['total'] ?? $item['charges'] ?? 0);
            }
        }
        $packageBlocks = json_decode($visit['package_details'] ?? '[]', true);
        foreach (is_array($packageBlocks) ? $packageBlocks : [] as $package) {
            foreach ((is_array($package) && is_array($package['items'] ?? null)) ? $package['items'] : [] as $item) {
                if (is_array($item) && !empty($item['treatment_name']) && empty($item['is_billed'])) {
                    $unbilled += floatval($item['total'] ?? $item['price'] ?? 0);
                }
            }
        }
        if ($unbilled != 0) {
            $pid = intval($visit['patient_id']);
            $balanceDue[$pid] = ($balanceDue[$pid] ?? 0) + $unbilled;
        }
    }
}

$totals = ['amount' => 0.0, 'paid' => 0.0];
foreach ($rows as &$r) {
    $docId = $r['apt_doctor'] ?: ($r['treat_doctor'] ?: $r['pay_doctor']);
    $r['doctor'] = $doctorNames[$docId] ?? '-';
    $r['first_time'] = $r['apt_times'] ? min($r['apt_times']) : '';
    $aptCount = count($r['apt_times']);
    $r['appointment'] = $aptCount ? date('g:i a', strtotime($r['first_time'])) . ($aptCount > 1 ? ' (' . $aptCount . ')' : '') : '';
    $r['amount'] = round($r['amount'], 2);
    $r['paid'] = round($r['paid'], 2);
    $r['balance'] = round($balanceDue[$r['patient_id']] ?? 0, 2);
    $totals['amount'] += $r['amount'];
    $totals['paid'] += $r['paid'];
}
unset($r);
$rows = array_values($rows);
usort($rows, fn($a, $b) => strcmp($a['date'], $b['date'])
    ?: (($a['first_time'] === '') <=> ($b['first_time'] === ''))
    ?: strcmp($a['first_time'], $b['first_time'])
    ?: strcasecmp($a['name'], $b['name']));

$fmt = fn($n) => number_format($n, 2);
$fmtBalance = function (float $b) use ($fmt): string {
    if ($b == 0) return '-';
    return $b > 0 ? $fmt($b) : '(' . $fmt(-$b) . ')';
};

if (($_GET['export'] ?? '') === 'excel') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="DART_Report_' . date('Ymd', strtotime($fromDate)) . '_' . date('Ymd', strtotime($toDate)) . '.csv"');
    header('Pragma: no-cache');
    header('Expires: 0');
    $output = fopen('php://output', 'w');
    fputs($output, "\xEF\xBB\xBF");
    fputcsv($output, ['DATE', 'APPOINTMENT', 'PATIENT ID', 'NAME', 'DOCTOR', 'TREATMENTS', 'TOTAL AMOUNT', 'TOTAL PYMT', 'DUE/(ADV)', 'SOURCE TYPE']);
    foreach ($rows as $r) {
        fputcsv($output, [date('d-m-Y', strtotime($r['date'])), $r['appointment'], $r['code'], $r['name'], $r['doctor'], implode(', ', $r['treatments']),
            $r['amount'] != 0 ? number_format($r['amount'], 2, '.', '') : '', $r['paid'] != 0 ? number_format($r['paid'], 2, '.', '') : '',
            $fmtBalance($r['balance']), $r['source']]);
    }
    fputcsv($output, []);
    fputcsv($output, ['Appointments: ' . $appointmentCount, '', '', '', '', '', number_format($totals['amount'], 2, '.', ''), number_format($totals['paid'], 2, '.', '')]);
    fclose($output);
    exit();
}

$baseQuery = ['from_date' => $fromDate, 'to_date' => $toDate, 'date_preset' => $datePreset];
$pageUrl = BASE_URL . '/dart-report';

require_once __DIR__ . '/../../includes/header.php';
?>
<style>
    .dart-table th { white-space: nowrap; font-size: 0.72rem; }
    .dart-table td { font-size: 0.82rem; vertical-align: top; }
    .dart-table a.dart-patient { color: var(--theme-primary); font-weight: 500; }
    .dart-table tfoot td { background: #e5e7eb; font-weight: 500; }
    .dart-treatments { max-height: 4.8em; overflow-y: auto; line-height: 1.2; }
    .dart-due { color: #dc2626; }
    .dart-adv { color: #16a34a; }
    .dart-head-btn { background: none; border: 0; padding: 0 0 0 6px; color: #64748b; font-size: 0.7rem; cursor: pointer; }
    .dart-head-btn.active { color: var(--theme-primary); }
    .dart-filter-pop { position: absolute; z-index: 20; background: #fff; border: 1px solid #e2e8f0; border-radius: 6px; padding: 8px; box-shadow: 0 6px 16px rgba(15, 23, 42, .12); min-width: 180px; }
    .dart-print-header { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; }
    .dart-print-clinic { text-align: right; color: var(--theme-primary); font-size: 0.9rem; }
    @media print {
        @page { size: A4 landscape; margin: 10mm; }
        .dart-head-btn { display: none !important; }
        .dart-treatments { max-height: none; overflow: visible; }
    }
</style>

<div class="container-fluid py-3">
    <div class="d-flex align-items-center justify-content-between mb-3">
        <h4 class="mb-0 fw-semibold text-primary">D.A.R.T Report (Drs, Appointments, Receipts, Treatments)</h4>
        <div class="d-flex gap-2 no-print">
            <?php if (can_export_report()): ?>
            <a href="<?php echo htmlspecialchars($pageUrl . '?' . http_build_query(array_merge($baseQuery, ['export' => 'excel']))); ?>" class="export-icon-btn export-excel" title="Export Excel">
                <i class="fa-solid fa-file-excel"></i>
            </a>
            <a href="javascript:void(0);" onclick="downloadTableAsPDF('.dart-table-box', 'DART_Report.pdf', 'D.A.R.T Report (<?php echo date('d M Y', strtotime($fromDate)) . ' - ' . date('d M Y', strtotime($toDate)); ?>)')" class="export-icon-btn export-pdf" title="Download PDF">
                <i class="fa-solid fa-file-pdf"></i>
            </a>
            <a href="javascript:void(0);" onclick="printTableAsPDF('.dart-table-box', 'DART_Report.pdf', 'D.A.R.T Report (<?php echo date('d M Y', strtotime($fromDate)) . ' - ' . date('d M Y', strtotime($toDate)); ?>)')" class="export-icon-btn export-print" title="Print">
                <i class="fa-solid fa-print"></i>
            </a>
            <?php endif; ?>
        </div>
    </div>

    <form method="GET" action="" class="card border-0 shadow-sm mb-3 no-print">
        <div class="card-body py-3">
            <div class="row g-2 align-items-end">
                <div class="col-md-2 col-sm-6">
                    <label class="form-label small text-muted mb-1">From</label>
                    <input type="date" name="from_date" id="dartFromDate" class="form-control form-control-sm" value="<?php echo htmlspecialchars($fromDate); ?>" required>
                </div>
                <div class="col-md-2 col-sm-6">
                    <label class="form-label small text-muted mb-1">To</label>
                    <input type="date" name="to_date" id="dartToDate" class="form-control form-control-sm" value="<?php echo htmlspecialchars($toDate); ?>" required>
                </div>
                <div class="col-md-1 col-sm-6">
                    <label class="form-label small text-muted mb-1">Date</label>
                    <select name="date_preset" id="dartDatePreset" class="form-select form-select-sm">
                        <option value="">Select</option>
                        <?php foreach (['today' => 'Today', 'yesterday' => 'Yesterday', 'this_month' => 'This Month', 'last_month' => 'Last Month', 'this_year' => 'This Year'] as $pKey => $pLabel): ?>
                            <option value="<?php echo $pKey; ?>" <?php echo $datePreset === $pKey ? 'selected' : ''; ?>><?php echo $pLabel; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2 col-sm-6 d-flex gap-2">
                    <button type="submit" class="btn btn-primary btn-sm px-3">View</button>
                    <a href="<?php echo htmlspecialchars($pageUrl); ?>" class="btn btn-secondary btn-sm px-3">Reset</a>
                </div>
            </div>
        </div>
    </form>

    <div class="dart-table-box printable-area">
        <div class="print-only-title d-none">
            <div class="dart-print-header">
                <div>
                    <h3>D.A.R.T Report</h3>
                    <div class="small text-muted">
                        <?php echo date('d/m/Y', strtotime($fromDate)) . ' to ' . date('d/m/Y', strtotime($toDate)); ?>
                        | Center: <?php echo htmlspecialchars($centerName); ?>
                    </div>
                </div>
                <div class="dart-print-clinic">
                    <div class="fw-bold"><?php echo htmlspecialchars($clinicTitle); ?></div>
                    <?php if ($clinicPhone !== ''): ?><div class="text-dark"><?php echo htmlspecialchars($clinicPhone); ?></div><?php endif; ?>
                </div>
            </div>
        </div>

        <div class="operatory-table-box table-responsive mb-0">
            <table class="operatory-table dart-table" id="dartTable">
                <thead>
                    <tr>
                        <th>DATE<button type="button" class="dart-head-btn dart-sort" data-sort="date"><i class="fa-solid fa-sort"></i></button><button type="button" class="dart-head-btn dart-filter" data-col="date"><i class="fa-solid fa-filter"></i></button></th>
                        <th>APPOINTMENT</th>
                        <th>PATIENT ID<button type="button" class="dart-head-btn dart-filter" data-col="code"><i class="fa-solid fa-filter"></i></button></th>
                        <th>NAME<button type="button" class="dart-head-btn dart-sort" data-sort="name"><i class="fa-solid fa-sort"></i></button><button type="button" class="dart-head-btn dart-filter" data-col="name"><i class="fa-solid fa-filter"></i></button></th>
                        <th>DOCTOR<button type="button" class="dart-head-btn dart-sort" data-sort="doctor"><i class="fa-solid fa-sort"></i></button><button type="button" class="dart-head-btn dart-filter" data-col="doctor"><i class="fa-solid fa-filter"></i></button></th>
                        <th>TREATMENTS</th>
                        <th class="text-end">TOTAL AMOUNT</th>
                        <th class="text-end">TOTAL PYMT</th>
                        <th class="text-end"><span class="dart-due">Due</span> / <span class="dart-adv">(Adv)</span></th>
                        <th>SOURCE TYPE<button type="button" class="dart-head-btn dart-filter" data-col="source"><i class="fa-solid fa-filter"></i></button></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($rows)): ?>
                        <tr><td colspan="10" class="text-center text-muted py-4">No activity found for the selected dates.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($rows as $i => $r): ?>
                        <tr class="dart-row" data-idx="<?php echo $i; ?>" data-sort-date="<?php echo htmlspecialchars($r['date'] . ' ' . ($r['first_time'] ?: '99')); ?>"
                            data-date="<?php echo htmlspecialchars(strtolower(date('j M, Y', strtotime($r['date'])))); ?>" data-code="<?php echo htmlspecialchars(strtolower($r['code'])); ?>"
                            data-name="<?php echo htmlspecialchars(strtolower($r['name'])); ?>" data-doctor="<?php echo htmlspecialchars(strtolower($r['doctor'])); ?>"
                            data-source="<?php echo htmlspecialchars(strtolower($r['source'])); ?>"
                            data-amount="<?php echo $r['amount']; ?>" data-paid="<?php echo $r['paid']; ?>" data-apt="<?php echo count($r['apt_times']); ?>">
                            <td class="text-nowrap"><?php echo date('j M, Y', strtotime($r['date'])); ?></td>
                            <td class="text-nowrap"><?php echo htmlspecialchars($r['appointment']); ?></td>
                            <td><a href="<?php echo BASE_URL; ?>/patients/view?id=<?php echo $r['patient_id']; ?>" class="dart-patient text-decoration-none"><?php echo htmlspecialchars($r['code']); ?></a></td>
                            <td><?php echo htmlspecialchars($r['name']); ?></td>
                            <td><?php echo htmlspecialchars($r['doctor']); ?></td>
                            <td><div class="dart-treatments"><?php echo implode('<br>', array_map('htmlspecialchars', $r['treatments'])); ?></div></td>
                            <td class="text-end"><?php echo $r['amount'] != 0 ? $fmt($r['amount']) : ''; ?></td>
                            <td class="text-end"><?php echo $r['paid'] != 0 ? $fmt($r['paid']) : ''; ?></td>
                            <td class="text-end <?php echo $r['balance'] > 0 ? 'dart-due' : ($r['balance'] < 0 ? 'dart-adv' : ''); ?>"><?php echo $fmtBalance($r['balance']); ?></td>
                            <td><?php echo htmlspecialchars($r['source']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="6">Appointments: <span id="dartAptTotal"><?php echo $appointmentCount; ?></span></td>
                        <td class="text-end" id="dartAmountTotal"><?php echo $fmt($totals['amount']); ?></td>
                        <td class="text-end" id="dartPaidTotal"><?php echo $fmt($totals['paid']); ?></td>
                        <td colspan="2"></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>

<script>
    (function() {
        const fromEl = document.getElementById('dartFromDate');
        const toEl = document.getElementById('dartToDate');
        const presetEl = document.getElementById('dartDatePreset');
        const pad = n => String(n).padStart(2, '0');
        const fmtDate = d => d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate());

        presetEl.addEventListener('change', function() {
            const now = new Date();
            const ranges = {
                today: [now, now],
                yesterday: [new Date(now.getFullYear(), now.getMonth(), now.getDate() - 1), new Date(now.getFullYear(), now.getMonth(), now.getDate() - 1)],
                this_month: [new Date(now.getFullYear(), now.getMonth(), 1), new Date(now.getFullYear(), now.getMonth() + 1, 0)],
                last_month: [new Date(now.getFullYear(), now.getMonth() - 1, 1), new Date(now.getFullYear(), now.getMonth(), 0)],
                this_year: [new Date(now.getFullYear(), 0, 1), new Date(now.getFullYear(), 11, 31)],
            };
            if (!ranges[this.value]) return;
            fromEl.value = fmtDate(ranges[this.value][0]);
            toEl.value = fmtDate(ranges[this.value][1]);
        });
        [fromEl, toEl].forEach(el => el.addEventListener('change', () => { presetEl.value = ''; }));

        const tbody = document.querySelector('#dartTable tbody');
        const rowsEls = Array.from(tbody.querySelectorAll('tr.dart-row'));
        const money = n => n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        const filters = {};
        let openPop = null;

        function applyFilters() {
            let apt = 0, amount = 0, paid = 0;
            rowsEls.forEach(tr => {
                const show = Object.keys(filters).every(col => !filters[col] || (tr.dataset[col] || '').includes(filters[col]));
                tr.style.display = show ? '' : 'none';
                if (!show) return;
                apt += parseInt(tr.dataset.apt, 10) || 0;
                amount += parseFloat(tr.dataset.amount) || 0;
                paid += parseFloat(tr.dataset.paid) || 0;
            });
            document.getElementById('dartAptTotal').textContent = apt;
            document.getElementById('dartAmountTotal').textContent = money(amount);
            document.getElementById('dartPaidTotal').textContent = money(paid);
        }

        let sortState = { key: null, dir: 1 };
        document.querySelectorAll('.dart-sort').forEach(btn => {
            btn.addEventListener('click', function() {
                const key = btn.dataset.sort;
                sortState = { key, dir: sortState.key === key ? -sortState.dir : 1 };
                const attr = key === 'date' ? 'sortDate' : key;
                rowsEls.sort((a, b) => (a.dataset[attr] || '').localeCompare(b.dataset[attr] || '') * sortState.dir
                    || (a.dataset.idx - b.dataset.idx));
                rowsEls.forEach(tr => tbody.appendChild(tr));
                document.querySelectorAll('.dart-sort').forEach(b => b.classList.toggle('active', b === btn));
            });
        });

        document.querySelectorAll('.dart-filter').forEach(btn => {
            btn.addEventListener('click', function(e) {
                e.stopPropagation();
                if (openPop) { openPop.remove(); openPop = null; }
                const col = btn.dataset.col;
                const pop = document.createElement('div');
                pop.className = 'dart-filter-pop';
                pop.innerHTML = '<input type="text" class="form-control form-control-sm" placeholder="Filter..."><div class="d-flex justify-content-end mt-2"><button type="button" class="btn btn-link btn-sm p-0">Clear</button></div>';
                const rect = btn.getBoundingClientRect();
                pop.style.top = (rect.bottom + window.scrollY + 4) + 'px';
                pop.style.left = Math.max(8, rect.left + window.scrollX - 150) + 'px';
                document.body.appendChild(pop);
                openPop = pop;
                const input = pop.querySelector('input');
                input.value = filters[col] || '';
                input.focus();
                input.addEventListener('input', () => {
                    filters[col] = input.value.trim().toLowerCase();
                    btn.classList.toggle('active', !!filters[col]);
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
