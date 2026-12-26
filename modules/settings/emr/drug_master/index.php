<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\emr\drug_master\index.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

$pageTitle = "Drug Master List";

// Filter Status matching 1st screenshot
$statusFilter = isset($_GET['status']) ? clean_input($conn, $_GET['status']) : 'Active';
$search = isset($_GET['search']) ? clean_input($conn, $_GET['search']) : '';
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$perPage = list_per_page(10);
$offset = ($page - 1) * $perPage;

$whereSql = "WHERE 1=1";
if ($statusFilter === 'Active') {
    $whereSql .= " AND dm.is_active = 1";
} elseif ($statusFilter === 'Inactive') {
    $whereSql .= " AND dm.is_active = 0";
}

if (!empty($search)) {
    $whereSql .= " AND (dm.drug_name LIKE '%$search%' OR dm.drug_type LIKE '%$search%' OR dm.composition LIKE '%$search%' OR dm.route_of_admin LIKE '%$search%' OR dm.drug_code LIKE '%$search%')";
}

$countRes = mysqli_query($conn, "SELECT COUNT(*) AS total FROM drug_masters dm LEFT JOIN drug_categories dc ON dm.drug_category_id = dc.id $whereSql");
$totalCount = mysqli_fetch_assoc($countRes)['total'] ?? 0;

$query = "SELECT dm.*, dc.name AS category_name 
          FROM drug_masters dm 
          LEFT JOIN drug_categories dc ON dm.drug_category_id = dc.id 
          $whereSql 
          ORDER BY dm.id DESC 
          LIMIT $offset, $perPage";
$res = mysqli_query($conn, $query);
$drugs = [];
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $drugs[] = $row;
    }
}
$count = $totalCount;
require_once __DIR__ . '/../../../../includes/pagination.php';

// Fetch categories for modal dropdown
$catRes = mysqli_query($conn, "SELECT id, name FROM drug_categories WHERE is_active = 1 ORDER BY name ASC");
$categoriesList = [];
if ($catRes) {
    while ($crow = mysqli_fetch_assoc($catRes)) {
        $categoriesList[] = $crow;
    }
}

require_once __DIR__ . '/../../../../includes/header.php';
?>

<div class="operatory-page-container">
    <!-- Page Title matching 1st screenshot -->
    <h4 class="operatory-title">Drug Master List</h4>

    <!-- Filter & Action Bar matching screenshot 1 -->
    <div class="operatory-filter-bar">
        <!-- Left Filter: Status dropdown, View button, Reset button -->
        <form method="GET" action="<?php echo BASE_URL; ?>/drug-master" class="operatory-filter-left flex-wrap">
            <div class="operatory-status-wrap">
                <span class="outline-floating-label">Status</span>
                <select name="status" class="operatory-status-select">
                    <option value="Active" <?php echo ($statusFilter === 'Active') ? 'selected' : ''; ?>>Active</option>
                    <option value="All" <?php echo ($statusFilter === 'All') ? 'selected' : ''; ?>>All</option>
                    <option value="Inactive" <?php echo ($statusFilter === 'Inactive') ? 'selected' : ''; ?>>Inactive</option>
                </select>
            </div>
            <button type="submit" class="btn-operatory-view">View</button>
            <a href="<?php echo BASE_URL; ?>/drug-master" class="btn-operatory-reset">Reset</a>
        </form>

        <!-- Right Action Buttons: + New, Excel icon, PDF icon, Print icon -->
        <div class="operatory-filter-right">
            <button type="button" class="btn-operatory-new" onclick="openDrugModal()">
                + New
            </button>
            <a href="<?php echo BASE_URL; ?>/drug-master/export.php?type=excel&status=<?php echo urlencode($statusFilter); ?>" class="export-icon-btn export-excel" title="Export Excel">
                <i class="fa-solid fa-file-excel"></i>
            </a>
            <a href="javascript:void(0);" onclick="downloadTableAsPDF('.drug-master-table-box', 'Drug_Master_List.pdf', 'Drug Master List')" class="export-icon-btn export-pdf" title="Download PDF">
                <i class="fa-solid fa-file-pdf"></i>
            </a>
            <a href="javascript:void(0);" onclick="printTableAsPDF('.drug-master-table-box', 'Drug_Master_List.pdf', 'Drug Master List')" class="export-icon-btn export-print" title="Print">
                <i class="fa-solid fa-print"></i>
            </a>
        </div>
    </div>

    <!-- Drug Master Table matching 1st screenshot -->
    <div class="operatory-table-box printable-area drug-master-table-box">
        <div class="print-only-title d-none">
            <h3>Roots Dental Clinic - Drug Master List</h3>
        </div>
        <table class="operatory-table">
            <thead>
                <tr>
                    <th>DRUG TYPE</th>
                    <th>
                        DRUG NAME 
                        <i class="fa-solid fa-arrow-down-up-across-line ms-1 text-secondary opacity-50"></i>
                        <i class="fa-solid fa-filter ms-1 text-secondary opacity-50"></i>
                    </th>
                    <th>COMPOSITION</th>
                    <th>ROUTE OF ADMIN</th>
                    <th>ACTIVE</th>
                    <th class="no-print text-end" style="width: 45px;"></th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($drugs)): ?>
                    <?php foreach ($drugs as $item): ?>
                        <tr>
                            <td>
                                <?php echo htmlspecialchars($item['drug_type'] ?? ''); ?>
                            </td>
                            <td>
                                <span class="fw-semibold text-dark">
                                    <?php if (!empty($item['drug_code'])): ?>
                                        [<?php echo htmlspecialchars($item['drug_code']); ?>]&nbsp;
                                    <?php endif; ?>
                                    <?php echo htmlspecialchars($item['drug_name']); ?>
                                </span>
                            </td>
                            <td>
                                <?php echo htmlspecialchars($item['composition'] ?? ''); ?>
                            </td>
                            <td>
                                <?php echo htmlspecialchars($item['route_of_admin'] ?? ''); ?>
                            </td>
                            <td>
                                <label class="ios-switch">
                                    <input type="checkbox" <?php echo !empty($item['is_active']) ? 'checked' : ''; ?> onchange="toggleRecordStatus('drug_masters', <?php echo $item['id']; ?>, this)">
                                    <span class="ios-slider"></span>
                                </label>
                            </td>
                            <td class="no-print text-end">
                                <div class="dropdown">
                                    <span class="operatory-row-actions" data-bs-toggle="dropdown" aria-expanded="false">
                                        <i class="fa-solid fa-ellipsis-vertical"></i>
                                    </span>
                                    <ul class="dropdown-menu table-action-dropdown-menu shadow-sm border">
                                        <li>
                                            <a class="dropdown-item" href="javascript:void(0);" onclick='editDrug(<?php echo json_encode($item, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>)'>
                                                <i class="fa-regular fa-pen-to-square me-2 text-primary"></i> Edit
                                            </a>
                                        </li>
                                        <li>
                                            <a class="dropdown-item text-danger" href="javascript:void(0);" onclick="deleteDrug(<?php echo $item['id']; ?>, '<?php echo htmlspecialchars(addslashes($item['drug_name'])); ?>')">
                                                <i class="fa-regular fa-trash-can me-2"></i> Delete
                                            </a>
                                        </li>
                                    </ul>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="6" class="text-center py-4 text-muted">No drugs found. Click "+ New" to add one.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- Table Pagination Footer -->
        <?php render_pagination($count, $page, $perPage, BASE_URL . '/drug-master', ['status' => $statusFilter, 'search' => $search]); ?>
    </div>
</div>

<!-- ================= MODAL: ADD / EDIT DRUG MASTER (Exact Replica of Screenshots 2, 3, 4, 5) ================= -->
<div id="drugMasterModal" class="custom-modal-backdrop d-none">
    <div class="custom-modal-dialog category-modal-dialog" style="max-width: 820px;">
        <div class="modal-header-bestosys category-modal-header">
            <div class="d-flex align-items-center gap-2">
                <span class="series-logo-icon">𝒷</span>
                <h5 class="modal-title-text" id="drugModalTitle">Add Drug Master</h5>
            </div>
            <button type="button" class="modal-close-icon" onclick="closeDrugModal()"><i class="fa-solid fa-xmark"></i></button>
        </div>

        <form id="drugMasterForm" class="series-modal-body">
            <input type="hidden" name="form_action" id="dm_form_action" value="create_drug">
            <input type="hidden" name="drug_id" id="dm_drug_id" value="">

            <!-- Section 1: Drug Details -->
            <div class="series-form-row">
                <div class="series-row-label">
                    <span>Drug Details</span>
                </div>
                <div class="series-row-content">
                    <!-- Row 1: Drug Code, Drug Name* -->
                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Drug Code</span>
                                <input type="text" name="drug_code" id="dm_drug_code" class="outline-input" placeholder="Drug Code">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Drug Name<span class="required-star">*</span></span>
                                <input type="text" name="drug_name" id="dm_drug_name" class="outline-input" required placeholder="Drug Name">
                            </div>
                        </div>
                    </div>

                    <!-- Row 2: DrugType, Strength -->
                    <div class="row g-3 mt-1">
                        <div class="col-md-6">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">DrugType</span>
                                <input type="text" name="drug_type" id="dm_drug_type" class="outline-input" placeholder="DrugType">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Strength</span>
                                <input type="text" name="strength" id="dm_strength" class="outline-input" placeholder="Strength">
                            </div>
                        </div>
                    </div>

                    <!-- Row 3: Composition -->
                    <div class="row g-3 mt-1">
                        <div class="col-12">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Composition</span>
                                <input type="text" name="composition" id="dm_composition" class="outline-input" placeholder="Composition">
                            </div>
                        </div>
                    </div>

                    <!-- Row 4: Drug Category Dropdown, Drug Amount -->
                    <div class="row g-3 mt-1">
                        <div class="col-md-6">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Drug Category</span>
                                <select name="drug_category_id" id="dm_drug_category_id" class="outline-select">
                                    <option value="">Select Drug Category</option>
                                    <?php foreach ($categoriesList as $cat): ?>
                                        <option value="<?php echo $cat['id']; ?>"><?php echo htmlspecialchars($cat['name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Drug Amount</span>
                                <input type="number" step="0.01" name="drug_amount" id="dm_drug_amount" class="outline-input" placeholder="Drug Amount">
                            </div>
                        </div>
                    </div>

                    <!-- Row 5: Morning Qty, Noon Qty, Night Qty, Duration, Select Duration Dropdown -->
                    <div class="row g-2 mt-1 align-items-center">
                        <div class="col-md-2">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Morning Qty</span>
                                <input type="text" name="morning_qty" id="dm_morning_qty" class="outline-input" placeholder="Morning Qty" oninput="calculateTotalQty()">
                            </div>
                        </div>
                        <div class="col-md-2">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Noon Qty</span>
                                <input type="text" name="noon_qty" id="dm_noon_qty" class="outline-input" placeholder="Noon Qty" oninput="calculateTotalQty()">
                            </div>
                        </div>
                        <div class="col-md-2">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Night Qty</span>
                                <input type="text" name="night_qty" id="dm_night_qty" class="outline-input" placeholder="Night Qty" oninput="calculateTotalQty()">
                            </div>
                        </div>
                        <div class="col-md-2">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Duration</span>
                                <input type="number" name="duration_val" id="dm_duration_val" class="outline-input" placeholder="Duration" oninput="calculateTotalQty()">
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Duration</span>
                                <select name="duration_unit" id="dm_duration_unit" class="outline-select" onchange="calculateTotalQty()">
                                    <option value="">Select Duration</option>
                                    <option value="Days">Days</option>
                                    <option value="Weeks">Weeks</option>
                                    <option value="Months">Months</option>
                                    <option value="Years">Years</option>
                                    <option value="SOS">SOS</option>
                                    <option value="Regular">Regular</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- Row 6: Calculate Total Qty Checkbox -->
                    <div class="mt-3">
                        <label class="custom-radio-item">
                            <input type="checkbox" name="calculate_total_qty" id="dm_calculate_total_qty" value="1" checked onchange="toggleCalculateTotalQty(this.checked)"> Calculate Total Qty
                        </label>
                    </div>

                    <!-- Row 7: Total Qty, Food Dropdown -->
                    <div class="row g-3 mt-1">
                        <div class="col-md-6">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Total Qty</span>
                                <input type="text" name="total_qty" id="dm_total_qty" class="outline-input" placeholder="Total Qty">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Food</span>
                                <select name="food" id="dm_food" class="outline-select">
                                    <option value="None" selected>None</option>
                                    <option value="Before Food">Before Food</option>
                                    <option value="After Food">After Food</option>
                                    <option value="With Food">With Food</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- Row 8: Language Dropdown (English, Hindi, Gujarati per user requirement) -->
                    <div class="row g-3 mt-1">
                        <div class="col-12">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Language</span>
                                <select name="language" id="dm_language" class="outline-select">
                                    <option value="">Select Language</option>
                                    <option value="English" selected>English</option>
                                    <option value="Hindi">Hindi</option>
                                    <option value="Gujarati">Gujarati</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- Row 9: Instruction Box -->
                    <div class="row g-3 mt-1">
                        <div class="col-12">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Instruction</span>
                                <textarea name="instruction" id="dm_instruction" class="outline-textarea category-notes-textarea" placeholder="Instruction"></textarea>
                            </div>
                        </div>
                    </div>

                    <!-- Row 10: Route of Admin Dropdown (Exact options from screenshot 5) -->
                    <div class="row g-3 mt-1">
                        <div class="col-12">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Route of Admin</span>
                                <select name="route_of_admin" id="dm_route_of_admin" class="outline-select">
                                    <option value="">Select Route of Admin</option>
                                    <option value="Arteriovenous">Arteriovenous</option>
                                    <option value="Buccal">Buccal</option>
                                    <option value="Cardiac Perfusion">Cardiac Perfusion</option>
                                    <option value="Central Nerve Block">Central Nerve Block</option>
                                    <option value="Deep SC">Deep SC</option>
                                    <option value="Dental">Dental</option>
                                    <option value="Dental Infiltration Inj. Dental Block">Dental Infiltration Inj. Dental Block</option>
                                    <option value="Dental Injection">Dental Injection</option>
                                    <option value="Dermal">Dermal</option>
                                    <option value="Endotracheal">Endotracheal</option>
                                    <option value="Epidural">Epidural</option>
                                    <option value="Epidural Peripheral Nerve Blocks Caudal">Epidural Peripheral Nerve Blocks Caudal</option>
                                    <option value="External">External</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- Row 11: Active Checkbox -->
                    <div class="mt-3">
                        <label class="custom-radio-item">
                            <input type="checkbox" name="is_active" id="dm_is_active" value="1" checked> Active
                        </label>
                    </div>
                </div>
            </div>

            <!-- Section 2: Notes / Remark (Matching 3rd screenshot) -->
            <div class="series-form-row mt-4">
                <div class="series-row-label">
                    <span>Notes/Remark</span>
                </div>
                <div class="series-row-content">
                    <div class="outline-field-wrap mb-3">
                        <span class="outline-floating-label">Notes</span>
                        <textarea name="notes" id="dm_notes" class="outline-textarea category-notes-textarea" placeholder="Notes"></textarea>
                    </div>

                    <div class="outline-field-wrap mb-0">
                        <span class="outline-floating-label">Remark</span>
                        <input type="text" name="remark" id="dm_remark" class="outline-input" placeholder="Remark">
                    </div>
                </div>
            </div>

            <!-- Bottom Actions: CANCEL and SAVE -->
            <div class="d-flex align-items-center justify-content-end gap-3 pt-3 border-top mt-4">
                <button type="button" class="btn-form-cancel" onclick="closeDrugModal()">CANCEL</button>
                <button type="submit" class="btn-form-save">SAVE</button>
            </div>
        </form>
    </div>
</div>

<script>
// Automatic calculation of Total Qty based on Morning, Noon, Night and Duration
function calculateTotalQty() {
    const calcChecked = document.getElementById('dm_calculate_total_qty').checked;
    if (!calcChecked) return;

    const m = parseFloat(document.getElementById('dm_morning_qty').value) || 0;
    const n = parseFloat(document.getElementById('dm_noon_qty').value) || 0;
    const ni = parseFloat(document.getElementById('dm_night_qty').value) || 0;
    const dailyDose = m + n + ni;

    const dVal = parseFloat(document.getElementById('dm_duration_val').value) || 0;
    const dUnit = document.getElementById('dm_duration_unit').value;

    let multiplier = 0;
    if (dUnit === 'Days') multiplier = dVal;
    else if (dUnit === 'Weeks') multiplier = dVal * 7;
    else if (dUnit === 'Months') multiplier = dVal * 30;
    else if (dUnit === 'Years') multiplier = dVal * 365;

    if (dailyDose > 0 && multiplier > 0) {
        document.getElementById('dm_total_qty').value = dailyDose * multiplier;
    }
}

function toggleCalculateTotalQty(isChecked) {
    const totalInput = document.getElementById('dm_total_qty');
    if (isChecked) {
        calculateTotalQty();
    }
}

function openDrugModal() {
    document.getElementById('drugModalTitle').innerText = 'Add Drug Master';
    document.getElementById('dm_form_action').value = 'create_drug';
    document.getElementById('dm_drug_id').value = '';
    document.getElementById('dm_drug_code').value = '';
    document.getElementById('dm_drug_name').value = '';
    document.getElementById('dm_drug_type').value = '';
    document.getElementById('dm_strength').value = '';
    document.getElementById('dm_composition').value = '';
    document.getElementById('dm_drug_category_id').value = '';
    document.getElementById('dm_drug_amount').value = '';
    document.getElementById('dm_morning_qty').value = '';
    document.getElementById('dm_noon_qty').value = '';
    document.getElementById('dm_night_qty').value = '';
    document.getElementById('dm_duration_val').value = '';
    document.getElementById('dm_duration_unit').value = '';
    document.getElementById('dm_calculate_total_qty').checked = true;
    document.getElementById('dm_total_qty').value = '';
    document.getElementById('dm_food').value = 'None';
    document.getElementById('dm_language').value = 'English';
    document.getElementById('dm_instruction').value = '';
    document.getElementById('dm_route_of_admin').value = '';
    document.getElementById('dm_is_active').checked = true;
    document.getElementById('dm_notes').value = '';
    document.getElementById('dm_remark').value = '';

    document.getElementById('drugMasterModal').classList.remove('d-none');
}

function closeDrugModal() {
    document.getElementById('drugMasterModal').classList.add('d-none');
}

function editDrug(item) {
    document.getElementById('drugModalTitle').innerText = 'Edit Drug Master';
    document.getElementById('dm_form_action').value = 'update_drug';
    document.getElementById('dm_drug_id').value = item.id;
    document.getElementById('dm_drug_code').value = item.drug_code || '';
    document.getElementById('dm_drug_name').value = item.drug_name || '';
    document.getElementById('dm_drug_type').value = item.drug_type || '';
    document.getElementById('dm_strength').value = item.strength || '';
    document.getElementById('dm_composition').value = item.composition || '';
    document.getElementById('dm_drug_category_id').value = item.drug_category_id || '';
    document.getElementById('dm_drug_amount').value = item.drug_amount || '';
    document.getElementById('dm_morning_qty').value = item.morning_qty || '';
    document.getElementById('dm_noon_qty').value = item.noon_qty || '';
    document.getElementById('dm_night_qty').value = item.night_qty || '';
    document.getElementById('dm_duration_val').value = item.duration_val || '';
    document.getElementById('dm_duration_unit').value = item.duration_unit || '';
    document.getElementById('dm_calculate_total_qty').checked = (item.calculate_total_qty == 1);
    document.getElementById('dm_total_qty').value = item.total_qty || '';
    document.getElementById('dm_food').value = item.food || 'None';
    document.getElementById('dm_language').value = item.language || 'English';
    document.getElementById('dm_instruction').value = item.instruction || '';
    document.getElementById('dm_route_of_admin').value = item.route_of_admin || '';
    document.getElementById('dm_is_active').checked = (item.is_active == 1);
    document.getElementById('dm_notes').value = item.notes || '';
    document.getElementById('dm_remark').value = item.remark || '';

    document.getElementById('drugMasterModal').classList.remove('d-none');
}

// AJAX Form Submission
document.getElementById('drugMasterForm').addEventListener('submit', function(e) {
    e.preventDefault();
    const saveBtn = this.querySelector('.btn-form-save');
    const originalText = saveBtn.innerText;
    saveBtn.innerText = 'SAVING...';
    saveBtn.disabled = true;

    const formData = new FormData(this);

    fetch('<?php echo BASE_URL; ?>/drug-master/store.php', {
        method: 'POST',
        headers: {
            'X-Requested-With': 'XMLHttpRequest'
        },
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        saveBtn.innerText = originalText;
        saveBtn.disabled = false;

        if (data.status === 'success') {
            closeDrugModal();
            showToast(data.message, 'success');
            setTimeout(() => {
                window.location.reload();
            }, 800);
        } else {
            showToast(data.message || 'Something went wrong!', 'error');
        }
    })
    .catch(err => {
        saveBtn.innerText = originalText;
        saveBtn.disabled = false;
        showToast('Server error while saving drug master!', 'error');
    });
});

// AJAX Delete Drug
function deleteDrug(id, name) {
    if (!confirm(`Are you sure you want to delete "${name}"?`)) {
        return;
    }

    const formData = new FormData();
    formData.append('form_action', 'delete_drug');
    formData.append('drug_id', id);

    fetch('<?php echo BASE_URL; ?>/drug-master/store.php', {
        method: 'POST',
        headers: {
            'X-Requested-With': 'XMLHttpRequest'
        },
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        if (data.status === 'success') {
            showToast(data.message, 'success');
            setTimeout(() => {
                window.location.reload();
            }, 800);
        } else {
            showToast(data.message || 'Failed to delete drug!', 'error');
        }
    })
    .catch(err => {
        showToast('Server error while deleting drug!', 'error');
    });
}
</script>

<?php require_once __DIR__ . '/../../../../includes/footer.php'; ?>
