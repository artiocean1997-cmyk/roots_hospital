<?php
// C:\xampp\htdocs\roots_hospital\modules\prescriptions\print.php
require_once __DIR__ . '/../../config/db.php';
check_auth();

$id = intval($_GET['id'] ?? 0);
$sql = "SELECT pr.*, p.name as patient_name, p.patient_code, p.age, p.gender, p.phone, p.allergies,
               TRIM(CONCAT_WS(' ', NULLIF(d.title, ''), d.first_name, NULLIF(d.middle_name, ''), d.surname)) as doctor_name,
               d.qualification, d.speciality
        FROM prescriptions pr 
        LEFT JOIN patients p ON pr.patient_id = p.id 
        LEFT JOIN doctors d ON pr.doctor_id = d.id 
        WHERE pr.id = $id LIMIT 1";
$res = mysqli_query($conn, $sql);

if (!$res || mysqli_num_rows($res) === 0) {
    die("Prescription not found.");
}
$rx = mysqli_fetch_assoc($res);

// Fetch clinic profile
$clinicRes = mysqli_query($conn, "SELECT * FROM clinic_settings LIMIT 1");
$clinic = mysqli_fetch_assoc($clinicRes);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Prescription Slip - <?php echo htmlspecialchars($rx['patient_name']); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <style>
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #f8fafc;
            color: #1e293b;
        }
        .rx-page {
            max-width: 800px;
            margin: 2rem auto;
            background: #ffffff;
            padding: 3rem;
            border-radius: 8px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.06);
            border-top: 6px solid #1062fe;
            min-height: 950px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }
        .rx-symbol {
            font-size: 2.8rem;
            font-weight: 900;
            color: #1062fe;
            font-family: serif;
        }
        @media print {
            body { background: #ffffff; }
            .rx-page { margin: 0; box-shadow: none; border-top: 4px solid #1062fe; padding: 2rem; min-height: 0; display: block; }
            .no-print { display: none !important; }
        }
    </style>
</head>
<body>

    <div class="text-center my-3 no-print">
        <button onclick="LetterheadPdf.print('.rx-page', { mode: 'document', printCss: true })" class="btn btn-primary px-4 py-2 fw-semibold">
            <i class="fa-solid fa-print me-2"></i> Print Prescription
        </button>
        <a href="<?php echo BASE_URL; ?>/prescriptions" class="btn btn-outline-secondary px-3 py-2 ms-2">Back to Prescriptions</a>
    </div>

    <div class="rx-page">
        <div>
            <!-- Letterhead Header -->
            <div class="d-flex justify-content-between align-items-center border-bottom pb-4 mb-3">
                <div class="lh-hide-with-letterhead">
                    <h3 class="fw-bold text-primary mb-1"><?php echo htmlspecialchars($clinic['clinic_name'] ?? 'Root Dental Hospital'); ?></h3>
                    <div class="text-muted small fw-semibold"><?php echo htmlspecialchars($clinic['tagline'] ?? 'Advanced Dental Care & Aesthetics'); ?></div>
                    <div class="small text-secondary mt-1">
                        <i class="fa-solid fa-location-dot me-1"></i> <?php echo htmlspecialchars($clinic['address'] ?? 'Kalawad Road, Rajkot'); ?><br>
                        <i class="fa-solid fa-phone me-1"></i> <?php echo htmlspecialchars($clinic['phone'] ?? '+91 98765 43210'); ?> | 
                        <i class="fa-solid fa-envelope me-1"></i> <?php echo htmlspecialchars($clinic['email'] ?? 'Rootsdentalrajkot@gmail.com'); ?>
                    </div>
                </div>
                <div class="text-end ms-auto">
                    <h5 class="fw-bold text-dark mb-0"><?php echo htmlspecialchars(trim($rx['doctor_name'] ?? '') !== '' ? $rx['doctor_name'] : 'Doctor'); ?></h5>
                    <div class="text-muted small"><?php echo htmlspecialchars($rx['qualification'] ?? 'BDS, MDS'); ?></div>
                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle"><?php echo htmlspecialchars($rx['speciality'] ?? 'Consultant Dentist & Implantologist'); ?></span>
                </div>
            </div>

            <!-- Patient Demographic Info Bar -->
            <div class="bg-light p-3 rounded mb-4 border">
                <div class="row g-2 small">
                    <div class="col-4">
                        <span class="text-muted">Patient Name:</span><br>
                        <strong class="text-dark fs-6"><?php echo htmlspecialchars($rx['patient_name']); ?></strong>
                    </div>
                    <div class="col-3">
                        <span class="text-muted">Patient Code:</span><br>
                        <strong class="text-primary"><?php echo htmlspecialchars(!empty($rx['patient_code']) ? $rx['patient_code'] : '-'); ?></strong>
                    </div>
                    <div class="col-2">
                        <span class="text-muted">Age / Sex:</span><br>
                        <strong><?php echo $rx['age'] ?? '-'; ?> Y / <?php echo $rx['gender']; ?></strong>
                    </div>
                    <div class="col-3 text-end">
                        <span class="text-muted">Date:</span><br>
                        <strong><?php echo date('d M Y', strtotime($rx['prescription_date'])); ?></strong>
                    </div>
                    <?php if (!empty($rx['allergies'])): ?>
                        <div class="col-12 mt-2 pt-2 border-top">
                            <span class="badge bg-danger me-1">Allergy Alert:</span>
                            <span class="text-danger fw-semibold"><?php echo htmlspecialchars($rx['allergies']); ?></span>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Rx Symbol & Medicines List -->
            <div class="rx-symbol mb-2">℞</div>

            <div class="ps-3 mb-4" style="line-height: 1.8; font-size: 1.05rem;">
                <?php echo nl2br(htmlspecialchars($rx['medicines'])); ?>
            </div>

            <!-- Advice Section -->
            <?php if (!empty($rx['advice'])): ?>
                <div class="border-top pt-3 mt-4">
                    <h6 class="fw-bold text-dark mb-1 small text-uppercase"><i class="fa-solid fa-circle-info text-primary me-1"></i> Special Instructions / Advice:</h6>
                    <p class="text-muted small mb-0"><?php echo nl2br(htmlspecialchars($rx['advice'])); ?></p>
                </div>
            <?php endif; ?>

            <!-- Next Review -->
            <?php if (!empty($rx['next_visit_date'])): ?>
                <div class="mt-3">
                    <span class="small fw-bold text-dark">Next Review Visit:</span> 
                    <span class="badge bg-info-subtle text-info border"><?php echo date('d F Y (l)', strtotime($rx['next_visit_date'])); ?></span>
                </div>
            <?php endif; ?>
        </div>

        <!-- Footer Signature -->
        <div class="border-top pt-4 mt-5">
            <div class="d-flex justify-content-between align-items-end">
                <div class="small text-muted">
                    Root Dental Hospital • Generated on <?php echo date('d M Y, h:i A'); ?><br>
                    <span class="fst-italic">Wishing you a healthy, pain-free smile!</span>
                </div>
                <div class="text-center" style="min-width: 200px;">
                    <div class="border-bottom pb-4 mb-1"></div>
                    <strong class="d-block text-dark"><?php echo htmlspecialchars($rx['doctor_name'] ?? 'Authorized Doctor'); ?></strong>
                    <small class="text-muted">Doctor's Signature / Seal</small>
                </div>
            </div>
        </div>
    </div>

    <?php require __DIR__ . '/../../includes/letterhead_config.php'; ?>
</body>
</html>
