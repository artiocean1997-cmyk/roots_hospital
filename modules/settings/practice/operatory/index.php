<?php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

$pageTitle = "Operatory List";

// Filter Status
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

$countRes = mysqli_query($conn, "SELECT COUNT(*) AS total FROM operatories $whereSql");
$totalCount = mysqli_fetch_assoc($countRes)['total'] ?? 0;

$res = mysqli_query($conn, "SELECT * FROM operatories $whereSql ORDER BY id DESC LIMIT $offset, $perPage");
$operatories = [];
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $operatories[] = $row;
    }
}
$count = $totalCount;
require_once __DIR__ . '/../../../../includes/pagination.php';

require_once __DIR__ . '/../../../../includes/header.php';
?>

<div class="operatory-page-container">
    <!-- Page Title matching screenshot -->
    <h4 class="operatory-title">Operatory List</h4>

    <!-- Filter & Action Bar matching screenshot -->
    <div class="operatory-filter-bar">
        <!-- Left Filter: Status dropdown, View button, Reset button -->
        <form method="GET" action="<?php echo BASE_URL; ?>/operatory" class="operatory-filter-left">
            <div class="operatory-status-wrap">
                <span class="outline-floating-label">Status</span>
                <select name="status" class="operatory-status-select">
                    <option value="Active" <?php echo ($statusFilter === 'Active') ? 'selected' : ''; ?>>Active</option>
                    <option value="All" <?php echo ($statusFilter === 'All') ? 'selected' : ''; ?>>All</option>
                    <option value="Inactive" <?php echo ($statusFilter === 'Inactive') ? 'selected' : ''; ?>>Inactive</option>
                </select>
            </div>
            <button type="submit" class="btn-operatory-view">View</button>
            <a href="<?php echo BASE_URL; ?>/operatory" class="btn-operatory-reset">Reset</a>
        </form>

        <!-- Right Action Buttons: + New, Excel icon, PDF icon, Print icon -->
        <div class="operatory-filter-right">
            <button type="button" class="btn-operatory-new" onclick="openOperatoryModal()">
                + New
            </button>
            <a href="<?php echo BASE_URL; ?>/operatory/export.php?type=excel&status=<?php echo urlencode($statusFilter); ?>" class="export-icon-btn export-excel" title="Export Excel">
                <i class="fa-solid fa-file-excel"></i>
            </a>
            <a href="javascript:void(0);" onclick="downloadTableAsPDF('.operatory-table-box', 'Operatory_List.pdf', 'Operatory List')" class="export-icon-btn export-pdf" title="Download PDF">
                <i class="fa-solid fa-file-pdf"></i>
            </a>
            <a href="javascript:void(0);" onclick="printTableAsPDF('.operatory-table-box', 'Operatory_List.pdf', 'Operatory List')" class="export-icon-btn export-print" title="Print">
                <i class="fa-solid fa-print"></i>
            </a>
        </div>
    </div>

    <!-- Operatory Table Box matching screenshot -->
    <div class="operatory-table-box printable-area">
        <div class="print-only-title d-none">
            <h3>Roots Dental Clinic - Operatory List</h3>
        </div>
        <table class="operatory-table">
            <thead>
                <tr>
                    <th>OPERATORY NAME</th>
                    <th>DEFAULT</th>
                    <th>ACTIVE</th>
                    <th>NOTES</th>
                    <th class="no-print text-end" style="width: 45px;"></th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($operatories)): ?>
                    <?php foreach ($operatories as $op): ?>
                        <tr>
                            <td>
                                <span class="fw-semibold text-dark"><?php echo htmlspecialchars($op['name']); ?></span>
                            </td>
                            <td>
                                <?php if ($op['is_default']): ?>
                                    <span class="text-success-yes">Yes</span>
                                <?php else: ?>
                                    <span class="text-muted">No</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <label class="ios-switch">
                                    <input type="checkbox" <?php echo !empty($op['is_active']) ? 'checked' : ''; ?> onchange="toggleRecordStatus('operatories', <?php echo $op['id']; ?>, this)">
                                    <span class="ios-slider"></span>
                                </label>
                            </td>
                            <td>
                                <span class="text-muted"><?php echo htmlspecialchars($op['notes'] ?? ''); ?></span>
                            </td>
                            <td class="no-print text-end">
                                <div class="dropdown">
                                    <span class="operatory-row-actions" data-bs-toggle="dropdown" aria-expanded="false">
                                        <i class="fa-solid fa-ellipsis-vertical"></i>
                                    </span>
                                    <ul class="dropdown-menu table-action-dropdown-menu shadow-sm border">
                                        <li>
                                            <a class="dropdown-item" href="javascript:void(0);" onclick='editOperatory(<?php echo json_encode($op, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>)'>
                                                <i class="fa-regular fa-pen-to-square me-2 text-primary"></i> Edit
                                            </a>
                                        </li>
                                        <li>
                                            <a class="dropdown-item text-danger" href="javascript:void(0);" onclick="deleteOperatory(<?php echo $op['id']; ?>, '<?php echo htmlspecialchars(addslashes($op['name'])); ?>')">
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
                        <td colspan="5" class="text-center py-4 text-muted">No operatories found. Click "+ New" to add one.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- Table Pagination Footer -->
        <?php render_pagination($count, $page, $perPage, BASE_URL . '/operatory', ['status' => $statusFilter]); ?>
    </div>
</div>

<div id="operatoryModal" class="custom-modal-backdrop d-none">
    <div class="custom-modal-dialog" style="max-width: 520px;">
        <div class="modal-header-bestosys">
            <h5 class="modal-title-text" id="opModalTitle">Add Operatory</h5>
            <button type="button" class="modal-close-icon" onclick="closeOperatoryModal()"><i class="fa-solid fa-xmark"></i></button>
        </div>

        <form method="POST" action="<?php echo BASE_URL; ?>/operatory" id="operatoryForm">
            <input type="hidden" name="form_action" id="op_form_action" value="create_operatory">
            <input type="hidden" name="operatory_id" id="op_operatory_id" value="">

            <div class="mb-3">
                <div class="outline-field-wrap mb-0">
                    <span class="outline-floating-label">Operatory Name<span class="required-star">*</span></span>
                    <input type="text" name="name" id="op_name" class="outline-input" required placeholder="e.g. Chair 1, Surgical Operatory">
                </div>
            </div>

            <div class="d-flex align-items-center gap-4 mb-3">
                <label class="custom-radio-item">
                    <input type="checkbox" name="is_default" id="op_is_default" value="1"> Set as Default
                </label>
                <label class="custom-radio-item">
                    <input type="checkbox" name="is_active" id="op_is_active" value="1" checked> Active
                </label>
            </div>

            <div class="mb-3">
                <textarea name="notes" id="op_notes" class="outline-textarea" placeholder="Notes (Optional)" style="min-height: 70px;"></textarea>
            </div>

            <div class="d-flex align-items-center justify-content-end gap-3 pt-3 border-top">
                <button type="button" class="btn-form-cancel" onclick="closeOperatoryModal()">CANCEL</button>
                <button type="submit" class="btn-form-save">SAVE</button>
            </div>
        </form>
    </div>
</div>

<script>
    function openOperatoryModal() {
        document.getElementById('opModalTitle').innerText = 'Add Operatory';
        document.getElementById('op_form_action').value = 'create_operatory';
        document.getElementById('op_operatory_id').value = '';
        document.getElementById('op_name').value = '';
        document.getElementById('op_is_default').checked = false;
        document.getElementById('op_is_active').checked = true;
        document.getElementById('op_notes').value = '';
        document.getElementById('operatoryModal').classList.remove('d-none');
    }

    function closeOperatoryModal() {
        document.getElementById('operatoryModal').classList.add('d-none');
    }

    function editOperatory(op) {
        document.getElementById('opModalTitle').innerText = 'Edit Operatory';
        document.getElementById('op_form_action').value = 'update_operatory';
        document.getElementById('op_operatory_id').value = op.id;
        document.getElementById('op_name').value = op.name;
        document.getElementById('op_is_default').checked = (op.is_default == 1);
        document.getElementById('op_is_active').checked = (op.is_active == 1);
        document.getElementById('op_notes').value = op.notes || '';
        document.getElementById('operatoryModal').classList.remove('d-none');
    }

    // AJAX Form Submission for Add / Edit Operatory
    document.getElementById('operatoryForm').addEventListener('submit', function(e) {
        e.preventDefault();
        const saveBtn = this.querySelector('.btn-form-save');
        const originalText = saveBtn.innerText;
        saveBtn.innerText = 'SAVING...';
        saveBtn.disabled = true;

        const formData = new FormData(this);

        fetch('<?php echo BASE_URL; ?>/operatory/store.php', {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                saveBtn.innerText = originalText;
                saveBtn.disabled = false;

                if (data.status === 'success') {
                    closeOperatoryModal();
                    showToast(data.message, 'success');
                    // Refresh table smoothly after toaster display
                    setTimeout(() => {
                        window.location.reload();
                    }, 800);
                } else {
                    showToast(data.message || 'Something went wrong!', 'error');
                }
            })
            .catch(error => {
                saveBtn.innerText = originalText;
                saveBtn.disabled = false;
                showToast('Server connection error. Please try again!', 'error');
            });
    });

    // AJAX Delete Operatory
    function deleteOperatory(id, name) {
        if (!confirm(`Are you sure you want to delete operatory "${name}"?`)) {
            return;
        }

        const formData = new FormData();
        formData.append('form_action', 'delete_operatory');
        formData.append('operatory_id', id);

        fetch('<?php echo BASE_URL; ?>/operatory/store.php', {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.status === 'success') {
                    showToast(data.message, 'success');
                    setTimeout(() => {
                        window.location.reload();
                    }, 800);
                } else {
                    showToast(data.message || 'Failed to delete operatory!', 'error');
                }
            })
            .catch(error => {
                showToast('Server connection error while deleting!', 'error');
            });
    }
</script>

<?php require_once __DIR__ . '/../../../../includes/footer.php'; ?>