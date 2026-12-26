<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\emr\treatment\index.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

$pageTitle = "Treatment List";

// Filters matching 2nd screenshot
$statusFilter = isset($_GET['status']) ? clean_input($conn, $_GET['status']) : 'Active';
$search = isset($_GET['search']) ? clean_input($conn, $_GET['search']) : '';
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$perPage = list_per_page(10);
$offset = ($page - 1) * $perPage;

$whereSql = "WHERE 1=1";
if ($statusFilter === 'Active') {
    $whereSql .= " AND t.is_active = 1";
} elseif ($statusFilter === 'Inactive') {
    $whereSql .= " AND t.is_active = 0";
}

if (!empty($search)) {
    $whereSql .= " AND (t.name LIKE '%$search%' OR tc.name LIKE '%$search%')";
}

$countRes = mysqli_query($conn, "SELECT COUNT(*) AS total FROM treatments t LEFT JOIN treatment_categories tc ON t.treatment_category_id = tc.id $whereSql");
$totalCount = mysqli_fetch_assoc($countRes)['total'] ?? 0;

$query = "SELECT t.*, tc.name AS category_name, tc.color_code AS category_color 
          FROM treatments t 
          LEFT JOIN treatment_categories tc ON t.treatment_category_id = tc.id 
          $whereSql 
          ORDER BY t.id DESC 
          LIMIT $offset, $perPage";
$res = mysqli_query($conn, $query);
$treatments = [];
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $treatments[] = $row;
    }
}
$count = $totalCount;
require_once __DIR__ . '/../../../../includes/pagination.php';

// Fetch categories for form dropdown
$catRes = mysqli_query($conn, "SELECT id, name FROM treatment_categories WHERE is_active = 1 ORDER BY name ASC");
$categoriesList = [];
if ($catRes) {
    while ($crow = mysqli_fetch_assoc($catRes)) {
        $categoriesList[] = $crow;
    }
}

// Fetch prescriptions for auto prescription selection
$prescRes = mysqli_query($conn, "SELECT id, name FROM prescription_templates WHERE is_active = 1 ORDER BY name ASC");
$prescriptionsList = [];
if ($prescRes) {
    while ($prow = mysqli_fetch_assoc($prescRes)) {
        $prescriptionsList[] = $prow;
    }
}

// Fetch instructions for instructions selection
$insRes = mysqli_query($conn, "SELECT id, name FROM instructions WHERE is_active = 1 ORDER BY name ASC");
$instructionsList = [];
if ($insRes) {
    while ($irow = mysqli_fetch_assoc($insRes)) {
        $instructionsList[] = $irow;
    }
}

require_once __DIR__ . '/../../../../includes/header.php';
?>

<div class="operatory-page-container">
    <!-- Page Title matching 2nd screenshot -->
    <h4 class="operatory-title">Treatment List</h4>

    <!-- Filter & Action Bar matching 2nd screenshot -->
    <div class="operatory-filter-bar">
        <!-- Left Filter: Search input, Status dropdown, View button, Reset button -->
        <form method="GET" action="<?php echo BASE_URL; ?>/treatment" class="operatory-filter-left flex-wrap">
            <div class="treatment-search-wrap">
                <input type="text" name="search" class="treatment-search-input" placeholder="Search" value="<?php echo htmlspecialchars($search); ?>">
            </div>

            <div class="operatory-status-wrap">
                <span class="outline-floating-label">Status</span>
                <select name="status" class="operatory-status-select">
                    <option value="Active" <?php echo ($statusFilter === 'Active') ? 'selected' : ''; ?>>Active</option>
                    <option value="All" <?php echo ($statusFilter === 'All') ? 'selected' : ''; ?>>All</option>
                    <option value="Inactive" <?php echo ($statusFilter === 'Inactive') ? 'selected' : ''; ?>>Inactive</option>
                </select>
            </div>
            <button type="submit" class="btn-operatory-view">View</button>
            <a href="<?php echo BASE_URL; ?>/treatment" class="btn-operatory-reset">Reset</a>
        </form>

        <!-- Right Action Buttons: + New, Excel icon, PDF icon, Print icon -->
        <div class="operatory-filter-right">
            <button type="button" class="btn-operatory-new" onclick="openTreatmentModal()">
                + New
            </button>
            <button type="button" class="btn btn-outline-success btn-sm" data-bs-toggle="modal" data-bs-target="#importTreatmentModal" title="Import Excel / CSV">
                <i class="fa-solid fa-file-import me-1"></i> Import
            </button>
            <a href="<?php echo BASE_URL; ?>/treatment/export.php?type=excel&status=<?php echo urlencode($statusFilter); ?>&search=<?php echo urlencode($search); ?>" class="export-icon-btn export-excel" title="Export Excel">
                <i class="fa-solid fa-file-excel"></i>
            </a>
            <a href="javascript:void(0);" onclick="downloadTableAsPDF('.treatment-table-box', 'Treatment_List.pdf', 'Treatment List')" class="export-icon-btn export-pdf" title="Download PDF">
                <i class="fa-solid fa-file-pdf"></i>
            </a>
            <a href="javascript:void(0);" onclick="printTableAsPDF('.treatment-table-box', 'Treatment_List.pdf', 'Treatment List')" class="export-icon-btn export-print" title="Print">
                <i class="fa-solid fa-print"></i>
            </a>
        </div>
    </div>

    <!-- Treatment Table matching 2nd screenshot -->
    <div class="operatory-table-box printable-area treatment-table-box table-responsive">
        <div class="print-only-title d-none">
            <h3>Roots Dental Clinic - Treatment List</h3>
        </div>
        <table class="operatory-table treatment-table">
            <thead>
                <tr>
                    <th>
                        TREATMENT CATEGORY 
                        <i class="fa-solid fa-arrow-down-up-across-line ms-1 text-secondary opacity-50"></i>
                        <i class="fa-solid fa-filter ms-1 text-secondary opacity-50"></i>
                    </th>
                    <th>
                        TREATMENT 
                        <i class="fa-solid fa-arrow-down-up-across-line ms-1 text-secondary opacity-50"></i>
                        <i class="fa-solid fa-filter ms-1 text-secondary opacity-50"></i>
                    </th>
                    <th>DEFAULT CHARGES</th>
                    <th>LAB TASK APPLICABLE</th>
                    <th>ACTIVE</th>
                    <th class="no-print text-end" style="width: 45px;"></th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($treatments)): ?>
                    <?php foreach ($treatments as $item): ?>
                        <tr>
                            <td>
                                <span class="fw-medium text-dark"><?php echo htmlspecialchars($item['category_name'] ?? '-'); ?></span>
                            </td>
                            <td>
                                <span class="fw-semibold text-dark"><?php echo htmlspecialchars($item['name']); ?></span>
                            </td>
                            <td>
                                <?php echo number_format($item['default_charges'], 2); ?>
                            </td>
                            <td>
                                <span class="<?php echo $item['lab_task_applicable'] ? 'text-success-yes' : 'text-danger-no'; ?>">
                                    <?php echo $item['lab_task_applicable'] ? 'Yes' : 'No'; ?>
                                </span>
                            </td>
                            <td>
                                <label class="ios-switch">
                                    <input type="checkbox" <?php echo !empty($item['is_active']) ? 'checked' : ''; ?> onchange="toggleRecordStatus('treatments', <?php echo $item['id']; ?>, this)">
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
                                            <a class="dropdown-item" href="javascript:void(0);" onclick='editTreatment(<?php echo json_encode($item, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>)'>
                                                <i class="fa-regular fa-pen-to-square me-2 text-primary"></i> Edit
                                            </a>
                                        </li>
                                        <li>
                                            <a class="dropdown-item text-danger" href="javascript:void(0);" onclick="deleteTreatment(<?php echo $item['id']; ?>, '<?php echo htmlspecialchars(addslashes($item['name'])); ?>')">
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
                        <td colspan="9" class="text-center py-4 text-muted">No treatments found. Click "+ New" to add one.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- Table Pagination Footer -->
        <?php render_pagination($count, $page, $perPage, BASE_URL . '/treatment', ['status' => $statusFilter, 'search' => $search]); ?>
    </div>
</div>

<!-- ================= MODAL: ADD / EDIT TREATMENT (Exact Replica of 1st & 3rd Screenshot) ================= -->
<div id="treatmentModal" class="custom-modal-backdrop d-none">
    <div class="custom-modal-dialog category-modal-dialog" style="max-width: 820px; width: 95%;">
        <div class="modal-header-bestosys category-modal-header">
            <div class="d-flex align-items-center gap-2">
                <span class="series-logo-icon">𝒷</span>
                <h5 class="modal-title-text" id="treatmentModalTitle">Add Treatment</h5>
            </div>
            <button type="button" class="modal-close-icon" onclick="closeTreatmentModal()"><i class="fa-solid fa-xmark"></i></button>
        </div>

        <form id="treatmentForm" class="series-modal-body" enctype="multipart/form-data">
            <input type="hidden" name="form_action" id="tr_form_action" value="create_treatment">
            <input type="hidden" name="treatment_id" id="tr_treatment_id" value="">

            <!-- SECTION 1: Treatment Details -->
            <div class="series-form-row">
                <div class="series-row-label">
                    <span>Treatment Details</span>
                </div>
                <div class="series-row-content">
                    <!-- Row 1: Treatment Name* + Treatment Category* Dropdown -->
                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Treatment Name<span class="required-star">*</span></span>
                                <input type="text" name="name" id="tr_name" class="outline-input" required placeholder="Treatment Name">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Treatment Category<span class="required-star">*</span></span>
                                <select name="treatment_category_id" id="tr_category_id" class="outline-select" required>
                                    <option value="">Select Treatment Category</option>
                                    <?php foreach ($categoriesList as $cat): ?>
                                        <option value="<?php echo $cat['id']; ?>">
                                            <?php echo htmlspecialchars($cat['name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- Row 2: Default Charges + Per Unit Checkbox -->
                    <div class="row g-3 mt-1 align-items-center">
                        <div class="col-md-8">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Default Charges</span>
                                <input type="number" step="0.01" name="default_charges" id="tr_default_charges" class="outline-input" placeholder="Default Charges">
                            </div>
                        </div>
                        <div class="col-md-4">
                            <label class="custom-radio-item mb-0">
                                <input type="checkbox" name="is_per_unit" id="tr_is_per_unit" value="1" checked> Per Unit
                            </label>
                        </div>
                    </div>

                    <!-- Row 3: Usual Number of Sittings -->
                    <div class="row g-3 mt-1">
                        <div class="col-12">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Usual Number of Sittings</span>
                                <input type="number" name="usual_sittings" id="tr_usual_sittings" class="outline-input" placeholder="Usual Number of Sittings" value="1">
                            </div>
                        </div>
                    </div>

                    <!-- Row 8: Select Auto Prescription + Select Instructions -->
                    <div class="row g-3 mt-2">
                        <div class="col-md-6">
                            <div class="outline-field-wrap mb-0">
                                <select name="auto_prescription_id" id="tr_prescription_id" class="outline-select">
                                    <option value="">Select Auto Prescription</option>
                                    <?php foreach ($prescriptionsList as $presc): ?>
                                        <option value="<?php echo $presc['id']; ?>"><?php echo htmlspecialchars($presc['name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="outline-field-wrap mb-0">
                                <select name="instruction_id" id="tr_instruction_id" class="outline-select">
                                    <option value="">Select Instructions</option>
                                    <?php foreach ($instructionsList as $ins): ?>
                                        <option value="<?php echo $ins['id']; ?>"><?php echo htmlspecialchars($ins['name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- Row 9: Charting Icon -->
                    <div class="row g-3 mt-1">
                        <div class="col-12">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Charting Icon</span>
                                <select name="charting_icon" id="tr_charting_icon" class="outline-select">
                                    <option value="">Select Charting Icon</option>
                                    <option value="Tooth Extraction">Tooth Extraction</option>
                                    <option value="Cavity Filling">Cavity Filling</option>
                                    <option value="Crown">Crown</option>
                                    <option value="Root Canal">Root Canal</option>
                                    <option value="Dental Implant">Dental Implant</option>
                                    <option value="Scaling">Scaling</option>
                                </select>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- SECTION 2: Lab Section (matching 1st screenshot) -->
            <div class="series-form-row mt-4">
                <div class="series-row-label">
                    <span>Lab</span>
                </div>
                <div class="series-row-content">
                    <div class="fw-bold text-dark mb-2 font-size-85">For Dental Treatments</div>
                    <div class="row g-3 align-items-center">
                        <div class="col-md-6">
                            <label class="custom-radio-item mb-0">
                                <input type="checkbox" name="lab_task_applicable" id="tr_lab_task_applicable" value="1"> Lab Task Applicable
                            </label>
                        </div>
                        <div class="col-md-6">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Lab Default Charges</span>
                                <input type="number" step="0.01" name="lab_default_charges" id="tr_lab_default_charges" class="outline-input" placeholder="Lab Default Charges">
                            </div>
                        </div>
                    </div>

                    <div class="row g-3 mt-1">
                        <div class="col-md-6">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Usual Lab Return Days</span>
                                <input type="number" name="usual_lab_return_days" id="tr_lab_return_days" class="outline-input" placeholder="Usual Lab Return Days">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Warranty From Lab (Months)</span>
                                <input type="number" name="warranty_lab_months" id="tr_warranty_months" class="outline-input" placeholder="Warranty From Lab (Months)">
                            </div>
                        </div>
                    </div>

                    <!-- Active Checkbox -->
                    <div class="mt-3">
                        <label class="custom-radio-item">
                            <input type="checkbox" name="is_active" id="tr_is_active" value="1" checked> Active
                        </label>
                    </div>
                </div>
            </div>

            <!-- SECTION 3: Notes (matching 3rd screenshot requested by user) -->
            <div class="series-form-row mt-4">
                <div class="series-row-label">
                    <span>Notes</span>
                </div>
                <div class="series-row-content">
                    <div class="outline-field-wrap mb-0">
                        <span class="outline-floating-label">Notes</span>
                        <textarea name="notes" id="tr_notes" class="outline-textarea category-notes-textarea" placeholder="Notes"></textarea>
                    </div>
                </div>
            </div>

            <!-- Bottom Actions: CANCEL and SAVE -->
            <div class="d-flex align-items-center justify-content-end gap-3 pt-3 border-top mt-4">
                <button type="button" class="btn-form-cancel" onclick="closeTreatmentModal()">CANCEL</button>
                <button type="submit" class="btn-form-save">SAVE</button>
            </div>
        </form>
    </div>
</div>

<script>
function openTreatmentModal() {
    document.getElementById('treatmentModalTitle').innerText = 'Add Treatment';
    document.getElementById('tr_form_action').value = 'create_treatment';
    document.getElementById('tr_treatment_id').value = '';
    document.getElementById('tr_name').value = '';
    
    const catSelect = document.getElementById('tr_category_id');
    catSelect.value = '';
    catSelect.dispatchEvent(new Event('change', { bubbles: true }));

    document.getElementById('tr_default_charges').value = '';
    document.getElementById('tr_is_per_unit').checked = true;
    document.getElementById('tr_usual_sittings').value = '1';
    
    const prescSelect = document.getElementById('tr_prescription_id');
    prescSelect.value = '';
    prescSelect.dispatchEvent(new Event('change', { bubbles: true }));

    const instSelect = document.getElementById('tr_instruction_id');
    instSelect.value = '';
    instSelect.dispatchEvent(new Event('change', { bubbles: true }));

    const iconSelect = document.getElementById('tr_charting_icon');
    iconSelect.value = '';
    iconSelect.dispatchEvent(new Event('change', { bubbles: true }));

    document.getElementById('tr_lab_task_applicable').checked = false;
    document.getElementById('tr_lab_default_charges').value = '';
    document.getElementById('tr_lab_return_days').value = '';
    document.getElementById('tr_warranty_months').value = '';
    document.getElementById('tr_is_active').checked = true;
    document.getElementById('tr_notes').value = '';
    document.getElementById('treatmentModal').classList.remove('d-none');
}

function closeTreatmentModal() {
    document.getElementById('treatmentModal').classList.add('d-none');
}

function editTreatment(item) {
    document.getElementById('treatmentModalTitle').innerText = 'Edit Treatment';
    document.getElementById('tr_form_action').value = 'update_treatment';
    document.getElementById('tr_treatment_id').value = item.id;
    document.getElementById('tr_name').value = item.name;
    
    // Set Treatment Category and trigger change for searchable UI & data sync
    const catSelect = document.getElementById('tr_category_id');
    catSelect.value = item.treatment_category_id || '';
    catSelect.dispatchEvent(new Event('change', { bubbles: true }));

    document.getElementById('tr_default_charges').value = item.default_charges || '';
    document.getElementById('tr_is_per_unit').checked = (item.is_per_unit == 1);
    document.getElementById('tr_usual_sittings').value = item.usual_sittings || '1';
    
    const prescSelect = document.getElementById('tr_prescription_id');
    prescSelect.value = item.auto_prescription_id || '';
    prescSelect.dispatchEvent(new Event('change', { bubbles: true }));

    const instSelect = document.getElementById('tr_instruction_id');
    instSelect.value = item.instruction_id || '';
    instSelect.dispatchEvent(new Event('change', { bubbles: true }));

    const iconSelect = document.getElementById('tr_charting_icon');
    iconSelect.value = item.charting_icon || '';
    iconSelect.dispatchEvent(new Event('change', { bubbles: true }));

    document.getElementById('tr_lab_task_applicable').checked = (item.lab_task_applicable == 1);
    document.getElementById('tr_lab_default_charges').value = item.lab_default_charges || '';
    document.getElementById('tr_lab_return_days').value = item.usual_lab_return_days || '';
    document.getElementById('tr_warranty_months').value = item.warranty_lab_months || '';
    document.getElementById('tr_is_active').checked = (item.is_active == 1);
    document.getElementById('tr_notes').value = item.notes || '';
    document.getElementById('treatmentModal').classList.remove('d-none');
}

// AJAX Form Submission
document.getElementById('treatmentForm').addEventListener('submit', function(e) {
    e.preventDefault();
    const saveBtn = this.querySelector('.btn-form-save');
    const originalText = saveBtn.innerText;
    saveBtn.innerText = 'SAVING...';
    saveBtn.disabled = true;

    const formData = new FormData(this);

    fetch('<?php echo BASE_URL; ?>/treatment/store.php', {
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
            closeTreatmentModal();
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
        showToast('Server error while saving treatment!', 'error');
    });
});

// AJAX Delete Treatment
function deleteTreatment(id, name) {
    if (!confirm(`Are you sure you want to delete treatment "${name}"?`)) {
        return;
    }

    const formData = new FormData();
    formData.append('form_action', 'delete_treatment');
    formData.append('treatment_id', id);

    fetch('<?php echo BASE_URL; ?>/treatment/store.php', {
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
            showToast(data.message || 'Failed to delete treatment!', 'error');
        }
    })
    .catch(err => {
        showToast('Server error while deleting treatment!', 'error');
    });
}
</script>

<!-- Import Treatments Modal -->
<div class="modal fade" id="importTreatmentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title fw-semibold">Import Treatments (Excel / CSV)</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="importTreatmentForm" onsubmit="submitTreatmentImport(event)">
                <div class="modal-body">
                    <div class="mb-2">
                        <label class="form-label small mb-1">Select File (.csv or .xlsx)</label>
                        <input type="file" name="import_file" class="form-control form-control-sm" accept=".csv,.xlsx" required>
                    </div>
                    <div class="small text-muted mb-2">Columns: SR NO, TREATMENT CATEGORY, TREATMENT, DEFAULT CHARGES, LAB TASK APPLICABLE, ACTIVE, NOTES</div>
                    <a href="<?php echo BASE_URL; ?>/treatment/import.php?sample=1" class="small text-primary text-decoration-none">
                        <i class="fa-solid fa-download me-1"></i>Download Sample CSV
                    </a>
                    <div id="importTreatmentMsg" class="small mt-2 d-none"></div>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-primary btn-sm">Import</button>
                </div>
            </form>
        </div>
    </div>
</div>
<script>
async function submitTreatmentImport(e) {
    e.preventDefault();
    const msgEl = document.getElementById('importTreatmentMsg');
    msgEl.classList.add('d-none');
    try {
        const res = await fetch(<?php echo json_encode(BASE_URL . '/treatment/import.php'); ?>, {
            method: 'POST',
            body: new FormData(e.currentTarget)
        });
        const data = await res.json();
        if (data.status === 'success') {
            msgEl.textContent = data.message || 'Import completed.';
            msgEl.className = 'small mt-2 text-success fw-semibold';
            if (typeof showToast === 'function') showToast(data.message, 'success');
            setTimeout(() => window.location.reload(), 1800);
        } else {
            msgEl.textContent = data.message || 'Import failed.';
            msgEl.className = 'small mt-2 text-danger';
        }
    } catch (err) {
        msgEl.textContent = 'Import failed.';
        msgEl.className = 'small mt-2 text-danger';
    }
}
</script>

<?php require_once __DIR__ . '/../../../../includes/footer.php'; ?>
