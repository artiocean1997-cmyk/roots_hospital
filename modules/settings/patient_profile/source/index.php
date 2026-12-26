<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\patient_profile\source\index.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

$pageTitle = "Source List";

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

$countRes = mysqli_query($conn, "SELECT COUNT(*) AS total FROM patient_sources $whereSql");
$totalCount = mysqli_fetch_assoc($countRes)['total'] ?? 0;

$query = "SELECT * FROM patient_sources $whereSql ORDER BY id DESC LIMIT $offset, $perPage";
$res = mysqli_query($conn, $query);
$sourcesList = [];
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $sourcesList[] = $row;
    }
}
$count = $totalCount;
require_once __DIR__ . '/../../../../includes/pagination.php';
require_once __DIR__ . '/../../../../includes/header.php';
?>

<div class="operatory-page-container">
    <!-- Page Title matching screenshot -->
    <h4 class="operatory-title">Source List</h4>

    <!-- Filter & Action Bar matching screenshot -->
    <div class="operatory-filter-bar">
        <!-- Left Filter: Status dropdown, View button, Reset button -->
        <form method="GET" action="<?php echo BASE_URL; ?>/patient-sources" class="operatory-filter-left">
            <div class="operatory-status-wrap">
                <span class="outline-floating-label">Status</span>
                <select name="status" class="operatory-status-select no-search-select">
                    <option value="Active" <?php echo ($statusFilter === 'Active') ? 'selected' : ''; ?>>Active</option>
                    <option value="All" <?php echo ($statusFilter === 'All') ? 'selected' : ''; ?>>All</option>
                    <option value="Inactive" <?php echo ($statusFilter === 'Inactive') ? 'selected' : ''; ?>>Inactive</option>
                </select>
            </div>
            <button type="submit" class="btn-operatory-view">View</button>
            <a href="<?php echo BASE_URL; ?>/patient-sources" class="btn-operatory-reset">Reset</a>
        </form>

        <!-- Right Action Buttons: + New, Excel icon, PDF icon, Print icon -->
        <div class="operatory-filter-right">
            <button type="button" class="btn-operatory-new" onclick="openSourceModal()">
                + New
            </button>
            <a href="<?php echo BASE_URL; ?>/patient-sources/export.php?type=excel&status=<?php echo urlencode($statusFilter); ?>" class="export-icon-btn export-excel" title="Export Excel">
                <i class="fa-solid fa-file-excel"></i>
            </a>
            <a href="javascript:void(0);" onclick="downloadTableAsPDF('.source-table-box', 'Patient_Source_List.pdf', 'Patient Source List')" class="export-icon-btn export-pdf" title="Download PDF">
                <i class="fa-solid fa-file-pdf"></i>
            </a>
            <a href="javascript:void(0);" onclick="printTableAsPDF('.source-table-box', 'Patient_Source_List.pdf', 'Patient Source List')" class="export-icon-btn export-print" title="Print">
                <i class="fa-solid fa-print"></i>
            </a>
        </div>
    </div>

    <!-- Sources Table matching screenshot (SOURCE NAME, ACTIVE) -->
    <div class="operatory-table-box printable-area source-table-box">
        <div class="print-only-title d-none">
            <h3>Roots Dental Clinic - Source List</h3>
        </div>
        <table class="operatory-table">
            <thead>
                <tr>
                    <th>SOURCE NAME</th>
                    <th>ACTIVE</th>
                    <th class="no-print text-end" style="width: 45px;"></th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($sourcesList)): ?>
                    <?php foreach ($sourcesList as $item): ?>
                        <tr>
                            <td>
                                <span class="fw-semibold text-dark"><?php echo htmlspecialchars($item['source_name'] ?? ''); ?></span>
                            </td>
                            <td>
                                <label class="ios-switch">
                                    <input type="checkbox" <?php echo !empty($item['is_active']) ? 'checked' : ''; ?> onchange="toggleRecordStatus('patient_sources', <?php echo $item['id']; ?>, this)">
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
                                            <a class="dropdown-item" href="javascript:void(0);" onclick='editSource(<?php echo json_encode($item, JSON_HEX_APOS | JSON_HEX_QUOT); ?>)'>
                                                <i class="fa-regular fa-pen-to-square me-2 text-primary"></i> Edit
                                            </a>
                                        </li>
                                        <li>
                                            <a class="dropdown-item text-danger" href="javascript:void(0);" onclick="deleteSource(<?php echo $item['id']; ?>, '<?php echo htmlspecialchars(addslashes($item['source_name']), ENT_QUOTES); ?>')">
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
                        <td colspan="3" class="text-center py-4 text-muted">No sources found. Click "+ New" to add one.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- Table Pagination Footer -->
        <?php render_pagination($count, $page, $perPage, BASE_URL . '/patient-sources', ['status' => $statusFilter]); ?>
    </div>
</div>

<!-- ================= MODAL: ADD / EDIT SOURCE (Matching Screenshot) ================= -->
<div id="sourceModal" class="custom-modal-backdrop d-none">
    <div class="custom-modal-dialog category-modal-dialog" style="max-width: 680px;">
        <div class="modal-header-bestosys category-modal-header">
            <div class="d-flex align-items-center gap-2">
                <span class="series-logo-icon">𝒷</span>
                <h5 class="modal-title-text" id="sourceModalTitle">Add Source</h5>
            </div>
            <button type="button" class="modal-close-icon" onclick="closeSourceModal()"><i class="fa-solid fa-xmark"></i></button>
        </div>

        <form id="sourceForm" class="series-modal-body" autocomplete="off">
            <input type="hidden" name="form_action" id="source_form_action" value="create_source">
            <input type="hidden" name="source_id" id="source_id" value="">
            <input type="hidden" name="has_active_toggle" value="1">

            <!-- SECTION 1: Source Details -->
            <div class="series-form-row">
                <div class="series-row-label">
                    <span>Source</span>
                </div>
                <div class="series-row-content">
                    <!-- Row 1: Source Name* -->
                    <div class="outline-field-wrap mb-3">
                        <span class="outline-floating-label">Source Name<span class="required-star">*</span></span>
                        <input type="text" name="source_name" id="source_name_input" class="outline-input" placeholder="Source Name" required>
                    </div>

                    <!-- Row 2: Valid From (with clear icon) -->
                    <div class="outline-field-wrap mb-3 position-relative">
                        <span class="outline-floating-label">Valid From</span>
                        <input type="date" name="valid_from" id="source_valid_from" class="outline-input pe-5" placeholder="Valid From">
                        <button type="button" class="btn btn-sm text-danger position-absolute end-0 top-50 translate-middle-y me-2 border-0 bg-transparent" onclick="document.getElementById('source_valid_from').value=''" title="Clear date">
                            <i class="fa-solid fa-xmark"></i>
                        </button>
                    </div>

                    <!-- Row 3: Valid To (with clear icon) -->
                    <div class="outline-field-wrap mb-3 position-relative">
                        <span class="outline-floating-label">Valid to</span>
                        <input type="date" name="valid_to" id="source_valid_to" class="outline-input pe-5" placeholder="Valid to">
                        <button type="button" class="btn btn-sm text-danger position-absolute end-0 top-50 translate-middle-y me-2 border-0 bg-transparent" onclick="document.getElementById('source_valid_to').value=''" title="Clear date">
                            <i class="fa-solid fa-xmark"></i>
                        </button>
                    </div>

                    <!-- Row 4: Active Checkbox (Edit mode) -->
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="custom-radio-item mb-0">
                                <input type="checkbox" name="is_active" id="source_is_active" value="1" checked> Active
                            </label>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Modal Footer Buttons -->
            <div class="custom-modal-footer mt-4">
                <button type="button" class="btn-form-cancel" onclick="closeSourceModal()">CANCEL</button>
                <button type="submit" class="btn-form-save">SAVE</button>
            </div>
        </form>
    </div>
</div>

<script>
function openSourceModal() {
    document.getElementById('sourceModalTitle').innerText = 'Add Source';
    document.getElementById('source_form_action').value = 'create_source';
    document.getElementById('source_id').value = '';
    document.getElementById('source_name_input').value = '';
    document.getElementById('source_valid_from').value = '';
    document.getElementById('source_valid_to').value = '';
    document.getElementById('source_is_active').checked = true;

    document.getElementById('sourceModal').classList.remove('d-none');
}

function closeSourceModal() {
    document.getElementById('sourceModal').classList.add('d-none');
}

function editSource(item) {
    document.getElementById('sourceModalTitle').innerText = 'Edit Source';
    document.getElementById('source_form_action').value = 'edit_source';
    document.getElementById('source_id').value = item.id;
    document.getElementById('source_name_input').value = item.source_name || '';
    document.getElementById('source_valid_from').value = item.valid_from || '';
    document.getElementById('source_valid_to').value = item.valid_to || '';
    document.getElementById('source_is_active').checked = (item.is_active == 1);

    document.getElementById('sourceModal').classList.remove('d-none');
}

function deleteSource(id, name) {
    if (confirm('Are you sure you want to delete source: "' + name + '"?')) {
        const formData = new FormData();
        formData.append('form_action', 'delete_source');
        formData.append('source_id', id);

        fetch('<?php echo BASE_URL; ?>/patient-sources/store.php', {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: formData
        })
        .then(res => res.json())
        .then(data => {
            if (data.status === 'success') {
                window.location.reload();
            } else {
                alert(data.message || 'Error deleting source');
            }
        })
        .catch(err => {
            console.error(err);
            alert('Something went wrong while deleting.');
        });
    }
}

document.getElementById('sourceForm').addEventListener('submit', function(e) {
    e.preventDefault();

    const saveBtn = this.querySelector('.btn-form-save');
    const originalText = saveBtn.innerText;
    saveBtn.innerText = 'SAVING...';
    saveBtn.disabled = true;

    const formData = new FormData(this);

    fetch('<?php echo BASE_URL; ?>/patient-sources/store.php', {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        saveBtn.innerText = originalText;
        saveBtn.disabled = false;

        if (data.status === 'success') {
            closeSourceModal();
            window.location.reload();
        } else {
            alert(data.message || 'Error saving source');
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
