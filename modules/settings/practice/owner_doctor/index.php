<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\practice\owner_doctor\index.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

$pageTitle = "Owner & Doctor List";

// Filters
$statusFilter = isset($_GET['status']) ? clean_input($conn, $_GET['status']) : 'Active';
$page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;
$perPage = list_per_page(10);
$offset = ($page - 1) * $perPage;

$whereSql = "WHERE role IN ('Owner', 'Doctor', 'Owner and Doctor', 'Owner & Doctor')";
if ($statusFilter === 'Active') {
    $whereSql .= " AND is_active = 1";
} elseif ($statusFilter === 'Inactive') {
    $whereSql .= " AND is_active = 0";
}

$countRes = mysqli_query($conn, "SELECT COUNT(*) AS total FROM doctors $whereSql");
$totalCount = mysqli_fetch_assoc($countRes)['total'] ?? 0;

$query = "SELECT * FROM doctors $whereSql ORDER BY id DESC LIMIT $offset, $perPage";
$res = mysqli_query($conn, $query);
$doctors = [];
if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $doctors[] = $row;
    }
}
$count = $totalCount;
require_once __DIR__ . '/../../../../includes/pagination.php';
require_once __DIR__ . '/../../../../includes/header.php';
?>

<div class="operatory-page-container">
    <!-- Page Title matching 1st screenshot -->
    <h4 class="operatory-title">Owner & Doctor List</h4>

    <!-- Filter & Action Bar matching 1st screenshot -->
    <div class="operatory-filter-bar">
        <!-- Left Filter: Status dropdown, View button, Reset button -->
        <form method="GET" action="<?php echo BASE_URL; ?>/owner-doctor" class="operatory-filter-left">
            <div class="operatory-status-wrap">
                <span class="outline-floating-label">Status</span>
                <select name="status" class="operatory-status-select no-search-select">
                    <option value="Active" <?php echo ($statusFilter === 'Active') ? 'selected' : ''; ?>>Active</option>
                    <option value="All" <?php echo ($statusFilter === 'All') ? 'selected' : ''; ?>>All</option>
                    <option value="Inactive" <?php echo ($statusFilter === 'Inactive') ? 'selected' : ''; ?>>Inactive</option>
                </select>
            </div>
            <button type="submit" class="btn-operatory-view">View</button>
            <a href="<?php echo BASE_URL; ?>/owner-doctor" class="btn-operatory-reset">Reset</a>
        </form>

        <!-- Right Action Buttons: + New, Excel icon, PDF icon, Print icon -->
        <div class="operatory-filter-right">
            <button type="button" class="btn-operatory-new" onclick="openDoctorModal()">
                + New
            </button>
            <a href="<?php echo BASE_URL; ?>/owner-doctor/export.php?type=excel&status=<?php echo urlencode($statusFilter); ?>" class="export-icon-btn export-excel" title="Export Excel">
                <i class="fa-solid fa-file-excel"></i>
            </a>
            <a href="javascript:void(0);" onclick="downloadTableAsPDF('.doctor-table-box', 'Owner_and_Doctor_List.pdf', 'Owner & Doctor List')" class="export-icon-btn export-pdf" title="Download PDF">
                <i class="fa-solid fa-file-pdf"></i>
            </a>
            <a href="javascript:void(0);" onclick="printTableAsPDF('.doctor-table-box', 'Owner_and_Doctor_List.pdf', 'Owner & Doctor List')" class="export-icon-btn export-print" title="Print">
                <i class="fa-solid fa-print"></i>
            </a>
        </div>
    </div>

    <!-- Doctor Table (Full Width matching Treatment module) -->
    <div class="operatory-table-box printable-area doctor-table-box table-responsive">
        <div class="print-only-title d-none">
            <h3>Roots Dental Clinic - Owner & Doctor List</h3>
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
                    <th>COLOR</th>
                    <th>ACTIVE</th>
                    <th class="no-print text-end" style="width: 45px;"></th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($doctors)): ?>
                    <?php foreach ($doctors as $item): ?>
                        <?php
                        $fullName = trim($item['first_name'] . ' ' . $item['middle_name'] . ' ' . $item['surname']);
                        $docColor = trim($item['color'] ?? '');
                        if (!preg_match('/^#[0-9a-fA-F]{3,8}$/', $docColor)) {
                            $docColor = '';
                        }
                        ?>
                        <tr>
                            <td><?php echo htmlspecialchars($item['title']); ?></td>
                            <td>
                                <span class="fw-semibold text-dark"><?php echo htmlspecialchars($fullName); ?></span>
                            </td>
                            <td><?php echo htmlspecialchars($item['mobile']); ?></td>
                            <td><?php echo htmlspecialchars($item['email_personal'] ?? '-'); ?></td>
                            <td>
                                <span class="fw-medium text-dark"><?php echo htmlspecialchars($item['role']); ?></span>
                            </td>
                            <td>
                                <?php if ($docColor !== ''): ?>
                                    <span class="d-inline-flex align-items-center gap-2">
                                        <span style="display:inline-block; width:18px; height:18px; border-radius:4px; border:1px solid #cbd5e1; background:<?php echo htmlspecialchars($docColor); ?>;"></span>
                                        <span class="small text-muted"><?php echo htmlspecialchars(strtoupper($docColor)); ?></span>
                                    </span>
                                <?php else: ?>
                                    <span class="text-muted">-</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <label class="ios-switch">
                                    <input type="checkbox" <?php echo !empty($item['is_active']) ? 'checked' : ''; ?> onchange="toggleRecordStatus('doctors', <?php echo $item['id']; ?>, this)">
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
                                            <a class="dropdown-item" href="javascript:void(0);" onclick='editDoctor(<?php echo json_encode($item, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP); ?>)'>
                                                <i class="fa-regular fa-pen-to-square me-2 text-primary"></i> Edit
                                            </a>
                                        </li>
                                        <li>
                                            <a class="dropdown-item text-danger" href="javascript:void(0);" onclick="deleteDoctor(<?php echo $item['id']; ?>, '<?php echo htmlspecialchars(addslashes($fullName)); ?>')">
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
                        <td colspan="8" class="text-center py-4 text-muted">No doctors found. Click "+ New" to add one.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>

        <!-- Table Pagination Footer -->
        <?php render_pagination($count, $page, $perPage, BASE_URL . '/owner-doctor', ['status' => $statusFilter]); ?>
    </div>
</div>

<!-- ================= MODAL: ADD / EDIT DOCTOR (Exact Match of Screenshots 2, 3, 4, 5, 6) ================= -->
<div id="doctorModal" class="custom-modal-backdrop d-none">
    <div class="custom-modal-dialog category-modal-dialog" style="max-width: 900px; width: 95%;">
        <div class="modal-header-bestosys category-modal-header">
            <div class="d-flex align-items-center gap-2">
                <span class="series-logo-icon">𝒷</span>
                <h5 class="modal-title-text" id="doctorModalTitle">Add Owner & Doctor</h5>
            </div>
            <button type="button" class="modal-close-icon" onclick="closeDoctorModal()"><i class="fa-solid fa-xmark"></i></button>
        </div>

        <!-- Top Navigation Tabs matching BestoSys screenshot: BASIC INFO, WORKING HOURS -->
        <div class="modal-nav-tabs-bestosys">
            <button type="button" class="modal-nav-tab-btn active" id="tab_btn_doc_basic" onclick="switchDocTab('basic')">BASIC INFO</button>
            <button type="button" class="modal-nav-tab-btn" id="tab_btn_doc_hours" onclick="switchDocTab('hours')">WORKING HOURS</button>
        </div>

        <form id="doctorForm" class="series-modal-body doctor-modal-body">
            <input type="hidden" name="form_action" id="doc_form_action" value="create_doctor">
            <input type="hidden" name="doctor_id" id="doc_doctor_id" value="">

            <!-- TAB PANE 1: BASIC INFO -->
            <div id="pane_doc_basic">
                <!-- SECTION 1: Doctor Profile & Basic Info (Screenshot 2) -->
                <div class="row g-3 doctor-profile-section">
                    <!-- Left Avatar with Edit icon -->
                    <div class="col-md-2 text-center pt-2">
                        <div class="position-relative d-inline-block">
                            <div class="doctor-avatar-circle" id="doc_avatar_preview_wrap">
                                <i class="fa-solid fa-user-doctor fa-3x text-primary opacity-75" id="doc_avatar_default_icon"></i>
                                <img src="" alt="Avatar" id="doc_avatar_img" class="d-none">
                            </div>
                            <label for="doc_avatar_input" class="doctor-avatar-edit-badge" title="Upload Photo">
                                <i class="fa-solid fa-pencil"></i>
                            </label>
                            <input type="file" name="avatar" id="doc_avatar_input" class="d-none" accept="image/jpeg,image/png,image/webp,image/gif" onchange="previewDoctorAvatar(this)">
                        </div>
                    </div>

                    <!-- Right Form Fields (Screenshot 2) -->
                    <div class="col-md-10">
                        <!-- Row 1: Title, Name*, Middle Names -->
                        <div class="row g-3 mb-3">
                            <div class="col-md-3">
                                <div class="outline-field-wrap mb-0">
                                    <span class="outline-floating-label">Title</span>
                                    <select name="title" id="doc_title" class="outline-select">
                                        <option value="Dr." selected>Dr.</option>
                                        <option value="Mr.">Mr.</option>
                                        <option value="Ms.">Ms.</option>
                                        <option value="Mrs.">Mrs.</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="outline-field-wrap mb-0">
                                    <span class="outline-floating-label">Name<span class="required-star">*</span></span>
                                    <input type="text" name="first_name" id="doc_first_name" class="outline-input" required placeholder="Name">
                                </div>
                            </div>
                            <div class="col-md-5">
                                <div class="outline-field-wrap mb-0">
                                    <input type="text" name="middle_name" id="doc_middle_name" class="outline-input" placeholder="Middle Names">
                                </div>
                            </div>
                        </div>

                        <!-- Row 2: Surname, Suffix, Short Name -->
                        <div class="row g-3 mb-3">
                            <div class="col-md-5">
                                <div class="outline-field-wrap mb-0">
                                    <input type="text" name="surname" id="doc_surname" class="outline-input" placeholder="Surname">
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="outline-field-wrap mb-0">
                                    <input type="text" name="suffix" id="doc_suffix" class="outline-input" placeholder="Suffix">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="outline-field-wrap mb-0">
                                    <input type="text" name="short_name" id="doc_short_name" class="outline-input" placeholder="Short Name">
                                </div>
                            </div>
                        </div>

                        <!-- Row 3: Gender* & Date of Birth -->
                        <div class="row g-3 mb-0">
                            <div class="col-md-6">
                                <div class="outline-field-wrap mb-0 p-2 border rounded">
                                    <span class="outline-floating-label">Gender<span class="required-star">*</span></span>
                                    <div class="d-flex align-items-center gap-3 mt-1">
                                        <label class="custom-radio-item mb-0"><input type="radio" name="gender" value="Male" id="doc_gender_male" checked> Male</label>
                                        <label class="custom-radio-item mb-0"><input type="radio" name="gender" value="Female" id="doc_gender_female"> Female</label>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="outline-field-wrap mb-0">
                                    <span class="outline-floating-label">Date of Birth</span>
                                    <input type="date" name="date_of_birth" id="doc_dob" class="outline-input">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- SECTION 2: Contacts (Screenshot 2) -->
                <div class="series-form-row">
                    <div class="series-row-label">
                        <span>Contacts</span>
                    </div>
                    <div class="series-row-content">
                        <div class="row g-3 mb-3">
                            <div class="col-md-6">
                                <div class="input-group">
                                    <span class="input-group-text bg-white border-end-0 text-secondary">+91</span>
                                    <input type="text" name="mobile" id="doc_mobile" class="form-control border-start-0" required placeholder="Mobile*" maxlength="10" inputmode="numeric" oninput="this.value = this.value.replace(/\D/g, '').slice(0, 10);">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="input-group">
                                    <span class="input-group-text bg-white border-end-0 text-secondary">+91</span>
                                    <input type="text" name="second_mobile" id="doc_second_mobile" class="form-control border-start-0" placeholder="Second Mobile" maxlength="10" inputmode="numeric" oninput="this.value = this.value.replace(/\D/g, '').slice(0, 10);">
                                </div>
                            </div>
                        </div>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <div class="outline-field-wrap mb-0">
                                    <input type="email" name="email_personal" id="doc_email_personal" class="outline-input" placeholder="Email ID (Personal)">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="outline-field-wrap mb-0">
                                    <input type="email" name="email_work" id="doc_email_work" class="outline-input" placeholder="Email ID (Work)">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- SECTION 3: Role (Dynamic Checkboxes based on Screenshots 1, 2, 3, 4) -->
                <div class="series-form-row">
                    <div class="series-row-label">
                        <span>Role</span>
                    </div>
                    <div class="series-row-content">
                        <div class="row g-3 align-items-center mb-3">
                            <div class="col-md-6">
                                <div class="outline-field-wrap mb-0">
                                    <span class="outline-floating-label">Role<span class="required-star">*</span></span>
                                    <select name="role" id="doc_role" class="outline-select" onchange="onRoleChange(this.value)">
                                        <option value="Owner">Owner</option>
                                        <option value="Doctor" selected>Doctor</option>
                                        <option value="Owner and Doctor">Owner and Doctor</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6 d-flex align-items-center gap-2">
                                <label for="doc_color" class="small text-muted mb-0">Color:</label>
                                <input type="color" name="color" id="doc_color" value="#09094E" class="form-control form-control-color form-control-sm">
                            </div>

                        </div>
                    </div>
                </div>

                <!-- SECTION 4: Login (Enable Login Toggle & Password Field) -->
                <div class="series-form-row">
                    <div class="series-row-label">
                        <span>Login</span>
                    </div>
                    <div class="series-row-content">
                        <div class="d-flex align-items-center gap-5 pt-1">
                            <div class="form-check form-switch d-flex align-items-center gap-2 ps-0 mb-0">
                                <label class="form-check-label text-dark me-2" for="doc_enable_login">Enable Login</label>
                                <input class="form-check-input ms-0" type="checkbox" name="enable_login" id="doc_enable_login" value="1" onchange="toggleLoginPassword(this.checked)">
                            </div>
                        </div>

                        <!-- Password field shown dynamically when Enable Login is checked -->
                        <div class="row g-3 mt-1 d-none" id="wrap_login_password">
                            <div class="col-md-6">
                                <div class="outline-field-wrap mb-0">
                                    <span class="outline-floating-label">Password<span class="required-star">*</span></span>
                                    <input type="password" name="password" id="doc_password" class="outline-input" placeholder="Enter Login Password" autocomplete="new-password">
                                </div>
                                <small class="text-muted font-size-75 ps-1" id="doc_pwd_hint">This password will allow the doctor to log in with their personal email.</small>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- SECTION 5: Registration (Screenshot 2) -->
                <div class="series-form-row">
                    <div class="series-row-label">
                        <span>Registration</span>
                    </div>
                    <div class="series-row-content">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <div class="outline-field-wrap mb-0">
                                    <input type="text" name="regn_no" id="doc_regn_no" class="outline-input" placeholder="Regn No.">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="outline-field-wrap mb-0">
                                    <input type="text" name="regn_authority" id="doc_regn_authority" class="outline-input" placeholder="Regn Authority">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- SECTION 6: Qualification (Screenshot 2 & 3) -->
                <div class="series-form-row">
                    <div class="series-row-label">
                        <span>Qualification</span>
                    </div>
                    <div class="series-row-content">
                        <div class="row g-3">
                            <div class="col-md-5">
                                <div class="outline-field-wrap mb-0">
                                    <input type="text" name="qualification" id="doc_qualification" class="outline-input" placeholder="Qualification">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="outline-field-wrap mb-0">
                                    <input type="text" name="speciality" id="doc_speciality" class="outline-input" placeholder="Speciality">
                                </div>
                            </div>
                            <div class="col-md-3">
                                <div class="outline-field-wrap mb-0">
                                    <input type="text" name="experience_yrs" id="doc_experience_yrs" class="outline-input" placeholder="Experience (Yrs)">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- SECTION 7: Description (Screenshot 3) -->
                <div class="series-form-row">
                    <div class="series-row-label">
                        <span>Description</span>
                    </div>
                    <div class="series-row-content">
                        <div class="outline-field-wrap mb-0">
                            <textarea name="self_description" id="doc_self_description" class="outline-textarea category-notes-textarea" placeholder="Self Description"></textarea>
                        </div>
                    </div>
                </div>

                <!-- SECTION 8: Notes & Active (Screenshot 3) -->
                <div class="series-form-row mb-0">
                    <div class="series-row-label">
                        <span>Notes</span>
                    </div>
                    <div class="series-row-content">
                        <div class="outline-field-wrap mb-3">
                            <textarea name="notes" id="doc_notes" class="outline-textarea category-notes-textarea" placeholder="Notes"></textarea>
                        </div>
                        <div>
                            <label class="custom-radio-item mb-0"><input type="checkbox" name="is_active" id="doc_is_active" value="1" checked> Active</label>
                        </div>
                    </div>
                </div>
            </div><!-- END PANE_DOC_BASIC -->

            <!-- TAB PANE 2: WORKING HOURS -->
            <div id="pane_doc_hours" class="d-none">
                <div class="working-hours-card">
                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <div>
                            <h6 class="fw-bold mb-1 text-dark">Weekly Consultation & Working Schedule</h6>
                            <p class="text-muted small mb-0">Define specific daily shift hours and off days for this doctor.</p>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="applyDefaultDocHours()">
                            <i class="fa-solid fa-rotate-left me-1"></i> Reset to Default (Mon-Sat 9-1, 5-8)
                        </button>
                    </div>

                    <div class="table-responsive">
                        <table class="working-hours-table">
                            <thead>
                                <tr>
                                    <th>Day of Week</th>
                                    <th>Status</th>
                                    <th>Morning Shift</th>
                                    <th>Evening Shift</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $daysList = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
                                foreach ($daysList as $day):
                                    $isSun = ($day === 'Sunday');
                                ?>
                                    <tr>
                                        <td>
                                            <span class="hours-day-badge"><?php echo $day; ?></span>
                                        </td>
                                        <td>
                                            <label class="hours-status-toggle">
                                                <input type="checkbox" name="hours[<?php echo $day; ?>][is_working]" id="doc_wh_working_<?php echo $day; ?>" value="1" <?php echo !$isSun ? 'checked' : ''; ?> onchange="toggleDayRow('<?php echo $day; ?>', this.checked)">
                                                <span class="small fw-semibold" id="doc_wh_label_<?php echo $day; ?>"><?php echo !$isSun ? 'Working' : 'Off Day'; ?></span>
                                            </label>
                                        </td>
                                        <td>
                                            <div class="d-flex align-items-center" id="doc_wh_shift1_wrap_<?php echo $day; ?>">
                                                <input type="time" name="hours[<?php echo $day; ?>][start_time]" id="doc_wh_start1_<?php echo $day; ?>" class="hours-time-input" value="09:00" <?php echo $isSun ? 'disabled' : ''; ?>>
                                                <span class="hours-time-sep">to</span>
                                                <input type="time" name="hours[<?php echo $day; ?>][end_time]" id="doc_wh_end1_<?php echo $day; ?>" class="hours-time-input" value="13:00" <?php echo $isSun ? 'disabled' : ''; ?>>
                                            </div>
                                        </td>
                                        <td>
                                            <div class="d-flex align-items-center" id="doc_wh_shift2_wrap_<?php echo $day; ?>">
                                                <input type="time" name="hours[<?php echo $day; ?>][start_time_2]" id="doc_wh_start2_<?php echo $day; ?>" class="hours-time-input" value="17:00" <?php echo $isSun ? 'disabled' : ''; ?>>
                                                <span class="hours-time-sep">to</span>
                                                <input type="time" name="hours[<?php echo $day; ?>][end_time_2]" id="doc_wh_end2_<?php echo $day; ?>" class="hours-time-input" value="20:00" <?php echo $isSun ? 'disabled' : ''; ?>>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div><!-- END PANE_DOC_HOURS -->

            <!-- Bottom Actions: CANCEL and SAVE (Screenshot 3) -->
            <div class="d-flex align-items-center justify-content-end gap-3 pt-3 border-top mt-4">
                <button type="button" class="btn-form-cancel" onclick="closeDoctorModal()">CANCEL</button>
                <button type="submit" class="btn-form-save">SAVE</button>
            </div>
        </form>
    </div>
</div>

<div id="doctorPermissionsModal" class="custom-modal-backdrop d-none">
    <div class="custom-modal-dialog doctor-permissions-dialog">
        <div class="modal-header-bestosys">
            <div class="modal-header-left">
                <i class="fa-solid fa-shield-halved modal-bestosys-icon"></i>
                <div>
                    <h5 class="modal-title-text mb-0">Doctor Permissions</h5>
                    <div class="small text-muted" id="doctorPermissionsName"></div>
                </div>
            </div>
            <button type="button" class="modal-close-icon" onclick="closeDoctorPermissionsModal()" aria-label="Close"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <form id="doctorPermissionsForm" onsubmit="saveDoctorPermissions(event)">
            <input type="hidden" name="form_action" value="save_permissions">
            <input type="hidden" name="doctor_id" id="doctorPermissionsId" value="">
            <fieldset id="doctorPermissionsFields" class="border-0 p-0 m-0">
                <div id="doctorPermissionsAccessPane">
                    <div class="access-header-bar">
                        <span class="access-title-main">Detailed Access</span>
                        <div class="access-copy-wrap">
                            <select class="access-copy-select" onchange="copyAccessFrom(this.value, 'docperm')">
                                <option value="">Select Copy Access from</option>
                                <option value="all_same_day">All Same Day (Standard Doctor)</option>
                                <option value="all_any_day">All Any Day (Full Access/Owner)</option>
                                <option value="all_no_access">All No Access</option>
                            </select>
                        </div>
                    </div>
                    <div class="access-notice-bar">
                        This user will have following access for Centres for which Patient menu access is given
                    </div>
                    <div class="table-responsive">
                        <table class="access-table-custom">
                            <thead>
                                <tr>
                                    <th></th>
                                    <th>Allow Entry</th>
                                    <th>Allow View</th>
                                    <th>Allow Edit</th>
                                    <th>Allow Delete</th>
                                    <th>View Report</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $accessModules = [
                                    'Patient' => true,
                                    'Appointment' => false,
                                    'Treatment & Package (Settings)' => false,
                                    'Clinical Notes' => false,
                                    'Treatment Plan & Done' => false,
                                    'Prescription & Instruction' => false,
                                    'Receipt & Payment' => false,
                                ];
                                $accessLevels = ['No Access', 'Same Day', 'Same Day +', 'Any Day'];
                                $entryLevels = ['No Access', 'Access'];
                                foreach ($accessModules as $mKey => $hasViewAccess):
                                    $slug = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '_', $mKey));
                                ?>
                                    <tr>
                                        <td class="module-name-cell"><?php echo htmlspecialchars($mKey); ?></td>
                                        <td>
                                            <select name="perm[<?php echo $slug; ?>][entry]" id="perm_<?php echo $slug; ?>_entry" class="access-select-custom">
                                                <?php foreach ($entryLevels as $el): ?>
                                                    <option value="<?php echo $el; ?>" <?php echo ($el === 'Access') ? 'selected' : ''; ?>><?php echo $el; ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                        </td>
                                        <td>
                                            <?php if ($hasViewAccess): ?>
                                                <select name="perm[<?php echo $slug; ?>][view]" id="perm_<?php echo $slug; ?>_view" class="access-select-custom">
                                                    <?php foreach ($entryLevels as $el): ?>
                                                        <option value="<?php echo $el; ?>" <?php echo ($el === 'Access') ? 'selected' : ''; ?>><?php echo $el; ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            <?php else: ?>
                                                <span class="text-muted">-</span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <div class="access-field-combo">
                                                <select name="perm[<?php echo $slug; ?>][edit]" id="perm_<?php echo $slug; ?>_edit" class="access-select-custom" onchange="toggleDaysBox(this, 'wrap_days_<?php echo $slug; ?>_edit')">
                                                    <?php foreach ($accessLevels as $al): ?>
                                                        <option value="<?php echo $al; ?>" <?php echo ($al === 'Same Day') ? 'selected' : ''; ?>><?php echo $al; ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <div class="access-days-input-wrap d-none" id="wrap_days_<?php echo $slug; ?>_edit">
                                                    <span class="access-days-label">Day</span>
                                                    <input type="number" min="1" max="365" name="perm[<?php echo $slug; ?>][edit_days]" id="days_<?php echo $slug; ?>_edit" value="1" class="access-days-input">
                                                </div>
                                            </div>
                                            <label class="access-sub-checkbox-wrap">
                                                <input type="checkbox" name="perm[<?php echo $slug; ?>][edit_others]" id="perm_<?php echo $slug; ?>_edit_others" value="1"> Edit Data Entered by others
                                            </label>
                                        </td>
                                        <td>
                                            <div class="access-field-combo">
                                                <select name="perm[<?php echo $slug; ?>][delete]" id="perm_<?php echo $slug; ?>_delete" class="access-select-custom" onchange="toggleDaysBox(this, 'wrap_days_<?php echo $slug; ?>_delete')">
                                                    <?php foreach ($accessLevels as $al): ?>
                                                        <option value="<?php echo $al; ?>" <?php echo ($al === 'Same Day') ? 'selected' : ''; ?>><?php echo $al; ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <div class="access-days-input-wrap d-none" id="wrap_days_<?php echo $slug; ?>_delete">
                                                    <span class="access-days-label">Day</span>
                                                    <input type="number" min="1" max="365" name="perm[<?php echo $slug; ?>][delete_days]" id="days_<?php echo $slug; ?>_delete" value="1" class="access-days-input">
                                                </div>
                                            </div>
                                            <label class="access-sub-checkbox-wrap">
                                                <input type="checkbox" name="perm[<?php echo $slug; ?>][delete_others]" id="perm_<?php echo $slug; ?>_delete_others" value="1"> Delete Data Entered by others
                                            </label>
                                        </td>
                                        <td>
                                            <div class="access-field-combo">
                                                <select name="perm[<?php echo $slug; ?>][report]" id="perm_<?php echo $slug; ?>_report" class="access-select-custom" onchange="toggleDaysBox(this, 'wrap_days_<?php echo $slug; ?>_report')">
                                                    <?php foreach ($accessLevels as $al): ?>
                                                        <option value="<?php echo $al; ?>" <?php echo ($al === 'Same Day') ? 'selected' : ''; ?>><?php echo $al; ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <div class="access-days-input-wrap d-none" id="wrap_days_<?php echo $slug; ?>_report">
                                                    <span class="access-days-label">Day</span>
                                                    <input type="number" min="1" max="365" name="perm[<?php echo $slug; ?>][report_days]" id="days_<?php echo $slug; ?>_report" value="1" class="access-days-input">
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </fieldset>
            <div class="d-flex align-items-center justify-content-end gap-3 pt-3">
                <button type="button" class="btn-form-cancel" onclick="closeDoctorPermissionsModal()">CANCEL</button>
                <button type="submit" class="btn-form-save" id="btnSaveDoctorPermissions">SAVE</button>
            </div>
        </form>
    </div>
</div>

<script>
    // Switch Modal Tabs (BASIC INFO, WORKING HOURS)
    function switchDocTab(tabName) {
        ['basic', 'hours'].forEach(t => {
            const btn = document.getElementById('tab_btn_doc_' + t);
            const pane = document.getElementById('pane_doc_' + t);
            if (btn) btn.classList.remove('active');
            if (pane) pane.classList.add('d-none');
        });

        const activeBtn = document.getElementById('tab_btn_doc_' + tabName);
        const activePane = document.getElementById('pane_doc_' + tabName);
        if (activeBtn) activeBtn.classList.add('active');
        if (activePane) activePane.classList.remove('d-none');
    }

    // Toggle working hours inputs for a specific day
    function toggleDayRow(day, isWorking) {
        const lbl = document.getElementById('doc_wh_label_' + day);
        if (lbl) lbl.innerText = isWorking ? 'Working' : 'Off Day';

        ['start1', 'end1', 'start2', 'end2'].forEach(key => {
            const inp = document.getElementById('doc_wh_' + key + '_' + day);
            if (inp) inp.disabled = !isWorking;
        });
    }

    // Reset doctor working hours to default
    function applyDefaultDocHours() {
        const days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
        days.forEach(day => {
            const isSun = (day === 'Sunday');
            const chk = document.getElementById('doc_wh_working_' + day);
            if (chk) {
                chk.checked = !isSun;
                toggleDayRow(day, !isSun);
            }
            const s1 = document.getElementById('doc_wh_start1_' + day);
            const e1 = document.getElementById('doc_wh_end1_' + day);
            const s2 = document.getElementById('doc_wh_start2_' + day);
            const e2 = document.getElementById('doc_wh_end2_' + day);
            if (s1) s1.value = '09:00';
            if (e1) e1.value = '13:00';
            if (s2) s2.value = '17:00';
            if (e2) e2.value = '20:00';
        });
    }

    // Toggle Days Textbox for Same Day +
    function toggleDaysBox(selectEl, wrapId) {
        const wrap = document.getElementById(wrapId);
        if (!wrap) return;
        if (selectEl.value === 'Same Day +') {
            wrap.classList.remove('d-none');
        } else {
            wrap.classList.add('d-none');
        }
    }

    // Copy Access Preset Helper
    function copyAccessFrom(preset, prefix) {
        if (!preset) return;
        const valMap = {
            'all_same_day': 'Same Day',
            'all_any_day': 'Any Day',
            'all_no_access': 'No Access'
        };
        const targetVal = valMap[preset];
        if (!targetVal) return;

        const accessPane = prefix === 'docperm' ? '#doctorPermissionsAccessPane' : '#pane_' + prefix + '_access';
        document.querySelectorAll(accessPane + ' select.access-select-custom').forEach(sel => {
            // Entry and View use Access or No Access.
            if (sel.id && (sel.id.endsWith('_entry') || sel.id.endsWith('_view'))) {
                sel.value = (preset === 'all_no_access') ? 'No Access' : 'Access';
            } else {
                sel.value = targetVal;
            }
            sel.dispatchEvent(new Event('change', {
                bubbles: true
            }));
        });
    }

    // Dynamic Role-based Checkbox Visibility (Matching User's 4 Screenshots)
    function onRoleChange(role) {
        const wrapConsultant = document.getElementById('wrap_consultant');
        const wrapOrtho = document.getElementById('wrap_orthodontist');
        const wrapAllowCharges = document.getElementById('wrap_allow_charges');
        const consultantEl = document.getElementById('doc_is_consultant');
        if (!wrapConsultant || !wrapOrtho || !wrapAllowCharges || !consultantEl) return;
        const isConsultantChecked = consultantEl.checked;

        if (role === 'Owner') {
            wrapConsultant.classList.add('d-none');
            wrapOrtho.classList.add('d-none');
            wrapAllowCharges.classList.add('d-none');
        } else if (role === 'Doctor') {
            wrapConsultant.classList.remove('d-none');
            wrapOrtho.classList.remove('d-none');
            // Only show if Consultant is checked
            if (isConsultantChecked) {
                wrapAllowCharges.classList.remove('d-none');
            } else {
                wrapAllowCharges.classList.add('d-none');
            }
        } else if (role === 'Owner and Doctor') {
            wrapConsultant.classList.remove('d-none');
            wrapOrtho.classList.remove('d-none');
            wrapAllowCharges.classList.add('d-none');
        } else if (role === 'Staff') {
            wrapConsultant.classList.add('d-none');
            wrapOrtho.classList.add('d-none');
            wrapAllowCharges.classList.add('d-none');
        }
    }

    // When Consultant checkbox is toggled
    function onConsultantChange(isChecked) {
        const role = document.getElementById('doc_role').value;
        const wrapAllowCharges = document.getElementById('wrap_allow_charges');
        if (role === 'Doctor' && isChecked) {
            wrapAllowCharges.classList.remove('d-none');
        } else {
            wrapAllowCharges.classList.add('d-none');
            const allowChargesEl = document.getElementById('doc_allow_other_charges');
            if (allowChargesEl) allowChargesEl.checked = false;
        }
    }

    // Toggle Login Password field visibility
    function toggleLoginPassword(isEnable) {
        const wrap = document.getElementById('wrap_login_password');
        const pwdInput = document.getElementById('doc_password');
        if (isEnable) {
            wrap.classList.remove('d-none');
        } else {
            wrap.classList.add('d-none');
            pwdInput.value = '';
        }
    }

    // Toggle Login Password field visibility
    function toggleLoginPassword(isEnable) {
        const wrap = document.getElementById('wrap_login_password');
        const pwdInput = document.getElementById('doc_password');
        if (isEnable) {
            wrap.classList.remove('d-none');
        } else {
            wrap.classList.add('d-none');
            pwdInput.value = '';
        }
    }

    // Reset Avatar Preview
    function resetDoctorAvatar(avatarUrl = null) {
        const input = document.getElementById('doc_avatar_input');
        if (input) input.value = '';
        const defaultIcon = document.getElementById('doc_avatar_default_icon');
        const img = document.getElementById('doc_avatar_img');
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
    function previewDoctorAvatar(fileInput) {
        if (fileInput.files && fileInput.files[0]) {
            const file = fileInput.files[0];
            const reader = new FileReader();
            reader.onload = function(e) {
                const defaultIcon = document.getElementById('doc_avatar_default_icon');
                const img = document.getElementById('doc_avatar_img');
                img.src = e.target.result;
                img.classList.remove('d-none');
                defaultIcon.classList.add('d-none');
            };
            reader.readAsDataURL(file);
        }
    }

    function openDoctorModal() {
        document.getElementById('doctorModalTitle').innerText = 'Add Owner & Doctor';
        document.getElementById('doc_form_action').value = 'create_doctor';
        document.getElementById('doc_doctor_id').value = '';

        // Reset all fields
        const selects = ['doc_title', 'doc_role'];
        selects.forEach(id => {
            const sel = document.getElementById(id);
            if (sel) {
                sel.selectedIndex = 0;
                sel.dispatchEvent(new Event('change', {
                    bubbles: true
                }));
            }
        });

        onRoleChange('Owner');

        document.getElementById('doc_first_name').value = '';
        document.getElementById('doc_middle_name').value = '';
        document.getElementById('doc_surname').value = '';
        document.getElementById('doc_suffix').value = '';
        document.getElementById('doc_short_name').value = '';
        document.getElementById('doc_gender_male').checked = true;
        document.getElementById('doc_dob').value = '';
        document.getElementById('doc_mobile').value = '';
        document.getElementById('doc_second_mobile').value = '';
        document.getElementById('doc_email_personal').value = '';
        document.getElementById('doc_email_work').value = '';

        const cEl = document.getElementById('doc_is_consultant');
        const oEl = document.getElementById('doc_is_orthodontist');
        const aEl = document.getElementById('doc_allow_other_charges');
        if (cEl) cEl.checked = false;
        if (oEl) oEl.checked = false;
        if (aEl) aEl.checked = false;
        const colorEl = document.getElementById('doc_color');
        if (colorEl) colorEl.value = '#09094E';

        document.getElementById('doc_enable_login').checked = false;
        document.getElementById('doc_password').value = '';
        document.getElementById('doc_password').required = false;
        document.getElementById('doc_pwd_hint').innerText = 'This password will allow the doctor to log in with their personal email.';
        toggleLoginPassword(false);

        document.getElementById('doc_regn_no').value = '';
        document.getElementById('doc_regn_authority').value = '';
        document.getElementById('doc_qualification').value = '';
        document.getElementById('doc_speciality').value = '';
        document.getElementById('doc_experience_yrs').value = '';
        document.getElementById('doc_self_description').value = '';

        document.getElementById('doc_notes').value = '';
        document.getElementById('doc_is_active').checked = true;

        // Reset Avatar
        resetDoctorAvatar(null);

        // Reset tab to BASIC INFO
        switchDocTab('basic');

        // Reset Working Hours to Default
        applyDefaultDocHours();

        document.getElementById('doctorModal').classList.remove('d-none');
    }

    function closeDoctorModal() {
        document.getElementById('doctorModal').classList.add('d-none');
    }

    const doctorPermissionModules = [{
            slug: 'patient',
            label: 'Patient'
        },
        {
            slug: 'appointment',
            label: 'Appointment'
        },
        {
            slug: 'treatment_package_settings',
            label: 'Treatment & Package (Settings)'
        },
        {
            slug: 'clinical_notes',
            label: 'Clinical Notes'
        },
        {
            slug: 'treatment_plan_done',
            label: 'Treatment Plan & Done'
        },
        {
            slug: 'prescription_instruction',
            label: 'Prescription & Instruction'
        },
        {
            slug: 'receipt_payment',
            label: 'Receipt & Payment'
        }
    ];

    function closeDoctorPermissionsModal() {
        document.getElementById('doctorPermissionsModal').classList.add('d-none');
    }

    function viewDoctorPermissions(doctorId, doctorName) {
        const modal = document.getElementById('doctorPermissionsModal');
        const form = document.getElementById('doctorPermissionsForm');
        const fields = document.getElementById('doctorPermissionsFields');
        const saveButton = document.getElementById('btnSaveDoctorPermissions');
        form.reset();
        document.getElementById('doctorPermissionsId').value = doctorId;
        document.getElementById('doctorPermissionsName').textContent = doctorName;
        copyAccessFrom('all_same_day', 'docperm');
        fields.disabled = true;
        saveButton.disabled = true;
        modal.classList.remove('d-none');

        fetch('<?php echo BASE_URL; ?>/owner-doctor/store.php', {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: new URLSearchParams({
                    form_action: 'get_permissions',
                    user_type: 'doctor',
                    entity_id: doctorId
                })
            })
            .then(response => {
                if (!response.ok) throw new Error('Unable to load permissions.');
                return response.json();
            })
            .then(data => {
                if (!data || data.status !== 'success') {
                    throw new Error(data?.message || 'Unable to load permissions.');
                }
                populateDoctorPermissions(data.permissions || {});
                fields.disabled = false;
                saveButton.disabled = false;
            })
            .catch(error => {
                showToast(error.message || 'Unable to load permissions.', 'error');
            });
    }

    function populateDoctorPermissions(permissions) {
        doctorPermissionModules.forEach(module => {
            const rule = permissions[module.slug];
            if (!rule) return;

            const setLevel = (field, valueKey, daysKey) => {
                const select = document.getElementById(`perm_${module.slug}_${field}`);
                if (!select || !rule[valueKey]) return;
                select.value = rule[valueKey];
                if (daysKey) {
                    const daysInput = document.getElementById(`days_${module.slug}_${field}`);
                    if (daysInput && rule[daysKey]) daysInput.value = rule[daysKey];
                    toggleDaysBox(select, `wrap_days_${module.slug}_${field}`);
                }
            };

            setLevel('entry', 'allow_entry');
            setLevel('view', 'allow_view');
            setLevel('edit', 'allow_edit', 'edit_days');
            setLevel('delete', 'allow_delete', 'delete_days');
            setLevel('report', 'view_report', 'report_days');

            const editOthers = document.getElementById(`perm_${module.slug}_edit_others`);
            const deleteOthers = document.getElementById(`perm_${module.slug}_delete_others`);
            if (editOthers) editOthers.checked = rule.edit_others == 1;
            if (deleteOthers) deleteOthers.checked = rule.delete_others == 1;
        });
    }

    function saveDoctorPermissions(event) {
        event.preventDefault();
        const form = document.getElementById('doctorPermissionsForm');
        const fields = document.getElementById('doctorPermissionsFields');
        const saveButton = document.getElementById('btnSaveDoctorPermissions');
        saveButton.disabled = true;
        fields.disabled = true;

        fetch('<?php echo BASE_URL; ?>/owner-doctor/store.php', {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: new FormData(form)
            })
            .then(response => {
                if (!response.ok) throw new Error('Unable to save permissions.');
                return response.json();
            })
            .then(data => {
                if (!data || data.status !== 'success') {
                    throw new Error(data?.message || 'Unable to save permissions.');
                }
                showToast(data.message || 'Permissions saved successfully.', 'success');
                closeDoctorPermissionsModal();
            })
            .catch(error => {
                showToast(error.message || 'Unable to save permissions.', 'error');
            })
            .finally(() => {
                saveButton.disabled = false;
                fields.disabled = false;
            });
    }

    function editDoctor(item) {
        document.getElementById('doctorModalTitle').innerText = 'Edit Owner & Doctor';
        document.getElementById('doc_form_action').value = 'update_doctor';
        document.getElementById('doc_doctor_id').value = item.id;

        // Set select values and trigger change for searchable select support
        const setSelect = (id, val) => {
            const el = document.getElementById(id);
            if (el) {
                el.value = val;
                el.dispatchEvent(new Event('change', {
                    bubbles: true
                }));
            }
        };

        setSelect('doc_title', item.title || 'Dr.');
        document.getElementById('doc_first_name').value = item.first_name || '';
        document.getElementById('doc_middle_name').value = item.middle_name || '';
        document.getElementById('doc_surname').value = item.surname || '';
        document.getElementById('doc_suffix').value = item.suffix || '';
        document.getElementById('doc_short_name').value = item.short_name || '';

        if (item.gender === 'Female') document.getElementById('doc_gender_female').checked = true;
        else if (item.gender === 'Transgender') document.getElementById('doc_gender_trans').checked = true;
        else document.getElementById('doc_gender_male').checked = true;

        document.getElementById('doc_dob').value = item.date_of_birth || '';
        document.getElementById('doc_mobile').value = item.mobile || '';
        document.getElementById('doc_second_mobile').value = item.second_mobile || '';
        document.getElementById('doc_email_personal').value = item.email_personal || '';
        document.getElementById('doc_email_work').value = item.email_work || '';

        const currentRole = item.role || 'Doctor';
        setSelect('doc_role', currentRole);
        onRoleChange(currentRole);

        const cEl = document.getElementById('doc_is_consultant');
        const oEl = document.getElementById('doc_is_orthodontist');
        const aEl = document.getElementById('doc_allow_other_charges');
        if (cEl) cEl.checked = (item.is_consultant == 1);
        if (oEl) oEl.checked = (item.is_orthodontist == 1);
        if (aEl) aEl.checked = (item.allow_other_charges == 1);
        const colorEl = document.getElementById('doc_color');
        if (colorEl) colorEl.value = item.color || '#09094E';

        const hasLogin = (item.enable_login == 1);
        document.getElementById('doc_enable_login').checked = hasLogin;
        document.getElementById('doc_password').value = '';
        document.getElementById('doc_password').required = false;
        document.getElementById('doc_pwd_hint').innerText = hasLogin ? 'Leave blank to keep current password, or enter new password to update.' : 'This password will allow the doctor to log in with their personal email.';
        toggleLoginPassword(hasLogin);

        document.getElementById('doc_regn_no').value = item.regn_no || '';
        document.getElementById('doc_regn_authority').value = item.regn_authority || '';
        document.getElementById('doc_qualification').value = item.qualification || '';
        document.getElementById('doc_speciality').value = item.speciality || '';
        document.getElementById('doc_experience_yrs').value = item.experience_yrs || '';
        document.getElementById('doc_self_description').value = item.self_description || '';

        document.getElementById('doc_notes').value = item.notes || '';
        document.getElementById('doc_is_active').checked = (item.is_active == 1);

        // Load Avatar if present
        if (item.avatar) {
            resetDoctorAvatar('<?php echo BASE_URL; ?>/' + item.avatar);
        } else {
            resetDoctorAvatar(null);
        }

        // Reset tab to BASIC INFO
        switchDocTab('basic');

        // Fetch the doctor's working hours.
        fetch('<?php echo BASE_URL; ?>/owner-doctor/store.php', {
                method: 'POST',
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: new URLSearchParams({
                    form_action: 'get_permissions',
                    user_type: 'doctor',
                    entity_id: item.id
                })
            })
            .then(r => r.json())
            .then(pData => {
                // Populate Working Hours if available
                if (pData && pData.working_hours && Object.keys(pData.working_hours).length > 0) {
                    for (let day in pData.working_hours) {
                        let wh = pData.working_hours[day];
                        let chk = document.getElementById('doc_wh_working_' + day);
                        let s1 = document.getElementById('doc_wh_start1_' + day);
                        let e1 = document.getElementById('doc_wh_end1_' + day);
                        let s2 = document.getElementById('doc_wh_start2_' + day);
                        let e2 = document.getElementById('doc_wh_end2_' + day);

                        let isW = (wh.is_working == 1);
                        if (chk) {
                            chk.checked = isW;
                            toggleDayRow(day, isW);
                        }
                        if (s1 && wh.start_time) s1.value = wh.start_time.substr(0, 5);
                        if (e1 && wh.end_time) e1.value = wh.end_time.substr(0, 5);
                        if (s2 && wh.start_time_2) s2.value = wh.start_time_2.substr(0, 5);
                        if (e2 && wh.end_time_2) e2.value = wh.end_time_2.substr(0, 5);
                    }
                } else {
                    applyDefaultDocHours();
                }
            })
            .catch(err => console.log('Working hours load error:', err));

        document.getElementById('doctorModal').classList.remove('d-none');
    }

    // AJAX Form Submission
    document.getElementById('doctorForm').addEventListener('submit', function(e) {
        e.preventDefault();
        const saveBtn = this.querySelector('.btn-form-save');
        const originalText = saveBtn.innerText;
        saveBtn.innerText = 'SAVING...';
        saveBtn.disabled = true;

        const formData = new FormData(this);

        fetch('<?php echo BASE_URL; ?>/owner-doctor/store.php', {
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
                    closeDoctorModal();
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
                showToast('Server error while saving doctor!', 'error');
            });
    });

    // AJAX Delete Doctor
    function deleteDoctor(id, name) {
        if (!confirm(`Are you sure you want to delete doctor "${name}"?`)) {
            return;
        }

        const formData = new FormData();
        formData.append('form_action', 'delete_doctor');
        formData.append('doctor_id', id);

        fetch('<?php echo BASE_URL; ?>/owner-doctor/store.php', {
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
                    showToast(data.message || 'Failed to delete doctor!', 'error');
                }
            })
            .catch(err => {
                showToast('Server error while deleting doctor!', 'error');
            });
    }
</script>

<script>
document.addEventListener('DOMContentLoaded', function() {
    document.querySelectorAll('input[name="first_name"], input[name="middle_name"], input[name="surname"]').forEach(function(input) {
        input.addEventListener('input', function() {
            const val = this.value;
            if (val.length > 0 && val.charAt(0) !== val.charAt(0).toUpperCase()) {
                const start = this.selectionStart;
                const end = this.selectionEnd;
                this.value = val.charAt(0).toUpperCase() + val.slice(1);
                if (start !== null && end !== null) {
                    this.setSelectionRange(start, end);
                }
            }
        });
    });
});
</script>

<?php require_once __DIR__ . '/../../../../includes/footer.php'; ?>