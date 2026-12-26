<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\practice\staff\index.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

$pageTitle = "Staff List";

// Filters
$statusFilter = isset($_GET['status']) ? clean_input($conn, $_GET['status']) : 'Active';
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$perPage = list_per_page(10);
$offset = ($page - 1) * $perPage;

$whereSql = "WHERE role = 'Staff'";
if ($statusFilter === 'Active') {
    $whereSql .= " AND is_active = 1";
} elseif ($statusFilter === 'Inactive') {
    $whereSql .= " AND is_active = 0";
}

$countRes = mysqli_query($conn, "SELECT COUNT(*) AS total FROM doctors $whereSql");
$totalCount = mysqli_fetch_assoc($countRes)['total'] ?? 0;

$query = "SELECT * FROM doctors $whereSql ORDER BY id DESC LIMIT $offset, $perPage";
$res = mysqli_query($conn, $query);
$staffList = [];
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $staffList[] = $row;
    }
}
$count = $totalCount;
require_once __DIR__ . '/../../../../includes/pagination.php';
require_once __DIR__ . '/../../../../includes/header.php';
?>

<div class="operatory-page-container">
    <!-- Page Title -->
    <h4 class="operatory-title">Staff List</h4>

    <!-- Filter & Action Bar -->
    <div class="operatory-filter-bar">
        <!-- Left Filter: Status dropdown, View button, Reset button -->
        <form method="GET" action="<?php echo BASE_URL; ?>/staff" class="operatory-filter-left">
            <div class="operatory-status-wrap">
                <span class="outline-floating-label">Status</span>
                <select name="status" class="operatory-status-select no-search-select">
                    <option value="Active" <?php echo ($statusFilter === 'Active') ? 'selected' : ''; ?>>Active</option>
                    <option value="All" <?php echo ($statusFilter === 'All') ? 'selected' : ''; ?>>All</option>
                    <option value="Inactive" <?php echo ($statusFilter === 'Inactive') ? 'selected' : ''; ?>>Inactive</option>
                </select>
            </div>
            <button type="submit" class="btn-operatory-view">View</button>
            <a href="<?php echo BASE_URL; ?>/staff" class="btn-operatory-reset">Reset</a>
        </form>

        <!-- Right Action Buttons: + New, Excel icon, PDF icon, Print icon -->
        <div class="operatory-filter-right">
            <button type="button" class="btn-operatory-new" onclick="openStaffModal()">
                + New
            </button>
            <a href="<?php echo BASE_URL; ?>/staff/export.php?type=excel&status=<?php echo urlencode($statusFilter); ?>" class="export-icon-btn export-excel" title="Export Excel">
                <i class="fa-solid fa-file-excel"></i>
            </a>
            <a href="javascript:void(0);" onclick="downloadTableAsPDF('.staff-table-box', 'Staff_List.pdf', 'Staff List')" class="export-icon-btn export-pdf" title="Download PDF">
                <i class="fa-solid fa-file-pdf"></i>
            </a>
            <a href="javascript:void(0);" onclick="printTableAsPDF('.staff-table-box', 'Staff_List.pdf', 'Staff List')" class="export-icon-btn export-print" title="Print">
                <i class="fa-solid fa-print"></i>
            </a>
        </div>
    </div>

    <!-- Staff Table -->
    <div class="operatory-table-box printable-area staff-table-box table-responsive">
        <div class="print-only-title d-none">
            <h3>Roots Dental Clinic - Staff List</h3>
        </div>
        <table class="operatory-table treatment-table">
            <thead>
                <tr>
                    <th>TITLE</th>
                    <th>
                        NAME
                        <i class="fa-solid fa-arrow-down-up-across-line ms-1 text-secondary opacity-50"></i>
                        <i class="fa-solid fa-filter ms-1 text-secondary opacity-50"></i>
                    </th>
                    <th>
                        CONTACT NO.
                        <i class="fa-solid fa-filter ms-1 text-secondary opacity-50"></i>
                    </th>
                    <th>EMAIL ID (PERSONAL)</th>
                    <th>ROLE</th>
                    <th>ACTIVE</th>
                    <th class="no-print text-end" style="width: 45px;"></th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($staffList)): ?>
                    <?php foreach ($staffList as $item): ?>
                        <?php
                        $fullName = trim($item['first_name'] . ' ' . $item['middle_name'] . ' ' . $item['surname']);
                        ?>
                        <tr>
                            <td><?php echo htmlspecialchars($item['title'] ?? ''); ?></td>
                            <td><?php echo htmlspecialchars($fullName); ?></td>
                            <td><?php echo htmlspecialchars($item['mobile'] ?? ''); ?></td>
                            <td><?php echo htmlspecialchars($item['email_personal'] ?? ''); ?></td>
                            <td><?php echo htmlspecialchars($item['role'] ?? 'Staff'); ?></td>
                            <td>
                                <label class="ios-switch">
                                    <input type="checkbox" <?php echo !empty($item['is_active']) ? 'checked' : ''; ?> onchange="toggleRecordStatus('doctors', <?php echo $item['id']; ?>, this)">
                                    <span class="ios-slider"></span>
                                </label>
                            </td>
                            <td class="no-print text-end">
                                <div class="dropdown custom-kebab-menu">
                                    <button type="button" class="kebab-btn" data-bs-toggle="dropdown" aria-expanded="false">
                                        <i class="fa-solid fa-ellipsis-vertical"></i>
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end shadow-sm border py-1">
                                        <li>
                                            <a class="dropdown-item" href="javascript:void(0);" onclick='editStaff(<?php echo json_encode($item, JSON_HEX_APOS | JSON_HEX_QUOT); ?>)'>
                                                <i class="fa-solid fa-pen-to-square me-2 text-primary"></i> Edit
                                            </a>
                                        </li>
                                        <li>
                                            <a class="dropdown-item text-danger" href="javascript:void(0);" onclick="deleteStaff(<?php echo $item['id']; ?>, '<?php echo htmlspecialchars($fullName, ENT_QUOTES); ?>')">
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
                        <td colspan="7" class="text-center py-4 text-muted">No staff found.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <!-- Count Footer -->
    <div class="operatory-count-footer">
        Count: <?php echo $totalCount; ?>
    </div>

    <!-- Custom Modern Pagination -->
    <?php render_pagination($count, $page, $perPage, BASE_URL . '/staff', ['status' => $statusFilter]); ?>
</div>

<!-- ================= MODAL: ADD / EDIT STAFF (Exact Match of Doctor Modal Structure) ================= -->
<div id="staffModal" class="custom-modal-backdrop d-none">
    <div class="custom-modal-dialog category-modal-dialog" style="max-width: 900px; width: 95%;">
        <div class="modal-header-bestosys category-modal-header">
            <div class="d-flex align-items-center gap-2">
                <span class="series-logo-icon">𝒷</span>
                <h5 class="modal-title-text" id="staffModalTitle">Add Staff</h5>
            </div>
            <button type="button" class="modal-close-icon" onclick="closeStaffModal()"><i class="fa-solid fa-xmark"></i></button>
        </div>

        <!-- Top Navigation Tabs removed for Staff module as requested -->
        <form id="staffForm" class="series-modal-body doctor-modal-body" autocomplete="off">
            <input type="hidden" name="form_action" id="staff_form_action" value="create_staff">
            <input type="hidden" name="staff_id" id="staff_id" value="">
            <input type="hidden" name="role" value="Staff">

            <!-- TAB PANE: BASIC INFO -->
            <div id="pane_staff_basic">
                <!-- SECTION 1: Staff Profile & Basic Info -->
                <div class="row g-3 doctor-profile-section">
                    <!-- Left Avatar with Edit icon -->
                    <div class="col-md-2 text-center pt-2">
                        <div class="position-relative d-inline-block">
                            <div class="doctor-avatar-circle" id="staff_avatar_preview_wrap">
                                <i class="fa-solid fa-user-tie fa-3x text-primary opacity-75" id="staff_avatar_default_icon"></i>
                                <img src="" alt="Avatar" id="staff_avatar_img" class="d-none">
                            </div>
                            <label for="staff_avatar_input" class="doctor-avatar-edit-badge" title="Upload Photo">
                                <i class="fa-solid fa-pencil"></i>
                            </label>
                            <input type="file" name="avatar" id="staff_avatar_input" class="d-none" accept="image/jpeg,image/png,image/webp,image/gif" onchange="previewStaffAvatar(this)">
                        </div>
                    </div>

                    <!-- Right Form Fields -->
                    <div class="col-md-10">
                        <!-- Row 1: Title, Name*, Middle Names -->
                        <div class="row g-3 mb-3">
                            <div class="col-md-3">
                                <div class="outline-field-wrap mb-0">
                                    <span class="outline-floating-label">Title</span>
                                    <select name="title" id="staff_title" class="outline-select">
                                        <option value="Mr.">Mr.</option>
                                        <option value="Ms.">Ms.</option>
                                        <option value="Mrs.">Mrs.</option>
                                        <option value="Dr.">Dr.</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="outline-field-wrap mb-0">
                                    <span class="outline-floating-label">Name<span class="required-star">*</span></span>
                                    <input type="text" name="first_name" id="staff_first_name" class="outline-input" required placeholder="Name">
                                </div>
                            </div>
                            <div class="col-md-5">
                                <div class="outline-field-wrap mb-0">
                                    <input type="text" name="middle_name" id="staff_middle_name" class="outline-input" placeholder="Middle Names">
                                </div>
                            </div>
                        </div>

                        <!-- Row 2: Surname, Suffix, Short Name -->
                        <div class="row g-3 mb-3">
                            <div class="col-md-5">
                                <div class="outline-field-wrap mb-0">
                                    <input type="text" name="surname" id="staff_surname" class="outline-input" placeholder="Surname">
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="outline-field-wrap mb-0">
                                    <input type="text" name="suffix" id="staff_suffix" class="outline-input" placeholder="Suffix">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="outline-field-wrap mb-0">
                                    <input type="text" name="short_name" id="staff_short_name" class="outline-input" placeholder="Short Name">
                                </div>
                            </div>
                        </div>

                        <!-- Row 3: Gender* & Date of Birth -->
                        <div class="row g-3 mb-0">
                            <div class="col-md-6">
                                <div class="outline-field-wrap mb-0 p-2 border rounded">
                                    <span class="outline-floating-label">Gender<span class="required-star">*</span></span>
                                    <div class="d-flex align-items-center gap-3 mt-1">
                                        <label class="custom-radio-item mb-0"><input type="radio" name="gender" value="Male" id="staff_gender_male" checked> Male</label>
                                        <label class="custom-radio-item mb-0"><input type="radio" name="gender" value="Female" id="staff_gender_female"> Female</label>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="outline-field-wrap mb-0">
                                    <span class="outline-floating-label">Date of Birth</span>
                                    <input type="date" name="date_of_birth" id="staff_dob" class="outline-input">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- SECTION 2: Contacts -->
                <div class="series-form-row">
                    <div class="series-row-label">
                        <span>Contacts</span>
                    </div>
                    <div class="series-row-content">
                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <div class="input-group">
                                    <span class="input-group-text bg-white border-end-0 text-secondary">+91</span>
                                    <input type="text" name="mobile" id="staff_mobile" class="form-control border-start-0" required placeholder="Mobile*" maxlength="10" inputmode="numeric" oninput="this.value = this.value.replace(/\D/g, '').slice(0, 10);">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="input-group">
                                    <span class="input-group-text bg-white border-end-0 text-secondary">+91</span>
                                    <input type="text" name="second_mobile" id="staff_second_mobile" class="form-control border-start-0" placeholder="Second Mobile" maxlength="10" inputmode="numeric" oninput="this.value = this.value.replace(/\D/g, '').slice(0, 10);">
                                </div>
                            </div>
                        </div>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <div class="outline-field-wrap mb-0">
                                    <input type="email" name="email_personal" id="staff_email_personal" class="outline-input" placeholder="Email ID (Personal)">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="outline-field-wrap mb-0">
                                    <input type="email" name="email_work" id="staff_email_work" class="outline-input" placeholder="Email ID (Work)">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- SECTION 3: Notes -->
                <div class="series-form-row mb-0">
                    <div class="series-row-label">
                        <span>Notes</span>
                    </div>
                    <div class="series-row-content">
                        <div class="outline-field-wrap mb-3">
                            <textarea name="notes" id="staff_notes" class="outline-textarea category-notes-textarea" placeholder="Notes"></textarea>
                        </div>
                        <div>
                            <label class="custom-radio-item mb-0"><input type="checkbox" name="is_active" id="staff_is_active" value="1" checked> Active</label>
                        </div>
                    </div>
                </div>
            </div><!-- END PANE_STAFF_BASIC -->

            <!-- Bottom Actions: CANCEL and SAVE -->
            <div class="d-flex align-items-center justify-content-end gap-3 pt-3 border-top mt-4">
                <button type="button" class="btn-form-cancel" onclick="closeStaffModal()">CANCEL</button>
                <button type="submit" class="btn-form-save">SAVE</button>
            </div>
        </form>
    </div>
</div>

<script>
    // Reset Avatar Preview
    function resetStaffAvatar(avatarUrl = null) {
        const input = document.getElementById('staff_avatar_input');
        if (input) input.value = '';
        const defaultIcon = document.getElementById('staff_avatar_default_icon');
        const img = document.getElementById('staff_avatar_img');
        if (avatarUrl) {
            img.src = avatarUrl;
            img.classList.remove('d-none');
            defaultIcon.classList.add('d-none');
        } else {
            img.src = '';
            img.classList.add('d-none');
            defaultIcon.classList.remove('d-none');
        }
    }

    // Preview Avatar Image on File Selection
    function previewStaffAvatar(fileInput) {
        if (fileInput.files && fileInput.files[0]) {
            const file = fileInput.files[0];
            const reader = new FileReader();
            reader.onload = function(e) {
                const defaultIcon = document.getElementById('staff_avatar_default_icon');
                const img = document.getElementById('staff_avatar_img');
                img.src = e.target.result;
                img.classList.remove('d-none');
                defaultIcon.classList.add('d-none');
            };
            reader.readAsDataURL(file);
        }
    }

    // Modal open/close
    function openStaffModal() {
        document.getElementById('staffForm').reset();
        document.getElementById('staffModalTitle').innerText = 'Add Staff';
        document.getElementById('staff_form_action').value = 'create_staff';
        document.getElementById('staff_id').value = '';

        document.getElementById('staff_is_active').checked = true;
        resetStaffAvatar(null);
        document.getElementById('staffModal').classList.remove('d-none');
    }

    function closeStaffModal() {
        document.getElementById('staffModal').classList.add('d-none');
    }

    function editStaff(item) {
        document.getElementById('staffModalTitle').innerText = 'Edit Staff';
        document.getElementById('staff_form_action').value = 'update_staff';
        document.getElementById('staff_id').value = item.id;

        const setSelect = (id, val) => {
            const el = document.getElementById(id);
            if (el) {
                el.value = val;
                el.dispatchEvent(new Event('change', {
                    bubbles: true
                }));
            }
        };

        setSelect('staff_title', item.title || 'Mr.');
        document.getElementById('staff_first_name').value = item.first_name || '';
        document.getElementById('staff_middle_name').value = item.middle_name || '';
        document.getElementById('staff_surname').value = item.surname || '';
        document.getElementById('staff_suffix').value = item.suffix || '';
        document.getElementById('staff_short_name').value = item.short_name || '';

        if (item.gender === 'Female') document.getElementById('staff_gender_female').checked = true;
        else if (item.gender === 'Transgender') document.getElementById('staff_gender_trans').checked = true;
        else document.getElementById('staff_gender_male').checked = true;

        document.getElementById('staff_dob').value = item.date_of_birth || '';
        document.getElementById('staff_mobile').value = item.mobile || '';
        document.getElementById('staff_second_mobile').value = item.second_mobile || '';
        document.getElementById('staff_email_personal').value = item.email_personal || '';
        document.getElementById('staff_email_work').value = item.email_work || '';

        document.getElementById('staff_notes').value = item.notes || '';
        document.getElementById('staff_is_active').checked = (item.is_active == 1);

        // Load Avatar if present
        if (item.avatar) {
            resetStaffAvatar('<?php echo BASE_URL; ?>/' + item.avatar);
        } else {
            resetStaffAvatar(null);
        }

        document.getElementById('staffModal').classList.remove('d-none');
    }

    // AJAX Form Submission
    document.getElementById('staffForm').addEventListener('submit', function(e) {
        e.preventDefault();
        const saveBtn = this.querySelector('.btn-form-save');
        const originalText = saveBtn.innerText;
        saveBtn.innerText = 'SAVING...';
        saveBtn.disabled = true;

        const formData = new FormData(this);

        fetch('<?php echo BASE_URL; ?>/staff/store.php', {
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
                    closeStaffModal();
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
                showToast('Server error while saving staff!', 'error');
            });
    });

    // AJAX Delete Staff
    function deleteStaff(id, name) {
        if (!confirm(`Are you sure you want to delete staff member "${name}"?`)) {
            return;
        }

        const formData = new FormData();
        formData.append('form_action', 'delete_staff');
        formData.append('staff_id', id);

        fetch('<?php echo BASE_URL; ?>/staff/store.php', {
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
                    showToast(data.message || 'Failed to delete staff member!', 'error');
                }
            })
            .catch(err => {
                showToast('Server error while deleting staff member!', 'error');
            });
    }
</script>

<?php require_once __DIR__ . '/../../../../includes/footer.php'; ?>