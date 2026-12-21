<?php
// C:\xampp\htdocs\roots_hospital\modules\billing\index.php
$pageTitle = "Invoices & Billing";
require_once __DIR__ . '/../../includes/header.php';

$filter_status = isset($_GET['status']) ? clean_input($conn, $_GET['status']) : '';
$where = "";
if (!empty($filter_status)) {
    $where = "WHERE inv.payment_status = '$filter_status'";
}

$sql = "SELECT inv.*, p.name as patient_name, p.patient_code, p.phone as patient_phone 
        FROM invoices inv 
        LEFT JOIN patients p ON inv.patient_id = p.id 
        $where 
        ORDER BY inv.id DESC";
$result = mysqli_query($conn, $sql);
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h4 class="fw-bold mb-1 text-dark">Invoices & Patient Billing</h4>
        <p class="text-muted small mb-0">Manage dental invoices, receipts, payment modes (UPI, Cash, Card) and dues.</p>
    </div>
    <a href="<?php echo BASE_URL; ?>/billing/create" class="btn btn-primary">
        <i class="fa-solid fa-plus me-1"></i> Create New Invoice
    </a>
</div>

<!-- Tabs Filter -->
<div class="d-flex justify-content-between align-items-center mb-3">
    <div class="btn-group btn-group-sm">
        <a href="<?php echo BASE_URL; ?>/billing" class="btn btn-outline-primary <?php echo empty($filter_status) ? 'active' : ''; ?>">All Invoices</a>
        <a href="<?php echo BASE_URL; ?>/billing?status=Paid" class="btn btn-outline-primary <?php echo ($filter_status == 'Paid') ? 'active' : ''; ?>">Paid</a>
        <a href="<?php echo BASE_URL; ?>/billing?status=Partially Paid" class="btn btn-outline-primary <?php echo ($filter_status == 'Partially Paid') ? 'active' : ''; ?>">Partially Paid</a>
        <a href="<?php echo BASE_URL; ?>/billing?status=Pending" class="btn btn-outline-primary <?php echo ($filter_status == 'Pending') ? 'active' : ''; ?>">Pending (Dues)</a>
    </div>
</div>

<div class="content-card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr class="small text-muted text-uppercase">
                    <th>Invoice No</th>
                    <th>Date</th>
                    <th>Patient Name & Contact</th>
                    <th>Gross Total</th>
                    <th>Paid Amount</th>
                    <th>Due Balance</th>
                    <th>Payment Status</th>
                    <th>Mode</th>
                    <th class="text-end">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($result && mysqli_num_rows($result) > 0): ?>
                    <?php while ($row = mysqli_fetch_assoc($result)): ?>
                        <tr>
                            <td>
                                <div class="fw-bold text-primary"><?php echo htmlspecialchars($row['invoice_no']); ?></div>
                            </td>
                            <td>
                                <div class="small fw-semibold"><?php echo date('d M Y', strtotime($row['invoice_date'])); ?></div>
                            </td>
                            <td>
                                <div class="fw-bold text-dark">
                                    <a href="<?php echo BASE_URL; ?>/patients/view?id=<?php echo $row['patient_id']; ?>" class="text-dark text-decoration-none">
                                        <?php echo htmlspecialchars($row['patient_name'] ?? 'Walk-in'); ?>
                                    </a>
                                </div>
                                <span class="badge bg-light text-muted border small"><?php echo htmlspecialchars(!empty($row['patient_code']) ? $row['patient_code'] : '-'); ?></span>
                                <small class="text-muted ms-1"><?php echo htmlspecialchars($row['patient_phone'] ?? ''); ?></small>
                            </td>
                            <td>
                                <span class="fw-bold">₹<?php echo number_format($row['total_amount'], 2); ?></span>
                            </td>
                            <td>
                                <span class="text-success fw-bold">₹<?php echo number_format($row['paid_amount'], 2); ?></span>
                            </td>
                            <td>
                                <?php if ($row['due_amount'] > 0): ?>
                                    <span class="text-danger fw-bold">₹<?php echo number_format($row['due_amount'], 2); ?></span>
                                <?php else: ?>
                                    <span class="badge bg-success-subtle text-success">Cleared</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php 
                                $badge = 'bg-danger';
                                if ($row['payment_status'] == 'Paid') $badge = 'bg-success';
                                if ($row['payment_status'] == 'Partially Paid') $badge = 'bg-warning text-dark';
                                ?>
                                <span class="badge <?php echo $badge; ?> badge-status"><?php echo $row['payment_status']; ?></span>
                            </td>
                            <td>
                                <span class="badge bg-light text-dark border small"><?php echo $row['payment_method']; ?></span>
                            </td>
                            <td class="text-end">
                                <div class="btn-group btn-group-sm">
                                    <a href="<?php echo BASE_URL; ?>/billing/print?id=<?php echo $row['id']; ?>" target="_blank" class="btn btn-outline-dark" title="Print Invoice Receipt">
                                        <i class="fa-solid fa-print"></i>
                                    </a>
                                    <a href="<?php echo BASE_URL; ?>/billing/print?id=<?php echo $row['id']; ?>" class="btn btn-outline-secondary" title="Receive Payment / Edit">
                                        <i class="fa-solid fa-indian-rupee-sign"></i> Pay
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="9" class="text-center py-5 text-muted">No invoices found.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
