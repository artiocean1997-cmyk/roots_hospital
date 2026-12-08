<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\practice\project\index.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

$pageTitle = "Project List";

// Filter Status (Active, Completed, All) - no Deleted option
$statusFilter = isset($_GET['status']) ? clean_input($conn, $_GET['status']) : 'Active';
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$perPage = 10;
$offset = ($page - 1) * $perPage;

$whereSql = "WHERE 1=1";
if ($statusFilter === 'Active') {
    $whereSql .= " AND status = 'Active'";
} elseif ($statusFilter === 'Completed') {
    $whereSql .= " AND status = 'Completed'";
}

$countRes = mysqli_query($conn, "SELECT COUNT(*) AS total FROM projects $whereSql");
$totalCount = mysqli_fetch_assoc($countRes)['total'] ?? 0;

$res = mysqli_query($conn, "SELECT * FROM projects $whereSql ORDER BY id DESC LIMIT $offset, $perPage");
$projects = [];
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $projects[] = $row;
    }
}
$count = $totalCount;
require_once __DIR__ . '/../../../../includes/pagination.php';

require_once __DIR__ . '/../../../../includes/header.php';
?>

<div class="operatory-page-container">
    <!-- Page Title matching reference -->
    <h4 class="operatory-title">Project List</h4>

    <!-- Filter & Action Bar matching screenshot -->
    <div class="operatory-filter-bar">
        <!-- Left Filter: Status dropdown, View button, Reset button -->
        <form method="GET" action="<?php echo BASE_URL; ?>/project" class="operatory-filter-left">
            <div class="operatory-status-wrap">
                <span class="outline-floating-label">Status</span>
                <select name="status" class="operatory-status-select">
                    <option value="Active" <?php echo ($statusFilter === 'Active') ? 'selected' : ''; ?>>Active</option>
                    <option value="Completed" <?php echo ($statusFilter === 'Completed') ? 'selected' : ''; ?>>Completed</option>
                    <option value="All" <?php echo ($statusFilter === 'All') ? 'selected' : ''; ?>>All</option>
                </select>
            </div>
            <button type="submit" class="btn-operatory-view">View</button>
            <a href="<?php echo BASE_URL; ?>/project" class="btn-operatory-reset">Reset</a>
        </form>

        <!-- Right Action Buttons: + New, Excel icon, PDF icon, Print icon -->
        <div class="operatory-filter-right">
            <button type="button" class="btn-operatory-new" onclick="openProjectModal()">
                + New
            </button>
            <a href="<?php echo BASE_URL; ?>/modules/settings/practice/project/export.php?type=excel&status=<?php echo urlencode($statusFilter); ?>" class="export-icon-btn export-excel" title="Export Excel">
                <i class="fa-solid fa-file-excel"></i>
            </a>
            <a href="javascript:void(0);" onclick="downloadTableAsPDF('.project-table-box', 'Project_List.pdf', 'Project List')" class="export-icon-btn export-pdf" title="Download PDF">
                <i class="fa-solid fa-file-pdf"></i>
            </a>
            <a href="javascript:void(0);" onclick="window.print();" class="export-icon-btn export-print" title="Print">
                <i class="fa-solid fa-print"></i>
            </a>
        </div>
    </div>

    <!-- Project Table Box matching operatory structure -->
    <div class="operatory-table-box printable-area project-table-box">
        <div class="print-only-title d-none">
            <h3>Roots Dental Clinic - Project List</h3>
        </div>
        <table class="operatory-table">
            <thead>
                <tr>
                    <th>PROJECT NAME</th>
                    <th>STATUS</th>
                    <th>NOTES</th>
                    <th class="no-print text-end" style="width: 45px;"></th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($projects)): ?>
                    <?php foreach ($projects as $pj): ?>
                        <tr>
                            <td>
                                <span class="fw-semibold text-dark"><?php echo htmlspecialchars($pj['name']); ?></span>
                            </td>
                            <td>
                                <label class="ios-switch">
                                    <input type="checkbox" <?php echo ($pj['status'] === 'Active') ? 'checked' : ''; ?> onchange="toggleRecordStatus('projects', <?php echo $pj['id']; ?>, this)">
                                    <span class="ios-slider"></span>
                                </label>
                            </td>
                            <td>
                                <span class="text-muted"><?php echo htmlspecialchars($pj['notes'] ?? ''); ?></span>
                            </td>
                            <td class="no-print text-end">
                                <div class="dropdown">
                                    <span class="operatory-row-actions" data-bs-toggle="dropdown" aria-expanded="false">
                                        <i class="fa-solid fa-ellipsis-vertical"></i>
                                    </span>
                                    <ul class="dropdown-menu table-action-dropdown-menu shadow-sm border">
                                        <li>
                                            <a class="dropdown-item" href="javascript:void(0);" onclick='editProject(<?php echo json_encode($pj, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>)'>
                                                <i class="fa-regular fa-pen-to-square me-2 text-primary"></i> Edit
                                            </a>
                                        </li>
                                        <li>
                                            <a class="dropdown-item text-danger" href="javascript:void(0);" onclick="deleteProject(<?php echo $pj['id']; ?>, '<?php echo htmlspecialchars(addslashes($pj['name'])); ?>')">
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
                        <td colspan="4" class="text-center py-4 text-muted">No projects found. Click "+ New" to add one.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- Table Pagination Footer -->
        <?php render_pagination($count, $page, $perPage, BASE_URL . '/project', ['status' => $statusFilter]); ?>
    </div>
</div>

<!-- ================= MODAL: ADD / EDIT PROJECT (Exact Replica of Uploaded Screenshot) ================= -->
<div id="projectModal" class="custom-modal-backdrop d-none">
    <div class="custom-modal-dialog project-modal-dialog">
        <div class="modal-header-bestosys project-modal-header">
            <div class="d-flex align-items-center gap-2">
                <span class="series-logo-icon">𝒷</span>
                <h5 class="modal-title-text" id="projectModalTitle">Add Project</h5>
            </div>
            <button type="button" class="modal-close-icon" onclick="closeProjectModal()"><i class="fa-solid fa-xmark"></i></button>
        </div>

        <form id="projectForm" class="series-modal-body">
            <input type="hidden" name="form_action" id="project_form_action" value="create_project">
            <input type="hidden" name="project_id" id="project_id" value="">

            <!-- Row 1: Project Label + Name Input + Status Input (No 'Deleted' status) -->
            <div class="series-form-row">
                <div class="series-row-label">
                    <span>Project</span>
                </div>
                <div class="series-row-content">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Name<span class="required-star">*</span></span>
                                <input type="text" name="name" id="project_name" class="outline-input" required placeholder="Name">
                            </div>
                        </div>
                        <div class="col-md-6 d-flex align-items-center">
                            <label class="custom-radio-item mb-0">
                                <input type="checkbox" name="status" id="project_status" value="Active" checked> Active
                            </label>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Row 2: Notes matching uploaded screenshot -->
            <div class="series-form-row mt-4">
                <div class="series-row-label">
                    <span>Notes</span>
                </div>
                <div class="series-row-content">
                    <textarea name="notes" id="project_notes" class="outline-textarea project-notes-textarea" placeholder="Notes"></textarea>
                </div>
            </div>

            <!-- Bottom Actions: CANCEL and SAVE -->
            <div class="d-flex align-items-center justify-content-end gap-3 pt-3 border-top mt-4">
                <button type="button" class="btn-form-cancel" onclick="closeProjectModal()">CANCEL</button>
                <button type="submit" class="btn-form-save">SAVE</button>
            </div>
        </form>
    </div>
</div>

<script>
function openProjectModal() {
    document.getElementById('projectModalTitle').innerText = 'Add Project';
    document.getElementById('project_form_action').value = 'create_project';
    document.getElementById('project_id').value = '';
    document.getElementById('project_name').value = '';
    document.getElementById('project_status').checked = true;
    document.getElementById('project_notes').value = '';
    document.getElementById('projectModal').classList.remove('d-none');
}

function closeProjectModal() {
    document.getElementById('projectModal').classList.add('d-none');
}

function editProject(pj) {
    document.getElementById('projectModalTitle').innerText = 'Edit Project';
    document.getElementById('project_form_action').value = 'update_project';
    document.getElementById('project_id').value = pj.id;
    document.getElementById('project_name').value = pj.name;
    document.getElementById('project_status').checked = ((pj.status || 'Active') === 'Active');
    document.getElementById('project_notes').value = pj.notes || '';
    document.getElementById('projectModal').classList.remove('d-none');
}

// AJAX Form Submission for Add / Edit Project
document.getElementById('projectForm').addEventListener('submit', function(e) {
    e.preventDefault();
    const saveBtn = this.querySelector('.btn-form-save');
    const originalText = saveBtn.innerText;
    saveBtn.innerText = 'SAVING...';
    saveBtn.disabled = true;

    const formData = new FormData(this);

    fetch('<?php echo BASE_URL; ?>/modules/settings/practice/project/store.php', {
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
            closeProjectModal();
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
        showToast('Server error while saving project!', 'error');
    });
});

// AJAX Delete Project
function deleteProject(id, name) {
    if (!confirm(`Are you sure you want to delete project "${name}"?`)) {
        return;
    }

    const formData = new FormData();
    formData.append('form_action', 'delete_project');
    formData.append('project_id', id);

    fetch('<?php echo BASE_URL; ?>/modules/settings/practice/project/store.php', {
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
            showToast(data.message || 'Failed to delete project!', 'error');
        }
    })
    .catch(err => {
        showToast('Server error while deleting project!', 'error');
    });
}
</script>

<?php require_once __DIR__ . '/../../../../includes/footer.php'; ?>
