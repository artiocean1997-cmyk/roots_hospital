<?php
// C:\xampp\htdocs\roots_hospital\modules\treatments\edit.php
$pageTitle = "Update Treatment Status";
require_once __DIR__ . '/../../includes/header.php';

$id = intval($_GET['id'] ?? 0);
$res = mysqli_query($conn, "SELECT pt.*, p.name as patient_name, p.patient_code FROM patient_treatments pt LEFT JOIN patients p ON pt.patient_id = p.id WHERE pt.id = $id LIMIT 1");
if (!$res || mysqli_num_rows($res) === 0) {
    set_flash('danger', "Treatment record not found.");
    header("Location: " . BASE_URL . "/treatments");
    exit();
}
$treatment = mysqli_fetch_assoc($res);
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $treatment_name = clean_input($conn, $_POST['treatment_name'] ?? '');
    $tooth_numbers = clean_input($conn, $_POST['tooth_numbers'] ?? '');
    $cost = floatval($_POST['cost'] ?? 0);
    $discount = floatval($_POST['discount'] ?? 0);
    $final_amount = max(0, $cost - $discount);
    $status = clean_input($conn, $_POST['status'] ?? 'Planned');
    $clinical_notes = clean_input($conn, $_POST['clinical_notes'] ?? '');

    $sql = "UPDATE patient_treatments SET 
            treatment_name = '$treatment_name', 
            tooth_numbers = '$tooth_numbers', 
            cost = $cost, 
            discount = $discount, 
            final_amount = $final_amount, 
            status = '$status', 
            clinical_notes = '$clinical_notes' 
            WHERE id = $id";

    if (mysqli_query($conn, $sql)) {
        set_flash('success', "Treatment updated successfully!");
        header("Location: " . BASE_URL . "/patients/view?id=" . $treatment['patient_id']);
        exit();
    } else {
        $error = "Database Error: " . mysqli_error($conn);
    }
}
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h4 class="fw-bold mb-1 text-dark">Update Treatment / Procedure</h4>
        <p class="text-muted small mb-0">Patient: <?php echo htmlspecialchars($treatment['patient_name']); ?><?php echo !empty($treatment['patient_code']) ? ' (' . htmlspecialchars($treatment['patient_code']) . ')' : ''; ?></p>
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
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold text-muted">Patient</label>
                        <input type="text" class="form-control bg-light" value="<?php echo htmlspecialchars($treatment['patient_name'] . (!empty($treatment['patient_code']) ? ' (' . $treatment['patient_code'] . ')' : '')); ?>" readonly>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label small fw-semibold text-muted">Tooth Number(s)</label>
                        <input type="text" name="tooth_numbers" class="form-control" value="<?php echo htmlspecialchars($treatment['tooth_numbers'] ?? ''); ?>">
                    </div>

                    <div class="col-md-12">
                        <label class="form-label small fw-semibold text-muted">Procedure Name <span class="text-danger">*</span></label>
                        <input type="text" name="treatment_name" class="form-control" value="<?php echo htmlspecialchars($treatment['treatment_name']); ?>" required>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label small fw-semibold text-muted">Cost (₹)</label>
                        <input type="number" step="0.01" name="cost" id="tCost" class="form-control" value="<?php echo $treatment['cost']; ?>" oninput="calcNet()" required>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label small fw-semibold text-muted">Discount (₹)</label>
                        <input type="number" step="0.01" name="discount" id="tDiscount" class="form-control" value="<?php echo $treatment['discount']; ?>" oninput="calcNet()">
                    </div>

                    <div class="col-md-4">
                        <label class="form-label small fw-semibold text-muted">Final Amount (₹)</label>
                        <input type="text" id="tNet" class="form-control bg-light fw-bold" value="<?php echo $treatment['final_amount']; ?>" readonly>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label small fw-semibold text-muted">Status</label>
                        <select name="status" class="form-select fw-semibold">
                            <option value="Planned" <?php echo ($treatment['status'] == 'Planned') ? 'selected' : ''; ?>>Planned</option>
                            <option value="In-Progress" <?php echo ($treatment['status'] == 'In-Progress') ? 'selected' : ''; ?>>In-Progress</option>
                            <option value="Completed" <?php echo ($treatment['status'] == 'Completed') ? 'selected' : ''; ?>>Completed</option>
                            <option value="Cancelled" <?php echo ($treatment['status'] == 'Cancelled') ? 'selected' : ''; ?>>Cancelled</option>
                        </select>
                    </div>

                    <div class="col-md-12">
                        <label class="form-label small fw-semibold text-muted">Clinical Notes & Findings</label>
                        <textarea name="clinical_notes" class="form-control" rows="3"><?php echo htmlspecialchars($treatment['clinical_notes'] ?? ''); ?></textarea>
                    </div>

                    <div class="col-12 mt-4">
                        <button type="submit" class="btn btn-primary px-4 py-2 fw-semibold">
                            <i class="fa-solid fa-save me-1"></i> Update Treatment
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    function calcNet() {
        const cost = parseFloat(document.getElementById('tCost').value) || 0;
        const disc = parseFloat(document.getElementById('tDiscount').value) || 0;
        const net = Math.max(0, cost - disc);
        document.getElementById('tNet').value = net.toFixed(2);
    }
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
