<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\patient_profile\source_type\index.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

$pageTitle = "Patient Source Type List";

// Filters
$statusFilter = isset($_GET['status']) ? clean_input($conn, $_GET['status']) : 'Active';
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$perPage = list_per_page(10);
$offset = ($page - 1) * $perPage;

$whereSql = "WHERE 1=1";
if ($statusFilter === 'Active') {
    $whereSql .= " AND is_active = 1";
} elseif ($statusFilter === 'Inactive') {
    $whereSql .= " AND is_active = 0";
}

$countRes = mysqli_query($conn, "SELECT COUNT(*) AS total FROM patient_source_types $whereSql");
$totalCount = mysqli_fetch_assoc($countRes)['total'] ?? 0;

$query = "SELECT * FROM patient_source_types $whereSql ORDER BY id DESC LIMIT $offset, $perPage";
$res = mysqli_query($conn, $query);
$sourceTypesList = [];
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $sourceTypesList[] = $row;
    }
}
$count = $totalCount;
require_once __DIR__ . '/../../../../includes/pagination.php';
require_once __DIR__ . '/../../../../includes/header.php';
?>

<div class="operatory-page-container">
    <!-- Page Title matching screenshot -->
    <h4 class="operatory-title">Patient Source Type List</h4>

    <!-- Filter & Action Bar matching screenshot -->
    <div class="operatory-filter-bar">
        <!-- Left Filter: Status dropdown, View button, Reset button -->
        <form method="GET" action="<?php echo BASE_URL; ?>/patient-source-types" class="operatory-filter-left">
            <div class="operatory-status-wrap">
                <span class="outline-floating-label">Status</span>
                <select name="status" class="operatory-status-select no-search-select">
                    <option value="Active" <?php echo ($statusFilter === 'Active') ? 'selected' : ''; ?>>Active</option>
                    <option value="All" <?php echo ($statusFilter === 'All') ? 'selected' : ''; ?>>All</option>
                    <option value="Inactive" <?php echo ($statusFilter === 'Inactive') ? 'selected' : ''; ?>>Inactive</option>
                </select>
            </div>
            <button type="submit" class="btn-operatory-view">View</button>
            <a href="<?php echo BASE_URL; ?>/patient-source-types" class="btn-operatory-reset">Reset</a>
        </form>

        <!-- Right Action Buttons: + New, Excel icon, PDF icon, Print icon -->
        <div class="operatory-filter-right">
            <button type="button" class="btn-operatory-new" onclick="openSourceTypeModal()">
                + New
            </button>
            <a href="<?php echo BASE_URL; ?>/patient-source-types/export.php?type=excel&status=<?php echo urlencode($statusFilter); ?>" class="export-icon-btn export-excel" title="Export Excel">
                <i class="fa-solid fa-file-excel"></i>
            </a>
            <a href="javascript:void(0);" onclick="downloadTableAsPDF('.source-type-table-box', 'Patient_Source_Type_List.pdf', 'Patient Source Type List')" class="export-icon-btn export-pdf" title="Download PDF">
                <i class="fa-solid fa-file-pdf"></i>
            </a>
            <a href="javascript:void(0);" onclick="printTableAsPDF('.source-type-table-box', 'Patient_Source_Type_List.pdf', 'Patient Source Type List')" class="export-icon-btn export-print" title="Print">
                <i class="fa-solid fa-print"></i>
            </a>
        </div>
    </div>

    <!-- Source Type Table matching screenshot -->
    <div class="operatory-table-box printable-area source-type-table-box">
        <div class="print-only-title d-none">
            <h3>Roots Dental Clinic - Patient Source Type List</h3>
        </div>
        <table class="operatory-table">
            <thead>
                <tr>
                    <th>SOURCE TYPE NAME</th>
                    <th>ACTIVE</th>
                    <th class="no-print text-end" style="width: 45px;"></th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($sourceTypesList)): ?>
                    <?php foreach ($sourceTypesList as $item): ?>
                        <tr>
                            <td>
                                <span class="fw-semibold text-dark"><?php echo htmlspecialchars($item['source_type_name'] ?? ''); ?></span>
                            </td>
                            <td>
                                <label class="ios-switch">
                                    <input type="checkbox" <?php echo !empty($item['is_active']) ? 'checked' : ''; ?> onchange="toggleRecordStatus('patient_source_types', <?php echo $item['id']; ?>, this)">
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
                                            <a class="dropdown-item" href="javascript:void(0);" onclick='editSourceType(<?php echo json_encode($item, JSON_HEX_APOS | JSON_HEX_QUOT); ?>)'>
                                                <i class="fa-regular fa-pen-to-square me-2 text-primary"></i> Edit
                                            </a>
                                        </li>
                                        <li>
                                            <a class="dropdown-item text-danger" href="javascript:void(0);" onclick="deleteSourceType(<?php echo $item['id']; ?>, '<?php echo htmlspecialchars(addslashes($item['source_type_name']), ENT_QUOTES); ?>')">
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
                        <td colspan="3" class="text-center py-4 text-muted">No source types found. Click "+ New" to add one.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- Table Pagination Footer -->
        <?php render_pagination($count, $page, $perPage, BASE_URL . '/patient-source-types', ['status' => $statusFilter]); ?>
    </div>
</div>

<!-- ================= MODAL: ADD / EDIT SOURCE TYPE (Matching Screenshot) ================= -->
<div id="sourceTypeModal" class="custom-modal-backdrop d-none">
    <div class="custom-modal-dialog category-modal-dialog" style="max-width: 680px;">
        <div class="modal-header-bestosys category-modal-header">
            <div class="d-flex align-items-center gap-2">
                <span class="series-logo-icon">𝒷</span>
                <h5 class="modal-title-text" id="sourceTypeModalTitle">Add Source Type</h5>
            </div>
            <button type="button" class="modal-close-icon" onclick="closeSourceTypeModal()"><i class="fa-solid fa-xmark"></i></button>
        </div>

        <form id="sourceTypeForm" class="series-modal-body" autocomplete="off">
            <input type="hidden" name="form_action" id="source_type_form_action" value="create_source_type">
            <input type="hidden" name="source_type_id" id="source_type_id" value="">

            <!-- SECTION 1: Source Type Details -->
            <div class="series-form-row">
                <div class="series-row-label">
                    <span>Source Type</span>
                </div>
                <div class="series-row-content">
                    <div class="outline-field-wrap mb-3">
                        <span class="outline-floating-label">Source Type Name<span class="required-star">*</span></span>
                        <input type="text" name="source_type_name" id="source_type_name_input" class="outline-input" placeholder="Source Type Name" required>
                    </div>

                    <div class="row g-3">
                        <div class="col-12">
                            <label class="custom-radio-item mb-0">
                                <input type="checkbox" name="is_active" id="source_type_is_active" value="1" checked> Active
                            </label>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Modal Footer Buttons -->
            <div class="custom-modal-footer mt-4">
                <button type="button" class="btn-form-cancel" onclick="closeSourceTypeModal()">CANCEL</button>
                <button type="submit" class="btn-form-save">SAVE</button>
            </div>
        </form>
    </div>
</div>

<script>
function openSourceTypeModal() {
    document.getElementById('sourceTypeModalTitle').innerText = 'Add Source Type';
    document.getElementById('source_type_form_action').value = 'create_source_type';
    document.getElementById('source_type_id').value = '';
    document.getElementById('source_type_name_input').value = '';
    document.getElementById('source_type_is_active').checked = true;

    document.getElementById('sourceTypeModal').classList.remove('d-none');
    document.getElementById('source_type_name_input').focus();
}

function closeSourceTypeModal() {
    document.getElementById('sourceTypeModal').classList.add('d-none');
}

function editSourceType(item) {
    document.getElementById('sourceTypeModalTitle').innerText = 'Update Source Type';
    document.getElementById('source_type_form_action').value = 'edit_source_type';
    document.getElementById('source_type_id').value = item.id;
    document.getElementById('source_type_name_input').value = item.source_type_name || '';
    document.getElementById('source_type_is_active').checked = (item.is_active == 1);

    document.getElementById('sourceTypeModal').classList.remove('d-none');
    document.getElementById('source_type_name_input').focus();
}

function deleteSourceType(id, name) {
    if (confirm('Are you sure you want to delete source type: "' + name + '"?')) {
        const formData = new FormData();
        formData.append('form_action', 'delete_source_type');
        formData.append('source_type_id', id);

        fetch('<?php echo BASE_URL; ?>/patient-source-types/store.php', {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: formData
        })
        .then(res => res.json())
        .then(data => {
            if (data.status === 'success') {
                window.location.reload();
            } else {
                alert(data.message || 'Error deleting source type');
            }
        })
        .catch(err => {
            console.error(err);
            alert('Something went wrong while deleting.');
        });
    }
}

document.getElementById('sourceTypeForm').addEventListener('submit', function(e) {
    e.preventDefault();

    const saveBtn = this.querySelector('.btn-form-save');
    const originalText = saveBtn.innerText;
    saveBtn.innerText = 'SAVING...';
    saveBtn.disabled = true;

    const formData = new FormData(this);

    fetch('<?php echo BASE_URL; ?>/patient-source-types/store.php', {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        saveBtn.innerText = originalText;
        saveBtn.disabled = false;

        if (data.status === 'success') {
            closeSourceTypeModal();
            window.location.reload();
        } else {
            alert(data.message || 'Error saving source type');
        }
    })
    .catch(err => {
        console.error(err);
        saveBtn.innerText = originalText;
        saveBtn.disabled = false;
        alert('Something went wrong while saving.');
    });
});
</script>

<?php require_once __DIR__ . '/../../../../includes/footer.php'; ?>
