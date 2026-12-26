<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\patient_profile\referral\index.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

$pageTitle = "Referral List";

// Filters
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

$countRes = mysqli_query($conn, "SELECT COUNT(*) AS total FROM patient_referrals $whereSql");
$totalCount = mysqli_fetch_assoc($countRes)['total'] ?? 0;

$query = "SELECT * FROM patient_referrals $whereSql ORDER BY id DESC LIMIT $offset, $perPage";
$res = mysqli_query($conn, $query);
$referralsList = [];
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $referralsList[] = $row;
    }
}
$count = $totalCount;
require_once __DIR__ . '/../../../../includes/pagination.php';
require_once __DIR__ . '/../../../../includes/header.php';
?>

<div class="operatory-page-container">
    <!-- Page Title matching screenshot -->
    <h4 class="operatory-title">Referral List</h4>

    <!-- Filter & Action Bar matching screenshot -->
    <div class="operatory-filter-bar">
        <!-- Left Filter: Status dropdown, View button, Reset button -->
        <form method="GET" action="<?php echo BASE_URL; ?>/patient-referrals" class="operatory-filter-left">
            <div class="operatory-status-wrap">
                <span class="outline-floating-label">Status</span>
                <select name="status" class="operatory-status-select no-search-select">
                    <option value="Active" <?php echo ($statusFilter === 'Active') ? 'selected' : ''; ?>>Active</option>
                    <option value="All" <?php echo ($statusFilter === 'All') ? 'selected' : ''; ?>>All</option>
                    <option value="Inactive" <?php echo ($statusFilter === 'Inactive') ? 'selected' : ''; ?>>Inactive</option>
                </select>
            </div>
            <button type="submit" class="btn-operatory-view">View</button>
            <a href="<?php echo BASE_URL; ?>/patient-referrals" class="btn-operatory-reset">Reset</a>
        </form>

        <!-- Right Action Buttons: + New, Excel icon, PDF icon, Print icon -->
        <div class="operatory-filter-right">
            <button type="button" class="btn-operatory-new" onclick="openReferralModal()">
                + New
            </button>
            <a href="<?php echo BASE_URL; ?>/patient-referrals/export.php?type=excel&status=<?php echo urlencode($statusFilter); ?>" class="export-icon-btn export-excel" title="Export Excel">
                <i class="fa-solid fa-file-excel"></i>
            </a>
            <a href="javascript:void(0);" onclick="downloadTableAsPDF('.referral-table-box', 'Patient_Referral_List.pdf', 'Patient Referral List')" class="export-icon-btn export-pdf" title="Download PDF">
                <i class="fa-solid fa-file-pdf"></i>
            </a>
            <a href="javascript:void(0);" onclick="printTableAsPDF('.referral-table-box', 'Patient_Referral_List.pdf', 'Patient Referral List')" class="export-icon-btn export-print" title="Print">
                <i class="fa-solid fa-print"></i>
            </a>
        </div>
    </div>

    <!-- Referrals Table -->
    <div class="operatory-table-box printable-area referral-table-box">
        <div class="print-only-title d-none">
            <h3>Roots Dental Clinic - Referral List</h3>
        </div>
        <table class="operatory-table">
            <thead>
                <tr>
                    <th>REFERRAL NAME</th>
                    <th>CONTACT NUMBER</th>
                    <th>EMAIL</th>
                    <th>CITY</th>
                    <th>ACTIVE</th>
                    <th class="no-print text-end" style="width: 45px;"></th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($referralsList)): ?>
                    <?php foreach ($referralsList as $item): ?>
                        <tr>
                            <td>
                                <span class="fw-semibold text-dark"><?php echo htmlspecialchars($item['referral_name'] ?? ''); ?></span>
                            </td>
                            <td>
                                <span class="text-secondary"><?php echo !empty($item['mobile']) ? htmlspecialchars($item['country_code'] . ' ' . $item['mobile']) : '-'; ?></span>
                            </td>
                            <td>
                                <span class="text-secondary"><?php echo htmlspecialchars($item['email'] ?? '-'); ?></span>
                            </td>
                            <td>
                                <span class="text-secondary"><?php echo htmlspecialchars($item['city'] ?? '-'); ?></span>
                            </td>
                            <td>
                                <label class="ios-switch">
                                    <input type="checkbox" <?php echo !empty($item['is_active']) ? 'checked' : ''; ?> onchange="toggleRecordStatus('patient_referrals', <?php echo $item['id']; ?>, this)">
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
                                            <a class="dropdown-item" href="javascript:void(0);" onclick='editReferral(<?php echo json_encode($item, JSON_HEX_APOS | JSON_HEX_QUOT); ?>)'>
                                                <i class="fa-regular fa-pen-to-square me-2 text-primary"></i> Edit
                                            </a>
                                        </li>
                                        <li>
                                            <a class="dropdown-item text-danger" href="javascript:void(0);" onclick="deleteReferral(<?php echo $item['id']; ?>, '<?php echo htmlspecialchars(addslashes($item['referral_name']), ENT_QUOTES); ?>')">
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
                        <td colspan="6" class="text-center py-4 text-muted">No referrals found. Click "+ New" to add one.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- Table Pagination Footer -->
        <?php render_pagination($count, $page, $perPage, BASE_URL . '/patient-referrals', ['status' => $statusFilter]); ?>
    </div>
</div>

<!-- ================= MODAL: ADD / EDIT REFERRAL (Matching Screenshot) ================= -->
<div id="referralModal" class="custom-modal-backdrop d-none">
    <div class="custom-modal-dialog category-modal-dialog" style="max-width: 720px;">
        <div class="modal-header-bestosys category-modal-header">
            <div class="d-flex align-items-center gap-2">
                <span class="series-logo-icon">𝒷</span>
                <h5 class="modal-title-text" id="referralModalTitle">Add Referral</h5>
            </div>
            <button type="button" class="modal-close-icon" onclick="closeReferralModal()"><i class="fa-solid fa-xmark"></i></button>
        </div>

        <form id="referralForm" class="series-modal-body" autocomplete="off">
            <input type="hidden" name="form_action" id="referral_form_action" value="create_referral">
            <input type="hidden" name="referral_id" id="referral_id" value="">

            <!-- SECTION 1: Referral Details -->
            <div class="series-form-row">
                <div class="series-row-label">
                    <span>Referral Details</span>
                </div>
                <div class="series-row-content">
                    <!-- Row 1: Referral Name* -->
                    <div class="outline-field-wrap mb-3">
                        <span class="outline-floating-label">Referral Name<span class="required-star">*</span></span>
                        <input type="text" name="referral_name" id="referral_name_input" class="outline-input" placeholder="Referral Name" required>
                    </div>

                    <!-- Row 2: Mobile (+91 select + Mobile input) and Email Id -->
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <div class="d-flex">
                                <div class="outline-field-wrap mb-0" style="width: 85px; flex-shrink: 0; margin-right: -1px;">
                                    <select name="country_code" id="referral_country_code" class="outline-input pe-2" style="border-top-right-radius: 0; border-bottom-right-radius: 0;">
                                        <option value="+91">+91</option>
                                        <option value="+1">+1</option>
                                        <option value="+44">+44</option>
                                        <option value="+971">+971</option>
                                    </select>
                                </div>
                                <div class="outline-field-wrap mb-0 flex-grow-1">
                                    <span class="outline-floating-label">Mobile</span>
                                    <input type="tel" name="mobile" id="referral_mobile" class="outline-input" placeholder="Mobile" maxlength="10" inputmode="numeric" oninput="this.value = this.value.replace(/\D/g, '').slice(0, 10);" style="border-top-left-radius: 0; border-bottom-left-radius: 0;">
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Email Id</span>
                                <input type="email" name="email" id="referral_email" class="outline-input" placeholder="Email Id">
                            </div>
                        </div>
                    </div>

                    <!-- Row 3: Date Of Birth and Anniversary Date -->
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <div class="outline-field-wrap mb-0 position-relative">
                                <span class="outline-floating-label">Date Of Birth</span>
                                <input type="date" name="date_of_birth" id="referral_dob" class="outline-input pe-5" placeholder="Date Of Birth">
                                <button type="button" class="btn btn-sm text-danger position-absolute end-0 top-50 translate-middle-y me-2 border-0 bg-transparent" onclick="document.getElementById('referral_dob').value=''" title="Clear">
                                    <i class="fa-solid fa-xmark"></i>
                                </button>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="outline-field-wrap mb-0 position-relative">
                                <span class="outline-floating-label">Anniversary Date</span>
                                <input type="date" name="anniversary_date" id="referral_anniversary" class="outline-input pe-5" placeholder="Anniversary Date">
                                <button type="button" class="btn btn-sm text-danger position-absolute end-0 top-50 translate-middle-y me-2 border-0 bg-transparent" onclick="document.getElementById('referral_anniversary').value=''" title="Clear">
                                    <i class="fa-solid fa-xmark"></i>
                                </button>
                            </div>
                        </div>
                    </div>

                    <!-- Row 4: Address Line 1 and Address Line 2 -->
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Address Line 1</span>
                                <input type="text" name="address_line1" id="referral_address1" class="outline-input" placeholder="Address Line 1">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Address Line 2</span>
                                <input type="text" name="address_line2" id="referral_address2" class="outline-input" placeholder="Address Line 2">
                            </div>
                        </div>
                    </div>

                    <!-- Row 5: Locality, City, ZipCode -->
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Locality</span>
                                <input type="text" name="locality" id="referral_locality" class="outline-input" placeholder="Locality">
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">City</span>
                                <input type="text" name="city" id="referral_city" class="outline-input" placeholder="City">
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">ZipCode</span>
                                <input type="text" name="zip_code" id="referral_zipcode" class="outline-input" placeholder="ZipCode">
                            </div>
                        </div>
                    </div>

                    <!-- Row 6: DND Status Checkbox and Active Checkbox -->
                    <div class="row g-3 mb-4">
                        <div class="col-md-6">
                            <label class="custom-radio-item mb-0">
                                <input type="checkbox" name="dnd_status" id="referral_dnd_status" value="1"> DND Status
                            </label>
                        </div>
                        <div class="col-md-6">
                            <label class="custom-radio-item mb-0">
                                <input type="checkbox" name="is_active" id="referral_is_active" value="1" checked> Active
                            </label>
                        </div>
                    </div>
                </div>
            </div>

            <!-- SECTION 2: Notes -->
            <div class="series-form-row pt-2 mb-0">
                <div class="series-row-label">
                    <span>Notes</span>
                </div>
                <div class="series-row-content">
                    <div class="outline-field-wrap mb-0">
                        <span class="outline-floating-label">Notes</span>
                        <textarea name="notes" id="referral_notes" class="outline-textarea category-notes-textarea" placeholder="Notes"></textarea>
                    </div>
                </div>
            </div>

            <!-- Modal Footer Buttons matching Screenshot: CANCEL and SUBMIT -->
            <div class="custom-modal-footer mt-4">
                <button type="button" class="btn-form-cancel" onclick="closeReferralModal()">CANCEL</button>
                <button type="submit" class="btn-form-save">SUBMIT</button>
            </div>
        </form>
    </div>
</div>

<script>
function openReferralModal() {
    document.getElementById('referralModalTitle').innerText = 'Add Referral';
    document.getElementById('referral_form_action').value = 'create_referral';
    document.getElementById('referral_id').value = '';
    document.getElementById('referral_name_input').value = '';
    document.getElementById('referral_country_code').value = '+91';
    document.getElementById('referral_mobile').value = '';
    document.getElementById('referral_email').value = '';
    document.getElementById('referral_dob').value = '';
    document.getElementById('referral_anniversary').value = '';
    document.getElementById('referral_address1').value = '';
    document.getElementById('referral_address2').value = '';
    document.getElementById('referral_locality').value = '';
    document.getElementById('referral_city').value = '';
    document.getElementById('referral_zipcode').value = '';
    document.getElementById('referral_dnd_status').checked = false;
    document.getElementById('referral_is_active').checked = true;
    document.getElementById('referral_notes').value = '';

    document.getElementById('referralModal').classList.remove('d-none');
    document.getElementById('referral_name_input').focus();
}

function closeReferralModal() {
    document.getElementById('referralModal').classList.add('d-none');
}

function editReferral(item) {
    document.getElementById('referralModalTitle').innerText = 'Edit Referral';
    document.getElementById('referral_form_action').value = 'edit_referral';
    document.getElementById('referral_id').value = item.id;
    document.getElementById('referral_name_input').value = item.referral_name || '';
    document.getElementById('referral_country_code').value = item.country_code || '+91';
    document.getElementById('referral_mobile').value = item.mobile || '';
    document.getElementById('referral_email').value = item.email || '';
    document.getElementById('referral_dob').value = item.date_of_birth || '';
    document.getElementById('referral_anniversary').value = item.anniversary_date || '';
    document.getElementById('referral_address1').value = item.address_line1 || '';
    document.getElementById('referral_address2').value = item.address_line2 || '';
    document.getElementById('referral_locality').value = item.locality || '';
    document.getElementById('referral_city').value = item.city || '';
    document.getElementById('referral_zipcode').value = item.zip_code || '';
    document.getElementById('referral_dnd_status').checked = (item.dnd_status == 1);
    document.getElementById('referral_is_active').checked = (item.is_active == 1);
    document.getElementById('referral_notes').value = item.notes || '';

    document.getElementById('referralModal').classList.remove('d-none');
    document.getElementById('referral_name_input').focus();
}

function deleteReferral(id, name) {
    if (confirm('Are you sure you want to delete referral: "' + name + '"?')) {
        const formData = new FormData();
        formData.append('form_action', 'delete_referral');
        formData.append('referral_id', id);

        fetch('<?php echo BASE_URL; ?>/patient-referrals/store.php', {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: formData
        })
        .then(res => res.json())
        .then(data => {
            if (data.status === 'success') {
                window.location.reload();
            } else {
                alert(data.message || 'Error deleting referral');
            }
        })
        .catch(err => {
            console.error(err);
            alert('Something went wrong while deleting.');
        });
    }
}

document.getElementById('referralForm').addEventListener('submit', function(e) {
    e.preventDefault();

    const saveBtn = this.querySelector('.btn-form-save');
    const originalText = saveBtn.innerText;
    saveBtn.innerText = 'SAVING...';
    saveBtn.disabled = true;

    const formData = new FormData(this);

    fetch('<?php echo BASE_URL; ?>/patient-referrals/store.php', {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        saveBtn.innerText = originalText;
        saveBtn.disabled = false;

        if (data.status === 'success') {
            closeReferralModal();
            window.location.reload();
        } else {
            alert(data.message || 'Error saving referral');
        }
    })
    .catch(err => {
        console.error(err);
        saveBtn.innerText = originalText;
        saveBtn.disabled = false;
        alert('Something went wrong while saving.');
    });
});
</script>

<?php require_once __DIR__ . '/../../../../includes/footer.php'; ?>
