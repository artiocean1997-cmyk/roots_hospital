<?php
require_once __DIR__ . '/../../config/db.php';
check_report_access('patients');

$pageTitle = 'Referral Summary';

// Filters
$fromDate = trim($_GET['from_date'] ?? date('Y-m-01'));
$toDate = trim($_GET['to_date'] ?? date('Y-m-t'));
$datePreset = trim($_GET['date_preset'] ?? (isset($_GET['from_date']) || isset($_GET['to_date']) ? '' : 'this_month'));
$centerId = intval($_GET['center_id'] ?? 0);
$refByFilter = trim($_GET['ref_by'] ?? '');

// Fetch clinics for Center dropdown
$clinics = [];
try {
    $clinicsRes = mysqli_query($conn, "SELECT id, clinic_name FROM clinic_settings ORDER BY clinic_name ASC");
    if ($clinicsRes) {
        while ($c = mysqli_fetch_assoc($clinicsRes)) {
            $clinics[] = $c;
        }
    }
} catch (Throwable $e) {
    $clinics = [];
}

$refTypeOptions = [
    '1' => 'Ref by External Drs/Other',
    '2' => 'Ref by Patient',
    '3' => 'Ref by Internal Drs/Staff',
];
$refNameFilter = trim($_GET['ref_name'] ?? '');
if (!isset($refTypeOptions[$refByFilter])) {
    $refNameFilter = '';
}

// Referrer options per Ref By type (only referrers actually used by patients)
$refNameOptions = ['1' => [], '2' => [], '3' => []];
$typeMatchers = [
    '1' => "(p.source_type = '1' OR LOWER(p.source_type) LIKE '%external%')",
    '2' => "(p.source_type = '2' OR LOWER(p.source_type) LIKE '%patient%')",
    '3' => "(p.source_type = '3' OR LOWER(p.source_type) LIKE '%internal%')",
];
foreach ($typeMatchers as $typeKey => $typeCond) {
    $optRes = @mysqli_query($conn, "SELECT DISTINCT TRIM(p.source_name) AS ref_val FROM patients p WHERE $typeCond AND p.source_name IS NOT NULL AND TRIM(p.source_name) != ''");
    if ($optRes) {
        while ($o = mysqli_fetch_assoc($optRes)) {
            $val = (string) $o['ref_val'];
            $refNameOptions[$typeKey][$val] = resolve_patient_source_name($conn, $typeKey, $val);
        }
    }
    asort($refNameOptions[$typeKey], SORT_NATURAL | SORT_FLAG_CASE);
}

$sourceIdFilter = intval($_GET['source_id'] ?? 0);

// Fetch Source Names with table IDs
$sourceNames = [];
try {
    $srcRes = mysqli_query($conn, "SELECT id, source_name FROM patient_sources WHERE is_active = 1 ORDER BY source_name ASC");
    if ($srcRes) {
        while ($s = mysqli_fetch_assoc($srcRes)) {
            $sourceNames[] = $s;
        }
    }
} catch (Throwable $e) {
    $sourceNames = [];
}

// Build WHERE clause for referred patients
$where = ["((p.source_name IS NOT NULL AND TRIM(p.source_name) != '') OR (p.source_type IS NOT NULL AND TRIM(p.source_type) != ''))"];
if ($fromDate !== '') {
    $fromEsc = clean_input($conn, $fromDate);
    $where[] = "DATE(p.created_at) >= '$fromEsc'";
}
if ($toDate !== '') {
    $toEsc = clean_input($conn, $toDate);
    $where[] = "DATE(p.created_at) <= '$toEsc'";
}
if ($refByFilter !== '' && isset($refTypeOptions[$refByFilter])) {
    $refEsc = clean_input($conn, $refTypeOptions[$refByFilter]);
    $refNumEsc = clean_input($conn, $refByFilter);
    $where[] = "(p.source_type = '$refEsc' OR p.source_type = '$refNumEsc')";
    if ($refNameFilter !== '') {
        $refNameEsc = clean_input($conn, $refNameFilter);
        $where[] = "TRIM(p.source_name) = '$refNameEsc'";
    }
}

$whereSql = implode(' AND ', $where);

$patients = [];
$pQuery = "SELECT p.id, p.name, p.patient_code, p.source_type, p.source_name, p.created_at
           FROM patients p
           WHERE $whereSql
           ORDER BY p.id DESC";
$pRes = @mysqli_query($conn, $pQuery);
if ($pRes) {
    while ($p = mysqli_fetch_assoc($pRes)) {
        $pid = intval($p['id']);

        // Fetch treatments for this patient
        $treatments = [];
        $totalTreatmentAmt = 0.0;
        $tRes = @mysqli_query($conn, "SELECT treatment_name, final_amount FROM patient_treatments WHERE patient_id = $pid ORDER BY id ASC");
        if ($tRes) {
            while ($t = mysqli_fetch_assoc($tRes)) {
                $amt = floatval($t['final_amount'] ?? 0);
                $totalTreatmentAmt += $amt;
                $treatments[] = [
                    'name' => $t['treatment_name'] ?? '-',
                    'amount' => $amt,
                ];
            }
        }

        // Fetch due amount & total invoiced amount from invoices
        $amountDue = 0.0;
        $totalInvoicedAmt = 0.0;
        $invRes = @mysqli_query($conn, "SELECT COALESCE(SUM(total_amount), 0) AS inv_total, COALESCE(SUM(total_amount - paid_amount), 0) AS due_amt FROM invoices WHERE patient_id = $pid");
        if ($invRes && ($invRow = mysqli_fetch_assoc($invRes))) {
            $totalInvoicedAmt = floatval($invRow['inv_total'] ?? 0);
            $amountDue = max(0.0, floatval($invRow['due_amt'] ?? 0));
        }

        // Fetch unbilled treatment_done & package_details from patient_visits (same as patients/index.php)
        $unbilledAmount = 0.0;
        $vRes = @mysqli_query($conn, "SELECT treatment_done, package_details FROM patient_visits WHERE patient_id = $pid");
        if ($vRes) {
            while ($visit = mysqli_fetch_assoc($vRes)) {
                $doneItems = json_decode($visit['treatment_done'] ?? '[]', true);
                if (is_array($doneItems)) {
                    foreach ($doneItems as $item) {
                        if (!is_array($item) || empty($item['treatment_name']) || !empty($item['is_billed'])) {
                            continue;
                        }
                        $unbilledAmount += floatval($item['total'] ?? $item['charges'] ?? 0);
                    }
                }
                $packageBlocks = json_decode($visit['package_details'] ?? '[]', true);
                if (is_array($packageBlocks)) {
                    foreach ($packageBlocks as $package) {
                        $packageItems = $package['items'] ?? [];
                        if (!is_array($packageItems)) {
                            continue;
                        }
                        foreach ($packageItems as $item) {
                            if (!is_array($item) || empty($item['treatment_name']) || !empty($item['is_billed'])) {
                                continue;
                            }
                            $unbilledAmount += floatval($item['total'] ?? $item['price'] ?? 0);
                        }
                    }
                }
            }
        }

        $totalTreatmentAmt = $totalInvoicedAmt + $unbilledAmount;

        $p['treatments'] = $treatments;
        $p['total_treatment_amount'] = $totalTreatmentAmt;
        $p['amount_due'] = $amountDue;
        $patients[] = $p;
    }
}

require_once __DIR__ . '/../../includes/header.php';
?>

<div class="container-fluid py-3">
    <div class="d-flex align-items-center justify-content-between mb-3">
        <h4 class="mb-0 fw-semibold text-primary">Referral Summary</h4>
    </div>

    <form method="GET" action="" id="referralSummaryFilterForm" class="card border-0 shadow-sm mb-3">
        <div class="card-body py-3">
            <div class="row g-2 align-items-end">
                <div class="col-md-2 col-sm-6">
                    <label class="form-label small text-muted mb-1">From</label>
                    <input type="date" name="from_date" id="refFromDate" class="form-control form-control-sm" value="<?php echo htmlspecialchars($fromDate); ?>">
                </div>
                <div class="col-md-2 col-sm-6">
                    <label class="form-label small text-muted mb-1">To</label>
                    <input type="date" name="to_date" id="refToDate" class="form-control form-control-sm" value="<?php echo htmlspecialchars($toDate); ?>">
                </div>
                <div class="col-md-2 col-sm-6">
                    <label class="form-label small text-muted mb-1">Date</label>
                    <select name="date_preset" id="refDatePreset" class="form-select form-select-sm" onchange="applyRefDatePreset(this.value)">
                        <option value="">Select</option>
                        <option value="today" <?php echo $datePreset === 'today' ? 'selected' : ''; ?>>Today</option>
                        <option value="yesterday" <?php echo $datePreset === 'yesterday' ? 'selected' : ''; ?>>Yesterday</option>
                        <option value="this_month" <?php echo $datePreset === 'this_month' ? 'selected' : ''; ?>>This Month</option>
                        <option value="last_month" <?php echo $datePreset === 'last_month' ? 'selected' : ''; ?>>Last Month</option>
                        <option value="this_year" <?php echo $datePreset === 'this_year' ? 'selected' : ''; ?>>This Year</option>
                    </select>
                </div>
                <div class="col-md-2 col-sm-6">
                    <label class="form-label small text-muted mb-1">Ref By</label>
                    <select name="ref_by" id="refBySelect" class="form-select form-select-sm" onchange="toggleRefNameSelect(this.value)">
                        <option value="">All</option>
                        <?php foreach ($refTypeOptions as $rtVal => $rtLabel): ?>
                            <option value="<?php echo htmlspecialchars((string)$rtVal); ?>" <?php echo $refByFilter === (string)$rtVal ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($rtLabel); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php
                $refNameLabels = ['1' => 'External Dr/Other', '2' => 'Patient', '3' => 'Internal Dr/Staff'];
                foreach ($refNameOptions as $typeKey => $opts):
                    $isActive = ($refByFilter === (string) $typeKey);
                ?>
                    <div class="col-md-2 col-sm-6 ref-name-wrap" data-ref-type="<?php echo $typeKey; ?>" style="<?php echo $isActive ? '' : 'display:none;'; ?>">
                        <label class="form-label small text-muted mb-1"><?php echo htmlspecialchars($refNameLabels[$typeKey]); ?></label>
                        <select name="ref_name" class="form-select form-select-sm" <?php echo $isActive ? '' : 'disabled'; ?>>
                            <option value="">All</option>
                            <?php foreach ($opts as $optVal => $optLabel): ?>
                                <option value="<?php echo htmlspecialchars((string) $optVal); ?>" <?php echo ($isActive && $refNameFilter === (string) $optVal) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($optLabel); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                <?php endforeach; ?>
                <div class="col-md-2 col-sm-6 d-flex gap-2">
                    <button type="submit" class="btn btn-primary btn-sm px-3">View</button>
                    <a href="<?php echo BASE_URL; ?>/referral-summary" class="btn btn-secondary btn-sm px-3">Reset</a>
                </div>
            </div>
        </div>
    </form>

    <div class="operatory-table-box table-responsive">
        <table class="operatory-table">
            <thead>
                <tr>
                    <th>PATIENT NAME</th>
                    <th>REFERENCE BY</th>
                    <th>REFERENCE NAME</th>
                    <th class="text-end">TOTAL AMOUNT</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($patients)): ?>
                    <tr>
                        <td colspan="4" class="text-center text-muted py-4">No referral records found.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($patients as $p):
                        $rawType = trim($p['source_type'] ?? '');
                        $refByType = $refTypeOptions[$rawType] ?? ($rawType !== '' ? $rawType : '-');
                        $refByName = resolve_patient_source_name($conn, $rawType, $p['source_name'] ?? '');
                    ?>
                        <tr>
                            <td><?php echo htmlspecialchars($p['name'] ?? '-'); ?></td>
                            <td><?php echo htmlspecialchars($refByType); ?></td>
                            <td><?php echo htmlspecialchars($refByName); ?></td>
                            <td class="text-end"><?php echo number_format($p['total_treatment_amount'], 2); ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<script>
    function toggleRefNameSelect(refType) {
        document.querySelectorAll('.ref-name-wrap').forEach(function(wrap) {
            const select = wrap.querySelector('select');
            const isActive = wrap.getAttribute('data-ref-type') === refType;
            wrap.style.display = isActive ? '' : 'none';
            select.disabled = !isActive;
            if (!isActive) select.value = '';
        });
    }

    function applyRefDatePreset(preset) {
        const fromEl = document.getElementById('refFromDate');
        const toEl = document.getElementById('refToDate');
        if (!fromEl || !toEl || !preset) return;
        const now = new Date();
        const fmt = d => d.toISOString().slice(0, 10);
        if (preset === 'today') {
            fromEl.value = fmt(now);
            toEl.value = fmt(now);
        } else if (preset === 'yesterday') {
            const y = new Date(now);
            y.setDate(y.getDate() - 1);
            fromEl.value = fmt(y);
            toEl.value = fmt(y);
        } else if (preset === 'this_month') {
            fromEl.value = fmt(new Date(now.getFullYear(), now.getMonth(), 1));
            toEl.value = fmt(new Date(now.getFullYear(), now.getMonth() + 1, 0));
        } else if (preset === 'last_month') {
            fromEl.value = fmt(new Date(now.getFullYear(), now.getMonth() - 1, 1));
            toEl.value = fmt(new Date(now.getFullYear(), now.getMonth(), 0));
        } else if (preset === 'this_year') {
            fromEl.value = fmt(new Date(now.getFullYear(), 0, 1));
            toEl.value = fmt(new Date(now.getFullYear(), 11, 31));
        }
    }
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
