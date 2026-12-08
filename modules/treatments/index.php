<?php
// C:\xampp\htdocs\roots_hospital\modules\treatments\index.php
$pageTitle = "Dental Treatments & Procedures";
require_once __DIR__ . '/../../includes/header.php';

$filter_status = isset($_GET['status']) ? clean_input($conn, $_GET['status']) : '';
$where = "";
if (!empty($filter_status)) {
    $where = "WHERE pt.status = '$filter_status'";
}

$sql = "SELECT pt.*, p.name as patient_name, p.patient_code, p.phone as patient_phone 
        FROM patient_treatments pt 
        LEFT JOIN patients p ON pt.patient_id = p.id 
        $where 
        ORDER BY pt.id DESC";
$result = mysqli_query($conn, $sql);

// Fetch catalog list for quick reference
$catalogRes = mysqli_query($conn, "SELECT * FROM treatment_catalog WHERE status = 'active' ORDER BY category, name ASC");
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h4 class="fw-bold mb-1 text-dark">Dental Treatments & Clinical Procedures</h4>
        <p class="text-muted small mb-0">Track active root canals, implants, crowns, extractions and planned restorations.</p>
    </div>
    <div class="d-flex gap-2">
        <a href="<?php echo BASE_URL; ?>/treatments/chart" class="btn btn-outline-info">
            <i class="fa-solid fa-tooth me-1"></i> Interactive Dental Chart
        </a>
        <a href="<?php echo BASE_URL; ?>/treatments/create" class="btn btn-primary">
            <i class="fa-solid fa-plus me-1"></i> Plan Treatment
        </a>
    </div>
</div>

<!-- Tabs / Filter -->
<div class="d-flex justify-content-between align-items-center mb-3">
    <div class="btn-group btn-group-sm">
        <a href="<?php echo BASE_URL; ?>/treatments" class="btn btn-outline-primary <?php echo empty($filter_status) ? 'active' : ''; ?>">All Treatments</a>
        <a href="<?php echo BASE_URL; ?>/treatments?status=Planned" class="btn btn-outline-primary <?php echo ($filter_status == 'Planned') ? 'active' : ''; ?>">Planned</a>
        <a href="<?php echo BASE_URL; ?>/treatments?status=In-Progress" class="btn btn-outline-primary <?php echo ($filter_status == 'In-Progress') ? 'active' : ''; ?>">In-Progress</a>
        <a href="<?php echo BASE_URL; ?>/treatments?status=Completed" class="btn btn-outline-primary <?php echo ($filter_status == 'Completed') ? 'active' : ''; ?>">Completed</a>
    </div>
</div>

<div class="row g-4">
    <div class="col-lg-8">
        <div class="content-card">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr class="small text-muted text-uppercase">
                            <th>Patient</th>
                            <th>Treatment / Procedure</th>
                            <th>Tooth #</th>
                            <th>Cost / Disc</th>
                            <th>Net Due</th>
                            <th>Status</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($result && mysqli_num_rows($result) > 0): ?>
                            <?php while ($row = mysqli_fetch_assoc($result)): ?>
                                <tr>
                                    <td>
                                        <div class="fw-bold text-dark">
                                            <a href="<?php echo BASE_URL; ?>/patients/view?id=<?php echo $row['patient_id']; ?>" class="text-dark text-decoration-none">
                                                <?php echo htmlspecialchars($row['patient_name'] ?? 'Walk-in'); ?>
                                            </a>
                                        </div>
                                        <small class="badge bg-light text-muted border"><?php echo htmlspecialchars(!empty($row['patient_code']) ? $row['patient_code'] : '-'); ?></small>
                                    </td>
                                    <td>
                                        <div class="fw-bold text-dark"><?php echo htmlspecialchars($row['treatment_name']); ?></div>
                                        <small class="text-muted"><?php echo htmlspecialchars($row['clinical_notes'] ?: '-'); ?></small>
                                    </td>
                                    <td>
                                        <?php if (!empty($row['tooth_numbers'])): ?>
                                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle fw-semibold">
                                                Tooth #<?php echo htmlspecialchars($row['tooth_numbers']); ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="text-muted small">Full Mouth</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div>₹<?php echo number_format($row['cost'], 2); ?></div>
                                        <?php if ($row['discount'] > 0): ?>
                                            <small class="text-success">-₹<?php echo number_format($row['discount'], 2); ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="fw-bold text-dark">₹<?php echo number_format($row['final_amount'], 2); ?></span>
                                    </td>
                                    <td>
                                        <?php 
                                        $tBadge = 'bg-secondary';
                                        if ($row['status'] == 'Planned') $tBadge = 'bg-warning text-dark';
                                        if ($row['status'] == 'In-Progress') $tBadge = 'bg-info text-dark';
                                        if ($row['status'] == 'Completed') $tBadge = 'bg-success';
                                        if ($row['status'] == 'Cancelled') $tBadge = 'bg-danger';
                                        ?>
                                        <span class="badge <?php echo $tBadge; ?> badge-status"><?php echo $row['status']; ?></span>
                                    </td>
                                    <td class="text-end">
                                        <a href="<?php echo BASE_URL; ?>/treatments/edit?id=<?php echo $row['id']; ?>" class="btn btn-sm btn-light border" title="Update Treatment">
                                            <i class="fa-regular fa-pen-to-square"></i>
                                        </a>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="7" class="text-center py-4 text-muted">No treatments recorded for this filter.</td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Treatment Tariff / Catalog Reference -->
    <div class="col-lg-4">
        <div class="content-card">
            <div class="content-card-header">
                <h6 class="fw-bold mb-0"><i class="fa-solid fa-list-check text-primary me-2"></i> Standard Dental Tariff</h6>
            </div>
            <div class="list-group list-group-flush" style="max-height: 520px; overflow-y: auto;">
                <?php if ($catalogRes): ?>
                    <?php while ($cat = mysqli_fetch_assoc($catalogRes)): ?>
                        <div class="list-group-item d-flex justify-content-between align-items-center py-2 px-3">
                            <div>
                                <div class="fw-semibold small text-dark"><?php echo htmlspecialchars($cat['name']); ?></div>
                                <span class="badge bg-light text-secondary border" style="font-size: 0.7rem;"><?php echo htmlspecialchars($cat['category']); ?> • <?php echo $cat['duration_min']; ?> mins</span>
                            </div>
                            <span class="fw-bold text-primary small">₹<?php echo number_format($cat['cost'], 2); ?></span>
                        </div>
                    <?php endwhile; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
