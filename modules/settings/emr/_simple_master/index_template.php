<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\emr\_simple_master\index_template.php
// Expected $masterConfig = ['title', 'singular', 'table', 'route', 'field_label', 'pdf_filename']
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

$table = $masterConfig['table'];
$route = $masterConfig['route'];
$singular = $masterConfig['singular'];
$pageTitle = $masterConfig['title'];
$fieldLabel = $masterConfig['field_label'] ?? ($singular . ' Name');
$pdfFilename = $masterConfig['pdf_filename'] ?? (str_replace(' ', '_', $pageTitle) . '.pdf');

// Self-heal table if missing
mysqli_query($conn, "CREATE TABLE IF NOT EXISTS `$table` (
    `id` int(11) NOT NULL AUTO_INCREMENT,
    `name` varchar(255) NOT NULL,
    `is_active` tinyint(1) NOT NULL DEFAULT 1,
    `sort_order` int(11) NOT NULL DEFAULT 0,
    `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
    `updated_at` timestamp NULL DEFAULT NULL ON UPDATE current_timestamp(),
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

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
    $whereSql .= " AND name LIKE '%$search%'";
}

$countRes = mysqli_query($conn, "SELECT COUNT(*) AS total FROM `$table` $whereSql");
$totalCount = intval(mysqli_fetch_assoc($countRes)['total'] ?? 0);

$res = mysqli_query($conn, "SELECT * FROM `$table` $whereSql ORDER BY sort_order ASC, id DESC LIMIT $offset, $perPage");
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
    <h4 class="operatory-title"><?php echo htmlspecialchars($pageTitle); ?></h4>

    <div class="operatory-filter-bar">
        <form method="GET" action="<?php echo BASE_URL . '/' . $route; ?>" class="operatory-filter-left flex-wrap">
            <div class="treatment-search-wrap">
                <input type="text" name="search" class="treatment-search-input" placeholder="Search" value="<?php echo htmlspecialchars($search); ?>">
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
            <a href="<?php echo BASE_URL . '/' . $route; ?>" class="btn-operatory-reset">Reset</a>
        </form>

        <div class="operatory-filter-right">
            <button type="button" class="btn-operatory-new" onclick="openSimpleMasterModal()">
                + New
            </button>
            <a href="<?php echo BASE_URL . '/' . $route; ?>/export.php?type=excel&status=<?php echo urlencode($statusFilter); ?>&search=<?php echo urlencode($search); ?>" class="export-icon-btn export-excel" title="Export Excel">
                <i class="fa-solid fa-file-excel"></i>
            </a>
            <a href="javascript:void(0);" onclick="downloadTableAsPDF('.simple-master-table-box', '<?php echo htmlspecialchars($pdfFilename, ENT_QUOTES); ?>', '<?php echo htmlspecialchars($pageTitle, ENT_QUOTES); ?>')" class="export-icon-btn export-pdf" title="Download PDF">
                <i class="fa-solid fa-file-pdf"></i>
            </a>
            <a href="javascript:void(0);" onclick="printTableAsPDF('.simple-master-table-box', '<?php echo htmlspecialchars($pdfFilename, ENT_QUOTES); ?>', '<?php echo htmlspecialchars($pageTitle, ENT_QUOTES); ?>')" class="export-icon-btn export-print" title="Print">
                <i class="fa-solid fa-print"></i>
            </a>
        </div>
    </div>

    <div class="operatory-table-box printable-area simple-master-table-box">
        <div class="print-only-title d-none">
            <h3>Roots Dental Clinic - <?php echo htmlspecialchars($pageTitle); ?></h3>
        </div>
        <table class="operatory-table">
            <thead>
                <tr>
                    <th><?php echo htmlspecialchars(strtoupper($fieldLabel)); ?></th>
                    <th>ACTIVE</th>
                    <th class="no-print text-end"></th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($itemsList)): ?>
                    <?php foreach ($itemsList as $item): ?>
                        <tr>
                            <td>
                                <span class="fw-semibold text-dark"><?php echo htmlspecialchars($item['name'] ?? ''); ?></span>
                            </td>
                            <td>
                                <label class="ios-switch">
                                    <input type="checkbox" <?php echo !empty($item['is_active']) ? 'checked' : ''; ?> onchange="toggleRecordStatus('<?php echo htmlspecialchars($table, ENT_QUOTES); ?>', <?php echo intval($item['id']); ?>, this)">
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
                                            <a class="dropdown-item" href="javascript:void(0);" onclick='editSimpleMaster(<?php echo json_encode($item, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>)'>
                                                <i class="fa-regular fa-pen-to-square me-2 text-primary"></i> Edit
                                            </a>
                                        </li>
                                        <li>
                                            <a class="dropdown-item text-danger" href="javascript:void(0);" onclick='deleteSimpleMaster(<?php echo intval($item['id']); ?>, <?php echo json_encode($item['name'] ?? '', JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>)'>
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
                        <td colspan="3" class="text-center py-4 text-muted">No records found. Click "+ New" to add one.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <?php render_pagination($count, $page, $perPage, BASE_URL . '/' . $route, ['status' => $statusFilter, 'search' => $search]); ?>
    </div>
</div>

<!-- Modal: Add / Edit Simple Master -->
<div id="simpleMasterModal" class="custom-modal-backdrop d-none">
    <div class="custom-modal-dialog category-modal-dialog category-modal-dialog-md">
        <div class="modal-header-bestosys category-modal-header">
            <div class="d-flex align-items-center gap-2">
                <span class="series-logo-icon">𝒷</span>
                <h5 class="modal-title-text" id="simpleMasterModalTitle">Add <?php echo htmlspecialchars($singular); ?></h5>
            </div>
            <button type="button" class="modal-close-icon" onclick="closeSimpleMasterModal()"><i class="fa-solid fa-xmark"></i></button>
        </div>

        <form id="simpleMasterForm" class="series-modal-body" autocomplete="off">
            <input type="hidden" name="form_action" id="simple_master_form_action" value="create">
            <input type="hidden" name="item_id" id="simple_master_item_id" value="">

            <div class="series-form-row">
                <div class="series-row-label">
                    <span><?php echo htmlspecialchars($singular); ?></span>
                </div>
                <div class="series-row-content">
                    <div class="outline-field-wrap mb-3">
                        <span class="outline-floating-label"><?php echo htmlspecialchars($fieldLabel); ?><span class="required-star">*</span></span>
                        <input type="text" name="name" id="simple_master_name_input" class="outline-input" placeholder="<?php echo htmlspecialchars($fieldLabel); ?>" required>
                    </div>

                    <div class="row g-3">
                        <div class="col-12">
                            <label class="custom-radio-item mb-0">
                                <input type="checkbox" name="is_active" id="simple_master_is_active" value="1" checked> Active
                            </label>
                        </div>
                    </div>
                </div>
            </div>

            <div class="custom-modal-footer mt-4">
                <button type="button" class="btn-form-cancel" onclick="closeSimpleMasterModal()">CANCEL</button>
                <button type="submit" class="btn-form-save">SAVE</button>
            </div>
        </form>
    </div>
</div>

<script>
const simpleMasterSingular = <?php echo json_encode($singular); ?>;
const simpleMasterStoreUrl = <?php echo json_encode(BASE_URL . '/' . $route . '/store.php'); ?>;

function openSimpleMasterModal() {
    document.getElementById('simpleMasterModalTitle').innerText = 'Add ' + simpleMasterSingular;
    document.getElementById('simple_master_form_action').value = 'create';
    document.getElementById('simple_master_item_id').value = '';
    document.getElementById('simple_master_name_input').value = '';
    document.getElementById('simple_master_is_active').checked = true;
    document.getElementById('simpleMasterModal').classList.remove('d-none');
    document.getElementById('simple_master_name_input').focus();
}

function closeSimpleMasterModal() {
    document.getElementById('simpleMasterModal').classList.add('d-none');
}

function editSimpleMaster(item) {
    document.getElementById('simpleMasterModalTitle').innerText = 'Update ' + simpleMasterSingular;
    document.getElementById('simple_master_form_action').value = 'edit';
    document.getElementById('simple_master_item_id').value = item.id;
    document.getElementById('simple_master_name_input').value = item.name || '';
    document.getElementById('simple_master_is_active').checked = (item.is_active == 1);
    document.getElementById('simpleMasterModal').classList.remove('d-none');
    document.getElementById('simple_master_name_input').focus();
}

function deleteSimpleMaster(id, name) {
    if (confirm('Are you sure you want to delete "' + name + '"?')) {
        const formData = new FormData();
        formData.append('form_action', 'delete');
        formData.append('item_id', id);

        fetch(simpleMasterStoreUrl, {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: formData
        })
        .then(res => res.json())
        .then(data => {
            if (data.status === 'success') {
                window.location.reload();
            } else {
                showToast(data.message || 'Error deleting record.', 'error');
            }
        })
        .catch(() => showToast('Something went wrong while deleting.', 'error'));
    }
}

document.getElementById('simpleMasterForm').addEventListener('submit', function(e) {
    e.preventDefault();
    const saveBtn = this.querySelector('.btn-form-save');
    const orig = saveBtn.innerText;
    saveBtn.innerText = 'SAVING...';
    saveBtn.disabled = true;

    fetch(simpleMasterStoreUrl, {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: new FormData(this)
    })
    .then(res => res.json())
    .then(data => {
        saveBtn.innerText = orig;
        saveBtn.disabled = false;
        if (data.status === 'success') {
            closeSimpleMasterModal();
            window.location.reload();
        } else {
            showToast(data.message || 'Error saving record.', 'error');
        }
    })
    .catch(() => {
        saveBtn.innerText = orig;
        saveBtn.disabled = false;
        showToast('Something went wrong while saving.', 'error');
    });
});
</script>

<?php require_once __DIR__ . '/../../../../includes/footer.php'; ?>
