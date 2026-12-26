<?php
require_once __DIR__ . '/../../config/db.php';
check_report_access('summary');
ensure_refunds_table($conn);

$pageTitle = 'Receipts & Refunds';

$isValidDate = fn($d) => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d);
$fromDate = trim($_GET['from_date'] ?? date('Y-m-01'));
$toDate = trim($_GET['to_date'] ?? date('Y-m-d'));
if (!$isValidDate($fromDate)) $fromDate = date('Y-m-01');
if (!$isValidDate($toDate)) $toDate = date('Y-m-d');
if ($fromDate > $toDate) [$fromDate, $toDate] = [$toDate, $fromDate];
$datePreset = trim($_GET['date_preset'] ?? '');
$doctorFilter = intval($_GET['doctor_id'] ?? 0);
$typeOptions = ['all' => 'All', 'receipt' => 'Receipt', 'refund' => 'Refund'];
$typeFilter = isset($typeOptions[$_GET['type'] ?? '']) ? $_GET['type'] : 'all';
$clinicSettingRes = @mysqli_query($conn, "SELECT clinic_name, phone FROM clinic_settings LIMIT 1");
$clinicSetting = $clinicSettingRes ? mysqli_fetch_assoc($clinicSettingRes) : null;
$clinicTitle = !empty($clinicSetting['clinic_name']) ? $clinicSetting['clinic_name'] : 'Roots dental clinic';
$clinicPhone = trim($clinicSetting['phone'] ?? '');

$doctors = [];
$doctorNames = [];
$docRes = @mysqli_query($conn, "SELECT id, first_name, middle_name, surname, is_active, role FROM doctors ORDER BY first_name ASC");
if ($docRes) {
    while ($d = mysqli_fetch_assoc($docRes)) {
        $dName = preg_replace('/\s+/', ' ', trim(($d['first_name'] ?? '') . ' ' . ($d['middle_name'] ?? '') . ' ' . ($d['surname'] ?? '')));
        $doctorNames[intval($d['id'])] = $dName;
        if (intval($d['is_active']) === 1 && ($d['role'] ?? '') !== 'Staff') {
            $doctors[] = ['id' => intval($d['id']), 'name' => $dName];
        }
    }
}

$formatPatient = function (array $p): string {
    $title = trim($p['title'] ?? '');
    $baseName = preg_replace('/\s+/', ' ', trim(($p['name'] ?? '') . ' ' . ($p['middle_name'] ?? '') . ' ' . ($p['surname'] ?? '')));
    $titleBare = rtrim($title, '.');
    if ($titleBare !== '' && preg_match('/^' . preg_quote($titleBare, '/') . '\.?(\s|$)/i', $baseName)) {
        $title = '';
    }
    $code = trim($p['patient_code'] ?? '');
    return trim($title . ' ' . $baseName) . ($code !== '' ? ' (' . $code . ')' : '');
};

$modeBucket = function (string $method): string {
    $m = strtolower(trim($method));
    if ($m === '' || $m === 'cash') return 'cash';
    if (strpos($m, 'card') !== false) return 'card';
    if (strpos($m, 'wallet') !== false) return 'wallet';
    foreach (['bank', 'cheque', 'chq', 'online', 'upi', 'neft', 'rtgs', 'imps', 'transfer'] as $k) {
        if (strpos($m, $k) !== false) return 'chq_online';
    }
    return 'others';
};

$fromEsc = clean_input($conn, $fromDate);
$toEsc = clean_input($conn, $toDate);
$patientCols = "pt.title, pt.name, pt.middle_name, pt.surname, pt.patient_code, pt.patient_group, pt.registered_at";

$rows = ['receipt' => [], 'refund' => []];

if ($typeFilter !== 'refund') {
    $docExpr = "COALESCE(NULLIF(p.doctor_id, 0), i.doctor_id)";
    $sql = "SELECT p.id, p.patient_id, p.amount, p.payment_method, p.payment_account, p.payment_additional_info,
                   p.payment_date AS vdate, p.notes, $docExpr AS doc_id, $patientCols
            FROM payments p
            INNER JOIN patients pt ON pt.id = p.patient_id
            LEFT JOIN invoices i ON i.id = p.invoice_id
            WHERE p.payment_date BETWEEN '$fromEsc' AND '$toEsc'"
        . ($doctorFilter > 0 ? " AND $docExpr = $doctorFilter" : '');
    $res = @mysqli_query($conn, $sql);
    if ($res) {
        while ($r = mysqli_fetch_assoc($res)) {
            $info = array_filter([trim($r['payment_account'] ?? ''), trim($r['payment_additional_info'] ?? '')], 'strlen');
            $rows['receipt'][] = $r + ['method' => trim($r['payment_method'] ?? '') ?: 'Cash', 'info' => implode(' - ', $info), 'note' => trim($r['notes'] ?? '')];
        }
    }
}

if ($typeFilter !== 'receipt') {
    $sql = "SELECT rf.id, rf.patient_id, rf.amount, rf.refund_method, rf.refund_date AS vdate, rf.reason,
                   i.invoice_no, rf.invoice_id, i.doctor_id AS doc_id, $patientCols
            FROM refunds rf
            INNER JOIN patients pt ON pt.id = rf.patient_id
            LEFT JOIN invoices i ON i.id = rf.invoice_id
            WHERE rf.refund_date BETWEEN '$fromEsc' AND '$toEsc'"
        . ($doctorFilter > 0 ? " AND i.doctor_id = $doctorFilter" : '');
    $res = @mysqli_query($conn, $sql);
    if ($res) {
        while ($r = mysqli_fetch_assoc($res)) {
            $rows['refund'][] = $r + ['method' => trim($r['refund_method'] ?? '') ?: 'Cash', 'info' => 'Invoice #' . ($r['invoice_no'] ?: $r['invoice_id']), 'note' => trim($r['reason'] ?? '')];
        }
    }
}

// Pending per patient = invoice dues + completed treatments not yet billed.
$balanceDue = [];
$patientIds = [];
foreach ($rows as $list) {
    foreach ($list as $r) $patientIds[intval($r['patient_id'])] = true;
}
$idList = $patientIds ? implode(',', array_keys($patientIds)) : '0';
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
$balanceDue = array_map(fn($v) => round($v, 2), $balanceDue);

$totals = ['net' => 0.0, 'cash' => 0.0, 'chq_online' => 0.0, 'card' => 0.0, 'wallet' => 0.0, 'others' => 0.0];
foreach ($rows as $type => &$list) {
    foreach ($list as &$r) {
        $amount = round(floatval($r['amount']), 2);
        $regDate = !empty($r['registered_at']) ? date('Y-m-d', strtotime($r['registered_at'])) : '';
        $r = [
            'type' => $type,
            'id' => intval($r['id']),
            'voucher' => ucfirst($type) . ' #' . intval($r['id']),
            'date' => $r['vdate'],
            'patient_id' => intval($r['patient_id']),
            'patient' => $formatPatient($r),
            'is_new' => $regDate !== '' && $regDate >= $fromDate && $regDate <= $toDate,
            'amount' => $amount,
            'method' => $r['method'],
            'bucket' => $modeBucket($r['method']),
            'info' => $r['info'],
            'note' => $r['note'],
            'group' => trim($r['patient_group'] ?? ''),
            'doctor' => $doctorNames[intval($r['doc_id'])] ?? '-',
            'balance' => $balanceDue[intval($r['patient_id'])] ?? 0.0,
        ];
        $signed = $type === 'refund' ? -$amount : $amount;
        $totals['net'] += $signed;
        $totals[$r['bucket']] += $signed;
    }
    unset($r);
    usort($list, fn($a, $b) => strcmp($a['date'], $b['date']) ?: ($a['id'] <=> $b['id']));
}
unset($list);

$allRows = array_merge($rows['receipt'], $rows['refund']);
foreach ($allRows as $i => &$r) $r['sn'] = $i + 1;
unset($r);
$totalCount = count($allRows);
$perPage = list_per_page(10);
$page = min(max(1, intval($_GET['page'] ?? 1)), max(1, (int) ceil($totalCount / $perPage)));
$pageRows = array_slice($allRows, ($page - 1) * $perPage, $perPage);

if (($_GET['export'] ?? '') === 'excel') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="Receipts_Refunds_' . date('Ymd', strtotime($fromDate)) . '_' . date('Ymd', strtotime($toDate)) . '.csv"');
    header('Pragma: no-cache');
    header('Expires: 0');
    $output = fopen('php://output', 'w');
    fputs($output, "\xEF\xBB\xBF");
    fputcsv($output, ['S.NO', 'VOUCHER NO', 'DATE', 'PATIENT NAME, ID', 'NEW', 'AMOUNT', 'PAID BY', 'NOTES', 'PATIENT GROUP', 'DOCTOR', 'TYPE', 'BAL DUE/(ADV)']);
    $sn = 0;
    foreach ($rows as $type => $list) {
        foreach ($list as $r) {
            fputcsv($output, [++$sn, $r['voucher'], date('d-m-Y', strtotime($r['date'])), $r['patient'], $r['is_new'] ? 'Yes' : 'No',
                number_format($type === 'refund' ? -$r['amount'] : $r['amount'], 2, '.', ''), $r['method'] . ($r['info'] !== '' ? ' (' . $r['info'] . ')' : ''),
                $r['note'], $r['group'], $r['doctor'], ucfirst($type), number_format($r['balance'], 2, '.', '')]);
        }
    }
    fputcsv($output, []);
    fputcsv($output, ['Total Amount', number_format($totals['net'], 2, '.', ''), 'Cash', number_format($totals['cash'], 2, '.', ''), 'Chq/Online', number_format($totals['chq_online'], 2, '.', ''),
        'Card', number_format($totals['card'], 2, '.', ''), 'Wallet', number_format($totals['wallet'], 2, '.', ''), 'Others', number_format($totals['others'], 2, '.', '')]);
    fclose($output);
    exit();
}

$baseQuery = ['from_date' => $fromDate, 'to_date' => $toDate, 'date_preset' => $datePreset, 'doctor_id' => $doctorFilter, 'type' => $typeFilter];
$pageUrl = BASE_URL . '/receipts-refunds';
$fmt = fn($n) => number_format($n, 2);

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/pagination.php';
?>
<style>
    .rr-table th { white-space: nowrap; font-size: 0.72rem; }
    .rr-table td { font-size: 0.82rem; }
    .rr-table a.rr-patient { color: var(--theme-primary); font-weight: 500; }
    .rr-filter-btn { background: none; border: 0; padding: 0 0 0 6px; color: #64748b; font-size: 0.7rem; cursor: pointer; }
    .rr-filter-btn.active { color: var(--theme-primary); }
    .rr-filter-pop { position: absolute; z-index: 20; background: #fff; border: 1px solid #e2e8f0; border-radius: 6px; padding: 8px; box-shadow: 0 6px 16px rgba(15, 23, 42, .12); min-width: 180px; }
    .rr-info { color: #94a3b8; font-size: 0.78rem; margin-left: 6px; cursor: help; }
    .rr-new-yes { color: #16a34a; font-weight: 600; }
    .rr-new-no { color: #dc2626; }
    .rr-print-header { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; }
    .rr-print-clinic { text-align: right; color: var(--theme-primary); font-size: 0.9rem; }
    @media print {
        @page { size: A4 landscape; margin: 10mm; }
        .rr-filter-btn, .rr-menu { display: none !important; }
    }
</style>

<div class="container-fluid py-3">
    <div class="d-flex align-items-center justify-content-between mb-3">
        <h4 class="mb-0 fw-semibold text-primary">Receipts &amp; Refunds</h4>
        <div class="d-flex gap-2 no-print">
            <?php if (can_export_report()): ?>
            <a href="<?php echo htmlspecialchars($pageUrl . '?' . http_build_query(array_merge($baseQuery, ['export' => 'excel']))); ?>" class="export-icon-btn export-excel" title="Export Excel">
                <i class="fa-solid fa-file-excel"></i>
            </a>
            <a href="javascript:void(0);" onclick="downloadTableAsPDF('.rr-table-box', 'Receipts_Refunds.pdf', 'Receipts & Refunds (<?php echo date('d M Y', strtotime($fromDate)) . ' - ' . date('d M Y', strtotime($toDate)); ?>)')" class="export-icon-btn export-pdf" title="Download PDF">
                <i class="fa-solid fa-file-pdf"></i>
            </a>
            <a href="javascript:void(0);" onclick="printTableAsPDF('.rr-table-box', 'Receipts_Refunds.pdf', 'Receipts & Refunds (<?php echo date('d M Y', strtotime($fromDate)) . ' - ' . date('d M Y', strtotime($toDate)); ?>)')" class="export-icon-btn export-print" title="Print">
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
                    <input type="date" name="from_date" id="rrFromDate" class="form-control form-control-sm" value="<?php echo htmlspecialchars($fromDate); ?>" required>
                </div>
                <div class="col-md-2 col-sm-6">
                    <label class="form-label small text-muted mb-1">To</label>
                    <input type="date" name="to_date" id="rrToDate" class="form-control form-control-sm" value="<?php echo htmlspecialchars($toDate); ?>" required>
                </div>
                <div class="col-md-1 col-sm-6">
                    <label class="form-label small text-muted mb-1">Date</label>
                    <select name="date_preset" id="rrDatePreset" class="form-select form-select-sm">
                        <option value="">Select</option>
                        <?php foreach (['today' => 'Today', 'yesterday' => 'Yesterday', 'this_month' => 'This Month', 'last_month' => 'Last Month', 'this_year' => 'This Year'] as $pKey => $pLabel): ?>
                            <option value="<?php echo $pKey; ?>" <?php echo $datePreset === $pKey ? 'selected' : ''; ?>><?php echo $pLabel; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2 col-sm-6">
                    <label class="form-label small text-muted mb-1">Doctor</label>
                    <select name="doctor_id" class="form-select form-select-sm">
                        <option value="0">All</option>
                        <?php foreach ($doctors as $d): ?>
                            <option value="<?php echo $d['id']; ?>" <?php echo $doctorFilter === $d['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($d['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-1 col-sm-6">
                    <label class="form-label small text-muted mb-1">Type</label>
                    <select name="type" class="form-select form-select-sm">
                        <?php foreach ($typeOptions as $tKey => $tLabel): ?>
                            <option value="<?php echo $tKey; ?>" <?php echo $typeFilter === $tKey ? 'selected' : ''; ?>><?php echo $tLabel; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12 d-flex gap-2">
                    <button type="submit" class="btn btn-primary btn-sm px-3">View</button>
                    <a href="<?php echo htmlspecialchars($pageUrl); ?>" class="btn btn-secondary btn-sm px-3">Reset</a>
                </div>
            </div>
        </div>
    </form>

    <div class="rr-table-box printable-area">
        <div class="print-only-title d-none">
            <div class="rr-print-header">
                <div>
                    <h3>Receipts &amp; Refunds</h3>
                    <div class="small text-muted">
                        <?php echo date('d/m/Y', strtotime($fromDate)) . ' to ' . date('d/m/Y', strtotime($toDate)); ?>
                        | Doctor: <?php echo htmlspecialchars($doctorFilter > 0 ? ($doctorNames[$doctorFilter] ?? '-') : 'All'); ?>
                        | Type: <?php echo $typeOptions[$typeFilter]; ?>
                    </div>
                </div>
                <div class="rr-print-clinic">
                    <div class="fw-bold"><?php echo htmlspecialchars($clinicTitle); ?></div>
                    <?php if ($clinicPhone !== ''): ?><div class="text-dark"><?php echo htmlspecialchars($clinicPhone); ?></div><?php endif; ?>
                </div>
            </div>
        </div>

        <div class="operatory-table-box table-responsive mb-0">
            <table class="operatory-table rr-table" id="rrTable">
                <thead>
                    <tr>
                        <th class="no-print" style="width: 30px;"></th>
                        <th style="width: 50px;">S.NO</th>
                        <th>VOUCHER NO</th>
                        <th class="text-end">DATE</th>
                        <th>PATIENT NAME, ID<button type="button" class="rr-filter-btn" data-col="patient"><i class="fa-solid fa-filter"></i></button></th>
                        <th>NEW<button type="button" class="rr-filter-btn" data-col="new"><i class="fa-solid fa-filter"></i></button></th>
                        <th class="text-end">AMOUNT</th>
                        <th>PAID BY<button type="button" class="rr-filter-btn" data-col="method"><i class="fa-solid fa-filter"></i></button></th>
                        <th>NOTES<button type="button" class="rr-filter-btn" data-col="note"><i class="fa-solid fa-filter"></i></button></th>
                        <th>PATIENT GROUP<button type="button" class="rr-filter-btn" data-col="group"><i class="fa-solid fa-filter"></i></button></th>
                        <th>DOCTOR<button type="button" class="rr-filter-btn" data-col="doctor"><i class="fa-solid fa-filter"></i></button></th>
                        <th>TYPE<button type="button" class="rr-filter-btn" data-col="type"><i class="fa-solid fa-filter"></i></button></th>
                        <th class="text-end">BAL DUE/(ADV)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($rows['receipt']) && empty($rows['refund'])): ?>
                        <tr><td colspan="13" class="text-center text-muted py-4">No receipts or refunds found for the selected filters.</td></tr>
                    <?php endif; ?>
                            <?php foreach ($pageRows as $r): $type = $r['type']; $signed = $type === 'refund' ? -$r['amount'] : $r['amount']; ?>
                                <tr class="rr-row" data-type="<?php echo $type; ?>"                                    data-patient="<?php echo htmlspecialchars(strtolower($r['patient'])); ?>" data-new="<?php echo $r['is_new'] ? 'yes' : 'no'; ?>"
                                    data-method="<?php echo htmlspecialchars(strtolower($r['method'] . ' ' . $r['info'])); ?>" data-note="<?php echo htmlspecialchars(strtolower($r['note'])); ?>"
                                    data-group="<?php echo htmlspecialchars(strtolower($r['group'])); ?>" data-doctor="<?php echo htmlspecialchars(strtolower($r['doctor'])); ?>">
                                    <td class="no-print">
                                        <div class="dropdown rr-menu">
                                            <a href="#" class="text-muted px-1" data-bs-toggle="dropdown"><i class="fa-solid fa-ellipsis-vertical"></i></a>
                                            <ul class="dropdown-menu dropdown-menu-sm">
                                                <li><a class="dropdown-item small" href="<?php echo BASE_URL; ?>/patients/view?id=<?php echo $r['patient_id']; ?>">View Patient</a></li>
                                            </ul>
                                        </div>
                                    </td>
                                    <td class="rr-sr" data-sn="<?php echo $r['sn']; ?>"><?php echo $r['sn']; ?>.</td>
                                    <td class="text-nowrap"><?php echo $r['voucher']; ?></td>
                                    <td class="text-end text-nowrap"><?php echo date('j M, Y', strtotime($r['date'])); ?></td>
                                    <td><a href="<?php echo BASE_URL; ?>/patients/view?id=<?php echo $r['patient_id']; ?>" class="rr-patient text-decoration-none"><?php echo htmlspecialchars($r['patient']); ?></a></td>
                                    <td class="<?php echo $r['is_new'] ? 'rr-new-yes' : 'rr-new-no'; ?>"><?php echo $r['is_new'] ? 'Yes' : 'No'; ?></td>
                                    <td class="text-end"><?php echo $fmt($signed); ?></td>
                                    <td class="text-nowrap">
                                        <?php echo htmlspecialchars($r['method']); ?>
                                        <?php if ($r['info'] !== ''): ?><i class="fa-solid fa-circle-info rr-info" title="<?php echo htmlspecialchars($r['info']); ?>"></i><?php endif; ?>
                                    </td>
                                    <td><?php echo htmlspecialchars($r['note']); ?></td>
                                    <td><?php echo htmlspecialchars($r['group']); ?></td>
                                    <td><?php echo htmlspecialchars($r['doctor']); ?></td>
                                    <td class="<?php echo $type === 'refund' ? 'text-danger' : 'text-success'; ?>"><?php echo ucfirst($type); ?></td>
                                    <td class="text-end"><?php echo $fmt($r['balance']); ?></td>
                                </tr>
                            <?php endforeach; ?>
                </tbody>
            </table>
            <div class="no-print">
                <?php render_pagination($totalCount, $page, $perPage, $pageUrl, $baseQuery); ?>
            </div>
        </div>
    </div>
</div>

<script>
    (function() {
        const fromEl = document.getElementById('rrFromDate');
        const toEl = document.getElementById('rrToDate');
        const presetEl = document.getElementById('rrDatePreset');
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

        const filters = {};
        let openPop = null;

        function applyFilters() {
            const filtering = Object.values(filters).some(Boolean);
            let visible = 0;
            document.querySelectorAll('#rrTable tbody tr.rr-row').forEach(tr => {
                const show = Object.keys(filters).every(col => !filters[col] || (tr.dataset[col] || '').includes(filters[col]));
                tr.style.display = show ? '' : 'none';
                if (!show) return;
                visible++;
                const srEl = tr.querySelector('.rr-sr');
                srEl.textContent = (filtering ? visible : srEl.dataset.sn) + '.';
            });
        }

        document.querySelectorAll('.rr-filter-btn').forEach(btn => {
            btn.addEventListener('click', function(e) {
                e.stopPropagation();
                if (openPop) { openPop.remove(); openPop = null; }
                const col = btn.dataset.col;
                const pop = document.createElement('div');
                pop.className = 'rr-filter-pop';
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
