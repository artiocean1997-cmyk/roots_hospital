<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\practice_growth\rate_card\index.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

$pageTitle = "Rate Card List";

// Status Filter: Active, All, Inactive
$statusFilter = isset($_GET['status']) ? clean_input($conn, $_GET['status']) : 'Active';
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$perPage = list_per_page(10);
$offset = ($page - 1) * $perPage;

$whereSql = "WHERE 1=1";
if ($statusFilter === 'Active') {
    $whereSql .= " AND is_active = 1";
} elseif ($statusFilter === 'Inactive') {
    $whereSql .= " AND is_active = 0";
}

$countRes = mysqli_query($conn, "SELECT COUNT(*) AS total FROM rate_cards $whereSql");
$totalCount = mysqli_fetch_assoc($countRes)['total'] ?? 0;

$query = "SELECT * FROM rate_cards $whereSql ORDER BY id DESC LIMIT $offset, $perPage";
$res = mysqli_query($conn, $query);
$rateCards = [];
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $rateCards[] = $row;
    }
}
$count = $totalCount;
require_once __DIR__ . '/../../../../includes/pagination.php';

require_once __DIR__ . '/../../../../includes/header.php';
?>

<div class="operatory-page-container">
    <!-- Filter & Action Bar -->
    <div class="operatory-filter-bar">
        <!-- Left Filter: Status dropdown, View button, Reset button -->
        <form method="GET" action="<?php echo BASE_URL; ?>/rate-card" class="operatory-filter-left">
            <div class="operatory-status-wrap">
                <span class="outline-floating-label">Status</span>
                <select name="status" class="operatory-status-select">
                    <option value="Active" <?php echo ($statusFilter === 'Active') ? 'selected' : ''; ?>>Active</option>
                    <option value="All" <?php echo ($statusFilter === 'All') ? 'selected' : ''; ?>>All</option>
                    <option value="Inactive" <?php echo ($statusFilter === 'Inactive') ? 'selected' : ''; ?>>Inactive</option>
                </select>
            </div>
            <button type="submit" class="btn-operatory-view">View</button>
            <a href="<?php echo BASE_URL; ?>/rate-card" class="btn-operatory-reset">Reset</a>
        </form>

        <!-- Right Action Buttons: + New, Excel icon, PDF icon, Print icon -->
        <div class="operatory-filter-right">
            <button type="button" class="btn-operatory-new" onclick="openRateCardModal()">
                + New
            </button>
            <a href="<?php echo BASE_URL; ?>/rate-card/export.php?type=excel&status=<?php echo urlencode($statusFilter); ?>" class="export-icon-btn export-excel" title="Export Excel">
                <i class="fa-solid fa-file-excel"></i>
            </a>
            <a href="javascript:void(0);" onclick="downloadTableAsPDF('.rate-card-table-box', 'Rate_Card_List.pdf', 'Rate Card List')" class="export-icon-btn export-pdf" title="Download PDF">
                <i class="fa-solid fa-file-pdf"></i>
            </a>
            <a href="javascript:void(0);" onclick="printTableAsPDF('.rate-card-table-box', 'Rate_Card_List.pdf', 'Rate Card List')" class="export-icon-btn export-print" title="Print">
                <i class="fa-solid fa-print"></i>
            </a>
        </div>
    </div>

    <!-- Rate Card Table Box -->
    <div class="operatory-table-box printable-area rate-card-table-box table-responsive">
        <div class="print-only-title d-none">
            <h3>Roots Dental Clinic - Rate Card List</h3>
        </div>
        <table class="operatory-table treatment-table">
            <thead>
                <tr>
                    <th>
                        NAME
                        <i class="fa-solid fa-arrow-down-up-across-line ms-1 text-secondary opacity-50"></i>
                    </th>
                    <th>
                        VALUE (%)
                        <i class="fa-solid fa-arrow-down-up-across-line ms-1 text-secondary opacity-50"></i>
                    </th>
                    <th>STATUS</th>
                    <th class="no-print text-end" style="width: 45px;"></th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($rateCards)): ?>
                    <?php foreach ($rateCards as $item): ?>
                        <tr>
                            <td>
                                <span class="fw-semibold text-dark"><?php echo htmlspecialchars($item['name']); ?></span>
                            </td>
                            <td>
                                <span class="fw-bold text-primary"><?php echo number_format($item['value'], 2); ?>%</span>
                            </td>
                            <td>
                                <label class="ios-switch">
                                    <input type="checkbox" <?php echo !empty($item['is_active']) ? 'checked' : ''; ?> onchange="toggleRecordStatus('rate_cards', <?php echo $item['id']; ?>, this)">
                                    <span class="ios-slider"></span>
                                </label>
                            </td>
                            <td class="no-print text-end">
                                <div class="dropdown">
                                    <span class="operatory-row-actions" data-bs-toggle="dropdown" aria-expanded="false">
                                        <i class="fa-solid fa-ellipsis-vertical"></i>
                                    </span>
                                    <ul class="dropdown-menu dropdown-menu-end shadow-sm border py-1">
                                        <li>
                                            <a class="dropdown-item" href="javascript:void(0);" onclick='editRateCard(<?php echo json_encode($item, JSON_HEX_APOS | JSON_HEX_QUOT); ?>)'>
                                                <i class="fa-solid fa-pen-to-square me-2 text-primary"></i> Edit
                                            </a>
                                        </li>
                                        <li>
                                            <a class="dropdown-item text-danger" href="javascript:void(0);" onclick="deleteRateCard(<?php echo $item['id']; ?>, '<?php echo htmlspecialchars(addslashes($item['name'])); ?>')">
                                                <i class="fa-solid fa-trash me-2"></i> Delete
                                            </a>
                                        </li>
                                    </ul>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="4" class="text-center py-4 text-muted">No rate cards found. Click "+ New" to add one.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- Table Pagination Footer -->
        <?php render_pagination($count, $page, $perPage, BASE_URL . '/rate-card', ['status' => $statusFilter]); ?>
    </div>
</div>

<!-- ================= MODAL: ADD / EDIT RATE CARD ================= -->
<div id="rateCardModal" class="custom-modal-backdrop d-none">
    <div class="custom-modal-dialog category-modal-dialog" style="max-width: 540px; width: 95%;">
        <div class="modal-header-bestosys category-modal-header">
            <h5 class="modal-title-text" id="rateCardModalTitle">Add Rate Card</h5>
            <button type="button" class="modal-close-icon" onclick="closeRateCardModal()"><i class="fa-solid fa-xmark"></i></button>
        </div>

        <form id="rateCardForm" class="series-modal-body p-4">
            <input type="hidden" name="form_action" id="rc_form_action" value="create_rate_card">
            <input type="hidden" name="rate_card_id" id="rc_rate_card_id" value="">

            <!-- Row 1: Name -->
            <div class="outline-field-wrap mb-3">
                <span class="outline-floating-label">Name<span class="required-star">*</span></span>
                <input type="text" name="name" id="rc_name" class="outline-input" required placeholder="Enter Rate Card Name">
            </div>

            <!-- Row 2: Value (%) -->
            <div class="outline-field-wrap mb-3">
                <span class="outline-floating-label">Value (%)<span class="required-star">*</span></span>
                <input type="number" step="0.01" min="0" max="100" name="value" id="rc_value" class="outline-input" required placeholder="e.g. 10.00">
            </div>

            <!-- Row 3: Status (Active Toggle) -->
            <div class="d-flex align-items-center gap-2 pt-1 mb-2">
                <label class="custom-radio-item mb-0">
                    <input type="checkbox" name="is_active" id="rc_is_active" value="1" checked> Active
                </label>
            </div>

            <!-- Bottom Actions: CANCEL and SAVE -->
            <div class="d-flex align-items-center justify-content-end gap-3 pt-3 border-top mt-4">
                <button type="button" class="btn-form-cancel" onclick="closeRateCardModal()">CANCEL</button>
                <button type="submit" class="btn-form-save">SAVE</button>
            </div>
        </form>
    </div>
</div>

<script>
    // Modal open/close
    function openRateCardModal() {
        document.getElementById('rateCardForm').reset();
        document.getElementById('rateCardModalTitle').innerText = 'Add Rate Card';
        document.getElementById('rc_form_action').value = 'create_rate_card';
        document.getElementById('rc_rate_card_id').value = '';
        document.getElementById('rc_is_active').checked = true;
        document.getElementById('rateCardModal').classList.remove('d-none');
    }

    function closeRateCardModal() {
        document.getElementById('rateCardModal').classList.add('d-none');
    }

    function editRateCard(item) {
        document.getElementById('rateCardModalTitle').innerText = 'Edit Rate Card';
        document.getElementById('rc_form_action').value = 'update_rate_card';
        document.getElementById('rc_rate_card_id').value = item.id;
        document.getElementById('rc_name').value = item.name || '';
        document.getElementById('rc_value').value = parseFloat(item.value || 0).toFixed(2);
        document.getElementById('rc_is_active').checked = (item.is_active == 1);
        document.getElementById('rateCardModal').classList.remove('d-none');
    }

    // AJAX Form Submission
    document.getElementById('rateCardForm').addEventListener('submit', function(e) {
        e.preventDefault();
        const saveBtn = this.querySelector('.btn-form-save');
        const originalText = saveBtn.innerText;
        saveBtn.innerText = 'SAVING...';
        saveBtn.disabled = true;

        const formData = new FormData(this);

        fetch('<?php echo BASE_URL; ?>/rate-card/store.php', {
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
                    closeRateCardModal();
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
                showToast('Server error while saving rate card!', 'error');
            });
    });

    // AJAX Delete Rate Card
    function deleteRateCard(id, name) {
        if (!confirm(`Are you sure you want to delete rate card "${name}"?`)) {
            return;
        }

        const formData = new FormData();
        formData.append('form_action', 'delete_rate_card');
        formData.append('rate_card_id', id);

        fetch('<?php echo BASE_URL; ?>/rate-card/store.php', {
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
                    showToast(data.message || 'Failed to delete rate card!', 'error');
                }
            })
            .catch(err => {
                showToast('Server error while deleting rate card!', 'error');
            });
    }
</script>

<?php require_once __DIR__ . '/../../../../includes/footer.php'; ?>
