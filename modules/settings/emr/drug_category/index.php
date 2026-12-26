<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\emr\drug_category\index.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

$pageTitle = "Drug Category List";

// Filter Status and Search matching 1st screenshot
$statusFilter = isset($_GET['status']) ? clean_input($conn, $_GET['status']) : 'Active';
$search = isset($_GET['search']) ? clean_input($conn, $_GET['search']) : '';
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$perPage = list_per_page(10);
$offset = ($page - 1) * $perPage;

$whereSql = "WHERE 1=1";
if ($statusFilter === 'Active') {
    $whereSql .= " AND is_active = 1";
} elseif ($statusFilter === 'Inactive') {
    $whereSql .= " AND is_active = 0";
}

if (!empty($search)) {
    $whereSql .= " AND (name LIKE '%$search%' OR type_name LIKE '%$search%')";
}

$countRes = mysqli_query($conn, "SELECT COUNT(*) AS total FROM drug_categories $whereSql");
$totalCount = mysqli_fetch_assoc($countRes)['total'] ?? 0;

$res = mysqli_query($conn, "SELECT * FROM drug_categories $whereSql ORDER BY id DESC LIMIT $offset, $perPage");
$drugCategories = [];
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $drugCategories[] = $row;
    }
}
$count = $totalCount;
require_once __DIR__ . '/../../../../includes/pagination.php';

require_once __DIR__ . '/../../../../includes/header.php';
?>

<div class="operatory-page-container">
    <!-- Page Title matching 1st screenshot -->
    <h4 class="operatory-title">Drug Category List</h4>

    <!-- Filter & Action Bar matching screenshot 1 -->
    <div class="operatory-filter-bar">
        <!-- Left Filter: Status dropdown, View button, Reset button -->
        <form method="GET" action="<?php echo BASE_URL; ?>/drug-category" class="operatory-filter-left flex-wrap">
            <div class="operatory-status-wrap">
                <span class="outline-floating-label">Status</span>
                <select name="status" class="operatory-status-select">
                    <option value="Active" <?php echo ($statusFilter === 'Active') ? 'selected' : ''; ?>>Active</option>
                    <option value="All" <?php echo ($statusFilter === 'All') ? 'selected' : ''; ?>>All</option>
                    <option value="Inactive" <?php echo ($statusFilter === 'Inactive') ? 'selected' : ''; ?>>Inactive</option>
                </select>
            </div>
            <button type="submit" class="btn-operatory-view">View</button>
            <a href="<?php echo BASE_URL; ?>/drug-category" class="btn-operatory-reset">Reset</a>
        </form>

        <!-- Right Action Buttons: + New, Excel icon, PDF icon, Print icon -->
        <div class="operatory-filter-right">
            <button type="button" class="btn-operatory-new" onclick="openDrugCategoryModal()">
                + New
            </button>
            <a href="<?php echo BASE_URL; ?>/drug-category/export.php?type=excel&status=<?php echo urlencode($statusFilter); ?>" class="export-icon-btn export-excel" title="Export Excel">
                <i class="fa-solid fa-file-excel"></i>
            </a>
            <a href="javascript:void(0);" onclick="downloadTableAsPDF('.drug-category-table-box', 'Drug_Category_List.pdf', 'Drug Category List')" class="export-icon-btn export-pdf" title="Download PDF">
                <i class="fa-solid fa-file-pdf"></i>
            </a>
            <a href="javascript:void(0);" onclick="printTableAsPDF('.drug-category-table-box', 'Drug_Category_List.pdf', 'Drug Category List')" class="export-icon-btn export-print" title="Print">
                <i class="fa-solid fa-print"></i>
            </a>
        </div>
    </div>

    <!-- Drug Category Table matching 1st screenshot -->
    <div class="operatory-table-box printable-area drug-category-table-box">
        <div class="print-only-title d-none">
            <h3>Roots Dental Clinic - Drug Category List</h3>
        </div>
        <table class="operatory-table">
            <thead>
                <tr>
                    <th>
                        DRUG CATEGORY NAME 
                        <i class="fa-solid fa-arrow-down-up-across-line ms-1 text-secondary opacity-50"></i>
                        <i class="fa-solid fa-filter ms-1 text-secondary opacity-50"></i>
                    </th>
                    <th>TYPE NAME</th>
                    <th>ACTIVE</th>
                    <th class="no-print text-end" style="width: 45px;"></th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($drugCategories)): ?>
                    <?php foreach ($drugCategories as $item): ?>
                        <tr>
                            <td>
                                <span class="fw-semibold text-dark"><?php echo htmlspecialchars($item['name']); ?></span>
                            </td>
                            <td>
                                <?php echo htmlspecialchars($item['type_name'] ?? ''); ?>
                            </td>
                            <td>
                                <label class="ios-switch">
                                    <input type="checkbox" <?php echo !empty($item['is_active']) ? 'checked' : ''; ?> onchange="toggleRecordStatus('drug_categories', <?php echo $item['id']; ?>, this)">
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
                                            <a class="dropdown-item" href="javascript:void(0);" onclick='editDrugCategory(<?php echo json_encode($item, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>)'>
                                                <i class="fa-regular fa-pen-to-square me-2 text-primary"></i> Edit
                                            </a>
                                        </li>
                                        <li>
                                            <a class="dropdown-item text-danger" href="javascript:void(0);" onclick="deleteDrugCategory(<?php echo $item['id']; ?>, '<?php echo htmlspecialchars(addslashes($item['name'])); ?>')">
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
                        <td colspan="4" class="text-center py-4 text-muted">No drug categories found. Click "+ New" to add one.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- Table Pagination Footer -->
        <?php render_pagination($count, $page, $perPage, BASE_URL . '/drug-category', ['status' => $statusFilter, 'search' => $search]); ?>
    </div>
</div>

<!-- ================= MODAL: ADD / EDIT DRUG CATEGORY (Exact Replica of 2nd Screenshot) ================= -->
<div id="drugCategoryModal" class="custom-modal-backdrop d-none">
    <div class="custom-modal-dialog category-modal-dialog">
        <div class="modal-header-bestosys category-modal-header">
            <div class="d-flex align-items-center gap-2">
                <span class="series-logo-icon">𝒷</span>
                <h5 class="modal-title-text" id="drugCategoryModalTitle">Add Drug Category</h5>
            </div>
            <button type="button" class="modal-close-icon" onclick="closeDrugCategoryModal()"><i class="fa-solid fa-xmark"></i></button>
        </div>

        <form id="drugCategoryForm" class="series-modal-body">
            <input type="hidden" name="form_action" id="dc_form_action" value="create_drug_category">
            <input type="hidden" name="drug_category_id" id="dc_category_id" value="">

            <!-- Row 1: Drug Category Details Label + Drug Category Name* + Type Name (matching 2nd screenshot) -->
            <div class="series-form-row">
                <div class="series-row-label">
                    <span>Drug Category Details</span>
                </div>
                <div class="series-row-content">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Drug Category Name<span class="required-star">*</span></span>
                                <input type="text" name="name" id="dc_name" class="outline-input" required placeholder="Drug Category Name">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Type Name</span>
                                <input type="text" name="type_name" id="dc_type_name" class="outline-input" placeholder="Type Name">
                            </div>
                        </div>
                    </div>

                    <!-- Row 2: Active Checkbox (matching 2nd screenshot) -->
                    <div class="mt-4">
                        <label class="custom-radio-item">
                            <input type="checkbox" name="is_active" id="dc_is_active" value="1" checked> Active
                        </label>
                    </div>
                </div>
            </div>

            <!-- Bottom Actions: CANCEL and SAVE (matching screenshot) -->
            <div class="d-flex align-items-center justify-content-end gap-3 pt-3 border-top mt-4">
                <button type="button" class="btn-form-cancel" onclick="closeDrugCategoryModal()">CANCEL</button>
                <button type="submit" class="btn-form-save">SAVE</button>
            </div>
        </form>
    </div>
</div>

<script>
function openDrugCategoryModal() {
    document.getElementById('drugCategoryModalTitle').innerText = 'Add Drug Category';
    document.getElementById('dc_form_action').value = 'create_drug_category';
    document.getElementById('dc_category_id').value = '';
    document.getElementById('dc_name').value = '';
    document.getElementById('dc_type_name').value = '';
    document.getElementById('dc_is_active').checked = true;
    document.getElementById('drugCategoryModal').classList.remove('d-none');
}

function closeDrugCategoryModal() {
    document.getElementById('drugCategoryModal').classList.add('d-none');
}

function editDrugCategory(item) {
    document.getElementById('drugCategoryModalTitle').innerText = 'Edit Drug Category';
    document.getElementById('dc_form_action').value = 'update_drug_category';
    document.getElementById('dc_category_id').value = item.id;
    document.getElementById('dc_name').value = item.name;
    document.getElementById('dc_type_name').value = item.type_name || '';
    document.getElementById('dc_is_active').checked = (item.is_active == 1);
    document.getElementById('drugCategoryModal').classList.remove('d-none');
}

// AJAX Form Submission
document.getElementById('drugCategoryForm').addEventListener('submit', function(e) {
    e.preventDefault();
    const saveBtn = this.querySelector('.btn-form-save');
    const originalText = saveBtn.innerText;
    saveBtn.innerText = 'SAVING...';
    saveBtn.disabled = true;

    const formData = new FormData(this);

    fetch('<?php echo BASE_URL; ?>/drug-category/store.php', {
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
            closeDrugCategoryModal();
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
        showToast('Server error while saving drug category!', 'error');
    });
});

// AJAX Delete Drug Category
function deleteDrugCategory(id, name) {
    if (!confirm(`Are you sure you want to delete drug category "${name}"?`)) {
        return;
    }

    const formData = new FormData();
    formData.append('form_action', 'delete_drug_category');
    formData.append('drug_category_id', id);

    fetch('<?php echo BASE_URL; ?>/drug-category/store.php', {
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
            showToast(data.message || 'Failed to delete drug category!', 'error');
        }
    })
    .catch(err => {
        showToast('Server error while deleting drug category!', 'error');
    });
}
</script>

<?php require_once __DIR__ . '/../../../../includes/footer.php'; ?>
