<?php
// C:\xampp\htdocs\roots_hospital\modules\treatments\chart.php
$pageTitle = "Interactive Dental Odontogram Chart";
require_once __DIR__ . '/../../config/db.php';
check_auth();

$patient_id = intval($_GET['patient_id'] ?? 0);
$patient = null;

if ($patient_id > 0) {
    $pRes = mysqli_query($conn, "SELECT * FROM patients WHERE id = $patient_id LIMIT 1");
    if ($pRes && mysqli_num_rows($pRes) > 0) {
        $patient = mysqli_fetch_assoc($pRes);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add_chart_treatment_plan') {
    $postPatientId = intval($_POST['patient_id'] ?? 0);
    $treatmentId = intval($_POST['catalog_id'] ?? 0);
    $price = round(max(0.0, floatval($_POST['cost'] ?? 0)), 2);
    $notes = trim($_POST['clinical_notes'] ?? '');
    $teeth = array_values(array_filter(array_map('trim', explode(',', $_POST['tooth_numbers'] ?? '')), 'strlen'));

    $trRow = null;
    if ($treatmentId > 0) {
        $trRes = mysqli_query($conn, "SELECT id, name FROM treatments WHERE id = $treatmentId LIMIT 1");
        $trRow = $trRes ? mysqli_fetch_assoc($trRes) : null;
    }
    $pChk = $postPatientId > 0 ? mysqli_query($conn, "SELECT id FROM patients WHERE id = $postPatientId LIMIT 1") : false;

    if (!$pChk || mysqli_num_rows($pChk) === 0) {
        set_flash('danger', 'Please choose a patient first.');
    } elseif (!$trRow) {
        set_flash('danger', 'Please select a procedure.');
    } else {
        $doctorId = intval($_POST['doctor_id'] ?? 0);
        if ($doctorId <= 0) {
            $doctorId = intval($_SESSION['doctor_id'] ?? 0);
        }
        if ($doctorId <= 0) {
            $dRes = mysqli_query($conn, "SELECT id FROM doctors ORDER BY id ASC LIMIT 1");
            if ($dRes && ($dRow = mysqli_fetch_assoc($dRes))) {
                $doctorId = intval($dRow['id']);
            }
        }
        $units = max(1, count($teeth));
        $total = round($price * $units, 2);
        $item = [
            'doctor_id' => $doctorId > 0 ? strval($doctorId) : '',
            'tooth' => implode(', ', $teeth),
            'treatment_id' => strval($treatmentId),
            'treatment_name' => $trRow['name'],
            'price' => $price,
            'units' => $units,
            'disc_pct' => 0,
            'disc' => 0,
            'net_amount' => $total,
            'total' => $total,
            'notes' => $notes
        ];

        $today = date('Y-m-d');
        $vRes = mysqli_query($conn, "SELECT id, treatment_plan FROM patient_visits WHERE patient_id = $postPatientId AND visit_date = '$today' ORDER BY id DESC LIMIT 1");
        $visit = $vRes ? mysqli_fetch_assoc($vRes) : null;
        $plans = $visit ? json_decode($visit['treatment_plan'] ?? '[]', true) : [];
        if (!is_array($plans)) {
            $plans = [];
        }
        $chartPlanIdx = null;
        foreach ($plans as $pIdx => $pBlock) {
            if (($pBlock['source'] ?? '') === 'charting') {
                $chartPlanIdx = $pIdx;
                break;
            }
        }
        if ($chartPlanIdx === null) {
            $plans[] = ['plan_name' => 'Treatment Plan for Charting', 'source' => 'charting', 'overall_disc_pct' => 0, 'totals' => [], 'items' => []];
            $chartPlanIdx = count($plans) - 1;
        }
        $plans[$chartPlanIdx]['items'][] = $item;
        $sumDisc = $sumNet = $sumTotal = 0;
        foreach ($plans[$chartPlanIdx]['items'] as $pIt) {
            $sumDisc += floatval($pIt['disc'] ?? 0);
            $sumNet += floatval($pIt['net_amount'] ?? 0);
            $sumTotal += floatval($pIt['total'] ?? 0);
        }
        $plans[$chartPlanIdx]['totals'] = ['disc' => round($sumDisc, 2), 'net' => round($sumNet, 2), 'total' => round($sumTotal, 2)];
        $planEsc = mysqli_real_escape_string($conn, json_encode($plans));

        if ($visit) {
            $saved = mysqli_query($conn, "UPDATE patient_visits SET treatment_plan = '$planEsc' WHERE id = " . intval($visit['id']));
        } else {
            $saved = mysqli_query($conn, "INSERT INTO patient_visits (patient_id, doctor_id, visit_date, treatment_plan, treatment_done, clinical_details, package_details, prescriptions)
                                          VALUES ($postPatientId, $doctorId, '$today', '$planEsc', '[]', '[]', '[]', '[]')");
        }
        if ($saved) {
            set_flash('success', $trRow['name'] . ' added to patient Treatment Plan.');
            header('Location: ' . BASE_URL . '/patients/view?id=' . $postPatientId . '&tab=charting');
            exit();
        } else {
            set_flash('danger', 'Unable to save Treatment Plan: ' . mysqli_error($conn));
        }
    }
    header('Location: ' . BASE_URL . '/treatments/chart?patient_id=' . $postPatientId);
    exit();
}

require_once __DIR__ . '/../../includes/header.php';

// Fetch all patients for selection
$patientsList = mysqli_query($conn, "SELECT id, name, patient_code, phone FROM patients ORDER BY name ASC");

$doctorsList = [];
$docRes = mysqli_query($conn, "SELECT id, title, first_name, middle_name, surname FROM doctors WHERE is_active = 1 AND (role IS NULL OR role != 'Staff') ORDER BY first_name ASC");
if ($docRes) {
    while ($dr = mysqli_fetch_assoc($docRes)) {
        $doctorsList[] = $dr;
    }
}
$defaultDoctorId = intval($_SESSION['doctor_id'] ?? 0);

// Fetch catalog
$catalogList = mysqli_query($conn, "SELECT t.*, t.default_charges AS cost, COALESCE(tc.name, 'Not Specified') AS category FROM treatments t LEFT JOIN treatment_categories tc ON t.treatment_category_id = tc.id WHERE t.is_active = 1 ORDER BY t.name ASC");

// Fetch active treatments for this patient
$existingTreatments = [];
if ($patient_id > 0) {
    $tRes = mysqli_query($conn, "SELECT * FROM patient_treatments WHERE patient_id = $patient_id ORDER BY id DESC");
    while ($r = mysqli_fetch_assoc($tRes)) {
        $existingTreatments[] = $r;
    }
}
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h4 class="fw-bold mb-1 text-dark">Interactive Dental Chart</h4>
        <p class="text-muted small mb-0">Select individual teeth, quadrant sets and plan dental procedures visually.</p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?php echo $patient ? BASE_URL . '/patients/view?id=' . intval($patient['id']) . '&tab=charting' : BASE_URL . '/patients'; ?>" class="btn btn-outline-secondary">
            <i class="fa-solid fa-arrow-left me-1"></i> Back
        </a>
    </div>
</div>

<!-- Select Patient Bar -->
<div class="content-card p-3 mb-4">
    <form method="GET" action="" class="row g-2 align-items-center">
        <div class="col-md-6">
            <label class="form-label small fw-semibold text-muted mb-1">Select Patient to View or Plan Chart</label>
            <select name="patient_id" class="form-select" onchange="this.form.submit()">
                <option value="">-- Choose Patient --</option>
                <?php if ($patientsList): ?>
                    <?php while ($p = mysqli_fetch_assoc($patientsList)): ?>
                        <option value="<?php echo $p['id']; ?>" <?php echo ($patient_id == $p['id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($p['name']); ?><?php echo !empty($p['patient_code']) ? ' (' . htmlspecialchars($p['patient_code']) . ')' : ''; ?> - <?php echo htmlspecialchars($p['phone']); ?>
                        </option>
                    <?php endwhile; ?>
                <?php endif; ?>
            </select>
        </div>
        <?php if ($patient): ?>
            <div class="col-md-6 d-flex align-items-center justify-content-md-end gap-2 pt-md-4">
                <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-3 py-2 fw-semibold">
                    <i class="fa-solid fa-user me-1"></i> <?php echo htmlspecialchars($patient['name']); ?><?php echo !empty($patient['patient_code']) ? ' (' . htmlspecialchars($patient['patient_code']) . ')' : ''; ?>
                </span>
                <a href="<?php echo BASE_URL; ?>/patients/view?id=<?php echo $patient['id']; ?>" class="btn btn-sm btn-outline-primary">
                    <i class="fa-solid fa-folder-open me-1"></i> View EMR
                </a>
            </div>
        <?php endif; ?>
    </form>
</div>

<div class="row g-4">
    <!-- Dental Chart Odontogram Canvas -->
    <div class="col-lg-8">
        <div class="content-card p-4">
            <div class="d-flex justify-content-between align-items-center border-bottom pb-3 mb-4">
                <div>
                    <h6 class="fw-bold mb-0 text-dark">Dental Chart</h6>
                    <small class="text-muted">Click tooth number to highlight or select for procedure</small>
                </div>
                <button type="button" class="btn btn-sm btn-light border" onclick="clearSelectedTeeth()">
                    <i class="fa-solid fa-rotate-left me-1"></i> Reset Selection
                </button>
            </div>

            <!-- Upper Maxillary Arch -->
            <div class="text-center mb-4">
                <span class="badge bg-light text-secondary border px-3 py-1 mb-2 text-uppercase fw-bold" style="letter-spacing: 0.5px;">Upper Jaw (Maxillary Arch)</span>
                <div class="d-flex justify-content-center align-items-center flex-wrap gap-1">
                    <!-- Quadrant 1: Upper Right (18 to 11) -->
                    <div class="d-flex gap-1 border-end pe-2">
                        <?php 
                        $quad1 = [18, 17, 16, 15, 14, 13, 12, 11];
                        foreach ($quad1 as $t) {
                            echo "<button type='button' class='tooth-btn' data-tooth='$t' onclick='toggleTooth(this)'>
                                    <i class='fa-solid fa-tooth opacity-50 mb-1'></i>
                                    <span>$t</span>
                                  </button>";
                        }
                        ?>
                    </div>
                    <!-- Quadrant 2: Upper Left (21 to 28) -->
                    <div class="d-flex gap-1 ps-2">
                        <?php 
                        $quad2 = [21, 22, 23, 24, 25, 26, 27, 28];
                        foreach ($quad2 as $t) {
                            echo "<button type='button' class='tooth-btn' data-tooth='$t' onclick='toggleTooth(this)'>
                                    <i class='fa-solid fa-tooth opacity-50 mb-1'></i>
                                    <span>$t</span>
                                  </button>";
                        }
                        ?>
                    </div>
                </div>
                <div class="d-flex justify-content-between small text-muted px-4 mt-1">
                    <span>Upper Right (Q1)</span>
                    <span>Midline</span>
                    <span>Upper Left (Q2)</span>
                </div>
            </div>

            <hr class="my-4">

            <!-- Lower Mandibular Arch -->
            <div class="text-center">
                <div class="d-flex justify-content-between small text-muted px-4 mb-1">
                    <span>Lower Right (Q4)</span>
                    <span>Midline</span>
                    <span>Lower Left (Q3)</span>
                </div>
                <div class="d-flex justify-content-center align-items-center flex-wrap gap-1">
                    <!-- Quadrant 4: Lower Right (48 to 41) -->
                    <div class="d-flex gap-1 border-end pe-2">
                        <?php 
                        $quad4 = [48, 47, 46, 45, 44, 43, 42, 41];
                        foreach ($quad4 as $t) {
                            echo "<button type='button' class='tooth-btn' data-tooth='$t' onclick='toggleTooth(this)'>
                                    <i class='fa-solid fa-tooth opacity-50 mb-1'></i>
                                    <span>$t</span>
                                  </button>";
                        }
                        ?>
                    </div>
                    <!-- Quadrant 3: Lower Left (31 to 38) -->
                    <div class="d-flex gap-1 ps-2">
                        <?php 
                        $quad3 = [31, 32, 33, 34, 35, 36, 37, 38];
                        foreach ($quad3 as $t) {
                            echo "<button type='button' class='tooth-btn' data-tooth='$t' onclick='toggleTooth(this)'>
                                    <i class='fa-solid fa-tooth opacity-50 mb-1'></i>
                                    <span>$t</span>
                                  </button>";
                        }
                        ?>
                    </div>
                </div>
                <span class="badge bg-light text-secondary border px-3 py-1 mt-2 text-uppercase fw-bold" style="letter-spacing: 0.5px;">Lower Jaw (Mandibular Arch)</span>
            </div>
        </div>
    </div>

    <!-- Treatment Action Form on Selected Teeth -->
    <div class="col-lg-4">
        <div class="content-card p-4">
            <h6 class="fw-bold text-dark border-bottom pb-2 mb-3">
                <i class="fa-solid fa-clipboard-check text-primary me-2"></i> Plan Procedure on Selected
            </h6>

            <?php if (!$patient): ?>
                <div class="alert alert-info small py-2">
                    <i class="fa-solid fa-circle-info me-1"></i> Please choose a patient at the top to record treatments on this chart.
                </div>
            <?php endif; ?>

            <form method="POST" action="">
                <input type="hidden" name="action" value="add_chart_treatment_plan">
                <input type="hidden" name="patient_id" value="<?php echo $patient_id; ?>">
                
                <div class="mb-3">
                    <label class="form-label small fw-semibold text-muted">Selected Tooth / Teeth</label>
                    <input type="text" id="selectedTeethInput" name="tooth_numbers" class="form-control fw-bold text-primary" placeholder="Click teeth above or type (e.g. 16, 26)" readonly>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-semibold text-muted">Doctor</label>
                    <select name="doctor_id" class="form-select" required>
                        <option value="">-- Choose Doctor --</option>
                        <?php foreach ($doctorsList as $dIdx => $doc): ?>
                            <?php
                            $docPrefix = !empty($doc['title']) ? trim($doc['title']) . ' ' : 'Dr. ';
                            $docName = preg_replace('/\s+/', ' ', trim($docPrefix . $doc['first_name'] . ' ' . ($doc['middle_name'] ?? '') . ' ' . $doc['surname']));
                            $isSelected = $defaultDoctorId > 0 ? intval($doc['id']) === $defaultDoctorId : $dIdx === 0;
                            ?>
                            <option value="<?php echo intval($doc['id']); ?>" <?php echo $isSelected ? 'selected' : ''; ?>><?php echo htmlspecialchars($docName); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-semibold text-muted">Select Standard Procedure</label>
                    <select name="catalog_id" id="catalogSelect" class="form-select" onchange="onCatalogChange(this)" required>
                        <option value="">-- Choose Procedure --</option>
                        <?php if ($catalogList): ?>
                            <?php while ($cat = mysqli_fetch_assoc($catalogList)): ?>
                                <option value="<?php echo $cat['id']; ?>" data-cost="<?php echo $cat['cost']; ?>" data-name="<?php echo htmlspecialchars($cat['name']); ?>">
                                    <?php echo htmlspecialchars($cat['name']); ?> (₹<?php echo $cat['cost']; ?>)
                                </option>
                            <?php endwhile; ?>
                        <?php endif; ?>
                    </select>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-semibold text-muted">Estimated Cost (₹)</label>
                    <input type="number" step="0.01" min="0" id="costInput" name="cost" class="form-control" value="0.00" required>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-semibold text-muted">Clinical Notes & Findings</label>
                    <textarea name="clinical_notes" class="form-control" rows="2" placeholder="e.g. Deep occlusal caries involving pulp..."></textarea>
                </div>

                <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold" <?php echo !$patient ? 'disabled' : ''; ?>>
                    <i class="fa-solid fa-plus me-1"></i> Add to Treatment Plan
                </button>
            </form>
        </div>
    </div>
</div>

<script>
    let selectedTeeth = [];

    function toggleTooth(btn) {
        const tooth = btn.getAttribute('data-tooth');
        if (btn.classList.contains('selected')) {
            btn.classList.remove('selected');
            selectedTeeth = selectedTeeth.filter(t => t !== tooth);
        } else {
            btn.classList.add('selected');
            selectedTeeth.push(tooth);
        }
        selectedTeeth.sort((a, b) => a - b);
        document.getElementById('selectedTeethInput').value = selectedTeeth.join(', ');
    }

    function clearSelectedTeeth() {
        document.querySelectorAll('.tooth-btn').forEach(btn => btn.classList.remove('selected'));
        selectedTeeth = [];
        document.getElementById('selectedTeethInput').value = '';
    }

    function onCatalogChange(sel) {
        const opt = sel.options[sel.selectedIndex];
        if (opt && opt.value) {
            document.getElementById('costInput').value = opt.getAttribute('data-cost');
        }
    }
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
