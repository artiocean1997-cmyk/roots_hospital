<?php
// C:\xampp\htdocs\roots_hospital\modules\prescriptions\index.php
$pageTitle = "Prescriptions (Rx)";
require_once __DIR__ . '/../../includes/header.php';

$sql = "SELECT pr.*, p.name as patient_name, p.patient_code, p.phone,
               TRIM(CONCAT_WS(' ', NULLIF(d.title, ''), d.first_name, NULLIF(d.middle_name, ''), d.surname)) as doctor_name
        FROM prescriptions pr 
        LEFT JOIN patients p ON pr.patient_id = p.id 
        LEFT JOIN doctors d ON pr.doctor_id = d.id 
        ORDER BY pr.id DESC";
$result = mysqli_query($conn, $sql);
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h4 class="fw-bold mb-1 text-dark">Prescription Slips (Rx)</h4>
        <p class="text-muted small mb-0">Issue dental medicines, dosages, durations and clinical instructions.</p>
    </div>
    <a href="<?php echo BASE_URL; ?>/prescriptions/create" class="btn btn-primary">
        <i class="fa-solid fa-plus me-1"></i> Write New Prescription
    </a>
</div>

<div class="content-card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr class="small text-muted text-uppercase">
                    <th>Rx Date</th>
                    <th>Patient Name & UID</th>
                    <th>Prescribed Medicines</th>
                    <th>Doctor Advice</th>
                    <th>Next Recall / Visit</th>
                    <th class="text-end">Action</th>
                </tr>
            </thead>
            <tbody>
                <?php if ($result && mysqli_num_rows($result) > 0): ?>
                    <?php while ($row = mysqli_fetch_assoc($result)): ?>
                        <tr>
                            <td>
                                <div class="fw-bold text-dark"><i class="fa-regular fa-calendar text-primary me-1"></i><?php echo date('d M Y', strtotime($row['prescription_date'])); ?></div>
                                <small class="text-muted"><?php echo htmlspecialchars(trim($row['doctor_name'] ?? '') !== '' ? $row['doctor_name'] : 'Doctor'); ?></small>
                            </td>
                            <td>
                                <div class="fw-bold text-dark">
                                    <a href="<?php echo BASE_URL; ?>/patients/view?id=<?php echo $row['patient_id']; ?>" class="text-dark text-decoration-none">
                                        <?php echo htmlspecialchars($row['patient_name'] ?? 'Walk-in'); ?>
                                    </a>
                                </div>
                                <span class="badge bg-light text-muted border small"><?php echo htmlspecialchars(!empty($row['patient_code']) ? $row['patient_code'] : '-'); ?></span>
                            </td>
                            <td style="max-width: 340px;">
                                <div class="small text-truncate fw-semibold text-dark">
                                    <?php echo htmlspecialchars($row['medicines']); ?>
                                </div>
                            </td>
                            <td>
                                <span class="small text-muted"><?php echo htmlspecialchars($row['advice'] ?: 'Follow oral hygiene routine'); ?></span>
                            </td>
                            <td>
                                <?php if (!empty($row['next_visit_date'])): ?>
                                    <span class="badge bg-info-subtle text-info border"><?php echo date('d M Y', strtotime($row['next_visit_date'])); ?></span>
                                <?php else: ?>
                                    <span class="text-muted small">SOS</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end">
                                <a href="<?php echo BASE_URL; ?>/prescriptions/print?id=<?php echo $row['id']; ?>" target="_blank" class="btn btn-sm btn-outline-dark" title="Print BestoSys Rx Slip">
                                    <i class="fa-solid fa-print me-1"></i> Print Rx
                                </a>
                            </td>
                        </tr>
                    <?php endwhile; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="6" class="text-center py-5 text-muted">
                            <i class="fa-solid fa-file-prescription fs-2 d-block mb-2 text-secondary"></i>
                            No prescriptions issued yet. Click "Write New Prescription" to issue one.
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
