<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\emr\sitting_note_template\index.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

$pageTitle = "Sitting Note Template List";

$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$perPage = list_per_page(10);
$offset = ($page - 1) * $perPage;

$countRes = mysqli_query($conn, "SELECT COUNT(*) AS total FROM sitting_note_templates");
$totalCount = mysqli_fetch_assoc($countRes)['total'] ?? 0;

$query = "SELECT s.*, tc.name AS category_name 
          FROM sitting_note_templates s 
          LEFT JOIN treatment_categories tc ON s.treatment_category_id = tc.id 
          ORDER BY s.id DESC 
          LIMIT $offset, $perPage";

$res = mysqli_query($conn, $query);
$templates = [];
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $templates[] = $row;
    }
}
$count = $totalCount;
require_once __DIR__ . '/../../../../includes/pagination.php';

// Fetch categories for modal dropdown
$catRes = mysqli_query($conn, "SELECT id, name FROM treatment_categories WHERE is_active = 1 ORDER BY name ASC");
$categories = [];
if ($catRes) {
    while ($cr = mysqli_fetch_assoc($catRes)) {
        $categories[] = $cr;
    }
}

require_once __DIR__ . '/../../../../includes/header.php';
?>

<div class="operatory-page-container">
    <!-- Page Title matching 1st screenshot -->
    <h4 class="operatory-title">Sitting Note Template List</h4>

    <!-- Filter & Action Bar matching screenshot 1 -->
    <div class="operatory-filter-bar justify-content-end">
        <!-- Right Action Buttons: + New, Excel icon, PDF icon, Print icon -->
        <div class="operatory-filter-right">
            <button type="button" class="btn-operatory-new" onclick="openSittingModal()">
                + New
            </button>
            <a href="<?php echo BASE_URL; ?>/sitting-note-template/export.php?type=excel" class="export-icon-btn export-excel" title="Export Excel">
                <i class="fa-solid fa-file-excel"></i>
            </a>
            <a href="javascript:void(0);" onclick="downloadTableAsPDF('.sitting-note-table-box', 'Sitting_Note_Template_List.pdf', 'Sitting Note Template List')" class="export-icon-btn export-pdf" title="Download PDF">
                <i class="fa-solid fa-file-pdf"></i>
            </a>
            <a href="javascript:void(0);" onclick="printTableAsPDF('.sitting-note-table-box', 'Sitting_Note_Template_List.pdf', 'Sitting Note Template List')" class="export-icon-btn export-print" title="Print">
                <i class="fa-solid fa-print"></i>
            </a>
        </div>
    </div>

    <!-- Sitting Note Table matching 1st screenshot -->
    <div class="operatory-table-box printable-area sitting-note-table-box">
        <div class="print-only-title d-none">
            <h3>Roots Dental Clinic - Sitting Note Template List</h3>
        </div>
        <table class="operatory-table">
            <thead>
                <tr>
                    <th>TREATMENT CATEGORY</th>
                    <th>SITTING NOTE TEMPLATE</th>
                    <th class="no-print text-end" style="width: 45px;"></th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($templates)): ?>
                    <?php foreach ($templates as $tmpl): ?>
                        <tr>
                            <td>
                                <span class="text-secondary"><?php echo htmlspecialchars($tmpl['category_name'] ?: 'Not Specified'); ?></span>
                            </td>
                            <td>
                                <span class="fw-semibold text-dark"><?php echo htmlspecialchars($tmpl['template_name']); ?></span>
                                <?php if (!empty($tmpl['notes'])): ?>
                                    <small class="d-block text-muted"><?php echo htmlspecialchars($tmpl['notes']); ?></small>
                                <?php endif; ?>
                            </td>
                            <td class="no-print text-end">
                                <div class="dropdown">
                                    <span class="operatory-row-actions" data-bs-toggle="dropdown" aria-expanded="false">
                                        <i class="fa-solid fa-ellipsis-vertical"></i>
                                    </span>
                                    <ul class="dropdown-menu table-action-dropdown-menu shadow-sm border">
                                        <li>
                                            <a class="dropdown-item" href="javascript:void(0);" onclick='editSittingModal(<?php echo json_encode($tmpl, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>)'>
                                                <i class="fa-regular fa-pen-to-square me-2 text-primary"></i> Edit
                                            </a>
                                        </li>
                                        <li>
                                            <a class="dropdown-item text-danger" href="javascript:void(0);" onclick="deleteSittingTemplate(<?php echo $tmpl['id']; ?>, '<?php echo htmlspecialchars(addslashes($tmpl['template_name'])); ?>')">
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
                        <td colspan="3" class="text-center py-4 text-muted">No sitting note templates found. Click "+ New" to add one.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- Table Pagination Footer -->
        <?php render_pagination($count, $page, $perPage, BASE_URL . '/sitting-note-template'); ?>
    </div>
</div>

<!-- ================= MODAL: ADD / EDIT SITTING NOTE TEMPLATE (Exact Replica of 2nd Screenshot) ================= -->
<div id="sittingModal" class="custom-modal-backdrop d-none">
    <div class="custom-modal-dialog sitting-modal-dialog">
        <div class="modal-header-bestosys sitting-modal-header">
            <div class="d-flex align-items-center gap-2">
                <span class="series-logo-icon">𝒷</span>
                <h5 class="modal-title-text" id="sittingModalTitle">Add Sitting Note Template</h5>
            </div>
            <button type="button" class="modal-close-icon" onclick="closeSittingModal()"><i class="fa-solid fa-xmark"></i></button>
        </div>

        <form id="sittingForm" class="series-modal-body">
            <input type="hidden" name="form_action" id="sitting_form_action" value="create_template">
            <input type="hidden" name="template_id" id="sitting_template_id" value="">

            <div class="series-form-row">
                <div class="series-row-label">
                    <span>Note Template</span>
                </div>
                <div class="series-row-content">
                    <!-- Treatment Category Dropdown matching 2nd screenshot -->
                    <div class="mb-3">
                        <div class="outline-field-wrap mb-0">
                            <span class="outline-floating-label">Treatment Category</span>
                            <select name="treatment_category_id" id="sitting_cat_id" class="outline-select">
                                <option value="" selected>Select Treatment Category</option>
                                <?php foreach ($categories as $c): ?>
                                    <option value="<?php echo $c['id']; ?>"><?php echo htmlspecialchars($c['name']); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>

                    <!-- Sitting Note Template Textarea (Required) -->
                    <div class="mb-3">
                        <div class="outline-field-wrap mb-0">
                            <span class="outline-floating-label">Sitting Note Template<span class="required-star">*</span></span>
                            <textarea name="template_name" id="sitting_name" class="outline-textarea sitting-template-textarea" required placeholder="Sitting Note Template"></textarea>
                        </div>
                    </div>

                    <!-- Notes Textarea (Optional) -->
                    <div class="mb-3">
                        <div class="outline-field-wrap mb-0">
                            <span class="outline-floating-label">Notes</span>
                            <textarea name="notes" id="sitting_notes" class="outline-textarea sitting-notes-textarea" placeholder="Notes"></textarea>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Bottom Actions: CANCEL and SAVE -->
            <div class="d-flex align-items-center justify-content-end gap-3 pt-3 border-top mt-3">
                <button type="button" class="btn-form-cancel" onclick="closeSittingModal()">CANCEL</button>
                <button type="submit" class="btn-form-save">SAVE</button>
            </div>
        </form>
    </div>
</div>

<script>
function openSittingModal() {
    document.getElementById('sittingModalTitle').innerText = 'Add Sitting Note Template';
    document.getElementById('sitting_form_action').value = 'create_template';
    document.getElementById('sitting_template_id').value = '';
    const catSelect = document.getElementById('sitting_cat_id');
    catSelect.value = '';
    catSelect.dispatchEvent(new Event('change', { bubbles: true }));
    document.getElementById('sitting_name').value = '';
    document.getElementById('sitting_notes').value = '';
    document.getElementById('sittingModal').classList.remove('d-none');
}

function closeSittingModal() {
    document.getElementById('sittingModal').classList.add('d-none');
}

function editSittingModal(tmpl) {
    document.getElementById('sittingModalTitle').innerText = 'Edit Sitting Note Template';
    document.getElementById('sitting_form_action').value = 'update_template';
    document.getElementById('sitting_template_id').value = tmpl.id;
    const catSelect = document.getElementById('sitting_cat_id');
    catSelect.value = tmpl.treatment_category_id ? String(tmpl.treatment_category_id) : '';
    catSelect.dispatchEvent(new Event('change', { bubbles: true }));
    document.getElementById('sitting_name').value = tmpl.template_name;
    document.getElementById('sitting_notes').value = tmpl.notes || '';
    document.getElementById('sittingModal').classList.remove('d-none');
}

// AJAX Form Submission
document.getElementById('sittingForm').addEventListener('submit', function(e) {
    e.preventDefault();
    const saveBtn = this.querySelector('.btn-form-save');
    const originalText = saveBtn.innerText;
    saveBtn.innerText = 'SAVING...';
    saveBtn.disabled = true;

    const formData = new FormData(this);

    fetch('<?php echo BASE_URL; ?>/sitting-note-template/store.php', {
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
            closeSittingModal();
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
        showToast('Server error while saving sitting note template!', 'error');
    });
});

// AJAX Delete Template
function deleteSittingTemplate(id, name) {
    if (!confirm(`Are you sure you want to delete template "${name}"?`)) {
        return;
    }

    const formData = new FormData();
    formData.append('form_action', 'delete_template');
    formData.append('template_id', id);

    fetch('<?php echo BASE_URL; ?>/sitting-note-template/store.php', {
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
            showToast(data.message || 'Failed to delete template!', 'error');
        }
    })
    .catch(err => {
        showToast('Server error while deleting template!', 'error');
    });
}
</script>

<?php require_once __DIR__ . '/../../../../includes/footer.php'; ?>
