<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\payment_mode\bank_account\index.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

$pageTitle = "Bank Accounts List";

$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$perPage = list_per_page(10);
$offset = ($page - 1) * $perPage;

$countRes = mysqli_query($conn, "SELECT COUNT(*) AS total FROM bank_accounts WHERE is_active = 1");
$totalCount = mysqli_fetch_assoc($countRes)['total'] ?? 0;

$query = "SELECT * FROM bank_accounts WHERE is_active = 1 ORDER BY id DESC LIMIT $offset, $perPage";
$res = mysqli_query($conn, $query);
$banks = [];
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $banks[] = $row;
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
            <h4 class="operatory-title mb-0">Bank Accounts List</h4>
        </div>

        <!-- Right Action Buttons: + New, Excel icon, PDF icon, Print icon -->
        <div class="operatory-filter-right">
            <button type="button" class="btn-operatory-new" onclick="openBankModal()">
                + New
            </button>
            <a href="<?php echo BASE_URL; ?>/bank-account/export.php?type=excel" class="export-icon-btn export-excel" title="Export Excel">
                <i class="fa-solid fa-file-excel"></i>
            </a>
            <a href="javascript:void(0);" onclick="downloadTableAsPDF('.bank-table-box', 'Bank_Accounts_List.pdf', 'Bank Accounts List')" class="export-icon-btn export-pdf" title="Download PDF">
                <i class="fa-solid fa-file-pdf"></i>
            </a>
            <a href="javascript:void(0);" onclick="printTableAsPDF('.bank-table-box', 'Bank_Accounts_List.pdf', 'Bank Accounts List')" class="export-icon-btn export-print" title="Print">
                <i class="fa-solid fa-print"></i>
            </a>
        </div>
    </div>

    <!-- Bank Accounts Table matching Holiday List style -->
    <div class="operatory-table-box printable-area bank-table-box">
        <div class="print-only-title d-none">
            <h3>Roots Dental Clinic - Bank Accounts List</h3>
        </div>
        <table class="operatory-table">
            <thead>
                <tr>
                    <th>BANK NAME</th>
                    <th>BRANCH</th>
                    <th>ACCOUNT #</th>
                    <th>ACTIVE</th>
                    <th class="no-print text-end" style="width: 45px;"></th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($banks)): ?>
                    <?php foreach ($banks as $item): ?>
                        <tr>
                            <td>
                                <span class="fw-semibold text-dark"><?php echo htmlspecialchars($item['bank_name'] ?? ''); ?></span>
                            </td>
                            <td>
                                <span class="text-secondary"><?php echo htmlspecialchars($item['branch'] ?? ''); ?></span>
                            </td>
                            <td>
                                <span class="text-secondary"><?php echo htmlspecialchars($item['account_no'] ?? ''); ?></span>
                            </td>
                            <td>
                                <label class="ios-switch">
                                    <input type="checkbox" <?php echo !empty($item['is_active']) ? 'checked' : ''; ?> onchange="toggleRecordStatus('bank_accounts', <?php echo $item['id']; ?>, this)">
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
                                            <a class="dropdown-item" href="javascript:void(0);" onclick='editBank(<?php echo json_encode($item, JSON_HEX_APOS | JSON_HEX_QUOT); ?>)'>
                                                <i class="fa-regular fa-pen-to-square me-2 text-primary"></i> Edit
                                            </a>
                                        </li>
                                        <li>
                                            <a class="dropdown-item text-danger" href="javascript:void(0);" onclick="deleteBank(<?php echo $item['id']; ?>, '<?php echo htmlspecialchars(addslashes($item['bank_name']), ENT_QUOTES); ?>')">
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
                        <td colspan="5" class="text-center py-4 text-muted">No bank accounts found. Click "+ New" to add one.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- Table Pagination Footer -->
        <?php render_pagination($count, $page, $perPage, BASE_URL . '/bank-account'); ?>
    </div>
</div>

<!-- ================= MODAL: ADD / EDIT BANK ACCOUNT ================= -->
<div id="bankModal" class="custom-modal-backdrop d-none">
    <div class="custom-modal-dialog category-modal-dialog" style="max-width: 680px;">
        <div class="modal-header-bestosys category-modal-header">
            <div class="d-flex align-items-center gap-2">
                <span class="series-logo-icon">𝒷</span>
                <h5 class="modal-title-text" id="bankModalTitle">Add Bank Account</h5>
            </div>
            <button type="button" class="modal-close-icon" onclick="closeBankModal()"><i class="fa-solid fa-xmark"></i></button>
        </div>

        <form id="bankForm" class="series-modal-body" autocomplete="off">
            <input type="hidden" name="form_action" id="bank_form_action" value="create_bank">
            <input type="hidden" name="bank_id" id="bank_id" value="">

            <!-- SECTION 1: Bank Details -->
            <div class="series-form-row">
                <div class="series-row-label">
                    <span>Bank Details</span>
                </div>
                <div class="series-row-content">
                    <!-- Row 1: Bank Name*, Account # -->
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Bank Name<span class="required-star">*</span></span>
                                <input type="text" name="bank_name" id="bank_name" class="outline-input" placeholder="Bank Name" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Account #</span>
                                <input type="text" name="account_no" id="account_no" class="outline-input" placeholder="Account #">
                            </div>
                        </div>
                    </div>

                    <!-- Row 2: Account Name, IFSC/Routing # -->
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Account Name</span>
                                <input type="text" name="account_name" id="account_name" class="outline-input" placeholder="Account Name">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">IFSC/Routing #</span>
                                <input type="text" name="ifsc_code" id="ifsc_code" class="outline-input" placeholder="IFSC/Routing #">
                            </div>
                        </div>
                    </div>

                    <!-- Row 3: Branch, City -->
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Branch</span>
                                <input type="text" name="branch" id="branch" class="outline-input" placeholder="Branch">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">City</span>
                                <input type="text" name="city" id="city" class="outline-input" placeholder="City">
                            </div>
                        </div>
                    </div>

                    <!-- Active Checkbox -->
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="custom-radio-item mb-0">
                                <input type="checkbox" name="is_active" id="bank_is_active" value="1" checked> Active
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
                        <textarea name="notes" id="bank_notes" class="outline-textarea category-notes-textarea" placeholder="Notes"></textarea>
                    </div>
                </div>
            </div>

            <!-- Bottom Actions: CANCEL and SAVE -->
            <div class="d-flex align-items-center justify-content-end gap-3 pt-3 border-top mt-4">
                <button type="button" class="btn-form-cancel" onclick="closeBankModal()">CANCEL</button>
                <button type="submit" class="btn-form-save">SAVE</button>
            </div>
        </form>
    </div>
</div>

<script>
function openBankModal() {
    document.getElementById('bankForm').reset();
    document.getElementById('bankModalTitle').innerText = 'Add Bank Account';
    document.getElementById('bank_form_action').value = 'create_bank';
    document.getElementById('bank_id').value = '';
    document.getElementById('bank_is_active').checked = true;

    document.getElementById('bankModal').classList.remove('d-none');
}

function closeBankModal() {
    document.getElementById('bankModal').classList.add('d-none');
}

function editBank(item) {
    document.getElementById('bankModalTitle').innerText = 'Edit Bank Account';
    document.getElementById('bank_form_action').value = 'update_bank';
    document.getElementById('bank_id').value = item.id;

    document.getElementById('bank_name').value = item.bank_name || '';
    document.getElementById('account_no').value = item.account_no || '';
    document.getElementById('account_name').value = item.account_name || '';
    document.getElementById('ifsc_code').value = item.ifsc_code || '';
    document.getElementById('branch').value = item.branch || '';
    document.getElementById('city').value = item.city || '';
    document.getElementById('bank_notes').value = item.notes || '';
    document.getElementById('bank_is_active').checked = (item.is_active == 1);

    document.getElementById('bankModal').classList.remove('d-none');
}

// AJAX Form Submit
document.getElementById('bankForm').addEventListener('submit', function(e) {
    e.preventDefault();
    const saveBtn = this.querySelector('.btn-form-save');
    const originalText = saveBtn.innerText;
    saveBtn.innerText = 'SAVING...';
    saveBtn.disabled = true;

    const formData = new FormData(this);

    fetch('<?php echo BASE_URL; ?>/bank-account/store.php', {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        saveBtn.innerText = originalText;
        saveBtn.disabled = false;

        if (data.status === 'success') {
            closeBankModal();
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
        showToast('Server error while saving bank account!', 'error');
    });
});

// AJAX Delete Bank Account
function deleteBank(id, name) {
    if (!confirm(`Are you sure you want to delete bank account "${name}"?`)) {
        return;
    }

    const formData = new FormData();
    formData.append('form_action', 'delete_bank');
    formData.append('bank_id', id);

    fetch('<?php echo BASE_URL; ?>/bank-account/store.php', {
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
            showToast(data.message || 'Failed to delete bank account!', 'error');
        }
    })
    .catch(err => {
        showToast('Server error while deleting bank account!', 'error');
    });
}
</script>

<?php require_once __DIR__ . '/../../../../includes/footer.php'; ?>
