<?php
// C:\xampp\htdocs\roots_hospital\modules\reports\index.php
$pageTitle = "Financial & Practice Reports";
require_once __DIR__ . '/../../includes/header.php';

// Quick Revenue metrics
$totalInvoicedRes = mysqli_query($conn, "SELECT SUM(total_amount) as total, SUM(paid_amount) as paid, SUM(due_amount) as due FROM invoices");
$metrics = mysqli_fetch_assoc($totalInvoicedRes);

// Total patients count
$patientCountRes = mysqli_query($conn, "SELECT COUNT(*) as cnt FROM patients");
$totalPatients = mysqli_fetch_assoc($patientCountRes)['cnt'] ?? 0;

// Total appointments count
$appCountRes = mysqli_query($conn, "SELECT COUNT(*) as cnt FROM appointments");
$totalApp = mysqli_fetch_assoc($appCountRes)['cnt'] ?? 0;

// Payment mode distribution
$paymentModeRes = mysqli_query($conn, "SELECT payment_method, SUM(paid_amount) as total FROM invoices GROUP BY payment_method");

// Treatment procedure popularity
$treatmentPopRes = mysqli_query($conn, "SELECT treatment_name, COUNT(*) as cnt, SUM(final_amount) as total_rev FROM patient_treatments GROUP BY treatment_name ORDER BY cnt DESC LIMIT 8");
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h4 class="fw-bold mb-1 text-dark">Practice Analytics & Revenue Reports</h4>
        <p class="text-muted small mb-0">Financial metrics, treatment distributions and collection statistics.</p>
    </div>
    <button onclick="LetterheadPdf.print('#reportsSummaryPrint', { mode: 'document', title: 'Practice Analytics & Revenue Reports' })" class="btn btn-outline-dark no-print">
        <i class="fa-solid fa-print me-1"></i> Print Summary
    </button>
</div>

<div id="reportsSummaryPrint">
<!-- Stat Cards -->
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card">
            <span class="text-muted small fw-semibold text-uppercase">Billed Invoices</span>
            <h3 class="fw-bold my-1 text-dark">₹<?php echo number_format($metrics['total'] ?? 0, 2); ?></h3>
            <span class="text-muted small">Total gross turnover</span>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card">
            <span class="text-muted small fw-semibold text-uppercase">Cash & Bank Collection</span>
            <h3 class="fw-bold my-1 text-success">₹<?php echo number_format($metrics['paid'] ?? 0, 2); ?></h3>
            <span class="text-success small"><i class="fa-solid fa-check me-1"></i> Realized Revenue</span>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card">
            <span class="text-muted small fw-semibold text-uppercase">Pending Patient Dues</span>
            <h3 class="fw-bold my-1 text-danger">₹<?php echo number_format($metrics['due'] ?? 0, 2); ?></h3>
            <span class="text-danger small"><i class="fa-solid fa-clock me-1"></i> Outstanding Balance</span>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="stat-card">
            <span class="text-muted small fw-semibold text-uppercase">Total Footfall</span>
            <h3 class="fw-bold my-1 text-primary"><?php echo number_format($totalPatients); ?></h3>
            <span class="text-muted small"><?php echo $totalApp; ?> Appointments handled</span>
        </div>
    </div>
</div>

<div class="row g-4">
    <!-- Procedure Popularity -->
    <div class="col-lg-7">
        <div class="content-card">
            <div class="content-card-header">
                <h6 class="fw-bold mb-0"><i class="fa-solid fa-teeth-open text-primary me-2"></i> High Volume Dental Procedures</h6>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light small text-uppercase text-muted">
                        <tr>
                            <th>Procedure Name</th>
                            <th class="text-center">Procedures Done</th>
                            <th class="text-end">Revenue Generated</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($treatmentPopRes && mysqli_num_rows($treatmentPopRes) > 0): ?>
                            <?php while ($tp = mysqli_fetch_assoc($treatmentPopRes)): ?>
                                <tr>
                                    <td class="fw-semibold text-dark"><?php echo htmlspecialchars($tp['treatment_name']); ?></td>
                                    <td class="text-center"><span class="badge bg-primary-subtle text-primary"><?php echo $tp['cnt']; ?> Cases</span></td>
                                    <td class="text-end fw-bold text-success">₹<?php echo number_format($tp['total_rev'], 2); ?></td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="3" class="text-center py-4 text-muted">No procedure analytics available yet.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Payment Collection Breakdown -->
    <div class="col-lg-5">
        <div class="content-card">
            <div class="content-card-header">
                <h6 class="fw-bold mb-0"><i class="fa-solid fa-wallet text-success me-2"></i> Payment Mode Breakdown</h6>
            </div>
            <div class="p-3">
                <div class="list-group list-group-flush">
                    <?php if ($paymentModeRes && mysqli_num_rows($paymentModeRes) > 0): ?>
                        <?php while ($pm = mysqli_fetch_assoc($paymentModeRes)): ?>
                            <div class="list-group-item d-flex justify-content-between align-items-center px-0 py-3">
                                <div>
                                    <strong class="text-dark"><?php echo htmlspecialchars($pm['payment_method']); ?></strong>
                                </div>
                                <span class="fw-bold fs-6 text-primary">₹<?php echo number_format($pm['total'], 2); ?></span>
                            </div>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <div class="text-center py-4 text-muted">No payments logged yet.</div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
