<?php
// C:\xampp\htdocs\roots_hospital\modules\treatments\create.php
$pageTitle = "Add Treatment Plan";
require_once __DIR__ . '/../../includes/header.php';

$preset_patient_id = intval($_GET['patient_id'] ?? 0);
$error = '';

$patientsRes = mysqli_query($conn, "SELECT id, name, phone, patient_code FROM patients ORDER BY name ASC");
$catalogRes = mysqli_query($conn, "SELECT t.*, t.default_charges AS cost, COALESCE(tc.name, 'Not Specified') AS category FROM treatments t LEFT JOIN treatment_categories tc ON t.treatment_category_id = tc.id WHERE t.is_active = 1 ORDER BY t.name ASC");
$doctorsList = get_active_doctors($conn);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $patient_id = intval($_POST['patient_id'] ?? 0);
    $doctor_id = intval($_POST['doctor_id'] ?? 1);
    $catalog_id = !empty($_POST['catalog_id']) ? intval($_POST['catalog_id']) : "NULL";
    $treatment_name = clean_input($conn, $_POST['treatment_name'] ?? '');
    $tooth_numbers = clean_input($conn, $_POST['tooth_numbers'] ?? '');
    $cost = floatval($_POST['cost'] ?? 0);
    $discount = floatval($_POST['discount'] ?? 0);
    $final_amount = max(0, $cost - $discount);
    $status = clean_input($conn, $_POST['status'] ?? 'Planned');
    $clinical_notes = clean_input($conn, $_POST['clinical_notes'] ?? '');

    if ($patient_id <= 0 || empty($treatment_name)) {
        $error = "Please select a patient and enter treatment procedure name!";
    } else {
        $sql = "INSERT INTO patient_treatments (patient_id, doctor_id, treatment_catalog_id, treatment_name, tooth_numbers, cost, discount, final_amount, status, clinical_notes) 
                VALUES ($patient_id, $doctor_id, $catalog_id, '$treatment_name', '$tooth_numbers', $cost, $discount, $final_amount, '$status', '$clinical_notes')";

        if (mysqli_query($conn, $sql)) {
            set_flash('success', "Treatment <strong>$treatment_name</strong> planned successfully!");
            header("Location: " . BASE_URL . "/patients/view?id=" . $patient_id);
            exit();
        } else {
            $error = "Database Error: " . mysqli_error($conn);
        }
    }
}
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h4 class="fw-bold mb-1 text-dark">Plan New Dental Treatment</h4>
        <p class="text-muted small mb-0">Record planned, ongoing or completed dental procedures.</p>
    </div>
    <a href="<?php echo BASE_URL; ?>/treatments" class="btn btn-outline-secondary">
        <i class="fa-solid fa-arrow-left me-1"></i> Back to Treatments
    </a>
</div>

<?php if (!empty($error)): ?>
    <div class="alert alert-danger py-2 small mb-4">
        <i class="fa-solid fa-circle-exclamation me-2"></i> <?php echo $error; ?>
    </div>
<?php endif; ?>

<div class="row justify-content-center">
    <div class="col-lg-8">
        <div class="content-card p-4">
            <form method="POST" action="">
                <div class="row g-3">
                    <div class="col-md-8">
                        <label class="form-label small fw-semibold text-muted">Patient <span class="text-danger">*</span></label>
                        <select name="patient_id" class="form-select" required>
                            <option value="">-- Select Patient --</option>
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
                        <label class="form-label small fw-semibold text-muted">Select from Standard Catalog (Optional)</label>
                        <select name="catalog_id" id="catSel" class="form-select" onchange="autoFillCat(this)">
                            <option value="">-- Custom Procedure --</option>
                            <?php if ($catalogRes): ?>
                                <?php while ($c = mysqli_fetch_assoc($catalogRes)): ?>
                                    <option value="<?php echo $c['id']; ?>" data-name="<?php echo htmlspecialchars($c['name']); ?>" data-cost="<?php echo $c['cost']; ?>">
                                        <?php echo htmlspecialchars($c['name']); ?> (₹<?php echo $c['cost']; ?>)
                                    </option>
                                <?php endwhile; ?>
                            <?php endif; ?>
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label small fw-semibold text-muted">Tooth Number(s)</label>
                        <div class="input-group">
                            <input type="text" name="tooth_numbers" id="toothNumbers" class="form-control" placeholder="e.g. 16, 26 or Full Mouth">
                            <a href="<?php echo BASE_URL; ?>/treatments/chart<?php echo $preset_patient_id ? '?patient_id='.$preset_patient_id : ''; ?>" class="btn btn-outline-info" title="Select using Dental Chart">
                                <i class="fa-solid fa-tooth"></i> Odontogram
                            </a>
                        </div>
                    </div>

                    <div class="col-md-12">
                        <label class="form-label small fw-semibold text-muted">Procedure Name <span class="text-danger">*</span></label>
                        <input type="text" name="treatment_name" id="tName" class="form-control" placeholder="e.g. Composite Restoration / Extraction" required>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label small fw-semibold text-muted">Treatment Cost (₹)</label>
                        <input type="number" step="0.01" name="cost" id="tCost" class="form-control" value="0.00" oninput="calcNet()" required>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label small fw-semibold text-muted">Discount (₹)</label>
                        <input type="number" step="0.01" name="discount" id="tDiscount" class="form-control" value="0.00" oninput="calcNet()">
                    </div>

                    <div class="col-md-4">
                        <label class="form-label small fw-semibold text-muted">Net Payable (₹)</label>
                        <input type="text" id="tNet" class="form-control bg-light fw-bold text-dark" value="0.00" readonly>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label small fw-semibold text-muted">Status</label>
                        <select name="status" class="form-select">
                            <option value="Planned">Planned</option>
                            <option value="In-Progress">In-Progress</option>
                            <option value="Completed">Completed</option>
                            <option value="Cancelled">Cancelled</option>
                        </select>
                    </div>

                    <div class="col-md-12">
                        <label class="form-label small fw-semibold text-muted">Clinical Notes & Diagnosis</label>
                        <textarea name="clinical_notes" class="form-control" rows="3" placeholder="Enter findings, pulp vitality test results, materials used, etc."></textarea>
                    </div>

                    <div class="col-12 mt-4">
                        <button type="submit" class="btn btn-primary px-4 py-2 fw-semibold">
                            <i class="fa-solid fa-check me-1"></i> Save Treatment Plan
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    function autoFillCat(sel) {
        const opt = sel.options[sel.selectedIndex];
        if (opt && opt.value) {
            document.getElementById('tName').value = opt.getAttribute('data-name');
            document.getElementById('tCost').value = opt.getAttribute('data-cost');
            calcNet();
        }
    }

    function calcNet() {
        const cost = parseFloat(document.getElementById('tCost').value) || 0;
        const disc = parseFloat(document.getElementById('tDiscount').value) || 0;
        const net = Math.max(0, cost - disc);
        document.getElementById('tNet').value = net.toFixed(2);
    }
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
