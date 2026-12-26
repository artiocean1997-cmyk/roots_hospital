<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\emr\instruction\index.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

$pageTitle = "Instructions Master";

// Filter Status and Search matching 1st screenshot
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
    $whereSql .= " AND (name LIKE '%$search%' OR instruction_text LIKE '%$search%' OR notes LIKE '%$search%')";
}

$countRes = mysqli_query($conn, "SELECT COUNT(*) AS total FROM instructions $whereSql");
$totalCount = mysqli_fetch_assoc($countRes)['total'] ?? 0;

$res = mysqli_query($conn, "SELECT * FROM instructions $whereSql ORDER BY id DESC LIMIT $offset, $perPage");
$instructions = [];
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $instructions[] = $row;
    }
}
$count = $totalCount;
require_once __DIR__ . '/../../../../includes/pagination.php';

require_once __DIR__ . '/../../../../includes/header.php';
?>

<div class="operatory-page-container">
    <!-- Page Title matching 1st screenshot -->
    <h4 class="operatory-title">Instructions Master</h4>

    <!-- Filter & Action Bar matching screenshot 1 -->
    <div class="operatory-filter-bar">
        <!-- Left Filter: Search input, Status dropdown, View button, Reset button -->
        <form method="GET" action="<?php echo BASE_URL; ?>/instruction" class="operatory-filter-left flex-wrap">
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
            <a href="<?php echo BASE_URL; ?>/instruction" class="btn-operatory-reset">Reset</a>
        </form>

        <!-- Right Action Buttons: + New, Excel icon, PDF icon, Print icon -->
        <div class="operatory-filter-right">
            <button type="button" class="btn-operatory-new" onclick="openInstructionModal()">
                + New
            </button>
            <a href="<?php echo BASE_URL; ?>/instruction/export.php?type=excel&status=<?php echo urlencode($statusFilter); ?>&search=<?php echo urlencode($search); ?>" class="export-icon-btn export-excel" title="Export Excel">
                <i class="fa-solid fa-file-excel"></i>
            </a>
            <a href="javascript:void(0);" onclick="downloadTableAsPDF('.instruction-table-box', 'Instructions_Master_List.pdf', 'Instructions Master')" class="export-icon-btn export-pdf" title="Download PDF">
                <i class="fa-solid fa-file-pdf"></i>
            </a>
            <a href="javascript:void(0);" onclick="printTableAsPDF('.instruction-table-box', 'Instructions_Master_List.pdf', 'Instructions Master')" class="export-icon-btn export-print" title="Print">
                <i class="fa-solid fa-print"></i>
            </a>
        </div>
    </div>

    <!-- Instructions Master Table matching 1st screenshot -->
    <div class="operatory-table-box printable-area instruction-table-box">
        <div class="print-only-title d-none">
            <h3>Roots Dental Clinic - Instructions Master</h3>
        </div>
        <table class="operatory-table">
            <thead>
                <tr>
                    <th>
                        NAME
                        <i class="fa-solid fa-arrow-down-up-across-line ms-1 text-secondary opacity-50"></i>
                        <i class="fa-solid fa-filter ms-1 text-secondary opacity-50"></i>
                    </th>
                    <th>ACTIVE</th>
                    <th>NOTES</th>
                    <th class="no-print text-end" style="width: 45px;"></th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($instructions)): ?>
                    <?php foreach ($instructions as $item): ?>
                        <tr>
                            <td>
                                <span class="fw-semibold text-dark"><?php echo htmlspecialchars($item['name']); ?></span>
                            </td>
                            <td>
                                <label class="ios-switch">
                                    <input type="checkbox" <?php echo !empty($item['is_active']) ? 'checked' : ''; ?> onchange="toggleRecordStatus('instructions', <?php echo $item['id']; ?>, this)">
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
                                            <a class="dropdown-item" href="javascript:void(0);" onclick='editInstruction(<?php echo json_encode($item, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>)'>
                                                <i class="fa-regular fa-pen-to-square me-2 text-primary"></i> Edit
                                            </a>
                                        </li>
                                        <li>
                                            <a class="dropdown-item text-danger" href="javascript:void(0);" onclick="deleteInstruction(<?php echo $item['id']; ?>, '<?php echo htmlspecialchars(addslashes($item['name'])); ?>')">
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
                        <td colspan="5" class="text-center py-4 text-muted">No instructions found. Click "+ New" to add one.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- Table Pagination Footer -->
        <?php render_pagination($count, $page, $perPage, BASE_URL . '/instruction', ['status' => $statusFilter, 'search' => $search]); ?>
    </div>
</div>

<!-- ================= MODAL: ADD / EDIT INSTRUCTION (Exact Replica of 2nd Screenshot) ================= -->
<div id="instructionModal" class="custom-modal-backdrop d-none">
    <div class="custom-modal-dialog category-modal-dialog" style="max-width: 680px;">
        <div class="modal-header-bestosys category-modal-header">
            <div class="d-flex align-items-center gap-2">
                <span class="series-logo-icon">𝒷</span>
                <h5 class="modal-title-text" id="instructionModalTitle">Add Instruction</h5>
            </div>
            <button type="button" class="modal-close-icon" onclick="closeInstructionModal()"><i class="fa-solid fa-xmark"></i></button>
        </div>

        <form id="instructionForm" class="series-modal-body">
            <input type="hidden" name="form_action" id="ins_form_action" value="create_instruction">
            <input type="hidden" name="instruction_id" id="ins_instruction_id" value="">

            <!-- Row 1: Instruction Label + Name* Input + Rich Text Editor Toolbar -->
            <div class="series-form-row">
                <div class="series-row-label">
                    <span>Instruction</span>
                </div>
                <div class="series-row-content">
                    <div class="outline-field-wrap mb-3">
                        <span class="outline-floating-label">Name<span class="required-star">*</span></span>
                        <input type="text" name="name" id="ins_name" class="outline-input" required placeholder="Name">
                    </div>

                    <!-- Mini WYSIWYG Editor matching screenshot 2 (B, I, List, Numbered List, Your text here...) -->
                    <div class="instruction-editor-box">
                        <div class="instruction-editor-toolbar">
                            <button type="button" class="editor-btn" title="Bold" onclick="formatEditor('bold')"><b>B</b></button>
                            <button type="button" class="editor-btn" title="Italic" onclick="formatEditor('italic')"><i>I</i></button>
                            <span class="editor-divider"></span>
                            <button type="button" class="editor-btn" title="Bullet List" onclick="formatEditor('insertUnorderedList')"><i class="fa-solid fa-list-ul"></i></button>
                            <button type="button" class="editor-btn" title="Numbered List" onclick="formatEditor('insertOrderedList')"><i class="fa-solid fa-list-ol"></i></button>
                        </div>
                        <div id="instruction_editor" class="instruction-editor-content" contenteditable="true" data-placeholder="Your text here..."></div>
                        <input type="hidden" name="instruction_text" id="ins_instruction_text">
                    </div>
                </div>
            </div>

            <!-- Row 2: Notes Label + Notes Textarea (matching screenshot 2) -->
            <div class="series-form-row mt-4">
                <div class="series-row-label">
                    <span>Notes</span>
                </div>
                <div class="series-row-content">
                    <div class="outline-field-wrap mb-0">
                        <span class="outline-floating-label">Notes</span>
                        <textarea name="notes" id="ins_notes" class="outline-textarea category-notes-textarea" placeholder="Notes"></textarea>
                    </div>

                    <!-- Active Checkbox -->
                    <div class="mt-3">
                        <label class="custom-radio-item">
                            <input type="checkbox" name="is_active" id="ins_is_active" value="1" checked> Active
                        </label>
                    </div>
                </div>
            </div>

            <!-- Bottom Actions: CANCEL and SAVE (matching screenshot) -->
            <div class="d-flex align-items-center justify-content-end gap-3 pt-3 border-top mt-4">
                <button type="button" class="btn-form-cancel" onclick="closeInstructionModal()">CANCEL</button>
                <button type="submit" class="btn-form-save">SAVE</button>
            </div>
        </form>
    </div>
</div>

<script>
    function formatEditor(command) {
        document.execCommand(command, false, null);
        document.getElementById('instruction_editor').focus();
    }

    function openInstructionModal() {
        document.getElementById('instructionModalTitle').innerText = 'Add Instruction';
        document.getElementById('ins_form_action').value = 'create_instruction';
        document.getElementById('ins_instruction_id').value = '';
        document.getElementById('ins_name').value = '';
        document.getElementById('instruction_editor').innerHTML = '';
        document.getElementById('ins_instruction_text').value = '';
        document.getElementById('ins_notes').value = '';
        document.getElementById('ins_is_active').checked = true;
        document.getElementById('instructionModal').classList.remove('d-none');
    }

    function closeInstructionModal() {
        document.getElementById('instructionModal').classList.add('d-none');
    }

    function editInstruction(item) {
        document.getElementById('instructionModalTitle').innerText = 'Edit Instruction';
        document.getElementById('ins_form_action').value = 'update_instruction';
        document.getElementById('ins_instruction_id').value = item.id;
        document.getElementById('ins_name').value = item.name;
        document.getElementById('instruction_editor').innerHTML = item.instruction_text || '';
        document.getElementById('ins_instruction_text').value = item.instruction_text || '';
        document.getElementById('ins_notes').value = item.notes || '';
        document.getElementById('ins_is_active').checked = (item.is_active == 1);
        document.getElementById('instructionModal').classList.remove('d-none');
    }

    // AJAX Form Submission
    document.getElementById('instructionForm').addEventListener('submit', function(e) {
        e.preventDefault();

        // Copy editor HTML into hidden input
        document.getElementById('ins_instruction_text').value = document.getElementById('instruction_editor').innerHTML;

        const saveBtn = this.querySelector('.btn-form-save');
        const originalText = saveBtn.innerText;
        saveBtn.innerText = 'SAVING...';
        saveBtn.disabled = true;

        const formData = new FormData(this);

        fetch('<?php echo BASE_URL; ?>/instruction/store.php', {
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
                    closeInstructionModal();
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
                showToast('Server error while saving instruction!', 'error');
            });
    });

    // AJAX Delete Instruction
    function deleteInstruction(id, name) {
        if (!confirm(`Are you sure you want to delete instruction "${name}"?`)) {
            return;
        }

        const formData = new FormData();
        formData.append('form_action', 'delete_instruction');
        formData.append('instruction_id', id);

        fetch('<?php echo BASE_URL; ?>/instruction/store.php', {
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
                    showToast(data.message || 'Failed to delete instruction!', 'error');
                }
            })
            .catch(err => {
                showToast('Server error while deleting instruction!', 'error');
            });
    }
</script>

<?php require_once __DIR__ . '/../../../../includes/footer.php'; ?>