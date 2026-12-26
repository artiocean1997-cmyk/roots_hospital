<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\patient_profile\group\index.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

$pageTitle = "Patient Group List";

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

$countRes = mysqli_query($conn, "SELECT COUNT(*) AS total FROM patient_groups $whereSql");
$totalCount = mysqli_fetch_assoc($countRes)['total'] ?? 0;

$query = "SELECT * FROM patient_groups $whereSql ORDER BY id DESC LIMIT $offset, $perPage";
$res = mysqli_query($conn, $query);
$groupsList = [];
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $groupsList[] = $row;
    }
}
$count = $totalCount;
require_once __DIR__ . '/../../../../includes/pagination.php';
require_once __DIR__ . '/../../../../includes/header.php';
?>

<div class="operatory-page-container">
    <!-- Page Title matching 1st image -->
    <h4 class="operatory-title">Patient Group List</h4>

    <!-- Filter & Action Bar matching 1st image -->
    <div class="operatory-filter-bar">
        <!-- Left Filter: Status dropdown, View button, Reset button -->
        <form method="GET" action="<?php echo BASE_URL; ?>/patient-groups" class="operatory-filter-left">
            <div class="operatory-status-wrap">
                <span class="outline-floating-label">Status</span>
                <select name="status" class="operatory-status-select no-search-select">
                    <option value="Active" <?php echo ($statusFilter === 'Active') ? 'selected' : ''; ?>>Active</option>
                    <option value="All" <?php echo ($statusFilter === 'All') ? 'selected' : ''; ?>>All</option>
                    <option value="Inactive" <?php echo ($statusFilter === 'Inactive') ? 'selected' : ''; ?>>Inactive</option>
                </select>
            </div>
            <button type="submit" class="btn-operatory-view">View</button>
            <a href="<?php echo BASE_URL; ?>/patient-groups" class="btn-operatory-reset">Reset</a>
        </form>

        <!-- Right Action Buttons: + New, Excel icon, PDF icon, Print icon -->
        <div class="operatory-filter-right">
            <button type="button" class="btn-operatory-new" onclick="openGroupModal()">
                + New
            </button>
            <a href="<?php echo BASE_URL; ?>/patient-groups/export.php?type=excel&status=<?php echo urlencode($statusFilter); ?>" class="export-icon-btn export-excel" title="Export Excel">
                <i class="fa-solid fa-file-excel"></i>
            </a>
            <a href="javascript:void(0);" onclick="downloadTableAsPDF('.group-table-box', 'Patient_Group_List.pdf', 'Patient Group List')" class="export-icon-btn export-pdf" title="Download PDF">
                <i class="fa-solid fa-file-pdf"></i>
            </a>
            <a href="javascript:void(0);" onclick="printTableAsPDF('.group-table-box', 'Patient_Group_List.pdf', 'Patient Group List')" class="export-icon-btn export-print" title="Print">
                <i class="fa-solid fa-print"></i>
            </a>
        </div>
    </div>

    <!-- Patient Groups Table matching 1st image (Icon column removed as requested) -->
    <div class="operatory-table-box printable-area group-table-box">
        <div class="print-only-title d-none">
            <h3>Roots Dental Clinic - Patient Group List</h3>
        </div>
        <table class="operatory-table">
            <thead>
                <tr>
                    <th>PATIENT GROUP</th>
                    <th>ACTIVE</th>
                    <th>DISCOUNT</th>
                    <th class="no-print text-end" style="width: 45px;"></th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($groupsList)): ?>
                    <?php foreach ($groupsList as $item): ?>
                        <tr>
                            <td>
                                <span class="fw-semibold text-dark"><?php echo htmlspecialchars($item['group_name'] ?? ''); ?></span>
                            </td>
                            <td>
                                <label class="ios-switch">
                                    <input type="checkbox" <?php echo !empty($item['is_active']) ? 'checked' : ''; ?> onchange="toggleRecordStatus('patient_groups', <?php echo $item['id']; ?>, this)">
                                    <span class="ios-slider"></span>
                                </label>
                            </td>
                            <td>
                                <span class="text-secondary"><?php echo (float)$item['discount']; ?></span>
                            </td>
                            <td class="no-print text-end">
                                <div class="dropdown">
                                    <span class="operatory-row-actions" data-bs-toggle="dropdown" aria-expanded="false">
                                        <i class="fa-solid fa-ellipsis-vertical"></i>
                                    </span>
                                    <ul class="dropdown-menu table-action-dropdown-menu shadow-sm border">
                                        <li>
                                            <a class="dropdown-item" href="javascript:void(0);" onclick='editGroup(<?php echo json_encode($item, JSON_HEX_APOS | JSON_HEX_QUOT); ?>)'>
                                                <i class="fa-regular fa-pen-to-square me-2 text-primary"></i> Edit
                                            </a>
                                        </li>
                                        <li>
                                            <a class="dropdown-item text-danger" href="javascript:void(0);" onclick="deleteGroup(<?php echo $item['id']; ?>, '<?php echo htmlspecialchars(addslashes($item['group_name']), ENT_QUOTES); ?>')">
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
                        <td colspan="4" class="text-center py-4 text-muted">No patient groups found. Click "+ New" to add one.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- Table Pagination Footer -->
        <?php render_pagination($count, $page, $perPage, BASE_URL . '/patient-groups', ['status' => $statusFilter]); ?>
    </div>
</div>

<!-- ================= MODAL: ADD / EDIT PATIENT GROUP (Icon field removed) ================= -->
<div id="groupModal" class="custom-modal-backdrop d-none">
    <div class="custom-modal-dialog category-modal-dialog" style="max-width: 680px;">
        <div class="modal-header-bestosys category-modal-header">
            <div class="d-flex align-items-center gap-2">
                <span class="series-logo-icon">𝒷</span>
                <h5 class="modal-title-text" id="groupModalTitle">Add Patient Group</h5>
            </div>
            <button type="button" class="modal-close-icon" onclick="closeGroupModal()"><i class="fa-solid fa-xmark"></i></button>
        </div>

        <form id="groupForm" class="series-modal-body" autocomplete="off">
            <input type="hidden" name="form_action" id="group_form_action" value="create_group">
            <input type="hidden" name="group_id" id="group_id" value="">

            <!-- SECTION 1: Patient Group Details -->
            <div class="series-form-row">
                <div class="series-row-label">
                    <span>Patient</span>
                </div>
                <div class="series-row-content">
                    <!-- Row 1: Patient Group* Input and Discount Input -->
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Patient Group<span class="required-star">*</span></span>
                                <input type="text" name="group_name" id="group_name_input" class="outline-input" placeholder="Patient Group" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Discount</span>
                                <input type="number" step="0.01" name="discount" id="group_discount" class="outline-input" placeholder="Discount" value="0">
                            </div>
                        </div>
                    </div>

                    <!-- Row 2: Color Picker -->
                    <div class="row g-3 mb-3 align-items-center">
                        <div class="col-md-12">
                            <div class="d-flex align-items-center gap-3">
                                <span class="category-color-label">Color</span>
                                <div class="d-flex align-items-center gap-2">
                                    <input type="color" name="color" id="group_color" class="category-color-picker" value="#FF0000" onchange="document.getElementById('group_color_hex').value = this.value.toUpperCase()">
                                    <input type="text" id="group_color_hex" class="outline-input text-uppercase font-monospace" style="width: 100px; height: 32px; font-size: 12px;" value="#FF0000" readonly>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Row 3: Active Checkbox -->
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="custom-radio-item mb-0">
                                <input type="checkbox" name="is_active" id="group_is_active" value="1" checked> Active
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
                        <textarea name="notes" id="group_notes" class="outline-textarea category-notes-textarea" placeholder="Notes"></textarea>
                    </div>
                </div>
            </div>

            <!-- Modal Footer Buttons -->
            <div class="custom-modal-footer mt-4">
                <button type="button" class="btn-form-cancel" onclick="closeGroupModal()">CANCEL</button>
                <button type="submit" class="btn-form-save">SAVE</button>
            </div>
        </form>
    </div>
</div>

<script>
function openGroupModal() {
    document.getElementById('groupModalTitle').innerText = 'Add Patient Group';
    document.getElementById('group_form_action').value = 'create_group';
    document.getElementById('group_id').value = '';
    document.getElementById('group_name_input').value = '';
    document.getElementById('group_discount').value = '0';
    document.getElementById('group_color').value = '#FF0000';
    document.getElementById('group_color_hex').value = '#FF0000';
    document.getElementById('group_is_active').checked = true;
    document.getElementById('group_notes').value = '';

    document.getElementById('groupModal').classList.remove('d-none');
}

function closeGroupModal() {
    document.getElementById('groupModal').classList.add('d-none');
}

function editGroup(item) {
    document.getElementById('groupModalTitle').innerText = 'Edit Patient Group';
    document.getElementById('group_form_action').value = 'edit_group';
    document.getElementById('group_id').value = item.id;
    document.getElementById('group_name_input').value = item.group_name || '';
    document.getElementById('group_discount').value = item.discount || 0;
    
    const colorVal = item.color || '#FF0000';
    document.getElementById('group_color').value = colorVal;
    document.getElementById('group_color_hex').value = colorVal.toUpperCase();

    document.getElementById('group_is_active').checked = (item.is_active == 1);
    document.getElementById('group_notes').value = item.notes || '';

    document.getElementById('groupModal').classList.remove('d-none');
}

function deleteGroup(id, name) {
    if (confirm('Are you sure you want to delete patient group: "' + name + '"?')) {
        const formData = new FormData();
        formData.append('form_action', 'delete_group');
        formData.append('group_id', id);

        fetch('<?php echo BASE_URL; ?>/patient-groups/store.php', {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: formData
        })
        .then(res => res.json())
        .then(data => {
            if (data.status === 'success') {
                window.location.reload();
            } else {
                alert(data.message || 'Error deleting patient group');
            }
        })
        .catch(err => {
            console.error(err);
            alert('Something went wrong while deleting.');
        });
    }
}

document.getElementById('groupForm').addEventListener('submit', function(e) {
    e.preventDefault();

    const saveBtn = this.querySelector('.btn-form-save');
    const originalText = saveBtn.innerText;
    saveBtn.innerText = 'SAVING...';
    saveBtn.disabled = true;

    const formData = new FormData(this);

    fetch('<?php echo BASE_URL; ?>/patient-groups/store.php', {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        saveBtn.innerText = originalText;
        saveBtn.disabled = false;

        if (data.status === 'success') {
            closeGroupModal();
            window.location.reload();
        } else {
            alert(data.message || 'Error saving patient group');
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
