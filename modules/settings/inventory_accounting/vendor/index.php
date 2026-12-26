<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\inventory_accounting\vendor\index.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

$pageTitle = "Vendor List";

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

$countRes = mysqli_query($conn, "SELECT COUNT(*) AS total FROM inventory_vendors $whereSql");
$totalCount = mysqli_fetch_assoc($countRes)['total'] ?? 0;

$query = "SELECT * FROM inventory_vendors $whereSql ORDER BY id DESC LIMIT $offset, $perPage";
$res = mysqli_query($conn, $query);
$vendorsList = [];
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $vendorsList[] = $row;
    }
}
$count = $totalCount;
require_once __DIR__ . '/../../../../includes/pagination.php';
require_once __DIR__ . '/../../../../includes/header.php';
?>

<div class="operatory-page-container">
    <!-- Page Title matching 1st screenshot -->
    <h4 class="operatory-title">Vendor List</h4>

    <!-- Filter & Action Bar matching screenshot -->
    <div class="operatory-filter-bar">
        <!-- Left Filter: Status dropdown, View button, Reset button -->
        <form method="GET" action="<?php echo BASE_URL; ?>/vendors" class="operatory-filter-left">
            <div class="operatory-status-wrap">
                <span class="outline-floating-label">Status</span>
                <select name="status" class="operatory-status-select no-search-select">
                    <option value="Active" <?php echo ($statusFilter === 'Active') ? 'selected' : ''; ?>>Active</option>
                    <option value="All" <?php echo ($statusFilter === 'All') ? 'selected' : ''; ?>>All</option>
                    <option value="Inactive" <?php echo ($statusFilter === 'Inactive') ? 'selected' : ''; ?>>Inactive</option>
                </select>
            </div>
            <button type="submit" class="btn-operatory-view">View</button>
            <a href="<?php echo BASE_URL; ?>/vendors" class="btn-operatory-reset">Reset</a>
        </form>

        <!-- Right Action Buttons: + New, Excel icon, PDF icon, Print icon -->
        <div class="operatory-filter-right">
            <button type="button" class="btn-operatory-new" onclick="openVendorModal()">
                + New
            </button>
            <a href="<?php echo BASE_URL; ?>/vendors/export.php?type=excel&status=<?php echo urlencode($statusFilter); ?>" class="export-icon-btn export-excel" title="Export Excel">
                <i class="fa-solid fa-file-excel"></i>
            </a>
            <a href="javascript:void(0);" onclick="downloadTableAsPDF('.vendor-table-box', 'Vendor_List.pdf', 'Vendor List')" class="export-icon-btn export-pdf" title="Download PDF">
                <i class="fa-solid fa-file-pdf"></i>
            </a>
            <a href="javascript:void(0);" onclick="printTableAsPDF('.vendor-table-box', 'Vendor_List.pdf', 'Vendor List')" class="export-icon-btn export-print" title="Print">
                <i class="fa-solid fa-print"></i>
            </a>
        </div>
    </div>

    <!-- Vendor Table matching 1st screenshot exactly -->
    <div class="operatory-table-box printable-area vendor-table-box table-responsive">
        <div class="print-only-title d-none">
            <h3>Roots Dental Clinic - Vendor List</h3>
        </div>
        <table class="operatory-table">
            <thead>
                <tr>
                    <th>VENDOR ORGANIZATION NAME <i class="fa-solid fa-arrow-up-long fa-xs text-muted"></i><i class="fa-solid fa-arrow-down-long fa-xs text-muted"></i> <i class="fa-solid fa-filter fa-xs text-muted"></i></th>
                    <th>LAB <i class="fa-solid fa-arrow-up-long fa-xs text-muted"></i><i class="fa-solid fa-arrow-down-long fa-xs text-muted"></i> <i class="fa-solid fa-filter fa-xs text-muted"></i></th>
                    <th>TITLE</th>
                    <th>PRIMARY CONTACT NAME <i class="fa-solid fa-arrow-up-long fa-xs text-muted"></i><i class="fa-solid fa-arrow-down-long fa-xs text-muted"></i> <i class="fa-solid fa-filter fa-xs text-muted"></i></th>
                    <th>CONTACT NO.</th>
                    <th>EMAIL ID (PERSONAL)</th>
                    <th>ACTIVE</th>
                    <th class="no-print text-end" style="width: 45px;"></th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($vendorsList)): ?>
                    <?php foreach ($vendorsList as $item): ?>
                        <tr>
                            <td>
                                <span class="fw-semibold text-dark"><?php echo htmlspecialchars($item['organization_name'] ?? ''); ?></span>
                            </td>
                            <td>
                                <?php if ($item['is_lab']): ?>
                                    <span class="text-success-yes">Yes</span>
                                <?php else: ?>
                                    <span class="text-danger-no">No</span>
                                <?php endif; ?>
                            </td>
                            <td><span class="text-secondary"><?php echo htmlspecialchars($item['primary_contact_title'] ?? ''); ?></span></td>
                            <td><span class="text-secondary"><?php echo htmlspecialchars($item['primary_contact_name'] ?? ''); ?></span></td>
                            <td><span class="text-secondary text-nowrap"><?php echo !empty($item['primary_mobile']) ? htmlspecialchars($item['primary_country_code'] . ' ' . $item['primary_mobile']) : ''; ?></span></td>
                            <td><span class="text-secondary text-nowrap"><?php echo htmlspecialchars($item['email_personal'] ?? ''); ?></span></td>
                            <td>
                                <label class="ios-switch">
                                    <input type="checkbox" <?php echo !empty($item['is_active']) ? 'checked' : ''; ?> onchange="toggleRecordStatus('inventory_vendors', <?php echo $item['id']; ?>, this)">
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
                                            <a class="dropdown-item" href="javascript:void(0);" onclick='editVendor(<?php echo json_encode($item, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>)'>
                                                <i class="fa-regular fa-pen-to-square me-2 text-primary"></i> Edit
                                            </a>
                                        </li>
                                        <li>
                                            <a class="dropdown-item text-danger" href="javascript:void(0);" onclick="deleteVendor(<?php echo $item['id']; ?>, '<?php echo htmlspecialchars(addslashes($item['organization_name']), ENT_QUOTES); ?>')">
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
                        <td colspan="8" class="text-center py-4 text-muted">No vendors found. Click "+ New" to add one.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- Table Pagination Footer -->
        <?php render_pagination($count, $page, $perPage, BASE_URL . '/vendors', ['status' => $statusFilter]); ?>
    </div>
</div>

<!-- ================= MODAL: ADD / EDIT VENDOR (Matching 2nd & 3rd Screenshots) ================= -->
<div id="vendorModal" class="custom-modal-backdrop d-none">
    <div class="custom-modal-dialog category-modal-dialog" style="max-width: 760px; max-height: 90vh; overflow-y: auto;">
        <div class="modal-header-bestosys category-modal-header">
            <div class="d-flex align-items-center gap-2">
                <span class="series-logo-icon">𝒷</span>
                <h5 class="modal-title-text" id="vendorModalTitle">Add Vendor</h5>
            </div>
            <button type="button" class="modal-close-icon" onclick="closeVendorModal()"><i class="fa-solid fa-xmark"></i></button>
        </div>

        <form id="vendorForm" class="series-modal-body" autocomplete="off">
            <input type="hidden" name="form_action" id="vendor_form_action" value="create_vendor">
            <input type="hidden" name="vendor_id" id="vendor_id" value="">

            <!-- SECTION 1: Vendor Primary Details -->
            <div class="series-form-row mb-4">
                <div class="series-row-label">
                    <span>Vendor</span>
                </div>
                <div class="series-row-content">
                    <!-- Row 1: Organization Name* & Email ID (Personal) -->
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Organization Name<span class="required-star">*</span></span>
                                <input type="text" name="organization_name" id="vnd_org_name" class="outline-input" placeholder="Organization Name" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Email ID (Personal)</span>
                                <input type="email" name="email_personal" id="vnd_email_personal" class="outline-input" placeholder="Email ID (Personal)">
                            </div>
                        </div>
                    </div>

                    <!-- Row 2: Primary Contact (Title + Name) & Primary Mobile (+91 + Mobile) -->
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <div class="d-flex">
                                <div class="outline-field-wrap mb-0" style="width: 80px; flex-shrink: 0; margin-right: -1px;">
                                    <select name="primary_contact_title" id="vnd_primary_title" class="outline-input pe-2" style="border-top-right-radius: 0; border-bottom-right-radius: 0;">
                                        <option value="">Title</option>
                                        <option value="Mr.">Mr.</option>
                                        <option value="Ms.">Ms.</option>
                                        <option value="Mrs.">Mrs.</option>
                                        <option value="Dr.">Dr.</option>
                                    </select>
                                </div>
                                <div class="outline-field-wrap mb-0 flex-grow-1">
                                    <span class="outline-floating-label">Primary Contact Name</span>
                                    <input type="text" name="primary_contact_name" id="vnd_primary_name" class="outline-input" placeholder="Primary Contact Name" style="border-top-left-radius: 0; border-bottom-left-radius: 0;">
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="d-flex">
                                <div class="outline-field-wrap mb-0" style="width: 80px; flex-shrink: 0; margin-right: -1px;">
                                    <select name="primary_country_code" id="vnd_primary_cc" class="outline-input pe-2" style="border-top-right-radius: 0; border-bottom-right-radius: 0;">
                                        <option value="+91">+91</option>
                                        <option value="+1">+1</option>
                                        <option value="+44">+44</option>
                                    </select>
                                </div>
                                <div class="outline-field-wrap mb-0 flex-grow-1">
                                    <span class="outline-floating-label">Mobile</span>
                                    <input type="tel" name="primary_mobile" id="vnd_primary_mobile" class="outline-input" placeholder="Mobile" maxlength="10" inputmode="numeric" oninput="this.value = this.value.replace(/\D/g, '').slice(0, 10);" style="border-top-left-radius: 0; border-bottom-left-radius: 0;">
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Row 3: Is Lab & Active Checkboxes -->
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="custom-radio-item mb-0">
                                <input type="checkbox" name="is_lab" id="vnd_is_lab" value="1"> Is Lab
                            </label>
                        </div>
                        <div class="col-md-6">
                            <label class="custom-radio-item mb-0">
                                <input type="checkbox" name="is_active" id="vnd_is_active" value="1" checked> Active
                            </label>
                        </div>
                    </div>

                    <!-- Row 4: Special Instructions & Payment Terms -->
                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Special Instructions</span>
                                <input type="text" name="special_instructions" id="vnd_special_instructions" class="outline-input" placeholder="Special Instructions">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Payment Terms</span>
                                <input type="text" name="payment_terms" id="vnd_payment_terms" class="outline-input" placeholder="Payment Terms">
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- SECTION 2: Notes -->
            <div class="series-form-row mb-4">
                <div class="series-row-label">
                    <span>Notes</span>
                </div>
                <div class="series-row-content">
                    <div class="outline-field-wrap mb-0">
                        <span class="outline-floating-label">Notes</span>
                        <textarea name="notes" id="vnd_notes" class="outline-textarea category-notes-textarea" placeholder="Notes"></textarea>
                    </div>
                </div>
            </div>

            <!-- SECTION 3: Address / Bank Accordion (Bank first without title, then Address, City, Pin code) -->
            <div class="series-form-row mb-3">
                <div class="series-row-label">
                    <span>Address/Bank</span>
                </div>
                <div class="series-row-content">
                    <div class="border rounded p-3 bg-light-subtle">
                        <div class="d-flex justify-content-between align-items-center mb-3 cursor-pointer" onclick="toggleAddressBankSection()">
                            <span class="fw-semibold text-secondary">Bank, Address...</span>
                            <i class="fa-solid fa-chevron-up" id="addrBankToggleIcon"></i>
                        </div>

                        <div id="addrBankCollapseArea">
                            <!-- Bank Details First (without Bank 1 title) -->
                            <div class="row g-3 mb-3">
                                <div class="col-md-6">
                                    <div class="outline-field-wrap mb-0">
                                        <span class="outline-floating-label">Bank Name</span>
                                        <input type="text" name="bank1_name" id="vnd_b1_name" class="outline-input" placeholder="Bank Name">
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="outline-field-wrap mb-0">
                                        <span class="outline-floating-label">Branch</span>
                                        <input type="text" name="bank1_branch" id="vnd_b1_branch" class="outline-input" placeholder="Branch">
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="outline-field-wrap mb-0">
                                        <span class="outline-floating-label">Account #</span>
                                        <input type="text" name="bank1_account_no" id="vnd_b1_acc" class="outline-input" placeholder="Account #">
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="outline-field-wrap mb-0">
                                        <span class="outline-floating-label">IFSC/Routing #</span>
                                        <input type="text" name="bank1_ifsc" id="vnd_b1_ifsc" class="outline-input" placeholder="IFSC/Routing #">
                                    </div>
                                </div>
                            </div>

                            <!-- Address Line 1 & Line 2 -->
                            <div class="row g-3 mb-3">
                                <div class="col-md-6">
                                    <div class="outline-field-wrap mb-0">
                                        <span class="outline-floating-label">Address Line 1</span>
                                        <input type="text" name="address_line1" id="vnd_addr1" class="outline-input" placeholder="Address Line 1">
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="outline-field-wrap mb-0">
                                        <span class="outline-floating-label">Address Line 2</span>
                                        <input type="text" name="address_line2" id="vnd_addr2" class="outline-input" placeholder="Address Line 2">
                                    </div>
                                </div>
                            </div>

                            <!-- Locality, City & Pin code -->
                            <div class="row g-3 mb-2">
                                <div class="col-md-4">
                                    <div class="outline-field-wrap mb-0">
                                        <span class="outline-floating-label">Locality</span>
                                        <input type="text" name="locality" id="vnd_locality" class="outline-input" placeholder="Locality">
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="outline-field-wrap mb-0">
                                        <span class="outline-floating-label">City</span>
                                        <input type="text" name="city" id="vnd_city" class="outline-input" placeholder="City">
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="outline-field-wrap mb-0">
                                        <span class="outline-floating-label">Pin code</span>
                                        <input type="text" name="pin_code" id="vnd_pin_code" class="outline-input" placeholder="Pin code">
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Modal Footer Buttons matching Screenshot: CANCEL & SAVE -->
            <div class="custom-modal-footer mt-4">
                <button type="button" class="btn-form-cancel" onclick="closeVendorModal()">CANCEL</button>
                <button type="submit" class="btn-form-save">SAVE</button>
            </div>
        </form>
    </div>
</div>

<script>
function toggleAddressBankSection() {
    const area = document.getElementById('addrBankCollapseArea');
    const icon = document.getElementById('addrBankToggleIcon');
    if (area.classList.contains('d-none')) {
        area.classList.remove('d-none');
        icon.className = 'fa-solid fa-chevron-up';
    } else {
        area.classList.add('d-none');
        icon.className = 'fa-solid fa-chevron-down';
    }
}

function openVendorModal() {
    document.getElementById('vendorModalTitle').innerText = 'Add Vendor';
    document.getElementById('vendor_form_action').value = 'create_vendor';
    document.getElementById('vendor_id').value = '';
    
    document.getElementById('vnd_org_name').value = '';
    document.getElementById('vnd_primary_title').value = '';
    document.getElementById('vnd_primary_name').value = '';
    document.getElementById('vnd_primary_cc').value = '+91';
    document.getElementById('vnd_primary_mobile').value = '';
    document.getElementById('vnd_email_personal').value = '';
    document.getElementById('vnd_is_lab').checked = false;
    document.getElementById('vnd_is_active').checked = true;
    document.getElementById('vnd_special_instructions').value = '';
    document.getElementById('vnd_payment_terms').value = '';
    document.getElementById('vnd_notes').value = '';
    
    document.getElementById('vnd_b1_name').value = '';
    document.getElementById('vnd_b1_branch').value = '';
    document.getElementById('vnd_b1_acc').value = '';
    document.getElementById('vnd_b1_ifsc').value = '';
    document.getElementById('vnd_addr1').value = '';
    document.getElementById('vnd_addr2').value = '';
    document.getElementById('vnd_locality').value = '';
    document.getElementById('vnd_city').value = '';
    document.getElementById('vnd_pin_code').value = '';

    document.getElementById('vendorModal').classList.remove('d-none');
    document.getElementById('vnd_org_name').focus();
}

function closeVendorModal() {
    document.getElementById('vendorModal').classList.add('d-none');
}

function editVendor(item) {
    document.getElementById('vendorModalTitle').innerText = 'Edit Vendor';
    document.getElementById('vendor_form_action').value = 'edit_vendor';
    document.getElementById('vendor_id').value = item.id;

    document.getElementById('vnd_org_name').value = item.organization_name || '';
    document.getElementById('vnd_primary_title').value = item.primary_contact_title || '';
    document.getElementById('vnd_primary_name').value = item.primary_contact_name || '';
    document.getElementById('vnd_primary_cc').value = item.primary_country_code || '+91';
    document.getElementById('vnd_primary_mobile').value = item.primary_mobile || '';
    document.getElementById('vnd_email_personal').value = item.email_personal || '';
    document.getElementById('vnd_is_lab').checked = (item.is_lab == 1);
    document.getElementById('vnd_is_active').checked = (item.is_active == 1);
    document.getElementById('vnd_special_instructions').value = item.special_instructions || '';
    document.getElementById('vnd_payment_terms').value = item.payment_terms || '';
    document.getElementById('vnd_notes').value = item.notes || '';
    
    document.getElementById('vnd_b1_name').value = item.bank1_name || '';
    document.getElementById('vnd_b1_branch').value = item.bank1_branch || '';
    document.getElementById('vnd_b1_acc').value = item.bank1_account_no || '';
    document.getElementById('vnd_b1_ifsc').value = item.bank1_ifsc || '';
    document.getElementById('vnd_addr1').value = item.address_line1 || '';
    document.getElementById('vnd_addr2').value = item.address_line2 || '';
    document.getElementById('vnd_locality').value = item.locality || '';
    document.getElementById('vnd_city').value = item.city || '';
    document.getElementById('vnd_pin_code').value = item.pin_code || '';

    document.getElementById('vendorModal').classList.remove('d-none');
    document.getElementById('vnd_org_name').focus();
}

function deleteVendor(id, name) {
    if (confirm('Are you sure you want to delete vendor: "' + name + '"?')) {
        const formData = new FormData();
        formData.append('form_action', 'delete_vendor');
        formData.append('vendor_id', id);

        fetch('<?php echo BASE_URL; ?>/vendors/store.php', {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: formData
        })
        .then(res => res.json())
        .then(data => {
            if (data.status === 'success') {
                window.location.reload();
            } else {
                alert(data.message || 'Error deleting vendor');
            }
        })
        .catch(err => {
            console.error(err);
            alert('Something went wrong while deleting.');
        });
    }
}

document.getElementById('vendorForm').addEventListener('submit', function(e) {
    e.preventDefault();

    const saveBtn = this.querySelector('.btn-form-save');
    const originalText = saveBtn.innerText;
    saveBtn.innerText = 'SAVING...';
    saveBtn.disabled = true;

    const formData = new FormData(this);

    fetch('<?php echo BASE_URL; ?>/vendors/store.php', {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: formData
    })
    .then(res => res.json())
    .then(data => {
        saveBtn.innerText = originalText;
        saveBtn.disabled = false;

        if (data.status === 'success') {
            closeVendorModal();
            window.location.reload();
        } else {
            alert(data.message || 'Error saving vendor');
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
