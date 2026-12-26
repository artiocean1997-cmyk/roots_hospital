<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\inventory_accounting\inventory_category\index.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

$pageTitle = "Inventory Category List";

// Filters & Search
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
    $whereSql .= " AND category_name LIKE '%$search%'";
}

$countRes = mysqli_query($conn, "SELECT COUNT(*) AS total FROM inventory_categories $whereSql");
$totalCount = mysqli_fetch_assoc($countRes)['total'] ?? 0;

$query = "SELECT * FROM inventory_categories $whereSql ORDER BY id DESC LIMIT $offset, $perPage";
$res = mysqli_query($conn, $query);
$categoriesList = [];
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $categoriesList[] = $row;
    }
}
$count = $totalCount;
require_once __DIR__ . '/../../../../includes/pagination.php';
require_once __DIR__ . '/../../../../includes/header.php';
?>

<div class="operatory-page-container">
    <!-- Page Title matching screenshot -->
    <h4 class="operatory-title">Inventory Category List</h4>

    <!-- Filter & Action Bar matching screenshot (Search input + Status dropdown + View + Reset) -->
    <div class="operatory-filter-bar">
        <form method="GET" action="<?php echo BASE_URL; ?>/inventory-categories" class="operatory-filter-left d-flex align-items-center gap-2 flex-wrap">
            <div class="outline-field-wrap mb-0" style="width: 180px;">
                <input type="text" name="search" class="outline-input" placeholder="Search" value="<?php echo htmlspecialchars($search); ?>">
            </div>

            <div class="operatory-status-wrap">
                <span class="outline-floating-label">Status</span>
                <select name="status" class="operatory-status-select no-search-select">
                    <option value="Active" <?php echo ($statusFilter === 'Active') ? 'selected' : ''; ?>>Active</option>
                    <option value="All" <?php echo ($statusFilter === 'All') ? 'selected' : ''; ?>>All</option>
                    <option value="Inactive" <?php echo ($statusFilter === 'Inactive') ? 'selected' : ''; ?>>Inactive</option>
                </select>
            </div>
            <button type="submit" class="btn-operatory-view">View</button>
            <a href="<?php echo BASE_URL; ?>/inventory-categories" class="btn-operatory-reset">Reset</a>
        </form>

        <!-- Right Action Buttons: + New, Excel icon, PDF icon, Print icon -->
        <div class="operatory-filter-right">
            <button type="button" class="btn-operatory-new" onclick="openCategoryModal()">
                + New
            </button>
            <a href="<?php echo BASE_URL; ?>/inventory-categories/export.php?type=excel&status=<?php echo urlencode($statusFilter); ?>" class="export-icon-btn export-excel" title="Export Excel">
                <i class="fa-solid fa-file-excel"></i>
            </a>
            <a href="javascript:void(0);" onclick="downloadTableAsPDF('.inventory-cat-table-box', 'Inventory_Category_List.pdf', 'Inventory Category List')" class="export-icon-btn export-pdf" title="Download PDF">
                <i class="fa-solid fa-file-pdf"></i>
            </a>
            <a href="javascript:void(0);" onclick="printTableAsPDF('.inventory-cat-table-box', 'Inventory_Category_List.pdf', 'Inventory Category List')" class="export-icon-btn export-print" title="Print">
                <i class="fa-solid fa-print"></i>
            </a>
        </div>
    </div>

    <!-- Category Table matching screenshot -->
    <div class="operatory-table-box printable-area inventory-cat-table-box">
        <div class="print-only-title d-none">
            <h3>Roots Dental Clinic - Inventory Category List</h3>
        </div>
        <table class="operatory-table">
            <thead>
                <tr>
                    <th>INVENTORY CATEGORY NAME</th>
                    <th>ACTIVE</th>
                    <th>NOTES</th>
                    <th class="no-print text-end" style="width: 45px;"></th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($categoriesList)): ?>
                    <?php foreach ($categoriesList as $item): ?>
                        <tr>
                            <td>
                                <span class="fw-semibold text-dark"><?php echo htmlspecialchars($item['category_name'] ?? ''); ?></span>
                            </td>
                            <td>
                                <label class="ios-switch">
                                    <input type="checkbox" <?php echo !empty($item['is_active']) ? 'checked' : ''; ?> onchange="toggleRecordStatus('inventory_categories', <?php echo $item['id']; ?>, this)">
                                    <span class="ios-slider"></span>
                                </label>
                            </td>
                            <td>
                                <span class="text-secondary"><?php echo htmlspecialchars($item['notes'] ?? ''); ?></span>
                            </td>
                            <td class="no-print text-end">
                                <div class="dropdown">
                                    <span class="operatory-row-actions" data-bs-toggle="dropdown" aria-expanded="false">
                                        <i class="fa-solid fa-ellipsis-vertical"></i>
                                    </span>
                                    <ul class="dropdown-menu table-action-dropdown-menu shadow-sm border">
                                        <li>
                                            <a class="dropdown-item" href="javascript:void(0);" onclick='editCategory(<?php echo json_encode($item, JSON_HEX_APOS | JSON_HEX_QUOT); ?>)'>
                                                <i class="fa-regular fa-pen-to-square me-2 text-primary"></i> Edit
                                            </a>
                                        </li>
                                        <li>
                                            <a class="dropdown-item text-danger" href="javascript:void(0);" onclick="deleteCategory(<?php echo $item['id']; ?>, '<?php echo htmlspecialchars(addslashes($item['category_name']), ENT_QUOTES); ?>')">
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
                        <td colspan="4" class="text-center py-4 text-muted">No inventory categories found. Click "+ New" to add one.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- Table Pagination Footer -->
        <?php render_pagination($count, $page, $perPage, BASE_URL . '/inventory-categories', ['status' => $statusFilter, 'search' => $search]); ?>
    </div>
</div>

<!-- ================= MODAL: ADD / EDIT INVENTORY CATEGORY (Matching Screenshot) ================= -->
<div id="categoryModal" class="custom-modal-backdrop d-none">
    <div class="custom-modal-dialog category-modal-dialog" style="max-width: 680px;">
        <div class="modal-header-bestosys category-modal-header">
            <div class="d-flex align-items-center gap-2">
                <span class="series-logo-icon">𝒷</span>
                <h5 class="modal-title-text" id="categoryModalTitle">Add Inventory Category</h5>
            </div>
            <button type="button" class="modal-close-icon" onclick="closeCategoryModal()"><i class="fa-solid fa-xmark"></i></button>
        </div>

        <form id="categoryForm" class="series-modal-body" autocomplete="off">
            <input type="hidden" name="form_action" id="category_form_action" value="create_category">
            <input type="hidden" name="category_id" id="category_id" value="">

            <!-- SECTION 1: Inventory Details -->
            <div class="series-form-row mb-0">
                <div class="series-row-label">
                    <span>Inventory</span>
                </div>
                <div class="series-row-content">
                    <!-- Category Name* -->
                    <div class="outline-field-wrap mb-3">
                        <span class="outline-floating-label">Inventory Category Name<span class="required-star">*</span></span>
                        <input type="text" name="category_name" id="cat_name_input" class="outline-input" placeholder="Inventory Category Name" required>
                    </div>

                    <!-- Notes -->
                    <div class="outline-field-wrap mb-3">
                        <span class="outline-floating-label">Notes</span>
                        <textarea name="notes" id="cat_notes_input" class="outline-textarea category-notes-textarea" placeholder="Notes"></textarea>
                    </div>

                    <!-- Active Checkbox -->
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="custom-radio-item mb-0">
                                <input type="checkbox" name="is_active" id="cat_is_active" value="1" checked> Active
                            </label>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Modal Footer Buttons matching Screenshot: CANCEL & SAVE -->
            <div class="custom-modal-footer mt-4">
                <button type="button" class="btn-form-cancel" onclick="closeCategoryModal()">CANCEL</button>
                <button type="submit" class="btn-form-save">SAVE</button>
            </div>
        </form>
    </div>
</div>

<script>
function openCategoryModal() {
    document.getElementById('categoryModalTitle').innerText = 'Add Inventory Category';
    document.getElementById('category_form_action').value = 'create_category';
    document.getElementById('category_id').value = '';
    document.getElementById('cat_name_input').value = '';
    document.getElementById('cat_notes_input').value = '';
    document.getElementById('cat_is_active').checked = true;

    document.getElementById('categoryModal').classList.remove('d-none');
    document.getElementById('cat_name_input').focus();
}

function closeCategoryModal() {
    document.getElementById('categoryModal').classList.add('d-none');
}

function editCategory(item) {
    document.getElementById('categoryModalTitle').innerText = 'Edit Inventory Category';
    document.getElementById('category_form_action').value = 'edit_category';
    document.getElementById('category_id').value = item.id;
    document.getElementById('cat_name_input').value = item.category_name || '';
    document.getElementById('cat_notes_input').value = item.notes || '';
    document.getElementById('cat_is_active').checked = (item.is_active == 1);

    document.getElementById('categoryModal').classList.remove('d-none');
    document.getElementById('cat_name_input').focus();
}

function deleteCategory(id, name) {
    if (confirm('Are you sure you want to delete inventory category: "' + name + '"?')) {
        const formData = new FormData();
        formData.append('form_action', 'delete_category');
        formData.append('category_id', id);

        fetch('<?php echo BASE_URL; ?>/inventory-categories/store.php', {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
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
                showToast(data.message || 'Error deleting inventory category', 'error');
            }
        })
        .catch(err => {
            console.error(err);
            showToast('Server error while deleting.', 'error');
        });
    }
}

document.getElementById('categoryForm').addEventListener('submit', function(e) {
    e.preventDefault();

    const saveBtn = this.querySelector('.btn-form-save');
    const originalText = saveBtn.innerText;
    saveBtn.innerText = 'SAVING...';
    saveBtn.disabled = true;

    const formData = new FormData(this);

    fetch('<?php echo BASE_URL; ?>/inventory-categories/store.php', {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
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
            showToast(data.message || 'Error saving inventory category', 'error');
        }
    })
    .catch(err => {
        console.error(err);
        saveBtn.innerText = originalText;
        saveBtn.disabled = false;
        showToast('Server error while saving.', 'error');
    });
});
</script>

<?php require_once __DIR__ . '/../../../../includes/footer.php'; ?>
