<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\emr\task_master\index.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

$pageTitle = "Task Master";

// Filter Status matching screenshot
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

$countRes = mysqli_query($conn, "SELECT COUNT(*) AS total FROM task_masters $whereSql");
$totalCount = mysqli_fetch_assoc($countRes)['total'] ?? 0;

$res = mysqli_query($conn, "SELECT * FROM task_masters $whereSql ORDER BY id DESC LIMIT $offset, $perPage");
$tasks = [];
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $tasks[] = $row;
    }
}
$count = $totalCount;
require_once __DIR__ . '/../../../../includes/pagination.php';

require_once __DIR__ . '/../../../../includes/header.php';
?>

<div class="operatory-page-container">
    <!-- Filter & Action Bar matching screenshot -->
    <div class="operatory-filter-bar">
        <!-- Left Filter: Status dropdown, View button, Reset button -->
        <form method="GET" action="<?php echo BASE_URL; ?>/task-master" class="operatory-filter-left flex-wrap">
            <div class="operatory-status-wrap">
                <span class="outline-floating-label">Status</span>
                <select name="status" class="operatory-status-select">
                    <option value="Active" <?php echo ($statusFilter === 'Active') ? 'selected' : ''; ?>>Active</option>
                    <option value="All" <?php echo ($statusFilter === 'All') ? 'selected' : ''; ?>>All</option>
                    <option value="Inactive" <?php echo ($statusFilter === 'Inactive') ? 'selected' : ''; ?>>Inactive</option>
                </select>
            </div>
            <button type="submit" class="btn-operatory-view">View</button>
            <a href="<?php echo BASE_URL; ?>/task-master" class="btn-operatory-reset">Reset</a>
        </form>

        <!-- Right Action Buttons: + New, Excel icon, PDF icon, Print icon -->
        <div class="operatory-filter-right">
            <button type="button" class="btn-operatory-new" onclick="openTaskModal()">
                + New
            </button>
            <a href="<?php echo BASE_URL; ?>/task-master/export.php?type=excel&status=<?php echo urlencode($statusFilter); ?>" class="export-icon-btn export-excel" title="Export Excel">
                <i class="fa-solid fa-file-excel"></i>
            </a>
            <a href="javascript:void(0);" onclick="downloadTableAsPDF('.task-master-table-box', 'Task_Master_List.pdf', 'Task Master List')" class="export-icon-btn export-pdf" title="Download PDF">
                <i class="fa-solid fa-file-pdf"></i>
            </a>
            <a href="javascript:void(0);" onclick="printTableAsPDF('.task-master-table-box', 'Task_Master_List.pdf', 'Task Master List')" class="export-icon-btn export-print" title="Print">
                <i class="fa-solid fa-print"></i>
            </a>
        </div>
    </div>

    <!-- Task Master Table matching screenshot -->
    <div class="operatory-table-box printable-area task-master-table-box">
        <div class="print-only-title d-none">
            <h3>Roots Dental Clinic - Task Master List</h3>
        </div>
        <table class="operatory-table">
            <thead>
                <tr>
                    <th>
                        TASK NAME 
                        <i class="fa-solid fa-arrow-down-up-across-line ms-1 text-secondary opacity-50"></i>
                        <i class="fa-solid fa-filter ms-1 text-secondary opacity-50"></i>
                    </th>
                    <th>
                        IS ACTIVE 
                        <i class="fa-solid fa-arrow-down-up-across-line ms-1 text-secondary opacity-50"></i>
                        <i class="fa-solid fa-filter ms-1 text-secondary opacity-50"></i>
                    </th>
                    <th class="no-print text-end" style="width: 45px;"></th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($tasks)): ?>
                    <?php foreach ($tasks as $item): ?>
                        <tr>
                            <td>
                                <span class="fw-semibold text-dark"><?php echo htmlspecialchars($item['name']); ?></span>
                            </td>
                            <td>
                                <label class="ios-switch">
                                    <input type="checkbox" <?php echo !empty($item['is_active']) ? 'checked' : ''; ?> onchange="toggleRecordStatus('task_masters', <?php echo $item['id']; ?>, this)">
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
                                            <a class="dropdown-item" href="javascript:void(0);" onclick='editTask(<?php echo json_encode($item, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>)'>
                                                <i class="fa-regular fa-pen-to-square me-2 text-primary"></i> Edit
                                            </a>
                                        </li>
                                        <li>
                                            <a class="dropdown-item text-danger" href="javascript:void(0);" onclick="deleteTask(<?php echo $item['id']; ?>, '<?php echo htmlspecialchars(addslashes($item['name'])); ?>')">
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
                        <td colspan="3" class="text-center py-4 text-muted">No task masters found. Click "+ New" to add one.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- Table Pagination Footer -->
        <?php render_pagination($count, $page, $perPage, BASE_URL . '/task-master', ['status' => $statusFilter, 'search' => $search]); ?>
    </div>
</div>

<!-- ================= MODAL: ADD / EDIT TASK MASTER (Exact Replica of Center Modal in Screenshot) ================= -->
<div id="taskMasterModal" class="custom-modal-backdrop d-none">
    <div class="custom-modal-dialog category-modal-dialog" style="max-width: 440px;">
        <div class="modal-header-bestosys category-modal-header border-bottom-0 pb-0">
            <div class="w-100 text-center">
                <h5 class="modal-title-text fw-bold" id="taskModalTitle" style="color: #09094e;">Add Task Master</h5>
            </div>
            <button type="button" class="modal-close-icon" onclick="closeTaskModal()"><i class="fa-solid fa-xmark text-danger"></i></button>
        </div>

        <form id="taskMasterForm" class="series-modal-body pt-3">
            <input type="hidden" name="form_action" id="tm_form_action" value="create_task">
            <input type="hidden" name="task_id" id="tm_task_id" value="">

            <!-- Task Name Input Box matching screenshot -->
            <div class="mb-4">
                <div class="outline-field-wrap mb-0">
                    <span class="outline-floating-label">Task Name<span class="required-star">*</span></span>
                    <input type="text" name="name" id="tm_name" class="outline-input" required placeholder="Task Name">
                </div>
            </div>

            <!-- Active Checkbox -->
            <div class="mb-3 d-none" id="tm_active_wrap">
                <label class="custom-radio-item">
                    <input type="checkbox" name="is_active" id="tm_is_active" value="1" checked> Active
                </label>
            </div>

            <!-- Bottom Actions: CANCEL and SAVE matching screenshot -->
            <div class="d-flex align-items-center justify-content-center gap-3 pt-2">
                <button type="button" class="btn-form-cancel" onclick="closeTaskModal()">CANCEL</button>
                <button type="submit" class="btn-form-save">SAVE</button>
            </div>
        </form>
    </div>
</div>

<script>
function openTaskModal() {
    document.getElementById('taskModalTitle').innerText = 'Add Task Master';
    document.getElementById('tm_form_action').value = 'create_task';
    document.getElementById('tm_task_id').value = '';
    document.getElementById('tm_name').value = '';
    document.getElementById('tm_is_active').checked = true;
    document.getElementById('tm_active_wrap').classList.add('d-none');
    document.getElementById('taskMasterModal').classList.remove('d-none');
}

function closeTaskModal() {
    document.getElementById('taskMasterModal').classList.add('d-none');
}

function editTask(item) {
    document.getElementById('taskModalTitle').innerText = 'Edit Task Master';
    document.getElementById('tm_form_action').value = 'update_task';
    document.getElementById('tm_task_id').value = item.id;
    document.getElementById('tm_name').value = item.name;
    document.getElementById('tm_is_active').checked = (item.is_active == 1);
    document.getElementById('tm_active_wrap').classList.remove('d-none');
    document.getElementById('taskMasterModal').classList.remove('d-none');
}

// AJAX Form Submission
document.getElementById('taskMasterForm').addEventListener('submit', function(e) {
    e.preventDefault();
    const saveBtn = this.querySelector('.btn-form-save');
    const originalText = saveBtn.innerText;
    saveBtn.innerText = 'SAVING...';
    saveBtn.disabled = true;

    const formData = new FormData(this);

    fetch('<?php echo BASE_URL; ?>/task-master/store.php', {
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
            closeTaskModal();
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
        showToast('Server error while saving task master!', 'error');
    });
});

// AJAX Delete Task
function deleteTask(id, name) {
    if (!confirm(`Are you sure you want to delete task "${name}"?`)) {
        return;
    }

    const formData = new FormData();
    formData.append('form_action', 'delete_task');
    formData.append('task_id', id);

    fetch('<?php echo BASE_URL; ?>/task-master/store.php', {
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
            showToast(data.message || 'Failed to delete task!', 'error');
        }
    })
    .catch(err => {
        showToast('Server error while deleting task!', 'error');
    });
}
</script>

<?php require_once __DIR__ . '/../../../../includes/footer.php'; ?>
