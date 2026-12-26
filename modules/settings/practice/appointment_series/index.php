<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\practice\appointment_series\index.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

$pageTitle = "Appointment Series Template List";

// Filter Status
$statusFilter = isset($_GET['status']) ? clean_input($conn, $_GET['status']) : 'Active';
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$perPage = list_per_page(10);
$offset = ($page - 1) * $perPage;

$whereSql = "WHERE 1=1";
if ($statusFilter === 'Active') {
    $whereSql .= " AND t.status = 'Active' AND t.is_deleted = 0";
} elseif ($statusFilter === 'Inactive') {
    $whereSql .= " AND t.status = 'Inactive'";
} elseif ($statusFilter === 'Deleted') {
    $whereSql .= " AND t.is_deleted = 1";
}

$countRes = mysqli_query($conn, "SELECT COUNT(*) AS total FROM appointment_series_templates t $whereSql");
$totalCount = mysqli_fetch_assoc($countRes)['total'] ?? 0;

$query = "SELECT t.*, tc.name AS category_name 
          FROM appointment_series_templates t 
          LEFT JOIN treatment_categories tc ON t.treatment_category_id = tc.id 
          $whereSql 
          ORDER BY t.id DESC 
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

// Fetch categories from treatment_categories table
$catRes = mysqli_query($conn, "SELECT id, name FROM treatment_categories WHERE status = 'Active' ORDER BY id ASC");
$categories = [];
if ($catRes) {
    while ($cr = mysqli_fetch_assoc($catRes)) {
        $categories[] = $cr;
    }
}

require_once __DIR__ . '/../../../../includes/header.php';
?>

<div class="operatory-page-container">
    <!-- Page Title matching 2nd screenshot -->
    <h4 class="operatory-title">Appointment Series Template List</h4>

    <!-- Filter & Action Bar matching screenshot -->
    <div class="operatory-filter-bar">
        <!-- Left Filter: Status dropdown, View button, Reset button -->
        <form method="GET" action="<?php echo BASE_URL; ?>/appointment-series" class="operatory-filter-left">
            <div class="operatory-status-wrap">
                <span class="outline-floating-label">Status</span>
                <select name="status" class="operatory-status-select">
                    <option value="Active" <?php echo ($statusFilter === 'Active') ? 'selected' : ''; ?>>Active</option>
                    <option value="All" <?php echo ($statusFilter === 'All') ? 'selected' : ''; ?>>All</option>
                    <option value="Inactive" <?php echo ($statusFilter === 'Inactive') ? 'selected' : ''; ?>>Inactive</option>
                </select>
            </div>
            <button type="submit" class="btn-operatory-view">View</button>
            <a href="<?php echo BASE_URL; ?>/appointment-series" class="btn-operatory-reset">Reset</a>
        </form>

        <!-- Right Action Buttons: + New, Excel icon, PDF icon, Print icon -->
        <div class="operatory-filter-right">
            <button type="button" class="btn-operatory-new" onclick="openTemplateModal()">
                + New
            </button>
            <a href="<?php echo BASE_URL; ?>/appointment-series/export.php?type=excel&status=<?php echo urlencode($statusFilter); ?>" class="export-icon-btn export-excel" title="Export Excel">
                <i class="fa-solid fa-file-excel"></i>
            </a>
            <a href="javascript:void(0);" onclick="downloadTableAsPDF('.series-table-box', 'Appointment_Series_Templates.pdf', 'Appointment Series Template List')" class="export-icon-btn export-pdf" title="Download PDF">
                <i class="fa-solid fa-file-pdf"></i>
            </a>
            <a href="javascript:void(0);" onclick="printTableAsPDF('.series-table-box', 'Appointment_Series_Templates.pdf', 'Appointment Series Template List')" class="export-icon-btn export-print" title="Print">
                <i class="fa-solid fa-print"></i>
            </a>
        </div>
    </div>

    <!-- Appointment Series Table matching 2nd screenshot -->
    <div class="operatory-table-box printable-area series-table-box">
        <div class="print-only-title d-none">
            <h3>Roots Dental Clinic - Appointment Series Template List</h3>
        </div>
        <table class="operatory-table">
            <thead>
                <tr>
                    <th>TEMPLATE NAME</th>
                    <th>NO OF APPOINTMENTS</th>
                    <th>TREATMENT CATEGORY</th>
                    <th>NOTES</th>
                    <th class="no-print text-end" style="width: 45px;"></th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($templates)): ?>
                    <?php foreach ($templates as $tmpl): ?>
                        <tr>
                            <td>
                                <span class="fw-semibold text-dark"><?php echo htmlspecialchars($tmpl['name']); ?></span>
                            </td>
                            <td>
                                <?php echo intval($tmpl['num_appointments']); ?>
                            </td>
                            <td>
                                <span class="text-secondary"><?php echo htmlspecialchars($tmpl['category_name'] ?: 'Not Specified'); ?></span>
                            </td>
                            <td>
                                <span class="text-muted"><?php echo htmlspecialchars($tmpl['notes'] ?? ''); ?></span>
                            </td>
                            <td class="no-print text-end">
                                <div class="dropdown">
                                    <span class="operatory-row-actions" data-bs-toggle="dropdown" aria-expanded="false">
                                        <i class="fa-solid fa-ellipsis-vertical"></i>
                                    </span>
                                    <ul class="dropdown-menu table-action-dropdown-menu shadow-sm border">
                                        <li>
                                            <a class="dropdown-item" href="javascript:void(0);" onclick='editTemplate(<?php echo json_encode($tmpl, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>)'>
                                                <i class="fa-regular fa-pen-to-square me-2 text-primary"></i> Edit
                                            </a>
                                        </li>
                                        <li>
                                            <a class="dropdown-item text-danger" href="javascript:void(0);" onclick="deleteTemplate(<?php echo $tmpl['id']; ?>, '<?php echo htmlspecialchars(addslashes($tmpl['name'])); ?>')">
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
                        <td colspan="5" class="text-center py-4 text-muted">No appointment series templates found. Click "+ New" to add one.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- Table Pagination Footer -->
        <?php render_pagination($count, $page, $perPage, BASE_URL . '/appointment-series', ['status' => $statusFilter]); ?>
    </div>
</div>

<!-- ================= MODAL: ADD / EDIT APPOINTMENT SERIES TEMPLATE (Exact Replica of 1st Image) ================= -->
<div id="seriesModal" class="custom-modal-backdrop d-none">
    <div class="custom-modal-dialog series-modal-dialog">
        <div class="modal-header-bestosys series-modal-header">
            <div class="d-flex align-items-center gap-2">
                <span class="series-logo-icon">𝒷</span>
                <h5 class="modal-title-text" id="seriesModalTitle">Add Appointment Series Template</h5>
            </div>
            <button type="button" class="modal-close-icon" onclick="closeTemplateModal()"><i class="fa-solid fa-xmark"></i></button>
        </div>

        <form id="seriesTemplateForm" class="series-modal-body">
            <input type="hidden" name="form_action" id="series_form_action" value="create_template">
            <input type="hidden" name="template_id" id="series_template_id" value="">
            <input type="hidden" name="visits_json" id="series_visits_json" value="[]">

            <!-- Row 1: Appointment Series Label + Name Input + Treatment Category -->
            <div class="series-form-row">
                <div class="series-row-label">
                    <span>Appointment Series</span>
                </div>
                <div class="series-row-content">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Name<span class="required-star">*</span></span>
                                <input type="text" name="name" id="series_name" class="outline-input" required placeholder="Name">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Treatment Category</span>
                                <select name="treatment_category_id" id="series_treatment_category_id" class="outline-select no-search-select">
                                    <?php foreach ($categories as $cat): ?>
                                        <option value="<?php echo $cat['id']; ?>" <?php echo $cat['name'] === 'Not Specified' ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($cat['name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- Row 2: Ref Date matching uploaded image -->
                    <div class="row g-3 mt-1">
                        <div class="col-md-6">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Ref Date</span>
                                <select name="ref_date" id="series_ref_date" class="outline-select no-search-select" onchange="renderVisitsRows()">
                                    <option value="" selected>Select Ref Date</option>
                                    <option value="Date Of Birth">Date Of Birth</option>
                                    <option value="LMP">LMP</option>
                                    <option value="Treatment Start Date">Treatment Start Date</option>
                                    <option value="Other">Other</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- Row 3: Number of Appointments + MAKE SERIES button -->
                    <div class="d-flex align-items-center gap-3 mt-3">
                        <div class="outline-field-wrap mb-0 series-num-wrap">
                            <span class="outline-floating-label">Number of Appointments<span class="required-star">*</span></span>
                            <input type="number" name="num_appointments" id="series_num_appointments" class="outline-input" min="1" max="50" placeholder="" required>
                        </div>
                        <button type="button" class="btn-make-series" onclick="generateSeriesRows()">
                            MAKE SERIES
                        </button>
                    </div>

                    <!-- Visits Section Header matching screenshot -->
                    <div class="visits-section-header mt-3">
                        <span class="visits-title">Visits</span>
                        <button type="button" class="btn-add-visit" onclick="addSingleVisitRow()" title="Add Visit">
                            <i class="fa-solid fa-circle-plus"></i>
                        </button>
                    </div>

                    <!-- Dynamic Visits Container -->
                    <div id="visitsRowsContainer" class="visits-rows-container">
                        <!-- Populated dynamically via JS -->
                    </div>
                </div>
            </div>

            <!-- Row 4: Reminder To Patient matching 1st screenshot -->
            <div class="series-form-row mt-4">
                <div class="series-row-label">
                    <span>Reminder To Patient</span>
                </div>
                <div class="series-row-content">
                    <div class="reminder-text-label mb-2">Reminder for each appt to be sent</div>
                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <div class="reminder-dropdown-wrap">
                            <select name="reminder_when" id="series_reminder_when" class="outline-select no-search-select">
                                <option value="on Prev day" selected>on Prev day</option>
                                <option value="on Same day">on Same day</option>
                                <option value="2 Days before">2 Days before</option>
                                <option value="3 Days before">3 Days before</option>
                            </select>
                        </div>
                        <span class="text-secondary mx-1">at</span>
                        <div class="d-flex align-items-center gap-2">
                            <label for="series_reminder_time" class="time-picker-clock-btn" title="Open Time Picker">
                                <i class="fa-regular fa-clock text-secondary"></i>
                            </label>
                            <div class="outline-field-wrap mb-0 reminder-time-wrap">
                                <span class="outline-floating-label">Time<span class="required-star">*</span></span>
                                <input type="time" name="reminder_time" id="series_reminder_time" class="outline-input series-time-input" value="09:00" required>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Row 5: Notes matching 1st screenshot -->
            <div class="series-form-row mt-4">
                <div class="series-row-label">
                    <span>Notes</span>
                </div>
                <div class="series-row-content">
                    <textarea name="notes" id="series_notes" class="outline-textarea series-notes-textarea" placeholder="Notes"></textarea>
                </div>
            </div>

            <!-- Bottom Actions -->
            <div class="d-flex align-items-center justify-content-end gap-3 pt-3 border-top mt-4">
                <button type="button" class="btn-form-cancel" onclick="closeTemplateModal()">CANCEL</button>
                <button type="submit" class="btn-form-save">SAVE</button>
            </div>
        </form>
    </div>
</div>

<script>
let currentVisits = [];

function openTemplateModal() {
    document.getElementById('seriesModalTitle').innerText = 'Add Appointment Series Template';
    document.getElementById('series_form_action').value = 'create_template';
    document.getElementById('series_template_id').value = '';
    document.getElementById('series_name').value = '';
    
    const catSelect = document.getElementById('series_treatment_category_id');
    if (catSelect) {
        catSelect.value = '1';
        catSelect.dispatchEvent(new Event('change', { bubbles: true }));
    }

    const refDateSelect = document.getElementById('series_ref_date');
    if (refDateSelect) {
        refDateSelect.value = '';
        refDateSelect.dispatchEvent(new Event('change', { bubbles: true }));
    }

    document.getElementById('series_num_appointments').value = '';

    const remWhenSelect = document.getElementById('series_reminder_when');
    if (remWhenSelect) {
        remWhenSelect.value = 'on Prev day';
        remWhenSelect.dispatchEvent(new Event('change', { bubbles: true }));
    }

    document.getElementById('series_reminder_time').value = '09:00';
    document.getElementById('series_notes').value = '';
    
    // Default: visits list is empty until Make Series or (+) Add Visit is clicked
    currentVisits = [];
    renderVisitsRows();
    document.getElementById('seriesModal').classList.remove('d-none');
}

function closeTemplateModal() {
    document.getElementById('seriesModal').classList.add('d-none');
}

function generateSeriesRows() {
    const numInput = document.getElementById('series_num_appointments');
    const count = parseInt(numInput.value);
    if (!count || count < 1) {
        showToast('Please enter a valid Number of Appointments!', 'error');
        numInput.focus();
        return;
    }

    currentVisits = [];
    for (let i = 0; i < count; i++) {
        currentVisits.push({
            gap: 7,
            unit: 'Day',
            duration: '30 mins',
            notes: ''
        });
    }
    renderVisitsRows();
}

function addSingleVisitRow() {
    currentVisits.push({
        gap: 7,
        unit: 'Day',
        duration: '30 mins',
        notes: ''
    });
    document.getElementById('series_num_appointments').value = currentVisits.length;
    renderVisitsRows();
}

function removeVisitRow(index) {
    currentVisits.splice(index, 1);
    document.getElementById('series_num_appointments').value = currentVisits.length > 0 ? currentVisits.length : '';
    renderVisitsRows();
}

function updateVisitProp(index, field, value) {
    if (currentVisits[index]) {
        currentVisits[index][field] = value;
    }
}

function renderVisitsRows() {
    const container = document.getElementById('visitsRowsContainer');
    const refDateVal = document.getElementById('series_ref_date').value;
    const refDateText = refDateVal ? refDateVal : 'Ref Date';
    container.innerHTML = '';

    if (currentVisits.length === 0) {
        return;
    }

    currentVisits.forEach((v, idx) => {
        const row = document.createElement('div');
        row.className = 'visit-item-row';

        const labelText = idx === 0 ? refDateText : `Gap after visit<br># ${idx}`;

        row.innerHTML = `
            <div class="visit-col-num">${idx + 1}</div>
            <div class="visit-col-label">${labelText}</div>
            <div class="visit-col-gap">
                <input type="number" class="visit-input-gap" value="${v.gap}" min="0" step="1" onchange="updateVisitProp(${idx}, 'gap', this.value)">
            </div>
            <div class="visit-col-unit">
                <div class="outline-field-wrap mb-0">
                    <span class="outline-floating-label">Unit</span>
                    <select class="outline-select no-search-select visit-select-unit" onchange="updateVisitProp(${idx}, 'unit', this.value)">
                        <option value="Day" ${v.unit === 'Day' ? 'selected' : ''}>Day</option>
                        <option value="Week" ${v.unit === 'Week' ? 'selected' : ''}>Week</option>
                        <option value="Month" ${v.unit === 'Month' ? 'selected' : ''}>Month</option>
                    </select>
                </div>
            </div>
            <div class="visit-col-duration">
                <div class="outline-field-wrap mb-0">
                    <span class="outline-floating-label">Duration<span class="required-star">*</span></span>
                    <select class="outline-select no-search-select visit-select-dur" onchange="updateVisitProp(${idx}, 'duration', this.value)">
                        <option value="15 mins" ${v.duration === '15 mins' ? 'selected' : ''}>15 mins</option>
                        <option value="30 mins" ${v.duration === '30 mins' ? 'selected' : ''}>30 mins</option>
                        <option value="45 mins" ${v.duration === '45 mins' ? 'selected' : ''}>45 mins</option>
                        <option value="60 mins" ${v.duration === '60 mins' ? 'selected' : ''}>60 mins</option>
                        <option value="90 mins" ${v.duration === '90 mins' ? 'selected' : ''}>90 mins</option>
                    </select>
                </div>
            </div>
            <div class="visit-col-notes">
                <input type="text" class="outline-input visit-input-notes" placeholder="Notes" value="${v.notes || ''}" onchange="updateVisitProp(${idx}, 'notes', this.value)">
            </div>
            <div class="visit-col-remove">
                <button type="button" class="btn-remove-visit" onclick="removeVisitRow(${idx})" title="Remove">
                    <i class="fa-solid fa-circle-minus"></i>
                </button>
            </div>
        `;
        container.appendChild(row);
    });
}

function editTemplate(tmpl) {
    document.getElementById('seriesModalTitle').innerText = 'Edit Appointment Series Template';
    document.getElementById('series_form_action').value = 'update_template';
    document.getElementById('series_template_id').value = tmpl.id;
    document.getElementById('series_name').value = tmpl.name;
    
    const catSelect = document.getElementById('series_treatment_category_id');
    if (catSelect) {
        catSelect.value = tmpl.treatment_category_id || '1';
        catSelect.dispatchEvent(new Event('change', { bubbles: true }));
    }

    const refDateSelect = document.getElementById('series_ref_date');
    if (refDateSelect) {
        refDateSelect.value = tmpl.ref_date || '';
        refDateSelect.dispatchEvent(new Event('change', { bubbles: true }));
    }

    document.getElementById('series_num_appointments').value = tmpl.num_appointments || '';

    const remWhenSelect = document.getElementById('series_reminder_when');
    if (remWhenSelect) {
        remWhenSelect.value = tmpl.reminder_when || 'on Prev day';
        remWhenSelect.dispatchEvent(new Event('change', { bubbles: true }));
    }
    
    // Format reminder_time to HH:MM if in 12-hour format or pass as is
    let timeVal = tmpl.reminder_time || '09:00';
    if (timeVal.includes('AM') || timeVal.includes('PM')) {
        let parts = timeVal.split(' ');
        let hm = parts[0].split(':');
        let h = parseInt(hm[0]);
        let m = hm[1];
        if (parts[1] === 'PM' && h < 12) h += 12;
        if (parts[1] === 'AM' && h === 12) h = 0;
        timeVal = (h < 10 ? '0' + h : h) + ':' + m;
    }
    document.getElementById('series_reminder_time').value = timeVal;
    document.getElementById('series_notes').value = tmpl.notes || '';

    try {
        currentVisits = typeof tmpl.visits_json === 'string' ? JSON.parse(tmpl.visits_json || '[]') : (tmpl.visits_json || []);
        if (!Array.isArray(currentVisits) || currentVisits.length === 0) {
            currentVisits = [{ gap: 7, unit: 'Day', duration: '30 mins', notes: '' }];
        }
    } catch(e) {
        currentVisits = [{ gap: 7, unit: 'Day', duration: '30 mins', notes: '' }];
    }

    renderVisitsRows();
    document.getElementById('seriesModal').classList.remove('d-none');
}

// AJAX Submission
document.getElementById('seriesTemplateForm').addEventListener('submit', function(e) {
    e.preventDefault();
    const saveBtn = this.querySelector('.btn-form-save');
    const originalText = saveBtn.innerText;
    saveBtn.innerText = 'SAVING...';
    saveBtn.disabled = true;

    document.getElementById('series_visits_json').value = JSON.stringify(currentVisits);
    const formData = new FormData(this);

    fetch('<?php echo BASE_URL; ?>/appointment-series/store.php', {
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
            closeTemplateModal();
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
        showToast('Server connection error. Please try again!', 'error');
    });
});

// AJAX Delete
function deleteTemplate(id, name) {
    if (!confirm(`Are you sure you want to delete template "${name}"?`)) {
        return;
    }

    const formData = new FormData();
    formData.append('form_action', 'delete_template');
    formData.append('template_id', id);

    fetch('<?php echo BASE_URL; ?>/appointment-series/store.php', {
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
