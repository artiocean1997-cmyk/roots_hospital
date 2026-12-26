<?php
// C:\xampp\htdocs\roots_hospital\modules\billing\print.php
require_once __DIR__ . '/../../config/db.php';
check_auth();

$id = intval($_GET['id'] ?? 0);
$sql = "SELECT inv.*, p.name as patient_name, p.patient_code, p.phone as patient_phone, p.address as patient_address,
               TRIM(CONCAT_WS(' ', NULLIF(d.title, ''), d.first_name, NULLIF(d.middle_name, ''), d.surname)) as doctor_name
        FROM invoices inv 
        LEFT JOIN patients p ON inv.patient_id = p.id 
        LEFT JOIN doctors d ON inv.doctor_id = d.id 
        WHERE inv.id = $id LIMIT 1";
$res = mysqli_query($conn, $sql);

if (!$res || mysqli_num_rows($res) === 0) {
    die("Invoice not found.");
}
$inv = mysqli_fetch_assoc($res);

// Fetch items
$itemsRes = mysqli_query($conn, "SELECT * FROM invoice_items WHERE invoice_id = $id");

// Fetch clinic info
$clinicRes = mysqli_query($conn, "SELECT * FROM clinic_settings LIMIT 1");
$clinic = mysqli_fetch_assoc($clinicRes);
$clinicPrimaryColor = $clinic['primary_color'] ?? '#05004e';
$clinicSecondaryColor = $clinic['secondary_color'] ?? '#0d6efd';
if (!preg_match('/^#[0-9a-fA-F]{6}$/', $clinicPrimaryColor)) {
    $clinicPrimaryColor = '#05004e';
}
if (!preg_match('/^#[0-9a-fA-F]{6}$/', $clinicSecondaryColor)) {
    $clinicSecondaryColor = '#0d6efd';
}
?>
<!DOCTYPE html>
<html lang="en" style="--theme-primary: <?php echo htmlspecialchars($clinicPrimaryColor, ENT_QUOTES, 'UTF-8'); ?>; --theme-secondary: <?php echo htmlspecialchars($clinicSecondaryColor, ENT_QUOTES, 'UTF-8'); ?>;">
<head>
    <meta charset="UTF-8">
    <title>Invoice - <?php echo htmlspecialchars($inv['invoice_no']); ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <style>
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #f8fafc;
            color: #1e293b;
        }
        .invoice-print-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 20px;
            padding-bottom: 1rem;
            margin-bottom: 1rem;
            border-bottom: 1px solid #e2e8f0;
        }
        .invoice-print-clinic { text-align: right; }
        .invoice-card {
            max-width: 820px;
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
        @media print {
            @page { size: A4; margin: 0 10mm; }
            html, body {
                background: #ffffff !important;
                margin: 0 !important;
                padding: 0 !important;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }
            .invoice-card {
                width: 100%;
                max-width: none;
                min-height: 0;
                margin: 0;
                padding: 10mm 0 5px;
                border: 0;
                border-radius: 0;
                box-shadow: none;
                display: block;
                font-family: 'Open Sans', Arial, sans-serif;
                color: #1e293b;
            }
            .no-print { display: none !important; }
            .invoice-print-header {
                display: flex;
                justify-content: space-between;
                align-items: flex-start;
                gap: 16px;
                padding-bottom: 10px;
                margin-bottom: 12px;
                border-bottom: 1px solid #555;
            }
            .invoice-print-clinic {
                text-align: right;
                color: var(--theme-primary);
            }
            .invoice-print-clinic h3,
            .invoice-print-document h4 {
                color: var(--theme-primary) !important;
            }
            .invoice-print-document { text-align: left; }
            .invoice-print-document h4 {
                font-size: 15px;
                margin-top: 8px;
            }
            .invoice-print-clinic h3 {
                font-size: 16px;
            }
            .invoice-card .small,
            .invoice-card .small strong {
                font-size: 10px;
            }
            .invoice-card .row.g-3 {
                margin: 0 0 12px;
                --bs-gutter-x: 12px;
            }
            .invoice-card .row.g-3 > div {
                width: 50%;
            }
            .invoice-card .p-3.bg-light {
                padding: 0 !important;
                background: transparent !important;
                border: 0 !important;
                border-radius: 0 !important;
            }
            .invoice-card .text-uppercase {
                color: var(--theme-primary);
            }
            .invoice-card .table {
                font-size: 10px;
                margin-bottom: 14px;
            }
            .invoice-card .table th,
            .invoice-card .table td {
                padding: 6px 5px;
                vertical-align: middle;
            }
            .invoice-card .table-bordered > :not(caption) > * > * {
                border-left: 0;
                border-right: 0;
                border-color: #777;
            }
            .invoice-card .table thead th {
                font-weight: 600;
                white-space: nowrap;
            }
            .invoice-card .table-borderless td {
                padding: 3px 5px;
            }
            .invoice-card .border-top.pt-4.mt-5 {
                margin-top: 12px !important;
                padding-top: 10px !important;
            }
            .invoice-card .border-top.pt-4.mt-5 .border-bottom {
                padding-bottom: 10px !important;
            }
            .text-primary { color: var(--theme-primary) !important; }
            .text-secondary { color: var(--theme-secondary) !important; }
            .table { --bs-table-border-color: #777; }
            .table thead th {
                color: var(--theme-primary);
                background-color: #ffffff !important;
                border-bottom: 1px solid #555;
            }
            .invoice-card .bg-light { background: #f8fafc !important; }
            .invoice-card .border { border-color: #dbe2ea !important; }
        }
    </style>
</head>
<body>

    <div class="text-center my-3 no-print">
        <button onclick="printInvoice()" class="btn btn-primary px-4 py-2 fw-semibold">
            <i class="fa-solid fa-print me-2"></i> Print Invoice
        </button>
        <a href="<?php echo BASE_URL; ?>/billing" class="btn btn-outline-secondary px-3 py-2 ms-2">Back to Invoices</a>
    </div>

    <div class="invoice-card">
        <div>
            <div class="invoice-print-header">
                <div class="invoice-print-document">
                    <div class="small">Patient: <strong class="text-primary"><?php echo htmlspecialchars($inv['patient_name']); ?></strong><?php if (!empty($inv['patient_code'])): ?> (<strong class="text-primary"><?php echo htmlspecialchars($inv['patient_code']); ?></strong>)<?php endif; ?></div>
                    <h4 class="fw-bold text-uppercase mb-1">Receipt</h4>
                    <div class="small text-muted">Invoice #: <?php echo htmlspecialchars($inv['invoice_no']); ?> &nbsp; | &nbsp; Date: <?php echo date('d M Y', strtotime($inv['invoice_date'])); ?></div>
                </div>
                <div class="invoice-print-clinic">
                    <h3 class="fw-bold mb-1"><?php echo htmlspecialchars($clinic['clinic_name'] ?? 'Root Dental Hospital'); ?></h3>
                    <div class="small"><?php echo htmlspecialchars($clinic['phone'] ?? '+91 98765 43210'); ?></div>
                </div>
            </div>

            <!-- Patient and Bill To Info -->
            <div class="row g-3 mb-4">
                <div class="col-6">
                    <div class="p-3 bg-light rounded border h-100">
                        <span class="text-muted small text-uppercase fw-bold d-block mb-1">Patient Details</span>
                        <div class="small text-muted">
                            <strong>Patient Code:</strong> <?php echo htmlspecialchars(!empty($inv['patient_code']) ? $inv['patient_code'] : '-'); ?><br>
                            <strong>Phone:</strong> <?php echo htmlspecialchars($inv['patient_phone']); ?><br>
                            <?php if (!empty($inv['patient_address'])): ?>
                                <strong>Address:</strong> <?php echo htmlspecialchars($inv['patient_address']); ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="col-6">
                    <div class="p-3 bg-light rounded border h-100">
                        <span class="text-muted small text-uppercase fw-bold d-block mb-1">Payment Details</span>
                        <div class="small">
                            <strong>Treating Doctor:</strong> <?php echo htmlspecialchars(trim($inv['doctor_name'] ?? '') !== '' ? $inv['doctor_name'] : 'Doctor'); ?><br>
                            <strong>Payment Mode:</strong> <?php echo htmlspecialchars($inv['payment_method']); ?><br>
                            <strong>Status:</strong> <?php echo htmlspecialchars($inv['payment_status']); ?>
                        </div>
                    </div>
                </div>
            </div>

            <h5 class="fw-bold text-uppercase text-primary mb-2">Receipt Details</h5>
            <table class="table table-bordered align-middle mb-4">
                <thead class="table-light small text-uppercase">
                    <tr>
                        <th style="width: 5%;">#</th>
                        <th>Procedure / Item Description</th>
                        <th style="width: 15%;" class="text-center">Tooth #</th>
                        <th style="width: 10%;" class="text-center">Qty</th>
                        <th style="width: 18%;" class="text-end">Unit Price</th>
                        <th style="width: 18%;" class="text-end">Total (₹)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($itemsRes && mysqli_num_rows($itemsRes) > 0): ?>
                        <?php $i = 1; while ($it = mysqli_fetch_assoc($itemsRes)): ?>
                            <tr>
                                <td><?php echo $i++; ?></td>
                                <td class="fw-semibold text-dark"><?php echo htmlspecialchars($it['item_description']); ?></td>
                                <td class="text-center"><?php echo htmlspecialchars($it['tooth_no'] ?: '-'); ?></td>
                                <td class="text-center"><?php echo $it['quantity']; ?></td>
                                <td class="text-end">₹<?php echo number_format($it['unit_price'], 2); ?></td>
                                <td class="text-end fw-bold">₹<?php echo number_format($it['total_price'], 2); ?></td>
                            </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td>1</td>
                            <td class="fw-semibold text-dark">Dental Consultation & Procedure Charges</td>
                            <td class="text-center">-</td>
                            <td class="text-center">1</td>
                            <td class="text-end">₹<?php echo number_format($inv['subtotal'], 2); ?></td>
                            <td class="text-end fw-bold">₹<?php echo number_format($inv['subtotal'], 2); ?></td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>

            <!-- Calculation Totals Block -->
            <div class="row justify-content-end mb-4">
                <div class="col-md-5">
                    <table class="table table-sm table-borderless">
                        <tr>
                            <td class="text-muted">Subtotal:</td>
                            <td class="text-end fw-semibold">₹<?php echo number_format($inv['subtotal'], 2); ?></td>
                        </tr>
                        <?php if ($inv['discount'] > 0): ?>
                            <tr>
                                <td class="text-muted">Discount:</td>
                                <td class="text-end text-success fw-semibold">- ₹<?php echo number_format($inv['discount'], 2); ?></td>
                            </tr>
                        <?php endif; ?>
                        <?php if ($inv['tax_amount'] > 0): ?>
                            <tr>
                                <td class="text-muted">Taxes / GST:</td>
                                <td class="text-end fw-semibold">+ ₹<?php echo number_format($inv['tax_amount'], 2); ?></td>
                            </tr>
                        <?php endif; ?>
                        <tr class="border-top border-bottom">
                            <td class="fw-bold fs-5 text-dark">Grand Total:</td>
                            <td class="text-end fw-bold fs-5 text-primary">₹<?php echo number_format($inv['total_amount'], 2); ?></td>
                        </tr>
                        <tr>
                            <td class="text-success fw-semibold">Paid Amount:</td>
                            <td class="text-end text-success fw-bold">₹<?php echo number_format($inv['paid_amount'], 2); ?></td>
                        </tr>
                        <?php if ($inv['due_amount'] > 0): ?>
                            <tr>
                                <td class="text-danger fw-bold">Due Balance:</td>
                                <td class="text-end text-danger fw-bold">₹<?php echo number_format($inv['due_amount'], 2); ?></td>
                            </tr>
                        <?php endif; ?>
                    </table>
                </div>
            </div>

            <?php if (!empty($inv['notes'])): ?>
                <div class="border rounded p-3 bg-light small mb-4">
                    <strong>Payment Notes:</strong> <?php echo htmlspecialchars($inv['notes']); ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- Footer Signature & Acknowledgement -->
        <div class="border-top pt-4 mt-5">
            <div class="d-flex justify-content-between align-items-end">
                <div class="small text-muted">
                    Thank you for choosing <?php echo htmlspecialchars($clinic['clinic_name'] ?? 'Root Dental Hospital'); ?>!<br>
                    Computer generated tax receipt • Root Dental Hospital EMR
                </div>
                <div class="text-center" style="min-width: 200px;">
                    <div class="border-bottom pb-4 mb-1"></div>
                    <strong class="d-block text-dark"><?php echo htmlspecialchars($clinic['clinic_name'] ?? 'Root Dental Hospital'); ?></strong>
                    <small class="text-muted">Authorized Signatory / Seal</small>
                </div>
            </div>
        </div>
    </div>

    <?php require __DIR__ . '/../../includes/letterhead_config.php'; ?>
    <script>
        const INVOICE_PDF_OPTIONS = { mode: 'document', printCss: true };
        // Also called by the patient profile page, which loads this page in a hidden frame.
        window.buildDocumentPdf = () => LetterheadPdf.build('.invoice-card', INVOICE_PDF_OPTIONS);
        function printInvoice() {
            LetterheadPdf.print('.invoice-card', INVOICE_PDF_OPTIONS);
        }
    </script>
</body>
</html>
