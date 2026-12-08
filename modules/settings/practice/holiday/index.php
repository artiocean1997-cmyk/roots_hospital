<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\practice\holiday\index.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

$pageTitle = "Holiday List";

$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$perPage = 10;
$offset = ($page - 1) * $perPage;

$countRes = mysqli_query($conn, "SELECT COUNT(*) AS total FROM holidays WHERE status = 'Active'");
$totalCount = mysqli_fetch_assoc($countRes)['total'] ?? 0;

$query = "SELECT * FROM holidays WHERE status = 'Active' ORDER BY id DESC LIMIT $offset, $perPage";
$res = mysqli_query($conn, $query);
$holidays = [];
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $holidays[] = $row;
    }
}
$count = $totalCount;
require_once __DIR__ . '/../../../../includes/pagination.php';

require_once __DIR__ . '/../../../../includes/header.php';
?>

<div class="operatory-page-container">
    <!-- Filter & Action Bar matching 1st screenshot -->
    <div class="operatory-filter-bar">
        <!-- Left: Page Title -->
        <div class="d-flex align-items-center">
            <h4 class="operatory-title mb-0">Holiday List</h4>
        </div>

        <!-- Right Action Buttons: + New, Excel icon, PDF icon, Print icon -->
        <div class="operatory-filter-right">
            <button type="button" class="btn-operatory-new" onclick="openHolidayModal()">
                + New
            </button>
            <a href="<?php echo BASE_URL; ?>/modules/settings/practice/holiday/export.php?type=excel" class="export-icon-btn export-excel" title="Export Excel">
                <i class="fa-solid fa-file-excel"></i>
            </a>
            <a href="javascript:void(0);" onclick="downloadTableAsPDF('.holiday-table-box', 'Holiday_List.pdf', 'Holiday List')" class="export-icon-btn export-pdf" title="Download PDF">
                <i class="fa-solid fa-file-pdf"></i>
            </a>
            <a href="javascript:void(0);" onclick="window.print();" class="export-icon-btn export-print" title="Print">
                <i class="fa-solid fa-print"></i>
            </a>
        </div>
    </div>

    <!-- Holiday Table matching 1st screenshot -->
    <div class="operatory-table-box printable-area holiday-table-box">
        <div class="print-only-title d-none">
            <h3>Roots Dental Clinic - Holiday List</h3>
        </div>
        <table class="operatory-table">
            <thead>
                <tr>
                    <th>HOLIDAY REASON</th>
                    <th>DATE</th>
                    <th>RECURRING HOLIDAY</th>
                    <th>NOTES</th>
                    <th class="no-print text-end" style="width: 45px;"></th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($holidays)): ?>
                    <?php foreach ($holidays as $item): ?>
                        <?php 
                            // Format date as "14 Jan" or "14 Jan 2026"
                            $formattedDate = date('d M', strtotime($item['holiday_date']));
                        ?>
                        <tr>
                            <td>
                                <span class="fw-semibold text-dark"><?php echo htmlspecialchars($item['reason']); ?></span>
                            </td>
                            <td>
                                <span class="text-secondary"><?php echo $formattedDate; ?></span>
                            </td>
                            <td>
                                <?php if ($item['is_recurring']): ?>
                                    <span class="text-success-yes">Yes</span>
                                <?php else: ?>
                                    <span class="text-danger-no">No</span>
                                <?php endif; ?>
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
                                            <a class="dropdown-item" href="javascript:void(0);" onclick='editHoliday(<?php echo json_encode($item, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>)'>
                                                <i class="fa-regular fa-pen-to-square me-2 text-primary"></i> Edit
                                            </a>
                                        </li>
                                        <li>
                                            <a class="dropdown-item text-danger" href="javascript:void(0);" onclick="deleteHoliday(<?php echo $item['id']; ?>, '<?php echo htmlspecialchars(addslashes($item['reason'])); ?>')">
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
                        <td colspan="5" class="text-center py-4 text-muted">No holidays found. Click "+ New" to add one.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- Table Pagination Footer -->
        <?php render_pagination($count, $page, $perPage, BASE_URL . '/holiday'); ?>
    </div>
</div>

<!-- ================= MODAL: ADD / EDIT HOLIDAY (Exact Replica of 2nd Screenshot) ================= -->
<div id="holidayModal" class="custom-modal-backdrop d-none">
    <div class="custom-modal-dialog category-modal-dialog" style="max-width: 680px;">
        <div class="modal-header-bestosys category-modal-header">
            <div class="d-flex align-items-center gap-2">
                <span class="series-logo-icon">𝒷</span>
                <h5 class="modal-title-text" id="holidayModalTitle">Add Holiday</h5>
            </div>
            <button type="button" class="modal-close-icon" onclick="closeHolidayModal()"><i class="fa-solid fa-xmark"></i></button>
        </div>

        <form id="holidayForm" class="series-modal-body">
            <input type="hidden" name="form_action" id="hl_form_action" value="create_holiday">
            <input type="hidden" name="holiday_id" id="hl_holiday_id" value="">

            <!-- Row 1: Holiday Label + Reason* Input + Date* Picker + Recurring Holiday Checkbox -->
            <div class="series-form-row">
                <div class="series-row-label">
                    <span>Holiday</span>
                </div>
                <div class="series-row-content">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Reason<span class="required-star">*</span></span>
                                <input type="text" name="reason" id="hl_reason" class="outline-input" required placeholder="Reason">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="outline-field-wrap mb-0 position-relative">
                                <span class="outline-floating-label">Date<span class="required-star">*</span></span>
                                <input type="date" name="holiday_date" id="hl_holiday_date" class="outline-input" required>
                            </div>
                        </div>
                    </div>

                    <!-- Recurring Holiday Checkbox matching screenshot -->
                    <div class="mt-3">
                        <label class="custom-radio-item">
                            <input type="checkbox" name="is_recurring" id="hl_is_recurring" value="1"> Recurring Holiday
                        </label>
                    </div>
                </div>
            </div>

            <!-- Row 2: Notes Label + Notes Textarea matching screenshot -->
            <div class="series-form-row mt-4">
                <div class="series-row-label">
                    <span>Notes</span>
                </div>
                <div class="series-row-content">
                    <div class="outline-field-wrap mb-0">
                        <span class="outline-floating-label">Notes</span>
                        <textarea name="notes" id="hl_notes" class="outline-textarea category-notes-textarea" placeholder="Notes"></textarea>
                    </div>
                </div>
            </div>

            <!-- Bottom Actions: CANCEL and SAVE matching screenshot -->
            <div class="d-flex align-items-center justify-content-end gap-3 pt-3 border-top mt-4">
                <button type="button" class="btn-form-cancel" onclick="closeHolidayModal()">CANCEL</button>
                <button type="submit" class="btn-form-save">SAVE</button>
            </div>
        </form>
    </div>
</div>

<script>
function openHolidayModal() {
    document.getElementById('holidayModalTitle').innerText = 'Add Holiday';
    document.getElementById('hl_form_action').value = 'create_holiday';
    document.getElementById('hl_holiday_id').value = '';
    document.getElementById('hl_reason').value = '';
    document.getElementById('hl_holiday_date').value = '';
    document.getElementById('hl_is_recurring').checked = false;
    document.getElementById('hl_notes').value = '';
    document.getElementById('holidayModal').classList.remove('d-none');
}

function closeHolidayModal() {
    document.getElementById('holidayModal').classList.add('d-none');
}

function editHoliday(item) {
    document.getElementById('holidayModalTitle').innerText = 'Edit Holiday';
    document.getElementById('hl_form_action').value = 'update_holiday';
    document.getElementById('hl_holiday_id').value = item.id;
    document.getElementById('hl_reason').value = item.reason;
    document.getElementById('hl_holiday_date').value = item.holiday_date;
    document.getElementById('hl_is_recurring').checked = (item.is_recurring == 1);
    document.getElementById('hl_notes').value = item.notes || '';
    document.getElementById('holidayModal').classList.remove('d-none');
}

// AJAX Form Submission
document.getElementById('holidayForm').addEventListener('submit', function(e) {
    e.preventDefault();
    const saveBtn = this.querySelector('.btn-form-save');
    const originalText = saveBtn.innerText;
    saveBtn.innerText = 'SAVING...';
    saveBtn.disabled = true;

    const formData = new FormData(this);

    fetch('<?php echo BASE_URL; ?>/modules/settings/practice/holiday/store.php', {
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
            closeHolidayModal();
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
        showToast('Server error while saving holiday!', 'error');
    });
});

// AJAX Delete Holiday
function deleteHoliday(id, reason) {
    if (!confirm(`Are you sure you want to delete holiday "${reason}"?`)) {
        return;
    }

    const formData = new FormData();
    formData.append('form_action', 'delete_holiday');
    formData.append('holiday_id', id);

    fetch('<?php echo BASE_URL; ?>/modules/settings/practice/holiday/store.php', {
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
            showToast(data.message || 'Failed to delete holiday!', 'error');
        }
    })
    .catch(err => {
        showToast('Server error while deleting holiday!', 'error');
    });
}
</script>

<?php require_once __DIR__ . '/../../../../includes/footer.php'; ?>
