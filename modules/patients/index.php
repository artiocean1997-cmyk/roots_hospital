<?php
// C:\xampp\htdocs\roots_hospital\modules\patients\index.php
require_once __DIR__ . '/../../config/db.php';
check_auth();

// Handle Patient Delete AJAX before any HTML output
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_patient') {
    header('Content-Type: application/json');
    $delId = intval($_POST['patient_id'] ?? 0);
    if ($delId > 0) {
        $chkP = mysqli_query($conn, "SELECT registered_at FROM patients WHERE id = $delId LIMIT 1");
        $recDate = ($chkP && $pRow = mysqli_fetch_assoc($chkP)) ? substr($pRow['registered_at'], 0, 10) : date('Y-m-d');
        if (!has_permission('patient', 'delete', $recDate)) {
            echo json_encode(['status' => 'error', 'message' => 'You do not have permission to delete this patient!']);
            exit();
        }

        $delQ = mysqli_query($conn, "DELETE FROM patients WHERE id = $delId");
        if ($delQ) {
            echo json_encode(['status' => 'success', 'message' => 'Patient record deleted successfully!']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Error deleting patient: ' . mysqli_error($conn)]);
        }
        exit();
    }
    echo json_encode(['status' => 'error', 'message' => 'Invalid patient id.']);
    exit();
}

$pageTitle = "Patients";
require_once __DIR__ . '/../../includes/header.php';

if (($_SESSION['user_role'] ?? '') !== 'admin' && !has_permission('patient', 'view')) {
    set_flash('danger', "You do not have permission to view patients!");
    echo '<script>window.location.href = ' . json_encode(BASE_URL . '/dashboard') . ';</script>';
    exit();
}

$search = isset($_GET['search']) ? clean_input($conn, $_GET['search']) : '';
$statusFilter = isset($_GET['status']) ? clean_input($conn, $_GET['status']) : (isset($_GET['tab']) ? ($_GET['tab'] === 'all' ? 'All' : ucfirst($_GET['tab'])) : 'Active');

$where = "WHERE 1=1";
if (!empty($search)) {
    $where .= " AND (p.name LIKE '%$search%' OR p.phone LIKE '%$search%' OR p.patient_code LIKE '%$search%')";
}

if ($statusFilter === 'Active') {
    $where .= " AND (p.is_active = 1 OR p.is_active IS NULL)";
} elseif ($statusFilter === 'Inactive') {
    $where .= " AND p.is_active = 0";
}

$perPage = 10;
$page = max(1, intval($_GET['page'] ?? 1));
$countRes = mysqli_query($conn, "SELECT COUNT(*) AS total FROM patients p $where");
$count = ($countRes && ($cRow = mysqli_fetch_assoc($countRes))) ? intval($cRow['total']) : 0;
$totalPages = max(1, (int)ceil($count / $perPage));
if ($page > $totalPages) {
    $page = $totalPages;
}
$offset = ($page - 1) * $perPage;
require_once __DIR__ . '/../../includes/pagination.php';

// Fetch invoice balances; unbilled completed treatments are added below.
$sql = "SELECT p.*,
        COALESCE(invoice_totals.total_amount, 0) as invoiced_total,
        COALESCE(invoice_totals.paid_amount, 0) as total_paid,
        COALESCE(invoice_totals.due_amount, 0) as invoiced_due
        FROM patients p 
        LEFT JOIN (
            SELECT patient_id, SUM(total_amount) as total_amount,
                   SUM(paid_amount) as paid_amount, SUM(due_amount) as due_amount
            FROM invoices
            GROUP BY patient_id
        ) invoice_totals ON invoice_totals.patient_id = p.id
        $where 
        ORDER BY p.id DESC LIMIT $offset, $perPage";
$result = mysqli_query($conn, $sql);
$patientsList = [];
if ($result) {
    while ($row = mysqli_fetch_assoc($result)) {
        $row['total_amount'] = floatval($row['invoiced_total']);
        $row['paid_amount'] = floatval($row['total_paid']);
        $row['pending_amount'] = floatval($row['invoiced_due']);
        $patientsList[] = $row;
    }
}

// Count completed treatment entries that have not yet been included in an invoice.
if (!empty($patientsList)) {
    $patientIds = array_map(function ($patient) {
        return intval($patient['id']);
    }, $patientsList);
    $patientIdList = implode(',', $patientIds);
    $visitsRes = mysqli_query($conn, "SELECT patient_id, treatment_done, package_details FROM patient_visits WHERE patient_id IN ($patientIdList)");
    if ($visitsRes) {
        $patientIndex = [];
        foreach ($patientsList as $index => $patient) {
            $patientIndex[intval($patient['id'])] = $index;
        }

        while ($visit = mysqli_fetch_assoc($visitsRes)) {
            $patientKey = intval($visit['patient_id']);
            if (!isset($patientIndex[$patientKey])) {
                continue;
            }

            $unbilledAmount = 0.0;
            $doneItems = json_decode($visit['treatment_done'] ?? '[]', true);
            if (is_array($doneItems)) {
                foreach ($doneItems as $item) {
                    if (!is_array($item) || empty($item['treatment_name']) || !empty($item['is_billed'])) {
                        continue;
                    }
                    $unbilledAmount += floatval($item['total'] ?? $item['charges'] ?? 0);
                }
            }

            $packageBlocks = json_decode($visit['package_details'] ?? '[]', true);
            if (is_array($packageBlocks)) {
                foreach ($packageBlocks as $package) {
                    $packageItems = $package['items'] ?? [];
                    if (!is_array($packageItems)) {
                        continue;
                    }
                    foreach ($packageItems as $item) {
                        if (!is_array($item) || empty($item['treatment_name']) || !empty($item['is_billed'])) {
                            continue;
                        }
                        $unbilledAmount += floatval($item['total'] ?? $item['price'] ?? 0);
                    }
                }
            }

            $patientRowIndex = $patientIndex[$patientKey];
            $patientsList[$patientRowIndex]['total_amount'] += $unbilledAmount;
            $patientsList[$patientRowIndex]['pending_amount'] += $unbilledAmount;
        }
    }
}
?>

<div class="operatory-page-container">
    <h4 class="operatory-title">Patients List</h4>

    <!-- Filter & Action Bar matching Owner & Doctor List standard design -->
    <div class="operatory-filter-bar">
        <!-- Left Filter: Status dropdown, View button, Reset button -->
        <form method="GET" action="<?php echo BASE_URL; ?>/patients" class="operatory-filter-left">
            <?php if (!empty($search)): ?>
                <input type="hidden" name="search" value="<?php echo htmlspecialchars($search); ?>">
            <?php endif; ?>
            <div class="operatory-status-wrap">
                <span class="outline-floating-label">Status</span>
                <select name="status" class="operatory-status-select no-search-select">
                    <option value="Active" <?php echo ($statusFilter === 'Active') ? 'selected' : ''; ?>>Active</option>
                    <option value="All" <?php echo ($statusFilter === 'All') ? 'selected' : ''; ?>>All</option>
                    <option value="Inactive" <?php echo ($statusFilter === 'Inactive') ? 'selected' : ''; ?>>Inactive</option>
                </select>
            </div>
            <button type="submit" class="btn-operatory-view">View</button>
            <a href="<?php echo BASE_URL; ?>/patients" class="btn-operatory-reset">Reset</a>
        </form>

        <!-- Right Action Buttons: + New, Excel icon, PDF icon, Print icon -->
        <div class="operatory-filter-right">
            <?php if (has_permission('patient', 'entry')): ?>
            <a href="<?php echo BASE_URL; ?>/patients/create" class="btn-operatory-new text-decoration-none">
                + New
            </a>
            <?php endif; ?>
            <a href="javascript:void(0);" onclick="exportPatientsTableToExcel()" class="export-icon-btn export-excel" title="Export Excel">
                <i class="fa-solid fa-file-excel"></i>
            </a>
            <a href="javascript:void(0);" onclick="downloadTableAsPDF('.patient-table-box', 'Patients_List.pdf', 'Patients List')" class="export-icon-btn export-pdf" title="Download PDF">
                <i class="fa-solid fa-file-pdf"></i>
            </a>
            <a href="javascript:void(0);" onclick="window.print();" class="export-icon-btn export-print" title="Print">
                <i class="fa-solid fa-print"></i>
            </a>
        </div>
    </div>

    <!-- Patients Standard Table Box matching Holiday List style -->
    <div class="operatory-table-box printable-area patient-table-box table-responsive">
        <div class="print-only-title d-none">
            <h3>Roots Dental Clinic - Patients List</h3>
        </div>
        <table class="operatory-table treatment-table">
            <thead>
                <tr>
                    <th>PATIENT CODE</th>
                    <th>
                        NAME 
                        <i class="fa-solid fa-arrow-down-up-across-line ms-1 text-secondary opacity-50"></i>
                    </th>
                    <th>GENDER / AGE</th>
                    <th>CONTACT (WHATSAPP)</th>
                    <th>GROUP</th>
                    <th>TOTAL AMOUNT</th>
                    <th>PAID AMOUNT</th>
                    <th>PENDING AMOUNT</th>
                    <th>STATUS</th>
                    <th class="no-print text-end" style="width: 45px;"></th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($patientsList)): ?>
                    <?php foreach ($patientsList as $p): ?>
                        <?php 
                            $isActive = (!isset($p['is_active']) || $p['is_active'] == 1);
                            $pDate = !empty($p['registered_at']) ? substr($p['registered_at'], 0, 10) : date('Y-m-d');
                            $canViewP = has_permission('patient', 'view');
                            
                            $genderAge = htmlspecialchars($p['gender'] ?: '-');
                            if (!empty($p['age'])) {
                                $genderAge .= ' / ' . htmlspecialchars($p['age']) . ' yrs';
                            }
                        ?>
                        <tr>
                            <td>
                                <span class="patient-uid-badge badge border fw-bold font-size-80">
                                    <?php echo htmlspecialchars(!empty($p['patient_code']) ? $p['patient_code'] : '-'); ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($canViewP): ?>
                                    <a href="<?php echo BASE_URL; ?>/patients/view?id=<?php echo $p['id']; ?>" class="fw-bold text-navy text-decoration-none hover-underline">
                                        <?php echo htmlspecialchars($p['name']); ?>
                                    </a>
                                <?php else: ?>
                                    <span class="fw-bold text-navy"><?php echo htmlspecialchars($p['name']); ?></span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo $genderAge; ?></td>
                            <td>
                                <?php if (!empty($p['phone'])): ?>
                                    <span>+91 <?php echo htmlspecialchars($p['phone']); ?></span>
                                <?php else: ?>
                                    <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo htmlspecialchars($p['patient_group'] ?: '-'); ?></td>
                            <td><span class="fw-bold">₹<?php echo number_format($p['total_amount'], 2); ?></span></td>
                            <td><span class="text-success fw-bold">₹<?php echo number_format($p['paid_amount'], 2); ?></span></td>
                            <td>
                                <?php if ($p['pending_amount'] > 0): ?>
                                    <span class="text-danger fw-bold">₹<?php echo number_format($p['pending_amount'], 2); ?></span>
                                <?php else: ?>
                                    <span class="text-muted">₹0.00</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <label class="ios-switch">
                                    <input type="checkbox" <?php echo $isActive ? 'checked' : ''; ?> onchange="toggleRecordStatus('patients', <?php echo $p['id']; ?>, this)">
                                    <span class="ios-slider"></span>
                                </label>
                            </td>
                            <td class="no-print text-end">
                                <div class="dropdown custom-kebab-menu">
                                    <button type="button" class="kebab-btn" data-bs-toggle="dropdown" aria-expanded="false" title="Actions">
                                        <i class="fa-solid fa-ellipsis-vertical"></i>
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end shadow-sm border py-1">
                                        <?php 
                                        $canEditP = has_permission('patient', 'edit', $pDate);
                                        $canDeleteP = has_permission('patient', 'delete', $pDate);
                                        ?>
                                        <?php if ($canViewP): ?>
                                        <li>
                                            <a class="dropdown-item py-1" href="<?php echo BASE_URL; ?>/patients/view?id=<?php echo $p['id']; ?>">
                                                <i class="fa-regular fa-eye me-2 text-primary"></i> View
                                            </a>
                                        </li>
                                        <?php endif; ?>
                                        <?php if ($canEditP): ?>
                                        <li>
                                            <a class="dropdown-item py-1" href="<?php echo BASE_URL; ?>/patients/edit?id=<?php echo $p['id']; ?>">
                                                <i class="fa-regular fa-pen-to-square me-2 text-primary"></i> Edit
                                            </a>
                                        </li>
                                        <?php endif; ?>
                                        <?php if ($canDeleteP): ?>
                                        <li>
                                            <a class="dropdown-item py-1 text-danger" href="javascript:void(0);" onclick="deletePatientRecord(<?php echo $p['id']; ?>, '<?php echo htmlspecialchars(addslashes($p['name']), ENT_QUOTES); ?>')">
                                                <i class="fa-regular fa-trash-can me-2"></i> Delete
                                            </a>
                                        </li>
                                        <?php endif; ?>
                                        <?php if (!$canViewP && !$canEditP && !$canDeleteP): ?>
                                        <li><span class="dropdown-item py-1 text-muted small">No Actions</span></li>
                                        <?php endif; ?>
                                    </ul>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="10" class="text-center py-5 text-muted">
                            <i class="fa-regular fa-user fs-1 mb-2 text-secondary d-block"></i>
                            <div>No patients found.</div>
                            <a href="<?php echo BASE_URL; ?>/patients/create" class="btn btn-sm btn-primary mt-2">Add New Patient</a>
                        </td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
        <?php render_pagination($count, $page, $perPage, BASE_URL . '/patients', ['search' => $search, 'status' => $statusFilter]); ?>
    </div>
</div>

<script>
    function deletePatientRecord(id, name) {
        if (!confirm(`Are you sure you want to delete patient "${name}"? This will delete all clinical history for this patient.`)) {
            return;
        }

        const formData = new FormData();
        formData.append('action', 'delete_patient');
        formData.append('patient_id', id);

        fetch(<?php echo json_encode(BASE_URL . '/patients'); ?>, {
            method: 'POST',
            body: formData
        })
        .then(res => res.json())
        .then(data => {
            if (data.status === 'success') {
                showToast(data.message, 'success');
                setTimeout(() => window.location.reload(), 600);
            } else {
                showToast(data.message || 'Failed to delete patient!', 'error');
            }
        })
        .catch(err => {
            showToast('Server error while deleting patient.', 'error');
        });
    }

    function exportPatientsTableToExcel() {
        const table = document.querySelector('.patient-table-box table');
        if (!table) return;
        
        let html = table.outerHTML;
        const blob = new Blob([html], { type: 'application/vnd.ms-excel' });
        const url = URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = 'Patients_List.xls';
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
    }
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
