<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\emr\treatment_category\index.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

$pageTitle = "Treatment Category List";

// Filter Status and Search matching 1st screenshot
$statusFilter = isset($_GET['status']) ? clean_input($conn, $_GET['status']) : 'Active';
$search = isset($_GET['search']) ? clean_input($conn, $_GET['search']) : '';
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$perPage = 10;
$offset = ($page - 1) * $perPage;

$whereSql = "WHERE 1=1";
if ($statusFilter === 'Active') {
    $whereSql .= " AND is_active = 1";
} elseif ($statusFilter === 'Inactive') {
    $whereSql .= " AND is_active = 0";
}

if (!empty($search)) {
    $whereSql .= " AND name LIKE '%$search%'";
}

$countRes = mysqli_query($conn, "SELECT COUNT(*) AS total FROM treatment_categories $whereSql");
$totalCount = mysqli_fetch_assoc($countRes)['total'] ?? 0;

$res = mysqli_query($conn, "SELECT * FROM treatment_categories $whereSql ORDER BY id DESC LIMIT $offset, $perPage");
$categories = [];
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $categories[] = $row;
    }
}
$count = $totalCount;
require_once __DIR__ . '/../../../../includes/pagination.php';

require_once __DIR__ . '/../../../../includes/header.php';
?>

<div class="operatory-page-container">
    <!-- Page Title matching 1st screenshot -->
    <h4 class="operatory-title">Treatment Category List</h4>

    <!-- Filter & Action Bar matching screenshot 1 -->
    <div class="operatory-filter-bar">
        <!-- Left Filter: Search input, Status dropdown, View button, Reset button -->
        <form method="GET" action="<?php echo BASE_URL; ?>/treatment-category" class="operatory-filter-left flex-wrap">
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
            <a href="<?php echo BASE_URL; ?>/treatment-category" class="btn-operatory-reset">Reset</a>
        </form>

        <!-- Right Action Buttons: + New, Excel icon, PDF icon, Print icon -->
        <div class="operatory-filter-right">
            <button type="button" class="btn-operatory-new" onclick="openCategoryModal()">
                + New
            </button>
            <a href="<?php echo BASE_URL; ?>/modules/settings/emr/treatment_category/export.php?type=excel&status=<?php echo urlencode($statusFilter); ?>&search=<?php echo urlencode($search); ?>" class="export-icon-btn export-excel" title="Export Excel">
                <i class="fa-solid fa-file-excel"></i>
            </a>
            <a href="javascript:void(0);" onclick="downloadTableAsPDF('.treatment-category-table-box', 'Treatment_Category_List.pdf', 'Treatment Category List')" class="export-icon-btn export-pdf" title="Download PDF">
                <i class="fa-solid fa-file-pdf"></i>
            </a>
            <a href="javascript:void(0);" onclick="window.print();" class="export-icon-btn export-print" title="Print">
                <i class="fa-solid fa-print"></i>
            </a>
        </div>
    </div>

    <!-- Treatment Category Table matching 1st screenshot -->
    <div class="operatory-table-box printable-area treatment-category-table-box">
        <div class="print-only-title d-none">
            <h3>Roots Dental Clinic - Treatment Category List</h3>
        </div>
        <table class="operatory-table">
            <thead>
                <tr>
                    <th>
                        TREATMENT CATEGORY 
                        <i class="fa-solid fa-arrow-down-up-across-line ms-1 text-secondary opacity-50"></i>
                        <i class="fa-solid fa-filter ms-1 text-secondary opacity-50"></i>
                    </th>
                    <th>ACTIVE</th>
                    <th class="no-print text-end" style="width: 45px;"></th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($categories)): ?>
                    <?php foreach ($categories as $cat): ?>
                        <tr>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <span class="category-color-dot" style="background-color: <?php echo htmlspecialchars($cat['color_code'] ?: '#09094e'); ?>;"></span>
                                    <span class="fw-semibold text-dark"><?php echo htmlspecialchars($cat['name']); ?></span>
                                </div>
                            </td>
                            <td>
                                <label class="ios-switch">
                                    <input type="checkbox" <?php echo !empty($cat['is_active']) ? 'checked' : ''; ?> onchange="toggleRecordStatus('treatment_categories', <?php echo $cat['id']; ?>, this)">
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
                                            <a class="dropdown-item" href="javascript:void(0);" onclick='editCategory(<?php echo json_encode($cat, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>)'>
                                                <i class="fa-regular fa-pen-to-square me-2 text-primary"></i> Edit
                                            </a>
                                        </li>
                                        <li>
                                            <a class="dropdown-item text-danger" href="javascript:void(0);" onclick="deleteCategory(<?php echo $cat['id']; ?>, '<?php echo htmlspecialchars(addslashes($cat['name'])); ?>')">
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
                        <td colspan="3" class="text-center py-4 text-muted">No treatment categories found. Click "+ New" to add one.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- Table Pagination Footer -->
        <?php render_pagination($count, $page, $perPage, BASE_URL . '/treatment-category', ['status' => $statusFilter, 'search' => $search]); ?>
    </div>
</div>

<!-- ================= MODAL: ADD / EDIT TREATMENT CATEGORY (Exact Replica of 2nd & 3rd Screenshot) ================= -->
<div id="categoryModal" class="custom-modal-backdrop d-none">
    <div class="custom-modal-dialog category-modal-dialog">
        <div class="modal-header-bestosys category-modal-header">
            <div class="d-flex align-items-center gap-2">
                <span class="series-logo-icon">𝒷</span>
                <h5 class="modal-title-text" id="categoryModalTitle">Add Treatment Category</h5>
            </div>
            <button type="button" class="modal-close-icon" onclick="closeCategoryModal()"><i class="fa-solid fa-xmark"></i></button>
        </div>

        <form id="categoryForm" class="series-modal-body">
            <input type="hidden" name="form_action" id="cat_form_action" value="create_category">
            <input type="hidden" name="category_id" id="cat_category_id" value="">

            <!-- Row 1: Treatment Label + Treatment Category Input -->
            <div class="series-form-row">
                <div class="series-row-label">
                    <span>Treatment</span>
                </div>
                <div class="series-row-content">
                    <div class="outline-field-wrap mb-0">
                        <span class="outline-floating-label">Treatment Category<span class="required-star">*</span></span>
                        <input type="text" name="name" id="cat_name" class="outline-input" required placeholder="Treatment Category">
                    </div>

                    <!-- Row 2: Treatment Category Color matching screenshot -->
                    <div class="d-flex align-items-center gap-3 mt-4">
                        <span class="text-secondary fw-semibold category-color-label">Treatment Category Color</span>
                        <div class="d-flex align-items-center gap-2">
                            <input type="color" name="color_code" id="cat_color_code" class="category-color-picker" value="#09094e" onchange="updateColorHex(this.value)">
                            <span id="cat_color_hex" class="category-color-hex">#09094e</span>
                        </div>
                    </div>

                    <!-- Row 3: Notes Field -->
                    <div class="mt-4">
                        <div class="outline-field-wrap mb-0">
                            <span class="outline-floating-label">Notes</span>
                            <textarea name="notes" id="cat_notes" class="outline-textarea category-notes-textarea" placeholder="Notes (Optional)"></textarea>
                        </div>
                    </div>

                    <!-- Active Checkbox -->
                    <div class="mt-3">
                        <label class="custom-radio-item">
                            <input type="checkbox" name="is_active" id="cat_is_active" value="1" checked> Active
                        </label>
                    </div>
                </div>
            </div>

            <!-- Bottom Actions: CANCEL and SAVE -->
            <div class="d-flex align-items-center justify-content-end gap-3 pt-3 border-top mt-4">
                <button type="button" class="btn-form-cancel" onclick="closeCategoryModal()">CANCEL</button>
                <button type="submit" class="btn-form-save">SAVE</button>
            </div>
        </form>
    </div>
</div>

<script>
function updateColorHex(color) {
    document.getElementById('cat_color_hex').innerText = color.toUpperCase();
}

function openCategoryModal() {
    document.getElementById('categoryModalTitle').innerText = 'Add Treatment Category';
    document.getElementById('cat_form_action').value = 'create_category';
    document.getElementById('cat_category_id').value = '';
    document.getElementById('cat_name').value = '';
    document.getElementById('cat_color_code').value = '#09094e';
    document.getElementById('cat_color_hex').innerText = '#09094E';
    document.getElementById('cat_notes').value = '';
    document.getElementById('cat_is_active').checked = true;
    document.getElementById('categoryModal').classList.remove('d-none');
}

function closeCategoryModal() {
    document.getElementById('categoryModal').classList.add('d-none');
}

function editCategory(cat) {
    document.getElementById('categoryModalTitle').innerText = 'Edit Treatment Category';
    document.getElementById('cat_form_action').value = 'update_category';
    document.getElementById('cat_category_id').value = cat.id;
    document.getElementById('cat_name').value = cat.name;
    
    const color = cat.color_code || '#09094E';
    document.getElementById('cat_color_code').value = color;
    document.getElementById('cat_color_hex').innerText = color.toUpperCase();

    document.getElementById('cat_notes').value = cat.notes || '';
    document.getElementById('cat_is_active').checked = (cat.is_active == 1);
    document.getElementById('categoryModal').classList.remove('d-none');
}

// AJAX Form Submission
document.getElementById('categoryForm').addEventListener('submit', function(e) {
    e.preventDefault();
    const saveBtn = this.querySelector('.btn-form-save');
    const originalText = saveBtn.innerText;
    saveBtn.innerText = 'SAVING...';
    saveBtn.disabled = true;

    const formData = new FormData(this);

    fetch('<?php echo BASE_URL; ?>/modules/settings/emr/treatment_category/store.php', {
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
            closeCategoryModal();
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
        showToast('Server error while saving category!', 'error');
    });
});

// AJAX Delete Category
function deleteCategory(id, name) {
    if (!confirm(`Are you sure you want to delete category "${name}"?`)) {
        return;
    }

    const formData = new FormData();
    formData.append('form_action', 'delete_category');
    formData.append('category_id', id);

    fetch('<?php echo BASE_URL; ?>/modules/settings/emr/treatment_category/store.php', {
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
            showToast(data.message || 'Failed to delete category!', 'error');
        }
    })
    .catch(err => {
        showToast('Server error while deleting category!', 'error');
    });
}
</script>

<?php require_once __DIR__ . '/../../../../includes/footer.php'; ?>
