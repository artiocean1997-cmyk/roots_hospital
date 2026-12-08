<?php
// C:\xampp\htdocs\roots_hospital\modules\prescriptions\create.php
$pageTitle = "Write Prescription";
require_once __DIR__ . '/../../includes/header.php';

$preset_patient_id = intval($_GET['patient_id'] ?? 0);
$error = '';

$patientsRes = mysqli_query($conn, "SELECT id, name, phone, patient_code FROM patients ORDER BY name ASC");
$doctorsList = get_active_doctors($conn);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $patient_id = intval($_POST['patient_id'] ?? 0);
    $doctor_id = intval($_POST['doctor_id'] ?? 1);
    $prescription_date = clean_input($conn, $_POST['prescription_date'] ?? date('Y-m-d'));
    $medicines = clean_input($conn, $_POST['medicines'] ?? '');
    $advice = clean_input($conn, $_POST['advice'] ?? '');
    $next_visit_date = clean_input($conn, $_POST['next_visit_date'] ?? '');

    if ($patient_id <= 0 || empty($medicines)) {
        $error = "Please choose a patient and enter prescribed medicines!";
    } else {
        $nextDateSql = !empty($next_visit_date) ? "'$next_visit_date'" : "NULL";
        $sql = "INSERT INTO prescriptions (patient_id, doctor_id, prescription_date, medicines, advice, next_visit_date) 
                VALUES ($patient_id, $doctor_id, '$prescription_date', '$medicines', '$advice', $nextDateSql)";

        if (mysqli_query($conn, $sql)) {
            $rxId = mysqli_insert_id($conn);
            set_flash('success', "Prescription issued successfully!");
            header("Location: " . BASE_URL . "/prescriptions/print?id=" . $rxId);
            exit();
        } else {
            $error = "Database Error: " . mysqli_error($conn);
        }
    }
}
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h4 class="fw-bold mb-1 text-dark">Write Prescription Slip (Rx)</h4>
        <p class="text-muted small mb-0">Record dental drug dosages, timings (1-0-1), food instructions and advice.</p>
    </div>
    <a href="<?php echo BASE_URL; ?>/prescriptions" class="btn btn-outline-secondary">
        <i class="fa-solid fa-arrow-left me-1"></i> Back to Rx List
    </a>
</div>

<?php if (!empty($error)): ?>
    <div class="alert alert-danger py-2 small mb-4">
        <i class="fa-solid fa-circle-exclamation me-2"></i> <?php echo $error; ?>
    </div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-lg-8">
        <div class="content-card p-4">
            <form method="POST" action="">
                <div class="row g-3">
                    <div class="col-md-8">
                        <label class="form-label small fw-semibold text-muted">Select Patient <span class="text-danger">*</span></label>
                        <select name="patient_id" class="form-select" required>
                            <option value="">-- Choose Patient --</option>
                            <?php if ($patientsRes): ?>
                                <?php while ($p = mysqli_fetch_assoc($patientsRes)): ?>
                                    <option value="<?php echo $p['id']; ?>" <?php echo ($preset_patient_id == $p['id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($p['name']); ?><?php echo !empty($p['patient_code']) ? ' (' . htmlspecialchars($p['patient_code']) . ')' : ''; ?> - <?php echo htmlspecialchars($p['phone']); ?>
                                    </option>
                                <?php endwhile; ?>
                            <?php endif; ?>
                        </select>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label small fw-semibold text-muted">Doctor</label>
                        <select name="doctor_id" class="form-select">
                            <?php if (empty($doctorsList)): ?>
                                <option value="">No doctors found</option>
                            <?php else: ?>
                                <?php foreach ($doctorsList as $d): ?>
                                    <option value="<?php echo $d['id']; ?>"><?php echo htmlspecialchars($d['name']); ?></option>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label small fw-semibold text-muted">Prescription Date</label>
                        <input type="date" name="prescription_date" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label small fw-semibold text-muted">Next Recall / Follow-up Date</label>
                        <input type="date" name="next_visit_date" class="form-control" value="<?php echo date('Y-m-d', strtotime('+7 days')); ?>">
                    </div>

                    <div class="col-md-12">
                        <label class="form-label small fw-semibold text-muted">Prescribed Medicines & Dosage <span class="text-danger">*</span></label>
                        <textarea name="medicines" id="rxTextArea" class="form-control font-monospace" rows="6" placeholder="Example:
1. Tab. Augmentin 625mg - 1-0-1 (After Food) - 5 Days
2. Tab. Zerodol-SP - 1-0-1 (After Food) - 3 Days
3. Tab. Pan-D - 1-0-0 (Empty Stomach) - 5 Days
4. Hexidine Mouthwash - 10ml rinse twice daily" required></textarea>
                    </div>

                    <div class="col-md-12">
                        <label class="form-label small fw-semibold text-muted">Special Dietary / Clinical Instructions</label>
                        <textarea name="advice" class="form-control" rows="3" placeholder="e.g. Do not eat hard or hot food for 2 hours. Warm saline rinses after 24 hours. Brush gently around operated site."></textarea>
                    </div>

                    <div class="col-12 mt-4">
                        <button type="submit" class="btn btn-primary px-4 py-2 fw-semibold">
                            <i class="fa-solid fa-print me-1"></i> Issue & Print Prescription
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Quick Medicine Templates -->
    <div class="col-lg-4">
        <div class="content-card p-4">
            <h6 class="fw-bold text-dark border-bottom pb-2 mb-3">
                <i class="fa-solid fa-wand-magic-sparkles text-primary me-2"></i> Common Dental Rx Presets
            </h6>
            <div class="d-grid gap-2">
                <button type="button" class="btn btn-outline-secondary text-start small py-2" onclick="addRxPreset('rct')">
                    <strong>Root Canal / Pain Kit:</strong><br>
                    <small class="text-muted">Augmentin 625mg, Zerodol-SP, Pantocid-D</small>
                </button>
                <button type="button" class="btn btn-outline-secondary text-start small py-2" onclick="addRxPreset('extraction')">
                    <strong>Post-Extraction / Surgical:</strong><br>
                    <small class="text-muted">Moxikind-CV 625mg, Chymoral Forte, Ketorol-DT</small>
                </button>
                <button type="button" class="btn btn-outline-secondary text-start small py-2" onclick="addRxPreset('perio')">
                    <strong>Gingivitis / Periodontics:</strong><br>
                    <small class="text-muted">Metrogyl 400mg, Doxycycline 100mg, Chlorhexidine</small>
                </button>
            </div>
        </div>
    </div>
</div>

<script>
    function addRxPreset(type) {
        let text = "";
        if (type === 'rct') {
            text = "1. Tab. Augmentin 625mg (Amox+Clav) - 1-0-1 (After Food) - 5 Days\n2. Tab. Zerodol-SP (Aceclofenac+Serratio+Para) - 1-0-1 (After Food) - 3 Days\n3. Cap. Pan-D (Pantoprazole+Domperidone) - 1-0-0 (Before Breakfast) - 5 Days";
        } else if (type === 'extraction') {
            text = "1. Tab. Moxikind-CV 625mg - 1-0-1 (After Food) - 5 Days\n2. Tab. Chymoral Forte - 1-1-1 (1/2 hr before meals) - 3 Days\n3. Tab. Ketorol-DT (Dissolve in water for severe pain SOS)\n4. Hexidine Mouth Wash (10ml lukewarm gargle after 24 hrs)";
        } else if (type === 'perio') {
            text = "1. Tab. Metrogyl 400mg - 1-0-1 (After Meals) - 5 Days\n2. Tab. Doxycycline 100mg - 1-0-0 - 7 Days\n3. Chlorhexidine Gluconate 0.2% Mouthwash - Rinse for 1 min twice daily";
        }
        document.getElementById('rxTextArea').value = text;
    }
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
