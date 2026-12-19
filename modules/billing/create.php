<?php
// C:\xampp\htdocs\roots_hospital\modules\billing\create.php
$pageTitle = "Create Dental Invoice";
require_once __DIR__ . '/../../includes/header.php';

$preset_patient_id = intval($_GET['patient_id'] ?? 0);
$error = '';

$patientsRes = mysqli_query($conn, "SELECT id, name, phone, patient_code FROM patients ORDER BY name ASC");
$doctorsList = get_active_doctors($conn);
$catalogRes = mysqli_query($conn, "SELECT t.*, t.default_charges AS cost, COALESCE(tc.name, 'Not Specified') AS category FROM treatments t LEFT JOIN treatment_categories tc ON t.treatment_category_id = tc.id WHERE t.is_active = 1 ORDER BY t.name ASC");

// Generate unique invoice number: INV-YEAR-RAND
$invoice_no = "INV-" . date('Y') . "-" . rand(1001, 9999);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $patient_id = intval($_POST['patient_id'] ?? 0);
    $doctor_id = intval($_POST['doctor_id'] ?? 1);
    $invoice_no = clean_input($conn, $_POST['invoice_no'] ?? $invoice_no);
    $invoice_date = clean_input($conn, $_POST['invoice_date'] ?? date('Y-m-d'));
    $subtotal = floatval($_POST['subtotal'] ?? 0);
    $discount = floatval($_POST['discount'] ?? 0);
    $tax_amount = floatval($_POST['tax_amount'] ?? 0);
    $total_amount = floatval($_POST['total_amount'] ?? 0);
    $paid_amount = floatval($_POST['paid_amount'] ?? 0);
    $due_amount = max(0, $total_amount - $paid_amount);
    $payment_method = clean_input($conn, $_POST['payment_method'] ?? 'Cash');
    $notes = clean_input($conn, $_POST['notes'] ?? '');

    $payment_status = 'Unpaid';
    if ($paid_amount >= $total_amount && $total_amount > 0) {
        $payment_status = 'Paid';
    } elseif ($paid_amount > 0 && $paid_amount < $total_amount) {
        $payment_status = 'Partially Paid';
    }

    if ($patient_id <= 0 || $total_amount <= 0) {
        $error = "Please choose a patient and add valid procedure items to the invoice!";
    } else {
        $sql = "INSERT INTO invoices (invoice_no, patient_id, doctor_id, subtotal, tax_amount, discount, total_amount, paid_amount, due_amount, payment_status, payment_method, invoice_date, notes) 
                VALUES ('$invoice_no', $patient_id, $doctor_id, $subtotal, $tax_amount, $discount, $total_amount, $paid_amount, $due_amount, '$payment_status', '$payment_method', '$invoice_date', '$notes')";

        if (mysqli_query($conn, $sql)) {
            $invoice_id = mysqli_insert_id($conn);

            // Record line items if present
            $items = $_POST['items'] ?? [];
            if (!empty($items) && is_array($items)) {
                foreach ($items as $item) {
                    $desc = clean_input($conn, $item['desc'] ?? '');
                    $tooth = clean_input($conn, $item['tooth'] ?? '');
                    $qty = intval($item['qty'] ?? 1);
                    $price = floatval($item['price'] ?? 0);
                    $itemTotal = $qty * $price;

                    if (!empty($desc) && $price > 0) {
                        mysqli_query($conn, "INSERT INTO invoice_items (invoice_id, item_description, tooth_no, quantity, unit_price, total_price) 
                                             VALUES ($invoice_id, '$desc', '$tooth', $qty, $price, $itemTotal)");
                    }
                }
            }

            // Also record payment entry in payments table if paid_amount > 0
            if ($paid_amount > 0) {
                mysqli_query($conn, "INSERT INTO payments (invoice_id, patient_id, amount, payment_method, payment_date, notes) 
                                     VALUES ($invoice_id, $patient_id, $paid_amount, '$payment_method', '$invoice_date', 'Initial bill payment')");
            }

            set_flash('success', "Invoice <strong>$invoice_no</strong> generated successfully!");
            header("Location: " . BASE_URL . "/billing/print?id=" . $invoice_id);
            exit();
        } else {
            $error = "Database Error: " . mysqli_error($conn);
        }
    }
}
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h4 class="fw-bold mb-1 text-dark">Create Dental Invoice</h4>
        <p class="text-muted small mb-0">Generate itemized procedure bill with tooth numbers, tax and discounts.</p>
    </div>
    <a href="<?php echo BASE_URL; ?>/billing" class="btn btn-outline-secondary">
        <i class="fa-solid fa-arrow-left me-1"></i> Back to Invoices
    </a>
</div>

<?php if (!empty($error)): ?>
    <div class="alert alert-danger py-2 small mb-4">
        <i class="fa-solid fa-circle-exclamation me-2"></i> <?php echo $error; ?>
    </div>
<?php endif; ?>

<form method="POST" action="" id="invoiceForm">
    <div class="row g-4">
        <div class="col-lg-8">
            <div class="content-card p-4">
                <div class="row g-3 mb-4">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold text-muted">Patient <span class="text-danger">*</span></label>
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

                    <div class="col-md-6">
                        <label class="form-label small fw-semibold text-muted">Treating Doctor</label>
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
                        <label class="form-label small fw-semibold text-muted">Invoice Number</label>
                        <input type="text" name="invoice_no" class="form-control fw-bold text-primary" value="<?php echo htmlspecialchars($invoice_no); ?>" required>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label small fw-semibold text-muted">Billing Date</label>
                        <input type="date" name="invoice_date" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
                    </div>
                </div>

                <!-- Line Items Table -->
                <h6 class="fw-bold text-dark border-bottom pb-2 mb-3 d-flex justify-content-between align-items-center">
                    <span><i class="fa-solid fa-list-check text-primary me-2"></i> Billable Procedures & Items</span>
                    <button type="button" class="btn btn-sm btn-outline-primary" onclick="addRow()">
                        <i class="fa-solid fa-plus me-1"></i> Add Row
                    </button>
                </h6>

                <div class="table-responsive mb-3">
                    <table class="table table-bordered align-middle" id="itemsTable">
                        <thead class="table-light small text-muted">
                            <tr>
                                <th style="width: 45%;">Procedure / Item Description</th>
                                <th style="width: 15%;">Tooth #</th>
                                <th style="width: 12%;">Qty</th>
                                <th style="width: 18%;">Unit Price (₹)</th>
                                <th style="width: 10%; text-align: center;">X</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>
                                    <input type="text" name="items[0][desc]" class="form-control form-control-sm" placeholder="e.g. Ultrasonic Scaling / Root Canal" required>
                                </td>
                                <td>
                                    <input type="text" name="items[0][tooth]" class="form-control form-control-sm" placeholder="e.g. 16, 26">
                                </td>
                                <td>
                                    <input type="number" name="items[0][qty]" class="form-control form-control-sm qty-input" value="1" min="1" oninput="calculateTotals()">
                                </td>
                                <td>
                                    <input type="number" step="0.01" name="items[0][price]" class="form-control form-control-sm price-input" value="500.00" oninput="calculateTotals()" required>
                                </td>
                                <td class="text-center">
                                    <button type="button" class="btn btn-sm btn-outline-danger" onclick="removeRow(this)"><i class="fa-solid fa-xmark"></i></button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-semibold text-muted">Notes / Payment Terms</label>
                    <textarea name="notes" class="form-control" rows="2" placeholder="e.g. Balance to be settled in next crown seating appointment."></textarea>
                </div>
            </div>
        </div>

        <!-- Summary & Payment Column -->
        <div class="col-lg-4">
            <div class="content-card p-4">
                <h6 class="fw-bold text-dark border-bottom pb-2 mb-3">
                    <i class="fa-solid fa-receipt text-success me-2"></i> Payment Summary
                </h6>

                <div class="mb-3">
                    <label class="form-label small fw-semibold text-muted">Subtotal (₹)</label>
                    <input type="number" step="0.01" name="subtotal" id="subtotalInput" class="form-control bg-light fw-bold" value="500.00" readonly>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-semibold text-muted">Discount (₹)</label>
                    <input type="number" step="0.01" name="discount" id="discountInput" class="form-control" value="0.00" oninput="calculateTotals()">
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-semibold text-muted">Tax / GST (₹)</label>
                    <input type="number" step="0.01" name="tax_amount" id="taxInput" class="form-control" value="0.00" oninput="calculateTotals()">
                </div>

                <div class="mb-3 p-3 bg-light rounded border">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="text-dark fw-bold">Grand Total:</span>
                        <h4 class="fw-bold text-primary mb-0" id="grandTotalDisplay">₹500.00</h4>
                    </div>
                    <input type="hidden" name="total_amount" id="totalAmountInput" value="500.00">
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-semibold text-muted">Amount Paid Now (₹)</label>
                    <input type="number" step="0.01" name="paid_amount" id="paidInput" class="form-control fw-bold text-success" value="500.00" oninput="calculateDue()">
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-semibold text-muted">Balance Due (₹)</label>
                    <input type="text" id="dueDisplay" class="form-control bg-light fw-bold text-danger" value="0.00" readonly>
                </div>

                <div class="mb-4">
                    <label class="form-label small fw-semibold text-muted">Payment Mode</label>
                    <select name="payment_method" class="form-select">
                        <option value="Cash">Cash</option>
                        <option value="UPI / QR">UPI / QR (Google Pay, PhonePe, Paytm)</option>
                        <option value="Card">Debit / Credit Card</option>
                        <option value="Net Banking">Net Banking</option>
                        <option value="Cheque">Cheque</option>
                    </select>
                </div>

                <button type="submit" class="btn btn-primary w-100 py-2 fw-semibold">
                    <i class="fa-solid fa-file-invoice me-1"></i> Save & Generate Bill
                </button>
            </div>
        </div>
    </div>
</form>

<script>
    let rowIndex = 1;

    function addRow() {
        const table = document.getElementById('itemsTable').getElementsByTagName('tbody')[0];
        const row = table.insertRow();
        row.innerHTML = `
            <td>
                <input type="text" name="items[${rowIndex}][desc]" class="form-control form-control-sm" placeholder="Procedure or medicine name" required>
            </td>
            <td>
                <input type="text" name="items[${rowIndex}][tooth]" class="form-control form-control-sm" placeholder="Tooth #">
            </td>
            <td>
                <input type="number" name="items[${rowIndex}][qty]" class="form-control form-control-sm qty-input" value="1" min="1" oninput="calculateTotals()">
            </td>
            <td>
                <input type="number" step="0.01" name="items[${rowIndex}][price]" class="form-control form-control-sm price-input" value="0.00" oninput="calculateTotals()" required>
            </td>
            <td class="text-center">
                <button type="button" class="btn btn-sm btn-outline-danger" onclick="removeRow(this)"><i class="fa-solid fa-xmark"></i></button>
            </td>
        `;
        rowIndex++;
    }

    function removeRow(btn) {
        const row = btn.closest('tr');
        const tbody = row.closest('tbody');
        if (tbody.rows.length > 1) {
            row.remove();
            calculateTotals();
        } else {
            alert("At least one line item is required.");
        }
    }

    function calculateTotals() {
        let subtotal = 0;
        const rows = document.querySelectorAll('#itemsTable tbody tr');
        rows.forEach(r => {
            const qty = parseFloat(r.querySelector('.qty-input').value) || 0;
            const price = parseFloat(r.querySelector('.price-input').value) || 0;
            subtotal += (qty * price);
        });

        const discount = parseFloat(document.getElementById('discountInput').value) || 0;
        const tax = parseFloat(document.getElementById('taxInput').value) || 0;
        const grandTotal = Math.max(0, subtotal - discount + tax);

        document.getElementById('subtotalInput').value = subtotal.toFixed(2);
        document.getElementById('totalAmountInput').value = grandTotal.toFixed(2);
        document.getElementById('grandTotalDisplay').innerText = '₹' + grandTotal.toFixed(2);

        calculateDue();
    }

    function calculateDue() {
        const total = parseFloat(document.getElementById('totalAmountInput').value) || 0;
        const paid = parseFloat(document.getElementById('paidInput').value) || 0;
        const due = Math.max(0, total - paid);
        document.getElementById('dueDisplay').value = due.toFixed(2);
    }
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
