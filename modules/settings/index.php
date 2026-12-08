<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\index.php
require_once __DIR__ . '/../../config/db.php';
header("Location: " . BASE_URL . "/index.php");
exit();
check_admin();

$res = mysqli_query($conn, "SELECT * FROM clinic_settings LIMIT 1");
$clinic = mysqli_fetch_assoc($res);

$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $clinic_name = clean_input($conn, $_POST['clinic_name'] ?? '');
    $tagline = clean_input($conn, $_POST['tagline'] ?? '');
    $address = clean_input($conn, $_POST['address'] ?? '');
    $phone = clean_input($conn, $_POST['phone'] ?? '');
    $email = clean_input($conn, $_POST['email'] ?? '');
    $tax_percent = floatval($_POST['tax_percent'] ?? 0);

    $sql = "UPDATE clinic_settings SET 
            clinic_name = '$clinic_name', 
            tagline = '$tagline', 
            address = '$address', 
            phone = '$phone', 
            email = '$email', 
            tax_percent = $tax_percent 
            WHERE id = " . ($clinic['id'] ?? 1);

    if (mysqli_query($conn, $sql)) {
        $msg = "Clinic information updated successfully!";
        // Refresh
        $res = mysqli_query($conn, "SELECT * FROM clinic_settings LIMIT 1");
        $clinic = mysqli_fetch_assoc($res);
    } else {
        $err = "Update failed: " . mysqli_error($conn);
    }
}
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h4 class="fw-bold mb-1 text-dark">Clinic Settings & Practice Profile</h4>
        <p class="text-muted small mb-0">Configure clinic branding, invoice headers, receipt letterhead and tax percentages.</p>
    </div>
</div>

<?php if (!empty($msg)): ?>
    <div class="alert alert-success py-2 small mb-4"><?php echo $msg; ?></div>
<?php endif; ?>
<?php if (!empty($err)): ?>
    <div class="alert alert-danger py-2 small mb-4"><?php echo $err; ?></div>
<?php endif; ?>

<div class="row justify-content-center">
    <div class="col-lg-8">
        <div class="content-card p-4">
            <h6 class="fw-bold text-dark border-bottom pb-2 mb-3">
                <i class="fa-solid fa-hospital text-primary me-2"></i> Clinic Header Details
            </h6>
            <form method="POST" action="">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold text-muted">Clinic Name</label>
                        <input type="text" name="clinic_name" class="form-control" value="<?php echo htmlspecialchars($clinic['clinic_name'] ?? ''); ?>" required>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label small fw-semibold text-muted">Tagline / Subheading</label>
                        <input type="text" name="tagline" class="form-control" value="<?php echo htmlspecialchars($clinic['tagline'] ?? ''); ?>">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label small fw-semibold text-muted">Official Phone / Hotline</label>
                        <input type="text" name="phone" class="form-control" value="<?php echo htmlspecialchars($clinic['phone'] ?? ''); ?>">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label small fw-semibold text-muted">Official Email</label>
                        <input type="email" name="email" class="form-control" value="<?php echo htmlspecialchars($clinic['email'] ?? ''); ?>">
                    </div>

                    <div class="col-md-12">
                        <label class="form-label small fw-semibold text-muted">Clinic Physical Address (Printed on Invoices & Rx)</label>
                        <textarea name="address" class="form-control" rows="2"><?php echo htmlspecialchars($clinic['address'] ?? ''); ?></textarea>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label small fw-semibold text-muted">Default GST / Tax Rate (%)</label>
                        <input type="number" step="0.01" name="tax_percent" class="form-control" value="<?php echo htmlspecialchars($clinic['tax_percent'] ?? 0); ?>">
                    </div>

                    <div class="col-12 mt-4">
                        <button type="submit" class="btn btn-primary px-4 py-2 fw-semibold">
                            <i class="fa-solid fa-save me-1"></i> Save Settings
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
