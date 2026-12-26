<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\emr\clinical_notes\index.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

$pageTitle = "Clinical Notes Master List";

// Filter Status
$statusFilter = isset($_GET['status']) ? clean_input($conn, $_GET['status']) : 'Active';
$typeFilter = isset($_GET['type']) ? intval($_GET['type']) : 0;
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$perPage = list_per_page(10);
$offset = ($page - 1) * $perPage;

$whereSql = "WHERE 1=1";
if ($statusFilter === 'Active') {
    $whereSql .= " AND m.is_active = 1";
} elseif ($statusFilter === 'Inactive') {
    $whereSql .= " AND m.is_active = 0";
}

if ($typeFilter > 0) {
    $whereSql .= " AND m.type_id = $typeFilter";
}

$countRes = mysqli_query($conn, "SELECT COUNT(*) AS total FROM clinical_notes_masters m $whereSql");
$totalCount = mysqli_fetch_assoc($countRes)['total'] ?? 0;

$query = "SELECT m.*, t.name AS type_name 
          FROM clinical_notes_masters m 
          LEFT JOIN clinical_notes_types t ON m.type_id = t.id 
          $whereSql 
          ORDER BY m.id DESC 
          LIMIT $offset, $perPage";

$res = mysqli_query($conn, $query);
$notes = [];
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $notes[] = $row;
    }
}
$count = $totalCount;
require_once __DIR__ . '/../../../../includes/pagination.php';

// Fetch Types for Dropdown
$typesRes = mysqli_query($conn, "SELECT * FROM clinical_notes_types ORDER BY sort_order ASC, id ASC");
$noteTypes = [];
if ($typesRes) {
    while ($tr = mysqli_fetch_assoc($typesRes)) {
        $noteTypes[] = $tr;
    }
}

require_once __DIR__ . '/../../../../includes/header.php';
?>

<div class="operatory-page-container">
    <!-- Page Title matching 1st screenshot -->
    <h4 class="operatory-title">Clinical Notes Master List</h4>

    <!-- Filter & Action Bar matching screenshot -->
    <div class="operatory-filter-bar">
        <!-- Left Filter: Status dropdown, View button, Reset button -->
        <form method="GET" action="<?php echo BASE_URL; ?>/clinical-notes" class="operatory-filter-left">
            <div class="operatory-status-wrap">
                <span class="outline-floating-label">Status</span>
                <select name="status" class="operatory-status-select">
                    <option value="Active" <?php echo ($statusFilter === 'Active') ? 'selected' : ''; ?>>Active</option>
                    <option value="All" <?php echo ($statusFilter === 'All') ? 'selected' : ''; ?>>All</option>
                    <option value="Inactive" <?php echo ($statusFilter === 'Inactive') ? 'selected' : ''; ?>>Inactive</option>
                </select>
            </div>
            <button type="submit" class="btn-operatory-view">View</button>
            <a href="<?php echo BASE_URL; ?>/clinical-notes" class="btn-operatory-reset">Reset</a>
        </form>

        <!-- Right Action Buttons: + New, Excel icon, PDF icon, Print icon -->
        <div class="operatory-filter-right">
            <button type="button" class="btn-operatory-new" onclick="openNoteModal()">
                + New
            </button>
            <a href="<?php echo BASE_URL; ?>/clinical-notes/export.php?type=excel&status=<?php echo urlencode($statusFilter); ?>" class="export-icon-btn export-excel" title="Export Excel">
                <i class="fa-solid fa-file-excel"></i>
            </a>
            <a href="javascript:void(0);" onclick="downloadTableAsPDF('.clinical-notes-table-box', 'Clinical_Notes_Master_List.pdf', 'Clinical Notes Master List')" class="export-icon-btn export-pdf" title="Download PDF">
                <i class="fa-solid fa-file-pdf"></i>
            </a>
            <a href="javascript:void(0);" onclick="printTableAsPDF('.clinical-notes-table-box', 'Clinical_Notes_Master_List.pdf', 'Clinical Notes Master List')" class="export-icon-btn export-print" title="Print">
                <i class="fa-solid fa-print"></i>
            </a>
        </div>
    </div>

    <!-- Clinical Notes Table matching 1st screenshot -->
    <div class="operatory-table-box printable-area clinical-notes-table-box">
        <div class="print-only-title d-none">
            <h3>Roots Dental Clinic - Clinical Notes Master List</h3>
        </div>
        <table class="operatory-table">
            <thead>
                <tr>
                    <th>
                        CLINICAL NOTES TYPE 
                        <i class="fa-solid fa-arrow-down-up-across-line ms-1 text-secondary opacity-50"></i>
                        <i class="fa-solid fa-filter ms-1 text-secondary opacity-50"></i>
                    </th>
                    <th>NOTES</th>
                    <th>ACTIVE</th>
                    <th class="no-print text-end" style="width: 45px;"></th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($notes)): ?>
                    <?php foreach ($notes as $item): ?>
                        <tr>
                            <td>
                                <span class="text-secondary"><?php echo htmlspecialchars($item['type_name']); ?></span>
                            </td>
                            <td>
                                <span class="fw-semibold text-dark"><?php echo htmlspecialchars($item['note']); ?></span>
                                <?php if (!empty($item['remark'])): ?>
                                    <small class="d-block text-muted"><?php echo htmlspecialchars($item['remark']); ?></small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <label class="ios-switch">
                                    <input type="checkbox" <?php echo !empty($item['is_active']) ? 'checked' : ''; ?> onchange="toggleRecordStatus('clinical_notes_masters', <?php echo $item['id']; ?>, this)">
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
                                            <a class="dropdown-item" href="javascript:void(0);" onclick='editNote(<?php echo json_encode($item, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>)'>
                                                <i class="fa-regular fa-pen-to-square me-2 text-primary"></i> Edit
                                            </a>
                                        </li>
                                        <li>
                                            <a class="dropdown-item text-danger" href="javascript:void(0);" onclick="deleteNote(<?php echo $item['id']; ?>, '<?php echo htmlspecialchars(addslashes($item['note'])); ?>')">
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
                        <td colspan="4" class="text-center py-4 text-muted">No clinical notes found. Click "+ New" to add one.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- Table Pagination Footer -->
        <?php render_pagination($count, $page, $perPage, BASE_URL . '/clinical-notes', ['status' => $statusFilter, 'type' => $typeFilter]); ?>
    </div>
</div>

<!-- ================= MODAL: ADD / EDIT CLINICAL NOTES MASTER (Exact Replica of 2nd Screenshot) ================= -->
<div id="clinicalNoteModal" class="custom-modal-backdrop d-none">
    <div class="custom-modal-dialog clinical-modal-dialog">
        <div class="modal-header-bestosys clinical-modal-header">
            <div class="d-flex align-items-center gap-2">
                <span class="series-logo-icon">𝒷</span>
                <h5 class="modal-title-text" id="clinicalModalTitle">Add Clinical Notes Master</h5>
            </div>
            <button type="button" class="modal-close-icon" onclick="closeNoteModal()"><i class="fa-solid fa-xmark"></i></button>
        </div>

        <form id="clinicalNoteForm" class="series-modal-body">
            <input type="hidden" name="form_action" id="note_form_action" value="create_note">
            <input type="hidden" name="note_id" id="note_id" value="">

            <div class="series-form-row">
                <div class="series-row-label">
                    <span>NoteMaster</span>
                </div>
                <div class="series-row-content">
                    <!-- Clinical Notes Type Dropdown matching 2nd & 3rd screenshot -->
                    <div class="mb-3">
                        <div class="outline-field-wrap mb-0">
                            <span class="outline-floating-label">Clinical Notes Type<span class="required-star">*</span></span>
                            <select name="type_id" id="note_type_id" class="outline-select" required>
                                <option value="" selected>Select Clinical Notes Type</option>
                                <?php foreach ($noteTypes as $nt): ?>
                                    <option value="<?php echo $nt['id']; ?>"><?php echo htmlspecialchars($nt['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <!-- Notes Field (Required) -->
                    <div class="mb-3">
                        <div class="outline-field-wrap mb-0">
                            <span class="outline-floating-label">Notes<span class="required-star">*</span></span>
                            <textarea name="note" id="note_text" class="outline-textarea clinical-note-textarea" required placeholder="Notes"></textarea>
                        </div>
                    </div>

                    <!-- Remark Field (Optional) -->
                    <div class="mb-3">
                        <div class="outline-field-wrap mb-0">
                            <span class="outline-floating-label">Remark</span>
                            <input type="text" name="remark" id="note_remark" class="outline-input" placeholder="Remark">
                        </div>
                    </div>

                    <!-- Active Checkbox matching 2nd screenshot -->
                    <div class="mb-3">
                        <label class="custom-radio-item">
                            <input type="checkbox" name="is_active" id="note_is_active" value="1" checked> Active
                        </label>
                    </div>
                </div>
            </div>

            <!-- Bottom Actions: CANCEL and SAVE -->
            <div class="d-flex align-items-center justify-content-end gap-3 pt-3 border-top mt-3">
                <button type="button" class="btn-form-cancel" onclick="closeNoteModal()">CANCEL</button>
                <button type="submit" class="btn-form-save">SAVE</button>
            </div>
        </form>
    </div>
</div>

<script>
function openNoteModal() {
    document.getElementById('clinicalModalTitle').innerText = 'Add Clinical Notes Master';
    document.getElementById('note_form_action').value = 'create_note';
    document.getElementById('note_id').value = '';
    const typeSelect = document.getElementById('note_type_id');
    typeSelect.value = '';
    typeSelect.dispatchEvent(new Event('change', { bubbles: true }));
    document.getElementById('note_text').value = '';
    document.getElementById('note_remark').value = '';
    document.getElementById('note_is_active').checked = true;
    document.getElementById('clinicalNoteModal').classList.remove('d-none');
}

function closeNoteModal() {
    document.getElementById('clinicalNoteModal').classList.add('d-none');
}

function editNote(item) {
    document.getElementById('clinicalModalTitle').innerText = 'Edit Clinical Notes Master';
    document.getElementById('note_form_action').value = 'update_note';
    document.getElementById('note_id').value = item.id;
    const typeSelect = document.getElementById('note_type_id');
    typeSelect.value = item.type_id ? String(item.type_id) : '';
    typeSelect.dispatchEvent(new Event('change', { bubbles: true }));
    document.getElementById('note_text').value = item.note;
    document.getElementById('note_remark').value = item.remark || '';
    document.getElementById('note_is_active').checked = (item.is_active == 1);
    document.getElementById('clinicalNoteModal').classList.remove('d-none');
}

// AJAX Form Submission for Add / Edit Note
document.getElementById('clinicalNoteForm').addEventListener('submit', function(e) {
    e.preventDefault();
    const saveBtn = this.querySelector('.btn-form-save');
    const originalText = saveBtn.innerText;
    saveBtn.innerText = 'SAVING...';
    saveBtn.disabled = true;

    const formData = new FormData(this);

    fetch('<?php echo BASE_URL; ?>/clinical-notes/store.php', {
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
            closeNoteModal();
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
        showToast('Server error while saving clinical note!', 'error');
    });
});

// AJAX Delete Note
function deleteNote(id, note) {
    if (!confirm(`Are you sure you want to delete note "${note}"?`)) {
        return;
    }

    const formData = new FormData();
    formData.append('form_action', 'delete_note');
    formData.append('note_id', id);

    fetch('<?php echo BASE_URL; ?>/clinical-notes/store.php', {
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
            showToast(data.message || 'Failed to delete note!', 'error');
        }
    })
    .catch(err => {
        showToast('Server error while deleting note!', 'error');
    });
}
</script>

<?php require_once __DIR__ . '/../../../../includes/footer.php'; ?>
