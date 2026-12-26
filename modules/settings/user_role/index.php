<?php
require_once __DIR__ . '/../../../config/db.php';
check_admin();

$pageTitle = 'User Role';
$users = [];
$usersResult = mysqli_query($conn, "SELECT id, name, email, phone, role, status FROM users ORDER BY name ASC, id ASC");
if (!$usersResult) {
    die('Unable to load user accounts: ' . htmlspecialchars(mysqli_error($conn), ENT_QUOTES, 'UTF-8'));
}

while ($user = mysqli_fetch_assoc($usersResult)) {
    $userId = intval($user['id']);
    $email = mysqli_real_escape_string($conn, $user['email']);
    $doctorResult = mysqli_query(
        $conn,
        "SELECT id, role FROM doctors
         WHERE user_id = $userId OR BINARY LOWER(email_personal) = BINARY LOWER('$email')
         ORDER BY (user_id = $userId) DESC, id ASC LIMIT 1"
    );
    if (!$doctorResult) {
        die('Unable to load linked Doctor/Staff profile: ' . htmlspecialchars(mysqli_error($conn), ENT_QUOTES, 'UTF-8'));
    }

    $doctor = mysqli_fetch_assoc($doctorResult);
    $user['linked_doctor_id'] = $doctor ? intval($doctor['id']) : 0;
    $user['linked_doctor_role'] = $doctor['role'] ?? '';
    $user['permission_user_type'] = ($user['role'] === 'admin')
        ? ''
        : (($doctor && $doctor['role'] === 'Staff') ? 'staff' : (($doctor && in_array($doctor['role'], ['Owner', 'Doctor', 'Owner and Doctor', 'Owner & Doctor'], true)) ? 'doctor' : ''));
    $users[] = $user;
}

$permissionModules = [
    'patient' => 'Patient',
    'appointment' => 'Appointment',
    'admin' => 'Admin (All)',
    'admin_team' => 'Team (Doctor Unavailability)',
    'admin_accounting' => 'Accounting (Settlements, Payment Receive, Payment Made)',
    'admin_inventory' => 'Inventory (Purchase, Consume)',
    'admin_lab' => 'Lab (Lab Bill, Give & Receive Lab work)',
    'admin_tasks' => 'Tasks (Recurring Task)',
    'settings' => 'Settings (All)',
    'settings_practice' => 'Practice (Clinic, Doctor, Staff, Holiday, Operatory, Series, Project)',
    'settings_payment' => 'Payment Mode (Bank Account, Cash, Wallet)',
    'settings_growth' => 'Practice Growth Setup (Rate Card, Packages)',
    'settings_emr' => 'Electronic Medical Records (Notes, Drugs, Instructions, etc.)',
    'settings_profile' => 'Patient Profile (Conditions, Medications, Group, Source)',
    'settings_inventory' => 'Inventory & Accounting (Vendor, Category, Item, Accounts)',
    'reports' => 'Reports (All)',
    'report_summary' => 'Summary (Receipts & Refunds, Daily Activity, D.A.R.T., Practice Summary)',
    'report_patients' => 'Patients (Patient Summary, Referral Summary, Patients in a Period, Never Visited)',
    'report_appointments' => 'Appointments (By Scheduled Dates, By Booked-on Dates)',
    'report_treatments' => 'Treatments (Treatments Done, Treatment Plans, Patients for a Treatment, Prescription List)',
    'report_accounting' => 'Accounting (Receivables, Payables, Ledger, Expenses & Payments)',
    'report_inventory' => 'Inventory (Purchase, Consumption, Summary, Detail)',
    'report_lab' => 'Lab (Lab Tasks, Lab Bill, Lab Vendor Repeat Summary)',
    'report_tasks' => 'Tasks (Calendar Tasks, Recurring Tasks, Tasks Report)',
];
$permissionGroups = [
    'admin' => [
        'admin_team',
        'admin_accounting',
        'admin_inventory',
        'admin_lab',
        'admin_tasks',
    ],
    'settings' => [
        'settings_practice',
        'settings_payment',
        'settings_growth',
        'settings_emr',
        'settings_profile',
        'settings_inventory',
    ],
    'reports' => [
        'report_summary',
        'report_patients',
        'report_appointments',
        'report_treatments',
        'report_accounting',
        'report_inventory',
        'report_lab',
        'report_tasks',
    ],
];
$accessOnlyModules = ['report_tasks'];
$entryViewOnlyModules = array_merge(['admin'], $permissionGroups['admin']);
$viewReportOnlyModules = array_diff(array_merge(['reports'], $permissionGroups['reports']), $accessOnlyModules);
$permissionChildToParent = [];
foreach ($permissionGroups as $parentSlug => $childSlugs) {
    foreach ($childSlugs as $childSlug) {
        $permissionChildToParent[$childSlug] = $parentSlug;
    }
}
$entryLevels = ['No Access', 'Access'];
$accessLevels = ['No Access', 'Same Day', 'Same Day +', 'Any Day'];

require_once __DIR__ . '/../../../includes/header.php';
?>

<div class="operatory-page-container">
    <h4 class="operatory-title">User Role</h4>
    <p class="text-muted mb-3">Manage user accounts and their module-wise permissions.</p>

    <div class="operatory-table-box printable-area table-responsive">
        <table class="operatory-table">
            <thead>
                <tr>
                    <th>NAME</th>
                    <th>EMAIL</th>
                    <th>PHONE</th>
                    <th>ROLE</th>
                    <th>STATUS</th>
                    <th class="text-end">ACTIONS</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!$users): ?>
                    <tr><td colspan="6" class="text-center text-muted py-4">No user accounts found.</td></tr>
                <?php else: ?>
                    <?php foreach ($users as $user): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($user['name']); ?></td>
                            <td><?php echo htmlspecialchars($user['email']); ?></td>
                            <td><?php echo htmlspecialchars($user['phone'] ?? ''); ?></td>
                            <td><?php echo htmlspecialchars(ucfirst($user['role'])); ?></td>
                            <td>
                                <span class="badge <?php echo $user['status'] === 'active' ? 'bg-success' : 'bg-secondary'; ?>">
                                    <?php echo htmlspecialchars(ucfirst($user['status'])); ?>
                                </span>
                            </td>
                            <td class="text-end">
                                <div class="d-inline-flex gap-1">
                                    <button type="button" class="btn btn-sm btn-outline-info"
                                        onclick='openUserPermissions(<?php echo intval($user['id']); ?>, <?php echo htmlspecialchars(json_encode($user['name'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), ENT_QUOTES, "UTF-8"); ?>, <?php echo intval($user['linked_doctor_id']); ?>, <?php echo htmlspecialchars(json_encode($user['permission_user_type'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), ENT_QUOTES, "UTF-8"); ?>, <?php echo $user['role'] === 'admin' ? 'true' : 'false'; ?>)'>
                                        <i class="fa-regular fa-eye"></i> View Permission
                                    </button>
                                    <button type="button" class="btn btn-sm btn-outline-secondary"
                                        onclick='openChangePassword(<?php echo intval($user['id']); ?>, <?php echo htmlspecialchars(json_encode($user['name'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP), ENT_QUOTES, "UTF-8"); ?>)'>
                                        <i class="fa-solid fa-key"></i> Change Password
                                    </button>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div id="changePasswordModal" class="custom-modal-backdrop d-none">
    <div class="custom-modal-dialog" style="max-width: 520px;">
        <div class="modal-header-bestosys">
            <div class="modal-header-left">
                <i class="fa-solid fa-key modal-bestosys-icon"></i>
                <div>
                    <h5 class="modal-title-text mb-0">Change Password</h5>
                    <div class="small text-muted" id="changePasswordUserName"></div>
                </div>
            </div>
            <button type="button" class="modal-close-icon" onclick="closeChangePassword()" aria-label="Close"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <form id="changePasswordForm" onsubmit="saveUserPassword(event)">
            <input type="hidden" name="form_action" value="change_password">
            <input type="hidden" name="user_id" id="changePasswordUserId">
            <div class="mb-3">
                <label for="newUserPassword" class="form-label">New Password</label>
                <input type="password" name="password" id="newUserPassword" class="form-control" autocomplete="new-password" required>
            </div>
            <div class="mb-2">
                <label for="confirmUserPassword" class="form-label">Confirm Password</label>
                <input type="password" name="confirm_password" id="confirmUserPassword" class="form-control" autocomplete="new-password" required>
            </div>
            <div class="d-flex justify-content-end gap-2 pt-4">
                <button type="button" class="btn-form-cancel" onclick="closeChangePassword()">CANCEL</button>
                <button type="submit" class="btn-form-save" id="saveUserPasswordButton">CHANGE PASSWORD</button>
            </div>
        </form>
    </div>
</div>

<div id="userPermissionsModal" class="custom-modal-backdrop d-none">
    <div class="custom-modal-dialog user-role-permissions-dialog">
        <div class="modal-header-bestosys">
            <div class="modal-header-left">
                <i class="fa-solid fa-shield-halved modal-bestosys-icon"></i>
                <div>
                    <h5 class="modal-title-text mb-0">View Permission</h5>
                    <div class="small text-muted" id="userPermissionsName"></div>
                </div>
            </div>
            <button type="button" class="modal-close-icon" onclick="closeUserPermissions()" aria-label="Close"><i class="fa-solid fa-xmark"></i></button>
        </div>
        <div id="userPermissionsMessage" class="alert alert-info d-none"></div>
        <form id="userPermissionsForm" onsubmit="saveUserPermissions(event)">
            <input type="hidden" name="form_action" value="save_permissions">
            <input type="hidden" name="doctor_id" id="userPermissionsDoctorId">
            <input type="hidden" name="user_type" id="userPermissionsType">
            <fieldset id="userPermissionsFields" class="border-0 p-0 m-0">
                <div id="userPermissionsAccessPane">
                    <div class="access-header-bar">
                        <span class="access-title-main">Detailed Access</span>
                        <div class="access-copy-wrap">
                            <select class="access-copy-select" onchange="copyUserAccess(this.value)">
                                <option value="">Select Copy Access from</option>
                                <option value="all_same_day">All Same Day (Standard)</option>
                                <option value="all_any_day">All Any Day (Full Access)</option>
                                <option value="all_no_access">All No Access</option>
                            </select>
                        </div>
                    </div>
                    <div class="access-notice-bar">Module-wise access for the linked Doctor/Staff profile.</div>
                    <div class="table-responsive">
                        <table class="access-table-custom">
                            <thead><tr><th></th><th>Allow Entry</th><th>Allow View</th><th>Allow Edit</th><th>View Report</th></tr></thead>
                            <tbody>
                                <?php foreach ($permissionModules as $slug => $label):
                                    $isParentGroup = isset($permissionGroups[$slug]);
                                    $parentSlug = $permissionChildToParent[$slug] ?? '';
                                    $rowClass = $isParentGroup ? 'table-light' : ($parentSlug !== '' ? 'perm-child-row' : '');
                                    $cellClass = $isParentGroup ? 'module-name-cell fw-bold' : ($parentSlug !== '' ? 'module-name-cell ps-4 text-muted' : 'module-name-cell');
                                    $isViewReportOnly = in_array($slug, $viewReportOnlyModules, true);
                                    $isAccessOnly = in_array($slug, $accessOnlyModules, true);
                                    $isEntryViewOnly = in_array($slug, $entryViewOnlyModules, true);
                                ?>
                                    <tr class="<?php echo $rowClass; ?>" data-perm-slug="<?php echo $slug; ?>" <?php echo $parentSlug !== '' ? 'data-perm-parent="' . $parentSlug . '"' : ''; ?>>
                                        <td class="<?php echo $cellClass; ?>"><?php echo ($parentSlug !== '' ? '↳ ' : '') . htmlspecialchars($label); ?></td>
                                        <td>
                                            <?php if ($isViewReportOnly): ?>
                                                <input type="hidden" name="perm[<?php echo $slug; ?>][entry]" value="No Access">
                                                <span class="text-muted">—</span>
                                            <?php else: ?>
                                                <select name="perm[<?php echo $slug; ?>][entry]" id="perm_<?php echo $slug; ?>_entry" class="access-select-custom">
                                                    <?php foreach ($entryLevels as $level): ?><option value="<?php echo $level; ?>" <?php echo $level === 'Access' ? 'selected' : ''; ?>><?php echo $level; ?></option><?php endforeach; ?>
                                                </select>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <select name="perm[<?php echo $slug; ?>][view]" id="perm_<?php echo $slug; ?>_view" class="access-select-custom">
                                                <?php foreach ($entryLevels as $level): ?><option value="<?php echo $level; ?>" <?php echo $level === 'Access' ? 'selected' : ''; ?>><?php echo $level; ?></option><?php endforeach; ?>
                                            </select>
                                        </td>
                                        <?php foreach (['edit', 'report'] as $field): ?>
                                            <?php if (($isViewReportOnly && $field === 'edit') || $isEntryViewOnly): ?>
                                                <td>
                                                    <input type="hidden" name="perm[<?php echo $slug; ?>][<?php echo $field; ?>]" value="No Access">
                                                    <span class="text-muted">—</span>
                                                </td>
                                                <?php continue; ?>
                                            <?php endif; ?>
                                            <?php
                                            $simpleField = $field === 'report' || $isAccessOnly;
                                            $othersField = $field === 'edit' && !$isAccessOnly;
                                            $fieldLevels = $simpleField ? $entryLevels : $accessLevels;
                                            $defaultLevel = $simpleField ? 'Access' : 'Same Day';
                                            ?>
                                            <td>
                                                <div class="access-field-combo">
                                                    <select name="perm[<?php echo $slug; ?>][<?php echo $field; ?>]" id="perm_<?php echo $slug; ?>_<?php echo $field; ?>" class="access-select-custom" onchange="toggleUserPermissionDays(this, 'wrap_days_<?php echo $slug; ?>_<?php echo $field; ?>')">
                                                        <?php foreach ($fieldLevels as $level): ?><option value="<?php echo $level; ?>" <?php echo $level === $defaultLevel ? 'selected' : ''; ?>><?php echo $level; ?></option><?php endforeach; ?>
                                                    </select>
                                                    <div class="access-days-input-wrap d-none" id="wrap_days_<?php echo $slug; ?>_<?php echo $field; ?>">
                                                        <span class="access-days-label">Day</span>
                                                        <input type="number" min="1" max="365" name="perm[<?php echo $slug; ?>][<?php echo $field; ?>_days]" id="days_<?php echo $slug; ?>_<?php echo $field; ?>" value="1" class="access-days-input">
                                                    </div>
                                                </div>
                                                <?php if ($othersField): ?>
                                                    <label class="access-sub-checkbox-wrap">
                                                        <input type="checkbox" name="perm[<?php echo $slug; ?>][<?php echo $field; ?>_others]" id="perm_<?php echo $slug; ?>_<?php echo $field; ?>_others" value="1">
                                                        <?php echo ucfirst($field); ?> Data Entered by others
                                                    </label>
                                                <?php endif; ?>
                                            </td>
                                        <?php endforeach; ?>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </fieldset>
            <div class="d-flex align-items-center justify-content-end gap-3 pt-3" id="userPermissionsButtons">
                <button type="button" class="btn-form-cancel" onclick="closeUserPermissions()">CLOSE</button>
                <button type="submit" class="btn-form-save" id="saveUserPermissionsButton">SAVE</button>
            </div>
        </form>
    </div>
</div>

<script>
    const userRoleStoreUrl = '<?php echo BASE_URL; ?>/user-role/store.php';
    const permissionsStoreUrl = '<?php echo BASE_URL; ?>/owner-doctor/store.php';
    const permissionModuleSlugs = <?php echo json_encode(array_keys($permissionModules)); ?>;
    const permissionGroups = <?php echo json_encode($permissionGroups); ?>;

    function cascadeParentPermission(parentSlug, field, value, isCheckbox = false) {
        const children = permissionGroups[parentSlug];
        if (!Array.isArray(children)) return;
        children.forEach(childSlug => {
            if (isCheckbox) {
                const cb = document.getElementById(`perm_${childSlug}_${field}`);
                if (cb) cb.checked = Boolean(value);
                return;
            }
            const el = document.getElementById(`perm_${childSlug}_${field}`) || document.getElementById(`days_${childSlug}_${field}`);
            if (el) {
                if (el.tagName === 'SELECT') setSelectLevel(el, value); else el.value = value;
                if (el.tagName === 'SELECT' && (field === 'edit' || field === 'report')) {
                    toggleUserPermissionDays(el, `wrap_days_${childSlug}_${field}`);
                }
            }
        });
    }

    document.addEventListener('DOMContentLoaded', () => {
        Object.keys(permissionGroups).forEach(parentSlug => {
            ['entry', 'view', 'edit', 'report'].forEach(field => {
                const sel = document.getElementById(`perm_${parentSlug}_${field}`);
                if (sel) {
                    sel.addEventListener('change', () => cascadeParentPermission(parentSlug, field, sel.value));
                }
            });
            ['edit', 'report'].forEach(field => {
                const daysInput = document.getElementById(`days_${parentSlug}_${field}`);
                if (daysInput) {
                    daysInput.addEventListener('input', () => cascadeParentPermission(parentSlug, `${field}_days_input`, daysInput.value));
                    daysInput.addEventListener('change', () => {
                        const children = permissionGroups[parentSlug] || [];
                        children.forEach(childSlug => {
                            const childDays = document.getElementById(`days_${childSlug}_${field}`);
                            if (childDays) childDays.value = daysInput.value;
                        });
                    });
                }
            });
            const editOthers = document.getElementById(`perm_${parentSlug}_edit_others`);
            if (editOthers) {
                editOthers.addEventListener('change', () => cascadeParentPermission(parentSlug, 'edit_others', editOthers.checked, true));
            }
        });
    });

    function openChangePassword(userId, userName) {
        document.getElementById('changePasswordForm').reset();
        document.getElementById('changePasswordUserId').value = userId;
        document.getElementById('changePasswordUserName').textContent = userName;
        document.getElementById('changePasswordModal').classList.remove('d-none');
    }

    function closeChangePassword() {
        document.getElementById('changePasswordModal').classList.add('d-none');
    }

    async function saveUserPassword(event) {
        event.preventDefault();
        const form = event.currentTarget;
        const password = document.getElementById('newUserPassword').value;
        const confirmPassword = document.getElementById('confirmUserPassword').value;
        const button = document.getElementById('saveUserPasswordButton');
        if (password !== confirmPassword) {
            showToast('Passwords do not match.', 'error');
            return;
        }
        button.disabled = true;
        try {
            const response = await fetch(userRoleStoreUrl, { method: 'POST', body: new FormData(form) });
            const data = await response.json();
            if (!response.ok || data.status !== 'success') throw new Error(data.message || 'Unable to change password.');
            showToast(data.message, 'success');
            closeChangePassword();
        } catch (error) {
            showToast(error.message || 'Unable to change password.', 'error');
        } finally {
            button.disabled = false;
        }
    }

    function closeUserPermissions() {
        document.getElementById('userPermissionsModal').classList.add('d-none');
    }

    async function openUserPermissions(userId, userName, doctorId, userType, isAdmin) {
        const modal = document.getElementById('userPermissionsModal');
        const form = document.getElementById('userPermissionsForm');
        const fields = document.getElementById('userPermissionsFields');
        const message = document.getElementById('userPermissionsMessage');
        const saveButton = document.getElementById('saveUserPermissionsButton');
        form.reset();
        document.getElementById('userPermissionsName').textContent = userName;
        document.getElementById('userPermissionsDoctorId').value = doctorId;
        document.getElementById('userPermissionsType').value = userType || '';
        message.classList.add('d-none');
        fields.classList.remove('d-none');
        fields.disabled = true;
        saveButton.classList.remove('d-none');
        saveButton.disabled = true;
        modal.classList.remove('d-none');

        if (isAdmin) {
            fields.classList.add('d-none');
            saveButton.classList.add('d-none');
            message.textContent = 'Administrator accounts have full access. Module permissions do not restrict administrator accounts.';
            message.classList.remove('d-none');
            return;
        }
        if (!doctorId || !userType) {
            fields.classList.add('d-none');
            saveButton.classList.add('d-none');
            message.textContent = 'This account is not linked to a supported Doctor/Staff profile, so module permissions cannot be edited here.';
            message.classList.remove('d-none');
            return;
        }

        copyUserAccess('all_same_day');
        try {
            const response = await fetch(permissionsStoreUrl, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: new URLSearchParams({ form_action: 'get_permissions', user_type: userType, entity_id: doctorId })
            });
            const data = await response.json();
            if (!response.ok || data.status !== 'success') throw new Error(data.message || 'Unable to load permissions.');
            populateUserPermissions(data.permissions || {});
            fields.disabled = false;
            saveButton.disabled = false;
        } catch (error) {
            closeUserPermissions();
            showToast(error.message || 'Unable to load permissions.', 'error');
        }
    }

    function populateUserPermissions(permissions) {
        permissionModuleSlugs.forEach(slug => {
            const rule = permissions[slug];
            if (!rule) return;
            const setLevel = (field, valueKey, daysKey) => {
                const select = document.getElementById(`perm_${slug}_${field}`);
                if (!select || !rule[valueKey]) return;
                setSelectLevel(select, rule[valueKey]);
                if (daysKey) {
                    const daysInput = document.getElementById(`days_${slug}_${field}`);
                    if (daysInput && rule[daysKey]) daysInput.value = rule[daysKey];
                    toggleUserPermissionDays(select, `wrap_days_${slug}_${field}`);
                }
            };
            setLevel('entry', 'allow_entry');
            setLevel('view', 'allow_view');
            setLevel('edit', 'allow_edit', 'edit_days');
            setLevel('report', 'view_report', 'report_days');
            const editOthers = document.getElementById(`perm_${slug}_edit_others`);
            if (editOthers) editOthers.checked = rule.edit_others == 1;
        });
    }

    // Access / No Access selects map any day-based level (Same Day, Any Day...) to Access.
    function setSelectLevel(select, level) {
        const hasOption = Array.from(select.options).some(o => o.value === level);
        select.value = hasOption ? level : (level === 'No Access' ? 'No Access' : 'Access');
    }

    function toggleUserPermissionDays(select, wrapId) {
        const wrap = document.getElementById(wrapId);
        if (wrap) wrap.classList.toggle('d-none', select.value !== 'Same Day +');
    }

    function copyUserAccess(preset) {
        if (!preset) return;
        const value = { all_same_day: 'Same Day', all_any_day: 'Any Day', all_no_access: 'No Access' }[preset];
        document.querySelectorAll('#userPermissionsAccessPane select.access-select-custom').forEach(select => {
            if (select.id.endsWith('_entry') || select.id.endsWith('_view') || select.id.endsWith('_report')) {
                select.value = preset === 'all_no_access' ? 'No Access' : 'Access';
            } else {
                setSelectLevel(select, value);
            }
            select.dispatchEvent(new Event('change', { bubbles: true }));
        });
    }

    async function saveUserPermissions(event) {
        event.preventDefault();
        const formData = new FormData(event.currentTarget);
        const fields = document.getElementById('userPermissionsFields');
        const button = document.getElementById('saveUserPermissionsButton');
        fields.disabled = true;
        button.disabled = true;
        try {
            const response = await fetch(permissionsStoreUrl, { method: 'POST', body: formData });
            const data = await response.json();
            if (!response.ok || data.status !== 'success') throw new Error(data.message || 'Unable to save permissions.');
            showToast(data.message, 'success');
            closeUserPermissions();
        } catch (error) {
            showToast(error.message || 'Unable to save permissions.', 'error');
        } finally {
            fields.disabled = false;
            button.disabled = false;
        }
    }
</script>

<?php require_once __DIR__ . '/../../../includes/footer.php'; ?>
