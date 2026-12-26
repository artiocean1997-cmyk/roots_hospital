<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\inventory_accounting\account\index.php
require_once __DIR__ . '/../../../../config/db.php';
require_once __DIR__ . '/sync_payment_modes.php';
check_auth();

// Synchronize payment modes with accounts automatically
syncPaymentModesToAccounts($conn);

$pageTitle = "Account List";

// Filters & Search
$statusFilter = isset($_GET['status']) ? clean_input($conn, $_GET['status']) : 'Active';
$accountTypeFilter = isset($_GET['account_type']) ? clean_input($conn, $_GET['account_type']) : 'All';
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$perPage = list_per_page(10);
$offset = ($page - 1) * $perPage;

// 1. Fetch Dynamic Payment Mode Items categorized by their Payment Mode Category
$paymentModeGroups = [];

// A. Bank Accounts
$bRes = mysqli_query($conn, "SELECT id, bank_name, account_name FROM bank_accounts WHERE is_active = 1 ORDER BY bank_name ASC");
if ($bRes && mysqli_num_rows($bRes) > 0) {
    while ($b = mysqli_fetch_assoc($bRes)) {
        $display = !empty($b['account_name']) ? $b['bank_name'] . ' (' . $b['account_name'] . ')' : $b['bank_name'];
        $paymentModeGroups['Bank Accounts'][] = [
            'name' => $display,
            'type' => 'Assets',
            'category' => 'Bank Accounts'
        ];
    }
}

// C. Cash Accounts
$caRes = mysqli_query($conn, "SELECT id, account_name, account_type FROM cash_accounts WHERE is_active = 1 ORDER BY account_name ASC");
if ($caRes && mysqli_num_rows($caRes) > 0) {
    while ($ca = mysqli_fetch_assoc($caRes)) {
        $paymentModeGroups['Cash Accounts'][] = [
            'name' => $ca['account_name'],
            'type' => !empty($ca['account_type']) ? $ca['account_type'] : 'Assets',
            'category' => 'Cash Accounts'
        ];
    }
}

// E. Wallets
$wRes = mysqli_query($conn, "SELECT id, account_name, account_type FROM wallets WHERE is_active = 1 ORDER BY account_name ASC");
if ($wRes && mysqli_num_rows($wRes) > 0) {
    while ($w = mysqli_fetch_assoc($wRes)) {
        $paymentModeGroups['Wallets'][] = [
            'name' => $w['account_name'],
            'type' => !empty($w['account_type']) ? $w['account_type'] : 'Assets',
            'category' => 'Online Wallets'
        ];
    }
}

// 2. Fetch standard Account Groups from account_groups table
$groupsQuery = mysqli_query($conn, "SELECT id, account_type, group_name FROM account_groups ORDER BY group_name ASC");
$allGroups = [];
if ($groupsQuery) {
    while ($grp = mysqli_fetch_assoc($groupsQuery)) {
        $allGroups[] = $grp;
    }
}

// 3. Fetch distinct Account Types for the filter dropdown
$typesQuery = mysqli_query($conn, "SELECT DISTINCT account_type FROM accounts WHERE account_type != '' ORDER BY account_type ASC");
$allTypes = [];
if ($typesQuery) {
    while ($t = mysqli_fetch_assoc($typesQuery)) {
        $allTypes[] = $t['account_type'];
    }
}

$whereSql = "WHERE 1=1";
if ($statusFilter === 'Active') {
    $whereSql .= " AND is_active = 1";
} elseif ($statusFilter === 'Inactive') {
    $whereSql .= " AND is_active = 0";
}

if (!empty($accountTypeFilter) && $accountTypeFilter !== 'All') {
    $whereSql .= " AND account_type = '$accountTypeFilter'";
}

$countRes = mysqli_query($conn, "SELECT COUNT(*) AS total FROM accounts $whereSql");
$totalCount = mysqli_fetch_assoc($countRes)['total'] ?? 0;

$query = "SELECT * FROM accounts $whereSql ORDER BY id DESC LIMIT $offset, $perPage";
$res = mysqli_query($conn, $query);
$accountsList = [];
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $accountsList[] = $row;
    }
}
$count = $totalCount;
require_once __DIR__ . '/../../../../includes/pagination.php';
require_once __DIR__ . '/../../../../includes/header.php';
?>

<div class="operatory-page-container">
    <!-- Page Title matching screenshot -->
    <h4 class="operatory-title">Account List</h4>

    <!-- Filter & Action Bar matching screenshot: Account Type dropdown + Status dropdown + View + Reset -->
    <div class="operatory-filter-bar">
        <form method="GET" action="<?php echo BASE_URL; ?>/accounts" class="operatory-filter-left d-flex align-items-center gap-2 flex-wrap">
            <!-- Account Type Filter -->
            <div class="operatory-status-wrap" style="min-width: 170px;">
                <span class="outline-floating-label">Account Type</span>
                <select name="account_type" class="operatory-status-select no-search-select">
                    <option value="All" <?php echo ($accountTypeFilter === 'All') ? 'selected' : ''; ?>>All</option>
                    <?php
                    $defaultTypesList = ['Assets', 'Liabilities', 'Owner\'s Equity', 'Income', 'Expenses'];
                    $mergedTypes = array_unique(array_merge($defaultTypesList, $allTypes));
                    foreach ($mergedTypes as $typeItem):
                    ?>
                        <option value="<?php echo htmlspecialchars($typeItem); ?>" <?php echo ($accountTypeFilter === $typeItem) ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($typeItem); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Status Filter -->
            <div class="operatory-status-wrap">
                <span class="outline-floating-label">Status</span>
                <select name="status" class="operatory-status-select no-search-select">
                    <option value="Active" <?php echo ($statusFilter === 'Active') ? 'selected' : ''; ?>>Active</option>
                    <option value="All" <?php echo ($statusFilter === 'All') ? 'selected' : ''; ?>>All</option>
                    <option value="Inactive" <?php echo ($statusFilter === 'Inactive') ? 'selected' : ''; ?>>Inactive</option>
                </select>
            </div>

            <button type="submit" class="btn-operatory-view">View</button>
            <a href="<?php echo BASE_URL; ?>/accounts" class="btn-operatory-reset">Reset</a>
        </form>

        <!-- Right Action Buttons: + New, Excel icon, PDF icon, Print icon -->
        <div class="operatory-filter-right">
            <button type="button" class="btn-operatory-new" onclick="openAddAccountModal()">
                + New
            </button>
            <a href="<?php echo BASE_URL; ?>/accounts/export.php?account_type=<?php echo urlencode($accountTypeFilter); ?>&status=<?php echo urlencode($statusFilter); ?>" class="export-icon-btn export-excel" title="Export Excel">
                <i class="fa-solid fa-file-excel"></i>
            </a>
            <a href="javascript:void(0);" onclick="downloadTableAsPDF('.printable-area', 'account-list.pdf', 'Account List')" class="export-icon-btn export-pdf" title="Download PDF">
                <i class="fa-solid fa-file-pdf"></i>
            </a>
            <a href="javascript:void(0);" onclick="printTableAsPDF('.printable-area', 'account-list.pdf', 'Account List')" class="export-icon-btn export-print" title="Print">
                <i class="fa-solid fa-print"></i>
            </a>
        </div>
    </div>

    <!-- Data Table matching standard style & screenshot -->
    <div class="operatory-table-box printable-area table-responsive">
        <div class="print-only-title d-none">
            <h3>Roots Dental Clinic - Account List</h3>
        </div>
        <table class="operatory-table">
            <thead>
                <tr>
                    <th>ACCOUNT TYPE <i class="fa-solid fa-arrow-up-long fa-xs text-muted"></i><i class="fa-solid fa-arrow-down-long fa-xs text-muted"></i> <i class="fa-solid fa-filter fa-xs text-muted"></i></th>
                    <th>ACCOUNT <i class="fa-solid fa-filter fa-xs text-muted"></i></th>
                    <th>ACCOUNT GROUP</th>
                    <th>SEARCH WORDS</th>
                    <th>DEFAULT</th>
                    <th>NOTES</th>
                    <th>ACTIVE</th>
                    <th class="no-print text-end" style="width: 45px;"></th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($accountsList)): ?>
                    <?php foreach ($accountsList as $item): ?>
                        <tr>
                            <td>
                                <span class="text-secondary"><?php echo htmlspecialchars($item['account_type']); ?></span>
                            </td>
                            <td>
                                <span class="fw-semibold text-dark"><?php echo htmlspecialchars($item['account_name']); ?></span>
                            </td>
                            <td>
                                <span class="text-secondary"><?php echo htmlspecialchars($item['account_group']); ?></span>
                            </td>
                            <td>
                                <span class="text-secondary"><?php echo htmlspecialchars($item['search_words'] ?? ''); ?></span>
                            </td>
                            <td>
                                <?php if ($item['is_default'] == 1): ?>
                                    <span class="text-success-yes">Yes</span>
                                <?php else: ?>
                                    <span class="text-danger-no">No</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="text-secondary"><?php echo htmlspecialchars($item['notes'] ?? ''); ?></span>
                            </td>
                            <td>
                                <label class="ios-switch">
                                    <input type="checkbox" <?php echo ($item['is_active'] == 1) ? 'checked' : ''; ?> onchange="toggleRecordStatus('accounts', <?php echo $item['id']; ?>, this)">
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
                                            <a class="dropdown-item" href="javascript:void(0);" onclick='editAccount(<?php echo json_encode($item, JSON_HEX_APOS | JSON_HEX_QUOT); ?>)'>
                                                <i class="fa-regular fa-pen-to-square me-2 text-primary"></i> Edit
                                            </a>
                                        </li>
                                        <li>
                                            <a class="dropdown-item text-danger" href="javascript:void(0);" onclick="deleteAccount(<?php echo $item['id']; ?>, '<?php echo htmlspecialchars(addslashes($item['account_name']), ENT_QUOTES); ?>')">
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
                        <td colspan="8" class="text-center py-4 text-muted">No accounts found. Click "+ New" to add one.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- Table Count and Pagination Footer -->
        <div class="table-count-label">
            Count: <?php echo $totalCount; ?>
        </div>
        <?php render_pagination($count, $page, $perPage, BASE_URL . '/accounts', ['status' => $statusFilter, 'account_type' => $accountTypeFilter]); ?>
    </div>
</div>

<!-- ================= MODAL: ADD / EDIT ACCOUNT (Matching Screenshot) ================= -->
<div id="accountModal" class="custom-modal-backdrop d-none">
    <div class="custom-modal-dialog category-modal-dialog" style="max-width: 680px;">
        <div class="modal-header-bestosys category-modal-header">
            <div class="d-flex align-items-center gap-2">
                <span class="series-logo-icon">𝒷</span>
                <h5 class="modal-title-text" id="accountModalTitle">Add Account</h5>
            </div>
            <button type="button" class="modal-close-icon" onclick="closeAccountModal()"><i class="fa-solid fa-xmark"></i></button>
        </div>

        <form id="accountForm" class="series-modal-body" autocomplete="off">
            <input type="hidden" name="action" id="form_action" value="create_account">
            <input type="hidden" name="id" id="account_id" value="">
            <input type="hidden" name="account_group" id="account_group_hidden" value="">

            <!-- Form Row: Account -->
            <div class="series-form-row mb-4">
                <div class="series-row-label">
                    <span>Account</span>
                </div>
                <div class="series-row-content">
                    <!-- Row 1: Account Name* & Account Group* -->
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Account Name<span class="required-star">*</span></span>
                                <input type="text" name="account_name" id="account_name_input" class="outline-input" placeholder="Account Name" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Account Group<span class="required-star">*</span></span>
                                <select name="group_id" id="account_group_select" class="outline-input" required onchange="handleGroupChange(this)">
                                    <option value="">Select Account Group</option>

                                    <?php if (!empty($allGroups)): ?>
                                        <optgroup label="Account Groups">
                                            <?php foreach ($allGroups as $g): ?>
                                                <option value="<?php echo intval($g['id']); ?>"
                                                    data-type="<?php echo htmlspecialchars($g['account_type']); ?>"
                                                    data-group="<?php echo htmlspecialchars($g['group_name']); ?>">
                                                    <?php echo htmlspecialchars($g['group_name']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </optgroup>
                                    <?php endif; ?>

                                    <!-- Dynamic Payment Mode Modules & Data Groups -->
                                    <?php if (!empty($paymentModeGroups)): ?>
                                        <?php foreach ($paymentModeGroups as $moduleTitle => $items): ?>
                                            <optgroup label="<?php echo htmlspecialchars($moduleTitle); ?>">
                                                <?php foreach ($items as $pItem): ?>
                                                    <option value="<?php echo htmlspecialchars($pItem['name']); ?>"
                                                        data-type="<?php echo htmlspecialchars($pItem['type']); ?>"
                                                        data-group="<?php echo htmlspecialchars($pItem['name']); ?>">
                                                        <?php echo htmlspecialchars($pItem['name']); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </optgroup>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- Row 2: Account Type & Search Words -->
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <div class="outline-field-wrap mb-0">
                                <input type="text" name="account_type" id="account_type_display" class="outline-input" placeholder="Account Type" readonly style="background-color: #f8fafc;">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="outline-field-wrap mb-0">
                                <input type="text" name="search_words" id="search_words_input" class="outline-input" placeholder="Search Words">
                            </div>
                        </div>
                    </div>

                    <!-- Row 3: Is Active & Default Checkboxes (Matching Referral/Vendor standard) -->
                    <div class="row g-3 mb-4">
                        <div class="col-md-6">
                            <label class="custom-radio-item mb-0">
                                <input type="checkbox" name="is_active" id="account_is_active_check" value="1" checked> Active
                            </label>
                        </div>
                        <div class="col-md-6">
                            <label class="custom-radio-item mb-0">
                                <input type="checkbox" name="is_default" id="account_is_default_check" value="1"> Default
                            </label>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Form Row: Notes -->
            <div class="series-form-row mb-4">
                <div class="series-row-label">
                    <span>Notes</span>
                </div>
                <div class="series-row-content">
                    <div class="outline-field-wrap mb-0">
                        <textarea name="notes" id="account_notes_input" class="outline-input" rows="3" placeholder="Notes"></textarea>
                    </div>
                </div>
            </div>

            <!-- Modal Action Buttons matching style -->
            <div class="series-form-actions">
                <button type="button" class="btn-form-cancel" onclick="closeAccountModal()">CANCEL</button>
                <button type="submit" class="btn-form-save">SAVE</button>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../../../../includes/footer.php'; ?>

<script>
    function handleGroupChange(selectEl) {
        const selectedOpt = selectEl.options[selectEl.selectedIndex];
        if (selectedOpt && selectedOpt.value !== '') {
            const type = selectedOpt.getAttribute('data-type') || '';
            const grp = selectedOpt.getAttribute('data-group') || selectedOpt.text.trim();
            document.getElementById('account_type_display').value = type;
            document.getElementById('account_group_hidden').value = grp;
        } else {
            document.getElementById('account_type_display').value = '';
            document.getElementById('account_group_hidden').value = '';
        }
    }

    function openAddAccountModal() {
        const tempOpt = document.getElementById('account_group_temp_option');
        if (tempOpt) tempOpt.remove();
        document.getElementById('accountForm').reset();
        document.getElementById('form_action').value = 'create_account';
        document.getElementById('account_id').value = '';
        document.getElementById('account_type_display').value = '';
        document.getElementById('account_group_hidden').value = '';
        document.getElementById('account_is_active_check').checked = true;
        document.getElementById('account_is_default_check').checked = false;
        document.getElementById('accountModalTitle').innerText = 'Add Account';
        document.getElementById('accountModal').classList.remove('d-none');
    }

    function closeAccountModal() {
        document.getElementById('accountModal').classList.add('d-none');
    }

    function editAccount(item) {
        document.getElementById('accountForm').reset();
        document.getElementById('form_action').value = 'edit_account';
        document.getElementById('account_id').value = item.id;
        document.getElementById('account_name_input').value = item.account_name || '';

        // Select group
        const grpSelect = document.getElementById('account_group_select');
        const tempOpt = document.getElementById('account_group_temp_option');
        if (tempOpt) tempOpt.remove();

        const groupId = parseInt(item.group_id) || 0;
        const groupName = (item.account_group || '').trim().toLowerCase();
        let matchIndex = -1;

        if (groupId > 0) {
            for (let i = 0; i < grpSelect.options.length; i++) {
                if (grpSelect.options[i].value === String(groupId)) {
                    matchIndex = i;
                    break;
                }
            }
        }

        if (matchIndex === -1 && groupName !== '') {
            for (let i = 0; i < grpSelect.options.length; i++) {
                const opt = grpSelect.options[i];
                const dataGroup = (opt.getAttribute('data-group') || '').trim().toLowerCase();
                if (dataGroup === groupName || opt.text.trim().toLowerCase() === groupName) {
                    matchIndex = i;
                    break;
                }
            }
        }

        if (matchIndex === -1 && groupName !== '') {
            const opt = document.createElement('option');
            opt.id = 'account_group_temp_option';
            opt.value = groupId > 0 ? String(groupId) : item.account_group;
            opt.text = item.account_group;
            opt.setAttribute('data-type', item.account_type || '');
            opt.setAttribute('data-group', item.account_group);
            grpSelect.insertBefore(opt, grpSelect.options[1] || null);
            matchIndex = 1;
        }

        if (matchIndex > 0) {
            grpSelect.selectedIndex = matchIndex;
            handleGroupChange(grpSelect);
        } else {
            document.getElementById('account_type_display').value = item.account_type || '';
            document.getElementById('account_group_hidden').value = item.account_group || '';
        }

        document.getElementById('search_words_input').value = item.search_words || '';
        document.getElementById('account_notes_input').value = item.notes || '';
        document.getElementById('account_is_active_check').checked = (parseInt(item.is_active) === 1);
        document.getElementById('account_is_default_check').checked = (parseInt(item.is_default) === 1);

        document.getElementById('accountModalTitle').innerText = 'Edit Account';
        document.getElementById('accountModal').classList.remove('d-none');
    }

    function deleteAccount(id, name) {
        if (confirm('Are you sure you want to delete account: ' + name + '?')) {
            const formData = new FormData();
            formData.append('action', 'delete_account');
            formData.append('id', id);

            fetch('<?php echo BASE_URL; ?>/accounts/store.php', {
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
                        showToast(data.message || 'Error deleting account', 'error');
                    }
                })
                .catch(err => {
                    console.error(err);
                    showToast('Server error while deleting.', 'error');
                });
        }
    }

    document.getElementById('accountForm').addEventListener('submit', function(e) {
        e.preventDefault();

        const saveBtn = this.querySelector('.btn-form-save');
        const originalText = saveBtn.innerText;
        saveBtn.innerText = 'SAVING...';
        saveBtn.disabled = true;

        // Ensure hidden account group is set
        const grpSelect = document.getElementById('account_group_select');
        if (!document.getElementById('account_group_hidden').value && grpSelect.selectedIndex > 0) {
            const selectedOpt = grpSelect.options[grpSelect.selectedIndex];
            document.getElementById('account_group_hidden').value = selectedOpt.getAttribute('data-group') || selectedOpt.text.trim();
        }

        const formData = new FormData(this);

        fetch('<?php echo BASE_URL; ?>/accounts/store.php', {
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
                    closeAccountModal();
                    showToast(data.message, 'success');
                    setTimeout(() => {
                        window.location.reload();
                    }, 800);
                } else {
                    showToast(data.message || 'Error saving account', 'error');
                }
            })
            .catch(err => {
                console.error(err);
                saveBtn.innerText = originalText;
                saveBtn.disabled = false;
                showToast('Server error occurred.', 'error');
            });
    });
</script>