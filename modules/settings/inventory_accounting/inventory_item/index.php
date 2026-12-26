<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\inventory_accounting\inventory_item\index.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();
ensure_inventory_item_reorder_columns($conn);

$pageTitle = "Inventory Item List";

// Filters & Search
$statusFilter = isset($_GET['status']) ? clean_input($conn, $_GET['status']) : 'Active';
$categoryFilter = isset($_GET['category']) ? clean_input($conn, $_GET['category']) : '';
$search = isset($_GET['search']) ? clean_input($conn, $_GET['search']) : '';
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$perPage = list_per_page(10);
$offset = ($page - 1) * $perPage;

// Fetch categories for dropdown
$categoriesQuery = mysqli_query($conn, "SELECT id, category_name FROM inventory_categories WHERE is_active = 1 ORDER BY category_name ASC");
$allCategories = [];
if ($categoriesQuery) {
    while ($cat = mysqli_fetch_assoc($categoriesQuery)) {
        $allCategories[] = $cat;
    }
}

$whereSql = "WHERE 1=1";
if ($statusFilter === 'Active') {
    $whereSql .= " AND i.is_active = 1";
} elseif ($statusFilter === 'Inactive') {
    $whereSql .= " AND i.is_active = 0";
}

if (!empty($categoryFilter)) {
    $whereSql .= " AND i.category_id = '" . intval($categoryFilter) . "'";
}

if (!empty($search)) {
    $whereSql .= " AND (i.item_name LIKE '%$search%' OR i.preferred_brands LIKE '%$search%')";
}

$countRes = mysqli_query($conn, "SELECT COUNT(*) AS total FROM inventory_items i LEFT JOIN inventory_categories c ON i.category_id = c.id $whereSql");
$totalCount = mysqli_fetch_assoc($countRes)['total'] ?? 0;

$query = "SELECT i.*, c.category_name 
          FROM inventory_items i 
          LEFT JOIN inventory_categories c ON i.category_id = c.id 
          $whereSql 
          ORDER BY i.id DESC 
          LIMIT $offset, $perPage";
$res = mysqli_query($conn, $query);
$itemsList = [];
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $itemsList[] = $row;
    }
}
$count = $totalCount;
require_once __DIR__ . '/../../../../includes/pagination.php';
require_once __DIR__ . '/../../../../includes/header.php';
?>

<div class="operatory-page-container">
    <!-- Page Title matching screenshot -->
    <h4 class="operatory-title">Inventory Item List</h4>

    <!-- Filter & Action Bar matching screenshot: Category dropdown + Search input + Status dropdown + View + Reset -->
    <div class="operatory-filter-bar">
        <form method="GET" action="<?php echo BASE_URL; ?>/inventory-items" class="operatory-filter-left d-flex align-items-center gap-2 flex-wrap">
            <!-- Category Filter -->
            <div class="operatory-status-wrap" style="min-width: 170px;">
                <span class="outline-floating-label">Category</span>
                <select name="category" class="operatory-status-select no-search-select">
                    <option value="">All Categories</option>
                    <?php foreach ($allCategories as $c): ?>
                        <option value="<?php echo $c['id']; ?>" <?php echo ($categoryFilter == $c['id']) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($c['category_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Search Field -->
            <div class="outline-field-wrap mb-0" style="width: 220px;">
                <input type="text" name="search" class="outline-input" placeholder="Search" value="<?php echo htmlspecialchars($search); ?>">
            </div>

            <!-- Status Filter -->
            <div class="operatory-status-wrap">
                <span class="outline-floating-label">Status</span>
                <select name="status" class="operatory-status-select no-search-select">
                    <option value="Active" <?php echo ($statusFilter === 'Active') ? 'selected' : ''; ?>>Active</option>
                    <option value="All" <?php echo ($statusFilter === 'All') ? 'selected' : ''; ?>>All</option>
                    <option value="Inactive" <?php echo ($statusFilter === 'Inactive') ? 'selected' : ''; ?>>Inactive</option>
                </select>
            </div>

            <button type="submit" class="btn-operatory-view">View</button>
            <a href="<?php echo BASE_URL; ?>/inventory-items" class="btn-operatory-reset">Reset</a>
        </form>

        <!-- Right Action Buttons: + New, Excel icon, PDF icon, Print icon -->
        <div class="operatory-filter-right">
            <button type="button" class="btn-operatory-new" onclick="openItemModal()">
                + New
            </button>
            <a href="<?php echo BASE_URL; ?>/inventory-items/export.php?type=excel&status=<?php echo urlencode($statusFilter); ?>&category=<?php echo urlencode($categoryFilter); ?>" class="export-icon-btn export-excel" title="Export Excel">
                <i class="fa-solid fa-file-excel"></i>
            </a>
            <a href="javascript:void(0);" onclick="downloadTableAsPDF('.inventory-item-table-box', 'Inventory_Item_List.pdf', 'Inventory Item List')" class="export-icon-btn export-pdf" title="Download PDF">
                <i class="fa-solid fa-file-pdf"></i>
            </a>
            <a href="javascript:void(0);" onclick="printTableAsPDF('.inventory-item-table-box', 'Inventory_Item_List.pdf', 'Inventory Item List')" class="export-icon-btn export-print" title="Print">
                <i class="fa-solid fa-print"></i>
            </a>
        </div>
    </div>

    <!-- Inventory Item Table matching screenshot -->
    <div class="operatory-table-box printable-area inventory-item-table-box table-responsive">
        <div class="print-only-title d-none">
            <h3>Roots Dental Clinic - Inventory Item List</h3>
        </div>
        <table class="operatory-table">
            <thead>
                <tr>
                    <th>INVENTORY ITEM</th>
                    <th>CATEGORY</th>
                    <th>PREFERRED BRANDS</th>
                    <th>UNIT OF MEASURE CODE</th>
                    <th>UNIT OF MEASURE DESCRIPTION</th>
                    <th>STOCK COUNT</th>
                    <th>NOTES</th>
                    <th>ACTIVE</th>
                    <th class="no-print text-end" style="width: 45px;"></th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($itemsList)): ?>
                    <?php foreach ($itemsList as $item): ?>
                        <tr>
                            <td>
                                <span class="fw-semibold text-dark"><?php echo htmlspecialchars($item['item_name'] ?? ''); ?></span>
                            </td>
                            <td>
                                <span class="text-secondary"><?php echo htmlspecialchars($item['category_name'] ?? '-'); ?></span>
                            </td>
                            <td>
                                <span class="text-secondary"><?php echo htmlspecialchars($item['preferred_brands'] ?? ''); ?></span>
                            </td>
                            <td>
                                <span class="text-secondary"><?php echo htmlspecialchars($item['uom_code'] ?? ''); ?></span>
                            </td>
                            <td>
                                <span class="text-secondary"><?php echo htmlspecialchars($item['uom_description'] ?? ''); ?></span>
                            </td>
                            <td>
                                <span class="fw-semibold text-dark"><?php echo intval($item['stock_count'] ?? 0); ?></span>
                            </td>
                            <td>
                                <span class="text-secondary"><?php echo htmlspecialchars($item['notes'] ?? ''); ?></span>
                            </td>
                            <td>
                                <label class="ios-switch">
                                    <input type="checkbox" <?php echo !empty($item['is_active']) ? 'checked' : ''; ?> onchange="toggleRecordStatus('inventory_items', <?php echo $item['id']; ?>, this)">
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
                                            <a class="dropdown-item" href="javascript:void(0);" onclick='editItem(<?php echo json_encode($item, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>)'>
                                                <i class="fa-regular fa-pen-to-square me-2 text-primary"></i> Edit
                                            </a>
                                        </li>
                                        <li>
                                            <a class="dropdown-item text-danger" href="javascript:void(0);" onclick="deleteItem(<?php echo $item['id']; ?>, '<?php echo htmlspecialchars(addslashes($item['item_name']), ENT_QUOTES); ?>')">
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
                        <td colspan="9" class="text-center py-4 text-muted">No inventory items found. Click "+ New" to add one.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- Table Pagination Footer -->
        <?php render_pagination($count, $page, $perPage, BASE_URL . '/inventory-items', ['status' => $statusFilter, 'category' => $categoryFilter, 'search' => $search]); ?>
    </div>
</div>

<!-- ================= MODAL: ADD / EDIT INVENTORY ITEM (Matching 2nd Screenshot) ================= -->
<div id="itemModal" class="custom-modal-backdrop d-none">
    <div class="custom-modal-dialog category-modal-dialog" style="max-width: 720px;">
        <div class="modal-header-bestosys category-modal-header">
            <div class="d-flex align-items-center gap-2">
                <span class="series-logo-icon">𝒷</span>
                <h5 class="modal-title-text" id="itemModalTitle">Add Inventory Item</h5>
            </div>
            <button type="button" class="modal-close-icon" onclick="closeItemModal()"><i class="fa-solid fa-xmark"></i></button>
        </div>

        <form id="itemForm" class="series-modal-body" autocomplete="off">
            <input type="hidden" name="form_action" id="item_form_action" value="create_item">
            <input type="hidden" name="item_id" id="item_id" value="">

            <!-- SECTION 1: Inventory Item Details -->
            <div class="series-form-row mb-4">
                <div class="series-row-label">
                    <span>Inventory Item</span>
                </div>
                <div class="series-row-content">
                    <!-- Row 1: Item Name* & Category* -->
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Inventory Item Name<span class="required-star">*</span></span>
                                <input type="text" name="item_name" id="item_name_input" class="outline-input" placeholder="Inventory Item Name" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Category<span class="required-star">*</span></span>
                                <select name="category_id" id="item_category_id" class="outline-select" required>
                                    <option value="">Select Category</option>
                                    <?php foreach ($allCategories as $c): ?>
                                        <option value="<?php echo $c['id']; ?>"><?php echo htmlspecialchars($c['category_name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- Row 2: Preferred Brands -->
                    <div class="row g-3 mb-3">
                        <div class="col-md-12">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Preferred Brands</span>
                                <input type="text" name="preferred_brands" id="item_preferred_brands" class="outline-input" placeholder="Preferred Brands">
                            </div>
                        </div>
                    </div>

                    <!-- Row 3: Unit Of Measure Code & Description -->
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Unit Of Measure Code</span>
                                <select name="uom_code" id="item_uom_code" class="outline-input">
                                    <option value="Carton">Carton</option>
                                    <option value="Box">Box</option>
                                    <option value="Piece">Piece</option>
                                    <option value="Bottle">Bottle</option>
                                    <option value="Packet">Packet</option>
                                    <option value="Strip">Strip</option>
                                    <option value="Set">Set</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Unit Of Measure Description</span>
                                <input type="text" name="uom_description" id="item_uom_desc" class="outline-input" placeholder="Unit Of Measure Description">
                            </div>
                        </div>
                    </div>

                    <!-- Row 4: Stock Count -->
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Stock Count</span>
                                <input type="number" name="stock_count" id="item_stock_count" class="outline-input" placeholder="Stock Count" min="0" step="1" value="0">
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Reorder Level</span>
                                <input type="number" name="reorder_level" id="item_reorder_level" class="outline-input" placeholder="Reorder Level" min="0" step="1">
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Reorder Qty</span>
                                <input type="number" name="reorder_qty" id="item_reorder_qty" class="outline-input" placeholder="Reorder Qty" min="0" step="1">
                            </div>
                        </div>
                    </div>

                    <!-- Row 5: Is Active Checkbox -->
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="custom-radio-item mb-0">
                                <input type="checkbox" name="is_active" id="item_is_active" value="1" checked> Is Active
                            </label>
                        </div>
                    </div>
                </div>
            </div>

            <!-- SECTION 2: Notes -->
            <div class="series-form-row mb-0">
                <div class="series-row-label">
                    <span>Notes</span>
                </div>
                <div class="series-row-content">
                    <div class="outline-field-wrap mb-0">
                        <span class="outline-floating-label">Notes</span>
                        <textarea name="notes" id="item_notes_input" class="outline-textarea category-notes-textarea" placeholder="Notes"></textarea>
                    </div>
                </div>
            </div>

            <!-- Modal Footer Buttons matching Screenshot: CANCEL & SAVE -->
            <div class="custom-modal-footer mt-4">
                <button type="button" class="btn-form-cancel" onclick="closeItemModal()">CANCEL</button>
                <button type="submit" class="btn-form-save">SAVE</button>
            </div>
        </form>
    </div>
</div>

<script>
function openItemModal() {
    document.getElementById('itemModalTitle').innerText = 'Add Inventory Item';
    document.getElementById('item_form_action').value = 'create_item';
    document.getElementById('item_id').value = '';
    document.getElementById('item_name_input').value = '';
    document.getElementById('item_category_id').value = '';
    document.getElementById('item_preferred_brands').value = '';
    document.getElementById('item_uom_code').value = 'Carton';
    document.getElementById('item_uom_desc').value = '';
    document.getElementById('item_stock_count').value = 0;
    document.getElementById('item_reorder_level').value = '';
    document.getElementById('item_reorder_qty').value = '';
    document.getElementById('item_notes_input').value = '';
    document.getElementById('item_is_active').checked = true;

    document.getElementById('itemModal').classList.remove('d-none');
    document.getElementById('item_name_input').focus();
}

function closeItemModal() {
    document.getElementById('itemModal').classList.add('d-none');
}

function editItem(item) {
    document.getElementById('itemModalTitle').innerText = 'Edit Inventory Item';
    document.getElementById('item_form_action').value = 'edit_item';
    document.getElementById('item_id').value = item.id;
    document.getElementById('item_name_input').value = item.item_name || '';
    document.getElementById('item_category_id').value = item.category_id ? String(item.category_id) : '';
    document.getElementById('item_preferred_brands').value = item.preferred_brands || '';
    document.getElementById('item_uom_code').value = item.uom_code || 'Carton';
    document.getElementById('item_uom_desc').value = item.uom_description || '';
    document.getElementById('item_stock_count').value = item.stock_count || 0;
    document.getElementById('item_reorder_level').value = item.reorder_level ?? '';
    document.getElementById('item_reorder_qty').value = item.reorder_qty ?? '';
    document.getElementById('item_notes_input').value = item.notes || '';
    document.getElementById('item_is_active').checked = (item.is_active == 1);

    document.getElementById('itemModal').classList.remove('d-none');
    document.getElementById('item_name_input').focus();
}

function deleteItem(id, name) {
    if (confirm('Are you sure you want to delete inventory item: "' + name + '"?')) {
        const formData = new FormData();
        formData.append('form_action', 'delete_item');
        formData.append('item_id', id);

        fetch('<?php echo BASE_URL; ?>/inventory-items/store.php', {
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
                showToast(data.message || 'Error deleting inventory item', 'error');
            }
        })
        .catch(err => {
            console.error(err);
            showToast('Server error while deleting.', 'error');
        });
    }
}

document.getElementById('itemForm').addEventListener('submit', function(e) {
    e.preventDefault();

    const saveBtn = this.querySelector('.btn-form-save');
    const originalText = saveBtn.innerText;
    saveBtn.innerText = 'SAVING...';
    saveBtn.disabled = true;

    const formData = new FormData(this);

    fetch('<?php echo BASE_URL; ?>/inventory-items/store.php', {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        saveBtn.innerText = originalText;
        saveBtn.disabled = false;

        if (data.status === 'success') {
            closeItemModal();
            showToast(data.message, 'success');
            setTimeout(() => {
                window.location.reload();
            }, 800);
        } else {
            showToast(data.message || 'Error saving inventory item', 'error');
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
