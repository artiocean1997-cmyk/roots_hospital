<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\payment_mode\cash\index.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

$pageTitle = "Cash List";

$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$perPage = list_per_page(10);
$offset = ($page - 1) * $perPage;

$countRes = mysqli_query($conn, "SELECT COUNT(*) AS total FROM cash_accounts WHERE is_active = 1");
$totalCount = mysqli_fetch_assoc($countRes)['total'] ?? 0;

$query = "SELECT * FROM cash_accounts WHERE is_active = 1 ORDER BY id DESC LIMIT $offset, $perPage";
$res = mysqli_query($conn, $query);
$cashList = [];
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $cashList[] = $row;
    }
}
$count = $totalCount;
require_once __DIR__ . '/../../../../includes/pagination.php';
require_once __DIR__ . '/../../../../includes/header.php';
?>

<div class="operatory-page-container">
    <!-- Filter & Action Bar matching Holiday List style -->
    <div class="operatory-filter-bar">
        <!-- Left: Page Title -->
        <div class="d-flex align-items-center">
            <h4 class="operatory-title mb-0">Cash List</h4>
        </div>

        <!-- Right Action Buttons: + New, Excel icon, PDF icon, Print icon -->
        <div class="operatory-filter-right">
            <button type="button" class="btn-operatory-new" onclick="openCashModal()">
                + New
            </button>
            <a href="<?php echo BASE_URL; ?>/cash/export.php?type=excel" class="export-icon-btn export-excel" title="Export Excel">
                <i class="fa-solid fa-file-excel"></i>
            </a>
            <a href="javascript:void(0);" onclick="downloadTableAsPDF('.cash-table-box', 'Cash_List.pdf', 'Cash List')" class="export-icon-btn export-pdf" title="Download PDF">
                <i class="fa-solid fa-file-pdf"></i>
            </a>
            <a href="javascript:void(0);" onclick="printTableAsPDF('.cash-table-box', 'Cash_List.pdf', 'Cash List')" class="export-icon-btn export-print" title="Print">
                <i class="fa-solid fa-print"></i>
            </a>
        </div>
    </div>

    <!-- Cash Table matching Holiday List style -->
    <div class="operatory-table-box printable-area cash-table-box">
        <div class="print-only-title d-none">
            <h3>Roots Dental Clinic - Cash List</h3>
        </div>
        <table class="operatory-table">
            <thead>
                <tr>
                    <th>ACCOUNT TYPE</th>
                    <th>ACCOUNT</th>
                    <th>SEARCH WORDS</th>
                    <th>DEFAULT</th>
                    <th>NOTES</th>
                    <th>ACTIVE</th>
                    <th class="no-print text-end" style="width: 45px;"></th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($cashList)): ?>
                    <?php foreach ($cashList as $item): ?>
                        <tr>
                            <td>
                                <span class="text-secondary"><?php echo htmlspecialchars($item['account_type'] ?? 'Assets'); ?></span>
                            </td>
                            <td>
                                <span class="fw-semibold text-dark"><?php echo htmlspecialchars($item['account_name'] ?? ''); ?></span>
                            </td>
                            <td>
                                <span class="text-secondary"><?php echo htmlspecialchars($item['search_words'] ?? ''); ?></span>
                            </td>
                            <td>
                                <?php if ($item['is_default']): ?>
                                    <span class="text-success-yes">Yes</span>
                                <?php else: ?>
                                    <span class="text-secondary">No</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="text-secondary"><?php echo htmlspecialchars($item['notes'] ?? ''); ?></span>
                            </td>
                            <td>
                                <label class="ios-switch">
                                    <input type="checkbox" <?php echo !empty($item['is_active']) ? 'checked' : ''; ?> onchange="toggleRecordStatus('cash_accounts', <?php echo $item['id']; ?>, this)">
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
                                            <a class="dropdown-item" href="javascript:void(0);" onclick='editCash(<?php echo json_encode($item, JSON_HEX_APOS | JSON_HEX_QUOT); ?>)'>
                                                <i class="fa-regular fa-pen-to-square me-2 text-primary"></i> Edit
                                            </a>
                                        </li>
                                        <li>
                                            <a class="dropdown-item text-danger" href="javascript:void(0);" onclick="deleteCash(<?php echo $item['id']; ?>, '<?php echo htmlspecialchars(addslashes($item['account_name']), ENT_QUOTES); ?>')">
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
                        <td colspan="7" class="text-center py-4 text-muted">No cash accounts found. Click "+ New" to add one.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- Table Pagination Footer -->
        <?php render_pagination($count, $page, $perPage, BASE_URL . '/cash'); ?>
    </div>
</div>

<!-- ================= MODAL: ADD / EDIT CASH ================= -->
<div id="cashModal" class="custom-modal-backdrop d-none">
    <div class="custom-modal-dialog category-modal-dialog" style="max-width: 680px;">
        <div class="modal-header-bestosys category-modal-header">
            <div class="d-flex align-items-center gap-2">
                <span class="series-logo-icon">𝒷</span>
                <h5 class="modal-title-text" id="cashModalTitle">Add Cash</h5>
            </div>
            <button type="button" class="modal-close-icon" onclick="closeCashModal()"><i class="fa-solid fa-xmark"></i></button>
        </div>

        <form id="cashForm" class="series-modal-body" autocomplete="off">
            <input type="hidden" name="form_action" id="cash_form_action" value="create_cash">
            <input type="hidden" name="cash_id" id="cash_id" value="">

            <!-- SECTION 1: Cash Details -->
            <div class="series-form-row">
                <div class="series-row-label">
                    <span>Cash Details</span>
                </div>
                <div class="series-row-content">
                    <!-- Row 1: Cash*, Search By Words -->
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Cash<span class="required-star">*</span></span>
                                <input type="text" name="account_name" id="cash_name" class="outline-input" placeholder="Cash" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="outline-field-wrap mb-0">
                                <input type="text" name="search_words" id="cash_search_words" class="outline-input" placeholder="Search By Words">
                            </div>
                        </div>
                    </div>

                    <!-- Row 2: Active, Default checkboxes -->
                    <div class="row g-3">
                        <div class="col-12 d-flex align-items-center gap-5">
                            <label class="custom-radio-item mb-0">
                                <input type="checkbox" name="is_active" id="cash_is_active" value="1" checked> Active
                            </label>
                            <label class="custom-radio-item mb-0">
                                <input type="checkbox" name="is_default" id="cash_is_default" value="1"> Default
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
                        <textarea name="notes" id="cash_notes" class="outline-textarea category-notes-textarea" placeholder="Notes"></textarea>
                    </div>
                </div>
            </div>

            <!-- Bottom Actions: CANCEL and SAVE -->
            <div class="d-flex align-items-center justify-content-end gap-3 pt-3 border-top mt-4">
                <button type="button" class="btn-form-cancel" onclick="closeCashModal()">CANCEL</button>
                <button type="submit" class="btn-form-save">SAVE</button>
            </div>
        </form>
    </div>
</div>

<script>
function openCashModal() {
    document.getElementById('cashForm').reset();
    document.getElementById('cashModalTitle').innerText = 'Add Cash';
    document.getElementById('cash_form_action').value = 'create_cash';
    document.getElementById('cash_id').value = '';
    document.getElementById('cash_is_active').checked = true;
    document.getElementById('cash_is_default').checked = false;

    document.getElementById('cashModal').classList.remove('d-none');
}

function closeCashModal() {
    document.getElementById('cashModal').classList.add('d-none');
}

function editCash(item) {
    document.getElementById('cashModalTitle').innerText = 'Edit Cash';
    document.getElementById('cash_form_action').value = 'update_cash';
    document.getElementById('cash_id').value = item.id;

    document.getElementById('cash_name').value = item.account_name || '';
    document.getElementById('cash_search_words').value = item.search_words || '';
    document.getElementById('cash_notes').value = item.notes || '';
    document.getElementById('cash_is_active').checked = (item.is_active == 1);
    document.getElementById('cash_is_default').checked = (item.is_default == 1);

    document.getElementById('cashModal').classList.remove('d-none');
}

// AJAX Form Submit
document.getElementById('cashForm').addEventListener('submit', function(e) {
    e.preventDefault();
    const saveBtn = this.querySelector('.btn-form-save');
    const originalText = saveBtn.innerText;
    saveBtn.innerText = 'SAVING...';
    saveBtn.disabled = true;

    const formData = new FormData(this);

    fetch('<?php echo BASE_URL; ?>/cash/store.php', {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        saveBtn.innerText = originalText;
        saveBtn.disabled = false;

        if (data.status === 'success') {
            closeCashModal();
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
        showToast('Server error while saving cash account!', 'error');
    });
});

// AJAX Delete Cash
function deleteCash(id, name) {
    if (!confirm(`Are you sure you want to delete cash account "${name}"?`)) {
        return;
    }

    const formData = new FormData();
    formData.append('form_action', 'delete_cash');
    formData.append('cash_id', id);

    fetch('<?php echo BASE_URL; ?>/cash/store.php', {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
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
            showToast(data.message || 'Failed to delete cash account!', 'error');
        }
    })
    .catch(err => {
        showToast('Server error while deleting cash account!', 'error');
    });
}
</script>

<?php require_once __DIR__ . '/../../../../includes/footer.php'; ?>
