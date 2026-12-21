<?php
// C:\xampp\htdocs\roots_hospital\includes\header.php
if (!defined('BASE_URL')) {
    require_once __DIR__ . '/../config/db.php';
}
check_auth();

$currentPage = basename($_SERVER['PHP_SELF'], '.php');
$currentUri = $_SERVER['REQUEST_URI'] ?? '';
$isPracticePage = (strpos($currentUri, '/clinic') !== false || strpos($currentUri, '/owner-doctor') !== false || strpos($currentUri, '/staff') !== false || strpos($currentUri, '/holiday') !== false || strpos($currentUri, '/operatory') !== false || strpos($currentUri, '/appointment-series') !== false || strpos($currentUri, '/project') !== false || strpos($currentUri, '/modules/settings/practice/') !== false);
$isPaymentPage = (strpos($currentUri, '/bank-account') !== false || strpos($currentUri, '/cash') !== false || strpos($currentUri, '/wallet') !== false || strpos($currentUri, '/modules/settings/payment_mode/') !== false);
$isGrowthPage = (strpos($currentUri, '/rate-card') !== false || strpos($currentUri, '/packages') !== false || strpos($currentUri, '/modules/settings/practice_growth/') !== false);
$isTreatmentMasterPage = (preg_match('#/treatment(/|\?|$)#', $currentUri) || strpos($currentUri, '/modules/settings/emr/treatment/') !== false);
$isEmrPage = (strpos($currentUri, '/clinical-notes') !== false || strpos($currentUri, '/surface') !== false || strpos($currentUri, '/pulp-sensitivity') !== false || strpos($currentUri, '/conclusion') !== false || strpos($currentUri, '/chief-complaint') !== false || strpos($currentUri, '/finding') !== false || strpos($currentUri, '/investigation') !== false || strpos($currentUri, '/diagnosis') !== false || strpos($currentUri, '/treatment-category') !== false || $isTreatmentMasterPage || strpos($currentUri, '/sitting-note-template') !== false || strpos($currentUri, '/drug-category') !== false || strpos($currentUri, '/drug-master') !== false || strpos($currentUri, '/instruction') !== false || strpos($currentUri, '/prescription-template') !== false || strpos($currentUri, '/task-master') !== false || strpos($currentUri, '/modules/settings/emr/') !== false);
$isProfilePage = (strpos($currentUri, '/medical-conditions') !== false || strpos($currentUri, '/dental-conditions') !== false || strpos($currentUri, '/medications') !== false || strpos($currentUri, '/patient-groups') !== false || strpos($currentUri, '/patient-sources') !== false || strpos($currentUri, '/patient-source-types') !== false || strpos($currentUri, '/patient-referrals') !== false || strpos($currentUri, '/modules/settings/patient_profile/') !== false);
$isInventoryPage = (strpos($currentUri, '/vendors') !== false || strpos($currentUri, '/inventory-categories') !== false || strpos($currentUri, '/inventory-items') !== false || strpos($currentUri, '/accounts') !== false || strpos($currentUri, '/modules/settings/inventory_accounting/') !== false);
$isUserRolePage = strpos($currentUri, '/user-role') !== false;
$isSettingsPage = (strpos($currentUri, '/modules/settings') !== false || $isPracticePage || $isPaymentPage || $isGrowthPage || $isEmrPage || $isProfilePage || $isInventoryPage || $isUserRolePage);
$isPracticeOpen = ($isPracticePage || (!$isPaymentPage && !$isGrowthPage && !$isEmrPage && !$isProfilePage && !$isInventoryPage && !$isUserRolePage));
// Fetch Clinic Settings for Theme Colors & Branding
$clinicThemeRes = mysqli_query($conn, "SELECT clinic_name, logo1, primary_color, secondary_color FROM clinic_settings LIMIT 1");
$clinicTheme = ($clinicThemeRes && mysqli_num_rows($clinicThemeRes) > 0) ? mysqli_fetch_assoc($clinicThemeRes) : [];
$themePrimaryColor = !empty($clinicTheme['primary_color']) ? $clinicTheme['primary_color'] : '#05004E';
$themeSecondaryColor = !empty($clinicTheme['secondary_color']) ? $clinicTheme['secondary_color'] : '#0d6efd';
$clinicBrandName = !empty($clinicTheme['clinic_name']) ? $clinicTheme['clinic_name'] : 'Roots dental clinic';
$clinicLogo = !empty($clinicTheme['logo1']) ? $clinicTheme['logo1'] : '';
?>
<!DOCTYPE html>
<html lang="en" style="--sidebar-bg: <?php echo htmlspecialchars($themePrimaryColor); ?>; --brand-title-color: <?php echo htmlspecialchars($themePrimaryColor); ?>; --sidebar-active-color: <?php echo htmlspecialchars($themeSecondaryColor); ?>; --theme-primary: <?php echo htmlspecialchars($themePrimaryColor); ?>; --theme-secondary: <?php echo htmlspecialchars($themeSecondaryColor); ?>;">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo isset($pageTitle) ? htmlspecialchars($pageTitle) . ' | ' . htmlspecialchars($clinicBrandName) : htmlspecialchars($clinicBrandName); ?></title>
    <!-- Bootstrap 5 CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- FontAwesome 6 -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
    <!-- Google Fonts Inter & Roboto -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Open+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <!-- External Stylesheet -->
    <link rel="stylesheet" href="<?php echo BASE_URL; ?>/assets/css/style.css?v=<?php echo @filemtime(__DIR__ . '/../assets/css/style.css') ?: time(); ?>">
    <script>
        // Single source of truth for JS fetch/ajax paths.
        // Live: '' (domain root). Local: '/roots_hospital'. Never invent /roots_hospital on live.
        window.APP_BASE_URL = <?php echo json_encode(BASE_URL); ?>;
        window.appUrl = function(path) {
            const base = window.APP_BASE_URL || '';
            const clean = String(path || '').replace(/^\/+/, '');
            return clean ? (base + '/' + clean) : (base || '/');
        };
    </script>
</head>

<body class="<?php echo $isSettingsPage ? 'settings-menu-open' : ''; ?>" data-primary-color="<?php echo htmlspecialchars($themePrimaryColor); ?>" data-secondary-color="<?php echo htmlspecialchars($themeSecondaryColor); ?>">

    <!-- Left Slim Dark Navy Sidebar matching image -->
    <aside class="bestosys-sidebar">
        <div class="w-100 d-flex flex-column align-items-center">
            <!-- Green status indicator dot at top-right with curved sidebar header -->
            <div class="sidebar-top-indicator">
                <span class="status-dot-green"></span>
            </div>

            <!-- Main Sidebar Icons & Labels -->
            <ul class="sidebar-nav-list">
                <li>
                    <a href="<?php echo BASE_URL; ?>/dashboard" class="sidebar-nav-item <?php echo ($currentPage == 'index' && strpos($currentUri, '/modules/') === false) ? 'active' : ''; ?>" title="Dashboard">
                        <i class="fa-solid fa-table-cells-large"></i>
                        <span>Dashboard</span>
                    </a>
                </li>
                <?php if (has_permission('appointment', 'entry') || has_permission('appointment', 'edit') || ($_SESSION['user_role'] ?? '') === 'admin'): ?>
                    <li>
                        <a href="<?php echo BASE_URL; ?>/calendar" class="sidebar-nav-item <?php echo (strpos($currentUri, '/appointments') !== false || strpos($currentUri, '/calendar') !== false) ? 'active' : ''; ?>" title="Calendar">
                            <i class="fa-regular fa-calendar-days"></i>
                            <span>Calendar</span>
                        </a>
                    </li>
                <?php endif; ?>
                <?php if (($_SESSION['user_role'] ?? '') === 'admin' || has_permission('patient', 'view')): ?>
                    <li>
                        <a href="<?php echo BASE_URL; ?>/patients" class="sidebar-nav-item <?php echo strpos($currentUri, '/patients') !== false ? 'active' : ''; ?>" title="Patients">
                            <i class="fa-solid fa-user"></i>
                            <span>Patients</span>
                        </a>
                    </li>
                <?php endif; ?>
                <?php if (($_SESSION['user_role'] ?? '') === 'admin' || has_permission('patient', 'report')): ?>
                    <li>
                        <a href="javascript:void(0);" onclick="toggleReportsDrawer()" class="sidebar-nav-item <?php echo strpos($currentUri, '/reports') !== false ? 'active' : ''; ?>" title="Reports">
                            <i class="fa-solid fa-table-cells"></i>
                            <span>Reports</span>
                        </a>
                    </li>
                <?php endif; ?>
                <?php if (($_SESSION['user_role'] ?? '') === 'admin' || has_permission('admin', 'view') || has_permission('admin_dashboard', 'view')): ?>
                    <li>
                        <a href="<?php echo BASE_URL; ?>/admin" class="sidebar-nav-item <?php echo ($isSettingsPage || strpos($currentUri, '/billing') !== false) ? 'active' : ''; ?>" title="Admin">
                            <i class="fa-solid fa-id-card-clip"></i>
                            <span>Admin</span>
                        </a>
                    </li>
                <?php endif; ?>
                <li>
                    <a href="javascript:void(0);" onclick="alert('Roots Dental Support Helpline: +91 9767377819');" class="sidebar-nav-item" title="Help">
                        <i class="fa-regular fa-lightbulb"></i>
                        <span>Help</span>
                    </a>
                </li>
            </ul>
        </div>

        <!-- Sidebar Bottom Icons: Notifications, WhatsApp, Settings, User Circle, Logout, Version -->
        <ul class="sidebar-bottom-list">
            <li>
                <a href="<?php echo BASE_URL; ?>/calendar" class="sidebar-bottom-item" title="Notifications">
                    <i class="fa-regular fa-bell"></i>
                    <span class="sidebar-badge-count">30</span>
                </a>
            </li>
            <?php
            $isAdminUser = (($_SESSION['user_role'] ?? '') === 'admin');
            $hasAnySettingsAccess = $isAdminUser
                || has_permission('settings', 'view')
                || has_permission('settings_practice', 'view')
                || has_permission('settings_payment', 'view')
                || has_permission('settings_growth', 'view')
                || has_permission('settings_emr', 'view')
                || has_permission('settings_profile', 'view')
                || has_permission('settings_inventory', 'view');
            ?>
            <?php if ($hasAnySettingsAccess): ?>
                <li>
                    <a href="javascript:void(0);" onclick="toggleSettingsDrawer()" class="sidebar-bottom-item" title="Settings">
                        <i class="fa-solid fa-gear"></i>
                    </a>
                </li>
            <?php endif; ?>
            <?php
            $loggedUserName = $_SESSION['user_name'] ?? 'User';
            $loggedUserRole = ucfirst($_SESSION['user_role'] ?? 'User');
            $loggedUserAvatar = '';
            if (!empty($_SESSION['doctor_id']) && isset($conn)) {
                $loggedDocId = intval($_SESSION['doctor_id']);
                $loggedDocRes = @mysqli_query($conn, "SELECT * FROM doctors WHERE id = $loggedDocId LIMIT 1");
                if ($loggedDocRes && ($loggedDocRow = mysqli_fetch_assoc($loggedDocRes))) {
                    $candidateAvatar = $loggedDocRow['avatar'] ?? ($loggedDocRow['profile_image'] ?? ($loggedDocRow['photo'] ?? ''));
                    if ($candidateAvatar !== '' && file_exists(__DIR__ . '/../' . ltrim($candidateAvatar, '/'))) {
                        $loggedUserAvatar = BASE_URL . '/' . ltrim($candidateAvatar, '/');
                    }
                }
            }
            ?>
            <li class="dropend">
                <a href="javascript:void(0);" class="sidebar-bottom-item" data-bs-toggle="dropdown" aria-expanded="false" title="<?php echo htmlspecialchars($loggedUserName . ' (' . $loggedUserRole . ')'); ?>">
                    <?php if ($loggedUserAvatar !== ''): ?>
                        <img src="<?php echo htmlspecialchars($loggedUserAvatar); ?>" alt="<?php echo htmlspecialchars($loggedUserName); ?>" width="28" height="28" class="rounded-circle object-fit-cover">
                    <?php else: ?>
                        <i class="fa-solid fa-circle-user"></i>
                    <?php endif; ?>
                </a>
                <ul class="dropdown-menu shadow-sm">
                    <li class="px-3 py-2">
                        <div class="fw-semibold small text-dark"><?php echo htmlspecialchars($loggedUserName); ?></div>
                        <div class="text-muted small"><?php echo htmlspecialchars($loggedUserRole); ?></div>
                    </li>
                    <li><hr class="dropdown-divider my-1"></li>
                    <li>
                        <a class="dropdown-item small" href="javascript:void(0);" data-bs-toggle="modal" data-bs-target="#myProfileModal">
                            <i class="fa-regular fa-user me-2"></i>My Profile
                        </a>
                    </li>
                    <li>
                        <a class="dropdown-item small" href="javascript:void(0);" data-bs-toggle="modal" data-bs-target="#myChangePasswordModal">
                            <i class="fa-solid fa-key me-2"></i>Change Password
                        </a>
                    </li>
                    <li><hr class="dropdown-divider my-1"></li>
                    <li>
                        <a class="dropdown-item text-danger small" href="<?php echo BASE_URL; ?>/logout">
                            <i class="fa-solid fa-arrow-right-from-bracket me-2"></i>Sign Out
                        </a>
                    </li>
                </ul>
            </li>
        </ul>
    </aside>

    <!-- Settings Secondary Column / Drawer Panel (Exact Replica of 2nd Image) -->
    <div id="settingsDrawer" class="settings-drawer-panel <?php echo $isSettingsPage ? '' : 'collapsed'; ?>">
        <div class="settings-drawer-header">
            <h6 class="settings-drawer-title"><i class="fa-solid fa-gear me-2"></i> Settings</h6>
            <button type="button" class="settings-drawer-close" onclick="toggleSettingsDrawer()"><i class="fa-solid fa-xmark"></i></button>
        </div>

        <div class="settings-menu-group">
            <?php if ($isAdminUser || has_permission('settings', 'view') || has_permission('settings_practice', 'view')): ?>
                <!-- 1. Practice (Expanded by default when on Practice or settings root) -->
                <div class="settings-menu-header-item <?php echo $isPracticeOpen ? 'active' : ''; ?>" onclick="toggleSubmenu('practiceSubmenu', this)">
                    <span>Practice</span>
                    <i class="fa-solid fa-chevron-down"></i>
                </div>
                <div id="practiceSubmenu" class="settings-submenu-list <?php echo $isPracticeOpen ? '' : 'd-none'; ?>">
                    <a href="<?php echo BASE_URL; ?>/clinic" class="settings-submenu-item <?php echo strpos($currentUri, '/clinic') !== false ? 'active' : ''; ?>">Clinic</a>
                    <a href="<?php echo BASE_URL; ?>/owner-doctor" class="settings-submenu-item <?php echo strpos($currentUri, '/owner-doctor') !== false ? 'active' : ''; ?>">Owner & Doctor</a>
                    <a href="<?php echo BASE_URL; ?>/staff" class="settings-submenu-item <?php echo strpos($currentUri, '/staff') !== false ? 'active' : ''; ?>">Staff</a>
                    <a href="<?php echo BASE_URL; ?>/holiday" class="settings-submenu-item <?php echo strpos($currentUri, '/holiday') !== false ? 'active' : ''; ?>">Holiday</a>
                    <a href="<?php echo BASE_URL; ?>/operatory" class="settings-submenu-item <?php echo strpos($currentUri, '/operatory') !== false ? 'active' : ''; ?>">Operatory</a>
                    <a href="<?php echo BASE_URL; ?>/appointment-series" class="settings-submenu-item <?php echo strpos($currentUri, '/appointment-series') !== false ? 'active' : ''; ?>">Appointment Series</a>
                    <a href="<?php echo BASE_URL; ?>/project" class="settings-submenu-item <?php echo strpos($currentUri, '/project') !== false ? 'active' : ''; ?>">Project</a>
                </div>
            <?php endif; ?>

            <?php if ($isAdminUser || has_permission('settings', 'view') || has_permission('settings_payment', 'view')): ?>
                <!-- 2. Payment Mode (Matching 1st uploaded image) -->
                <div class="settings-menu-header-item <?php echo $isPaymentPage ? 'active' : ''; ?>" onclick="toggleSubmenu('paymentSubmenu', this)">
                    <span>Payment Mode</span>
                    <i class="fa-solid fa-chevron-down"></i>
                </div>
                <div id="paymentSubmenu" class="settings-submenu-list <?php echo $isPaymentPage ? '' : 'd-none'; ?>">
                    <a href="<?php echo BASE_URL; ?>/bank-account" class="settings-submenu-item <?php echo strpos($currentUri, '/bank-account') !== false ? 'active' : ''; ?>">Bank Account</a>
                    <a href="<?php echo BASE_URL; ?>/cash" class="settings-submenu-item <?php echo strpos($currentUri, '/cash') !== false ? 'active' : ''; ?>">Cash</a>
                    <a href="<?php echo BASE_URL; ?>/wallet" class="settings-submenu-item <?php echo strpos($currentUri, '/wallet') !== false ? 'active' : ''; ?>">Wallet</a>
                </div>
            <?php endif; ?>

            <?php if ($isAdminUser || has_permission('settings', 'view') || has_permission('settings_growth', 'view')): ?>
                <!-- 3. Practice Growth Setup (Matching 1st uploaded image) -->
                <div class="settings-menu-header-item <?php echo $isGrowthPage ? 'active' : ''; ?>" onclick="toggleSubmenu('growthSubmenu', this)">
                    <span>Practice Growth Setup</span>
                    <i class="fa-solid fa-chevron-down"></i>
                </div>
                <div id="growthSubmenu" class="settings-submenu-list <?php echo $isGrowthPage ? '' : 'd-none'; ?>">
                    <a href="<?php echo BASE_URL; ?>/rate-card" class="settings-submenu-item <?php echo strpos($currentUri, '/rate-card') !== false ? 'active' : ''; ?>">Rate Card</a>
                    <a href="<?php echo BASE_URL; ?>/packages" class="settings-submenu-item <?php echo strpos($currentUri, '/packages') !== false ? 'active' : ''; ?>">Packages</a>
                </div>
            <?php endif; ?>

            <?php if ($isAdminUser || has_permission('settings', 'view') || has_permission('settings_emr', 'view')): ?>
                <!-- 5. Electronic Medical Records (Matching 2nd uploaded image) -->
                <div class="settings-menu-header-item <?php echo $isEmrPage ? 'active' : ''; ?>" onclick="toggleSubmenu('emrSubmenu', this)">
                    <span>Electronic Medical Records</span>
                    <i class="fa-solid fa-chevron-down"></i>
                </div>
                <div id="emrSubmenu" class="settings-submenu-list <?php echo $isEmrPage ? '' : 'd-none'; ?>">
                    <a href="<?php echo BASE_URL; ?>/clinical-notes" class="settings-submenu-item <?php echo strpos($currentUri, '/clinical-notes') !== false ? 'active' : ''; ?>">Clinical Notes</a>
                    <a href="<?php echo BASE_URL; ?>/surface" class="settings-submenu-item <?php echo strpos($currentUri, '/surface') !== false ? 'active' : ''; ?>">Surface</a>
                    <a href="<?php echo BASE_URL; ?>/pulp-sensitivity" class="settings-submenu-item <?php echo strpos($currentUri, '/pulp-sensitivity') !== false ? 'active' : ''; ?>">Pulp Sensitivity</a>
                    <a href="<?php echo BASE_URL; ?>/conclusion" class="settings-submenu-item <?php echo strpos($currentUri, '/conclusion') !== false ? 'active' : ''; ?>">Conclusion</a>
                    <a href="<?php echo BASE_URL; ?>/chief-complaint" class="settings-submenu-item <?php echo strpos($currentUri, '/chief-complaint') !== false ? 'active' : ''; ?>">Chief Complaint</a>
                    <a href="<?php echo BASE_URL; ?>/finding" class="settings-submenu-item <?php echo strpos($currentUri, '/finding') !== false ? 'active' : ''; ?>">Findings</a>
                    <a href="<?php echo BASE_URL; ?>/investigation" class="settings-submenu-item <?php echo strpos($currentUri, '/investigation') !== false ? 'active' : ''; ?>">Investigation</a>
                    <a href="<?php echo BASE_URL; ?>/diagnosis" class="settings-submenu-item <?php echo strpos($currentUri, '/diagnosis') !== false ? 'active' : ''; ?>">Diagnosis</a>
                    <a href="<?php echo BASE_URL; ?>/treatment-category" class="settings-submenu-item <?php echo strpos($currentUri, '/treatment-category') !== false ? 'active' : ''; ?>">Treatment Category</a>
                    <a href="<?php echo BASE_URL; ?>/treatment" class="settings-submenu-item <?php echo $isTreatmentMasterPage ? 'active' : ''; ?>">Treatment</a>
                    <a href="<?php echo BASE_URL; ?>/sitting-note-template" class="settings-submenu-item <?php echo strpos($currentUri, '/sitting-note-template') !== false ? 'active' : ''; ?>">Sitting Note Template</a>
                    <a href="<?php echo BASE_URL; ?>/drug-category" class="settings-submenu-item <?php echo strpos($currentUri, '/drug-category') !== false ? 'active' : ''; ?>">Drug Category</a>
                    <a href="<?php echo BASE_URL; ?>/drug-master" class="settings-submenu-item <?php echo strpos($currentUri, '/drug-master') !== false ? 'active' : ''; ?>">Drug Master</a>
                    <a href="<?php echo BASE_URL; ?>/instruction" class="settings-submenu-item <?php echo strpos($currentUri, '/instruction') !== false ? 'active' : ''; ?>">Instructions</a>
                    <a href="#" class="settings-submenu-item">Perio Charting</a>
                    <a href="<?php echo BASE_URL; ?>/prescription-template" class="settings-submenu-item <?php echo strpos($currentUri, '/prescription-template') !== false ? 'active' : ''; ?>">Prescription Template</a>
                    <a href="<?php echo BASE_URL; ?>/task-master" class="settings-submenu-item <?php echo strpos($currentUri, '/task-master') !== false ? 'active' : ''; ?>">Task Master</a>
                </div>
            <?php endif; ?>

            <?php if ($isAdminUser || has_permission('settings', 'view') || has_permission('settings_profile', 'view')): ?>
                <!-- 7. Patient Profile (Matching 2nd & 3rd uploaded image) -->
                <div class="settings-menu-header-item <?php echo $isProfilePage ? 'active' : ''; ?>" onclick="toggleSubmenu('profileSubmenu', this)">
                    <span>Patient Profile</span>
                    <i class="fa-solid fa-chevron-down"></i>
                </div>
                <div id="profileSubmenu" class="settings-submenu-list <?php echo $isProfilePage ? '' : 'd-none'; ?>">
                    <a href="<?php echo BASE_URL; ?>/medical-conditions" class="settings-submenu-item <?php echo strpos($currentUri, '/medical-conditions') !== false ? 'active' : ''; ?>">Medical Conditions</a>
                    <a href="<?php echo BASE_URL; ?>/dental-conditions" class="settings-submenu-item <?php echo strpos($currentUri, '/dental-conditions') !== false ? 'active' : ''; ?>">Dental Conditions</a>
                    <a href="<?php echo BASE_URL; ?>/medications" class="settings-submenu-item <?php echo strpos($currentUri, '/medications') !== false ? 'active' : ''; ?>">Medications</a>
                    <a href="<?php echo BASE_URL; ?>/patient-groups" class="settings-submenu-item <?php echo strpos($currentUri, '/patient-groups') !== false ? 'active' : ''; ?>">Group</a>
                    <a href="<?php echo BASE_URL; ?>/patient-sources" class="settings-submenu-item <?php echo strpos($currentUri, '/patient-sources') !== false ? 'active' : ''; ?>">Source</a>
                    <a href="<?php echo BASE_URL; ?>/patient-source-types" class="settings-submenu-item <?php echo strpos($currentUri, '/patient-source-types') !== false ? 'active' : ''; ?>">Source Type</a>
                    <a href="<?php echo BASE_URL; ?>/patient-referrals" class="settings-submenu-item <?php echo strpos($currentUri, '/patient-referrals') !== false ? 'active' : ''; ?>">Referral</a>
                </div>
            <?php endif; ?>

            <?php if ($isAdminUser || has_permission('settings', 'view') || has_permission('settings_inventory', 'view')): ?>
                <!-- 8. Inventory & Accounting -->
                <div class="settings-menu-header-item <?php echo $isInventoryPage ? 'active' : ''; ?>" onclick="toggleSubmenu('inventorySubmenu', this)">
                    <span>Inventory & Accounting</span>
                    <i class="fa-solid fa-chevron-down"></i>
                </div>
                <div id="inventorySubmenu" class="settings-submenu-list <?php echo $isInventoryPage ? '' : 'd-none'; ?>">
                    <a href="<?php echo BASE_URL; ?>/vendors" class="settings-submenu-item <?php echo strpos($currentUri, '/vendors') !== false ? 'active' : ''; ?>">Vendor</a>
                    <a href="<?php echo BASE_URL; ?>/inventory-categories" class="settings-submenu-item <?php echo strpos($currentUri, '/inventory-categories') !== false ? 'active' : ''; ?>">Inventory Category</a>
                    <a href="<?php echo BASE_URL; ?>/inventory-items" class="settings-submenu-item <?php echo strpos($currentUri, '/inventory-items') !== false ? 'active' : ''; ?>">Inventory Item</a>
                    <a href="<?php echo BASE_URL; ?>/accounts" class="settings-submenu-item <?php echo strpos($currentUri, '/accounts') !== false ? 'active' : ''; ?>">Accounts</a>
                </div>
            <?php endif; ?>

            <?php if ($isAdminUser): ?>
                <!-- 9. Settings -->
                <div class="settings-menu-header-item <?php echo $isUserRolePage ? 'active' : ''; ?>" onclick="toggleSubmenu('userRoleSubmenu', this)">
                    <span>Settings</span>
                    <i class="fa-solid fa-chevron-down"></i>
                </div>
                <div id="userRoleSubmenu" class="settings-submenu-list <?php echo $isUserRolePage ? '' : 'd-none'; ?>">
                    <a href="<?php echo BASE_URL; ?>/user-role" class="settings-submenu-item <?php echo $isUserRolePage ? 'active' : ''; ?>">User Role</a>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Reports Secondary Column / Drawer Panel -->
    <div id="reportsDrawer" class="settings-drawer-panel collapsed">
        <div class="settings-drawer-header">
            <h6 class="settings-drawer-title"><i class="fa-solid fa-table-cells me-2"></i> Reports</h6>
            <button type="button" class="settings-drawer-close" onclick="toggleReportsDrawer()"><i class="fa-solid fa-xmark"></i></button>
        </div>

        <div class="settings-menu-group">
            <!-- 1. Summary -->
            <div class="settings-menu-header-item active" onclick="toggleSubmenu('reportSummarySubmenu', this)">
                <span>Summary</span>
                <i class="fa-solid fa-chevron-down"></i>
            </div>
            <div id="reportSummarySubmenu" class="settings-submenu-list">
                <a href="<?php echo BASE_URL; ?>/dashboard" class="settings-submenu-item">Receipts &amp; Refunds</a>
                <a href="<?php echo BASE_URL; ?>/daily-activity" class="settings-submenu-item <?php echo (strpos($currentUri, 'daily_activity.php') !== false || strpos($currentUri, 'daily-activity') !== false) ? 'active' : ''; ?>">Daily Activity Details</a>
                <a href="<?php echo BASE_URL; ?>/dashboard" class="settings-submenu-item">D.A.R.T. Report</a>
                <a href="<?php echo BASE_URL; ?>/dashboard" class="settings-submenu-item">Dr Occupancy</a>
                <a href="<?php echo BASE_URL; ?>/dashboard" class="settings-submenu-item">Practice Summary</a>
                <a href="<?php echo BASE_URL; ?>/dashboard" class="settings-submenu-item">Prospect List</a>
                <a href="<?php echo BASE_URL; ?>/dashboard" class="settings-submenu-item">Opportunities List</a>
            </div>

            <!-- 2. Patients -->
            <div class="settings-menu-header-item active" onclick="toggleSubmenu('reportPatientsSubmenu', this)">
                <span>Patients</span>
                <i class="fa-solid fa-chevron-down"></i>
            </div>
            <div id="reportPatientsSubmenu" class="settings-submenu-list">
                <a href="<?php echo BASE_URL; ?>/dashboard" class="settings-submenu-item">Patient Summary</a>
                <a href="<?php echo BASE_URL; ?>/referral-summary" class="settings-submenu-item <?php echo (strpos($currentUri, 'referral_summary.php') !== false || strpos($currentUri, 'referral-summary') !== false) ? 'active' : ''; ?>">Referral Summary</a>
                <a href="<?php echo BASE_URL; ?>/dashboard" class="settings-submenu-item">Patient List</a>
                <a href="<?php echo BASE_URL; ?>/dashboard" class="settings-submenu-item">Patient Contact List</a>
                <a href="<?php echo BASE_URL; ?>/dashboard" class="settings-submenu-item">Patients in a Period</a>
                <a href="<?php echo BASE_URL; ?>/dashboard" class="settings-submenu-item">Birthday List</a>
                <a href="<?php echo BASE_URL; ?>/dashboard" class="settings-submenu-item">Anniversary List</a>
                <a href="<?php echo BASE_URL; ?>/dashboard" class="settings-submenu-item">Never Visited Patients</a>
                <a href="<?php echo BASE_URL; ?>/dashboard" class="settings-submenu-item">Membership Expiry</a>
            </div>

            <!-- 3. Appointments -->
            <div class="settings-menu-header-item active" onclick="toggleSubmenu('reportAppointmentsSubmenu', this)">
                <span>Appointments</span>
                <i class="fa-solid fa-chevron-down"></i>
            </div>
            <div id="reportAppointmentsSubmenu" class="settings-submenu-list">
                <a href="<?php echo BASE_URL; ?>/dashboard" class="settings-submenu-item">By Scheduled Dates</a>
                <a href="<?php echo BASE_URL; ?>/dashboard" class="settings-submenu-item">By Booked-on Dates</a>
            </div>

            <!-- 4. Treatments -->
            <div class="settings-menu-header-item active" onclick="toggleSubmenu('reportTreatmentsSubmenu', this)">
                <span>Treatments</span>
                <i class="fa-solid fa-chevron-down"></i>
            </div>
            <div id="reportTreatmentsSubmenu" class="settings-submenu-list">
                <a href="<?php echo BASE_URL; ?>/dashboard" class="settings-submenu-item">Treatments Done</a>
                <a href="<?php echo BASE_URL; ?>/dashboard" class="settings-submenu-item">Open Treatments report</a>
            </div>
        </div>
    </div>

    <!-- Topbar matching screenshot -->
    <header class="bestosys-topbar">
        <!-- Clinic Name & Logo -->
        <a href="<?php echo BASE_URL; ?>/patients" class="clinic-brand-title">
            <?php if (!empty($clinicLogo) && file_exists(__DIR__ . '/../uploads/clinic/' . $clinicLogo)): ?>
                <img src="<?php echo BASE_URL . '/uploads/clinic/' . htmlspecialchars($clinicLogo); ?>" alt="<?php echo htmlspecialchars($clinicBrandName); ?>" class="clinic-header-logo me-2">
            <?php endif; ?>
        </a>

        <!-- Top Right Elements: Search, Colored Stat Bubbles, Date/Time, + New Button -->
        <div class="topbar-right-actions">
            <!-- Search Input -->
            <form action="<?php echo BASE_URL; ?>/patients" method="GET" class="topbar-search-form position-relative">
                <i class="fa-solid fa-magnifying-glass topbar-search-icon"></i>
                <input type="text" name="search" id="topbarSearchInput" class="topbar-search-input" autocomplete="off" placeholder="Search Name, Mobile, Code..." value="<?php echo htmlspecialchars($_GET['search'] ?? ''); ?>">
                <?php if (!empty($_GET['search'])): ?>
                    <a href="<?php echo BASE_URL; ?>/patients" class="topbar-search-clear">
                        <i class="fa-solid fa-xmark"></i>
                    </a>
                <?php else: ?>
                    <span class="topbar-search-clear"><i class="fa-solid fa-xmark"></i></span>
                <?php endif; ?>
                <div id="topbarSearchResults" class="dropdown-menu w-100 shadow-sm d-none"></div>
            </form>

        </div>
    </header>

    <!-- My Profile Modal -->
    <div class="modal fade" id="myProfileModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-sm">
            <div class="modal-content">
                <div class="modal-header">
                    <h6 class="modal-title fw-semibold">My Profile</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="myProfileForm" onsubmit="submitOwnProfileUpdate(event)">
                    <div class="modal-body text-center">
                        <?php if (!empty($loggedUserAvatar)): ?>
                            <img src="<?php echo htmlspecialchars($loggedUserAvatar); ?>" alt="<?php echo htmlspecialchars($loggedUserName); ?>" width="72" height="72" class="rounded-circle object-fit-cover mb-2 border">
                        <?php else: ?>
                            <div class="mb-2 text-primary"><i class="fa-solid fa-circle-user fa-4x"></i></div>
                        <?php endif; ?>
                        <h6 class="mb-1 fw-semibold"><?php echo htmlspecialchars($loggedUserName); ?></h6>
                        <span class="badge bg-primary mb-3"><?php echo htmlspecialchars($loggedUserRole); ?></span>
                        <div class="text-start mb-2">
                            <label class="form-label small mb-1">Username</label>
                            <input type="text" name="username" id="myProfileUsernameInput" class="form-control form-control-sm" value="<?php echo htmlspecialchars($_SESSION['user_username'] ?? ''); ?>" placeholder="Enter username">
                        </div>
                        <div class="text-start">
                            <label class="form-label small mb-1">Email ID</label>
                            <input type="email" name="email" id="myProfileEmailInput" class="form-control form-control-sm" value="<?php echo htmlspecialchars($_SESSION['user_email'] ?? ''); ?>" required>
                        </div>
                        <div id="myProfileMsg" class="small mt-2 d-none text-start"></div>
                    </div>
                    <div class="modal-footer py-2">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                        <button type="submit" class="btn btn-primary btn-sm">Save</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Change Own Password Modal -->
    <div class="modal fade" id="myChangePasswordModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-sm">
            <div class="modal-content">
                <div class="modal-header">
                    <h6 class="modal-title fw-semibold">Change Password</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form id="myChangePasswordForm" onsubmit="submitOwnPasswordChange(event)">
                    <div class="modal-body">
                        <div class="mb-2">
                            <label class="form-label small mb-1">Current Password</label>
                            <input type="password" name="current_password" class="form-control form-control-sm" required>
                        </div>
                        <div class="mb-2">
                            <label class="form-label small mb-1">New Password</label>
                            <input type="password" name="new_password" class="form-control form-control-sm" required>
                        </div>
                        <div class="mb-2">
                            <label class="form-label small mb-1">Confirm Password</label>
                            <input type="password" name="confirm_password" class="form-control form-control-sm" required>
                        </div>
                        <div id="myChangePasswordMsg" class="small mt-2 d-none"></div>
                    </div>
                    <div class="modal-footer py-2">
                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                        <button type="submit" class="btn btn-primary btn-sm">Save</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <script>
        async function submitOwnProfileUpdate(e) {
            e.preventDefault();
            const form = e.currentTarget;
            const msgEl = document.getElementById('myProfileMsg');
            msgEl.classList.add('d-none');
            try {
                const res = await fetch(<?php echo json_encode(BASE_URL . '/api/update-profile'); ?>, {
                    method: 'POST',
                    body: new FormData(form)
                });
                const data = await res.json();
                if (data.status === 'success') {
                    if (typeof showToast === 'function') showToast(data.message, 'success');
                    const modalEl = document.getElementById('myProfileModal');
                    const modalInst = modalEl ? bootstrap.Modal.getInstance(modalEl) : null;
                    if (modalInst) modalInst.hide();
                } else {
                    msgEl.textContent = data.message || 'Unable to update email.';
                    msgEl.className = 'small mt-2 text-start text-danger';
                }
            } catch (err) {
                msgEl.textContent = 'Unable to update email.';
                msgEl.className = 'small mt-2 text-start text-danger';
            }
        }

        async function submitOwnPasswordChange(e) {
            e.preventDefault();
            const form = e.currentTarget;
            const msgEl = document.getElementById('myChangePasswordMsg');
            msgEl.classList.add('d-none');
            try {
                const res = await fetch(<?php echo json_encode(BASE_URL . '/api/change-password'); ?>, {
                    method: 'POST',
                    body: new FormData(form)
                });
                const data = await res.json();
                if (data.status === 'success') {
                    form.reset();
                    if (typeof showToast === 'function') showToast(data.message, 'success');
                    const modalEl = document.getElementById('myChangePasswordModal');
                    const modalInst = modalEl ? bootstrap.Modal.getInstance(modalEl) : null;
                    if (modalInst) modalInst.hide();
                } else {
                    msgEl.textContent = data.message || 'Unable to update password.';
                    msgEl.className = 'small mt-2 text-danger';
                }
            } catch (err) {
                msgEl.textContent = 'Unable to update password.';
                msgEl.className = 'small mt-2 text-danger';
            }
        }
    </script>

    <!-- Main Page Content Wrapper -->
    <main class="bestosys-main-content">
        <?php
        $flash = get_flash();
        if ($flash):
        ?>
            <!-- Trigger Toast Notification if flash message exists -->
            <script>
                document.addEventListener('DOMContentLoaded', function() {
                    if (typeof showToast === 'function') {
                        showToast(<?php echo json_encode($flash['message']); ?>, <?php echo json_encode($flash['type'] === 'danger' ? 'error' : $flash['type']); ?>);
                    }
                });
            </script>
        <?php endif; ?>