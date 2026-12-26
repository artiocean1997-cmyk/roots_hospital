<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\emr\prescription_template\index.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

$pageTitle = "Prescription Template";

// Filter Status matching 1st screenshot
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
    $whereSql .= " AND (name LIKE '%$search%' OR prescriptions LIKE '%$search%' OR notes LIKE '%$search%')";
}

$countRes = mysqli_query($conn, "SELECT COUNT(*) AS total FROM prescription_templates $whereSql");
$totalCount = mysqli_fetch_assoc($countRes)['total'] ?? 0;

$res = mysqli_query($conn, "SELECT * FROM prescription_templates $whereSql ORDER BY id DESC LIMIT $offset, $perPage");
$templates = [];
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $templates[] = $row;
    }
}
$count = $totalCount;
require_once __DIR__ . '/../../../../includes/pagination.php';

// Fetch drug list from drug_masters for multi-select dropdown
$drugList = [];
$dRes = mysqli_query($conn, "SELECT id, drug_name FROM drug_masters WHERE is_active = 1 ORDER BY drug_name ASC");
if ($dRes) {
    while ($dRow = mysqli_fetch_assoc($dRes)) {
        $drugList[] = $dRow['drug_name'];
    }
}

require_once __DIR__ . '/../../../../includes/header.php';
?>

<div class="operatory-page-container">
    <!-- Page Title matching 1st screenshot -->
    <h4 class="operatory-title">Prescription Template</h4>

    <!-- Filter & Action Bar matching screenshot 1 -->
    <div class="operatory-filter-bar">
        <!-- Left Filter: Status dropdown, View button, Reset button -->
        <form method="GET" action="<?php echo BASE_URL; ?>/prescription-template" class="operatory-filter-left flex-wrap">
            <div class="operatory-status-wrap">
                <span class="outline-floating-label">Status</span>
                <select name="status" class="operatory-status-select">
                    <option value="Active" <?php echo ($statusFilter === 'Active') ? 'selected' : ''; ?>>Active</option>
                    <option value="All" <?php echo ($statusFilter === 'All') ? 'selected' : ''; ?>>All</option>
                    <option value="Inactive" <?php echo ($statusFilter === 'Inactive') ? 'selected' : ''; ?>>Inactive</option>
                </select>
            </div>
            <button type="submit" class="btn-operatory-view">View</button>
            <a href="<?php echo BASE_URL; ?>/prescription-template" class="btn-operatory-reset">Reset</a>
        </form>

        <!-- Right Action Buttons: + New, Excel icon, PDF icon, Print icon -->
        <div class="operatory-filter-right">
            <button type="button" class="btn-operatory-new" onclick="openPrescriptionTemplateModal()">
                + New
            </button>
            <a href="<?php echo BASE_URL; ?>/prescription-template/export.php?type=excel&status=<?php echo urlencode($statusFilter); ?>" class="export-icon-btn export-excel" title="Export Excel">
                <i class="fa-solid fa-file-excel"></i>
            </a>
            <a href="javascript:void(0);" onclick="downloadTableAsPDF('.prescription-template-table-box', 'Prescription_Templates.pdf', 'Prescription Template List')" class="export-icon-btn export-pdf" title="Download PDF">
                <i class="fa-solid fa-file-pdf"></i>
            </a>
            <a href="javascript:void(0);" onclick="printTableAsPDF('.prescription-template-table-box', 'Prescription_Templates.pdf', 'Prescription Template List')" class="export-icon-btn export-print" title="Print">
                <i class="fa-solid fa-print"></i>
            </a>
        </div>
    </div>

    <!-- Prescription Template Table matching 1st screenshot -->
    <div class="operatory-table-box printable-area prescription-template-table-box">
        <div class="print-only-title d-none">
            <h3>Roots Dental Clinic - Prescription Template</h3>
        </div>
        <table class="operatory-table">
            <thead>
                <tr>
                    <th>
                        TEMPLATE NAME 
                        <i class="fa-solid fa-arrow-down-up-across-line ms-1 text-secondary opacity-50"></i>
                        <i class="fa-solid fa-filter ms-1 text-secondary opacity-50"></i>
                    </th>
                    <th>PRESCRIPTIONS</th>
                    <th>NOTES</th>
                    <th>ACTIVE</th>
                    <th class="no-print text-end" style="width: 45px;"></th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($templates)): ?>
                    <?php foreach ($templates as $item): ?>
                        <tr>
                            <td>
                                <span class="fw-semibold text-dark"><?php echo htmlspecialchars($item['name']); ?></span>
                            </td>
                            <td>
                                <span class="text-secondary"><?php echo htmlspecialchars($item['prescriptions'] ?? ''); ?></span>
                            </td>
                            <td>
                                <span class="text-secondary"><?php echo htmlspecialchars($item['notes'] ?? ''); ?></span>
                            </td>
                            <td>
                                <label class="ios-switch">
                                    <input type="checkbox" <?php echo !empty($item['is_active']) ? 'checked' : ''; ?> onchange="toggleRecordStatus('prescription_templates', <?php echo $item['id']; ?>, this)">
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
                                            <a class="dropdown-item" href="javascript:void(0);" onclick='editPrescriptionTemplate(<?php echo json_encode($item, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>)'>
                                                <i class="fa-regular fa-pen-to-square me-2 text-primary"></i> Edit
                                            </a>
                                        </li>
                                        <li>
                                            <a class="dropdown-item text-danger" href="javascript:void(0);" onclick="deletePrescriptionTemplate(<?php echo $item['id']; ?>, '<?php echo htmlspecialchars(addslashes($item['name'])); ?>')">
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
                        <td colspan="4" class="text-center py-4 text-muted">No prescription templates found. Click "+ New" to add one.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- Table Pagination Footer -->
        <?php render_pagination($count, $page, $perPage, BASE_URL . '/prescription-template', ['status' => $statusFilter, 'search' => $search]); ?>
    </div>
</div>

<!-- ================= MODAL: ADD / EDIT PRESCRIPTION TEMPLATE (Exact Replica of Screenshots 2 & 3) ================= -->
<div id="prescriptionTemplateModal" class="custom-modal-backdrop d-none">
    <div class="custom-modal-dialog category-modal-dialog" style="max-width: 680px;">
        <div class="modal-header-bestosys category-modal-header">
            <div class="d-flex align-items-center gap-2">
                <span class="series-logo-icon">𝒷</span>
                <h5 class="modal-title-text" id="prescModalTitle">Add Prescription</h5>
            </div>
            <button type="button" class="modal-close-icon" onclick="closePrescriptionTemplateModal()"><i class="fa-solid fa-xmark"></i></button>
        </div>

        <form id="prescriptionTemplateForm" class="series-modal-body">
            <input type="hidden" name="form_action" id="pt_form_action" value="create_template">
            <input type="hidden" name="template_id" id="pt_template_id" value="">
            <input type="hidden" name="prescriptions" id="pt_prescriptions_hidden" value="">

            <!-- Row 1: Prescription Template Label + Template Name* + Select Prescriptions Multi-Select with Chips -->
            <div class="series-form-row">
                <div class="series-row-label">
                    <span>Prescription Template</span>
                </div>
                <div class="series-row-content">
                    <div class="outline-field-wrap mb-3">
                        <span class="outline-floating-label">Template Name<span class="required-star">*</span></span>
                        <input type="text" name="name" id="pt_name" class="outline-input" required placeholder="Template Name">
                    </div>

                    <!-- Multi-Select Prescription Chips Input matching screenshot 2 & 3 -->
                    <div class="prescriptions-multi-wrap position-relative">
                        <div class="prescriptions-chips-box" id="prescriptionsChipsBox" onclick="togglePrescriptionsDropdown(event)">
                            <div class="chips-container" id="chipsContainer"></div>
                            <span class="chips-placeholder" id="chipsPlaceholder">Select Prescriptions</span>
                        </div>

                        <!-- Dropdown Menu with Search and Checkboxes matching screenshot 3 -->
                        <div class="prescriptions-dropdown-panel shadow-sm border d-none" id="prescriptionsDropdownPanel">
                            <div class="prescriptions-dropdown-search">
                                <i class="fa-solid fa-magnifying-glass search-icon"></i>
                                <input type="text" id="prescSearchInput" class="presc-search-input" placeholder="Search Prescriptions" oninput="filterPrescriptions(this.value)">
                            </div>
                            <div class="prescriptions-list-scroll" id="prescriptionsListScroll">
                                <?php foreach ($drugList as $dName): ?>
                                    <label class="presc-checkbox-item">
                                        <input type="checkbox" class="presc-checkbox" value="<?php echo htmlspecialchars($dName); ?>" onchange="onPrescriptionCheckChange(this)">
                                        <span><?php echo htmlspecialchars($dName); ?></span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                            <div class="prescriptions-dropdown-footer">
                                <button type="button" class="btn-presc-cancel" onclick="closePrescriptionsDropdown()">Cancel</button>
                                <button type="button" class="btn-presc-done" onclick="closePrescriptionsDropdown()">Done</button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Row 2: Notes Label + Notes Textarea + Active Checkbox (matching screenshot 2) -->
            <div class="series-form-row mt-4">
                <div class="series-row-label">
                    <span>Notes</span>
                </div>
                <div class="series-row-content">
                    <div class="outline-field-wrap mb-0">
                        <span class="outline-floating-label">Notes</span>
                        <textarea name="notes" id="pt_notes" class="outline-textarea category-notes-textarea" placeholder="Notes"></textarea>
                    </div>

                    <!-- Active Checkbox -->
                    <div class="mt-3">
                        <label class="custom-radio-item">
                            <input type="checkbox" name="is_active" id="pt_is_active" value="1" checked> Active
                        </label>
                    </div>
                </div>
            </div>

            <!-- Bottom Actions: CANCEL and SAVE (matching screenshot) -->
            <div class="d-flex align-items-center justify-content-end gap-3 pt-3 border-top mt-4">
                <button type="button" class="btn-form-cancel" onclick="closePrescriptionTemplateModal()">CANCEL</button>
                <button type="submit" class="btn-form-save">SAVE</button>
            </div>
        </form>
    </div>
</div>

<script>
let selectedPrescriptions = [];

function renderChips() {
    const container = document.getElementById('chipsContainer');
    const placeholder = document.getElementById('chipsPlaceholder');
    container.innerHTML = '';

    if (selectedPrescriptions.length === 0) {
        placeholder.classList.remove('d-none');
    } else {
        placeholder.classList.add('d-none');
        selectedPrescriptions.forEach(pName => {
            const chip = document.createElement('span');
            chip.className = 'prescription-chip';
            chip.innerHTML = `${pName} <i class="fa-solid fa-xmark remove-chip" onclick="removePrescription('${pName.replace(/'/g, "\\'")}', event)"></i>`;
            container.appendChild(chip);
        });
    }

    document.getElementById('pt_prescriptions_hidden').value = selectedPrescriptions.join(', ');

    // Update checkboxes in dropdown
    document.querySelectorAll('.presc-checkbox').forEach(cb => {
        cb.checked = selectedPrescriptions.includes(cb.value);
    });
}

function removePrescription(pName, e) {
    if (e) e.stopPropagation();
    selectedPrescriptions = selectedPrescriptions.filter(p => p !== pName);
    renderChips();
}

function onPrescriptionCheckChange(checkbox) {
    const val = checkbox.value;
    if (checkbox.checked) {
        if (!selectedPrescriptions.includes(val)) {
            selectedPrescriptions.push(val);
        }
    } else {
        selectedPrescriptions = selectedPrescriptions.filter(p => p !== val);
    }
    renderChips();
}

function togglePrescriptionsDropdown(e) {
    e.stopPropagation();
    const panel = document.getElementById('prescriptionsDropdownPanel');
    panel.classList.toggle('d-none');
    if (!panel.classList.contains('d-none')) {
        document.getElementById('prescSearchInput').focus();
    }
}

function closePrescriptionsDropdown() {
    document.getElementById('prescriptionsDropdownPanel').classList.add('d-none');
}

function filterPrescriptions(query) {
    const term = query.toLowerCase();
    document.querySelectorAll('.presc-checkbox-item').forEach(item => {
        const text = item.innerText.toLowerCase();
        if (text.includes(term)) {
            item.classList.remove('d-none');
        } else {
            item.classList.add('d-none');
        }
    });
}

// Close dropdown on clicking outside
document.addEventListener('click', function(e) {
    const wrap = document.querySelector('.prescriptions-multi-wrap');
    if (wrap && !wrap.contains(e.target)) {
        closePrescriptionsDropdown();
    }
});

function openPrescriptionTemplateModal() {
    document.getElementById('prescModalTitle').innerText = 'Add Prescription';
    document.getElementById('pt_form_action').value = 'create_template';
    document.getElementById('pt_template_id').value = '';
    document.getElementById('pt_name').value = '';
    selectedPrescriptions = [];
    renderChips();
    document.getElementById('pt_notes').value = '';
    document.getElementById('pt_is_active').checked = true;
    closePrescriptionsDropdown();
    document.getElementById('prescriptionTemplateModal').classList.remove('d-none');
}

function closePrescriptionTemplateModal() {
    document.getElementById('prescriptionTemplateModal').classList.add('d-none');
    closePrescriptionsDropdown();
}

function editPrescriptionTemplate(item) {
    document.getElementById('prescModalTitle').innerText = 'Edit Prescription';
    document.getElementById('pt_form_action').value = 'update_template';
    document.getElementById('pt_template_id').value = item.id;
    document.getElementById('pt_name').value = item.name;
    
    // Parse comma separated prescriptions
    if (item.prescriptions && item.prescriptions.trim() !== '') {
        selectedPrescriptions = item.prescriptions.split(',').map(s => s.trim()).filter(s => s.length > 0);
    } else {
        selectedPrescriptions = [];
    }
    renderChips();

    document.getElementById('pt_notes').value = item.notes || '';
    document.getElementById('pt_is_active').checked = (item.is_active == 1);
    closePrescriptionsDropdown();
    document.getElementById('prescriptionTemplateModal').classList.remove('d-none');
}

// AJAX Form Submission
document.getElementById('prescriptionTemplateForm').addEventListener('submit', function(e) {
    e.preventDefault();
    const saveBtn = this.querySelector('.btn-form-save');
    const originalText = saveBtn.innerText;
    saveBtn.innerText = 'SAVING...';
    saveBtn.disabled = true;

    const formData = new FormData(this);

    fetch('<?php echo BASE_URL; ?>/prescription-template/store.php', {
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
            closePrescriptionTemplateModal();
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
        showToast('Server error while saving prescription template!', 'error');
    });
});

// AJAX Delete Prescription Template
function deletePrescriptionTemplate(id, name) {
    if (!confirm(`Are you sure you want to delete template "${name}"?`)) {
        return;
    }

    const formData = new FormData();
    formData.append('form_action', 'delete_template');
    formData.append('template_id', id);

    fetch('<?php echo BASE_URL; ?>/prescription-template/store.php', {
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
