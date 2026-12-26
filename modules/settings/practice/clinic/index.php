<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\practice\clinic\index.php
$pageTitle = "Clinic Settings";
require_once __DIR__ . '/../../../../includes/header.php';
check_admin();

// Fetch Clinic Settings
$cQuery = "SELECT * FROM clinic_settings LIMIT 1";
$cRes = mysqli_query($conn, $cQuery);
$clinic = ($cRes && mysqli_num_rows($cRes) > 0) ? mysqli_fetch_assoc($cRes) : [];

$logo1 = $clinic['logo1'] ?? '';
$logo2 = $clinic['logo2'] ?? '';
$clinicName = $clinic['clinic_name'] ?? 'Roots dental clinic';
$billingName = $clinic['billing_name'] ?? 'Roots dental clinic';
$tagline = $clinic['tagline'] ?? '';
$ownerName = $clinic['owner_name'] ?? 'Dr. Ankit I sirodaria';
$website = $clinic['website'] ?? 'https://in.bestosys.com/';
$letterhead = $clinic['letterhead'] ?? '';
$letterheadExists = !empty($letterhead) && file_exists(__DIR__ . '/../../../../uploads/clinic/' . $letterhead);

$centerName = $clinic['center_name'] ?? 'Roots dental clinic';
$centerShortName = $clinic['center_short_name'] ?? 'Roots';
$addressLine1 = $clinic['address_line1'] ?? 'Opp. City Mall, Kalawad Road';
$addressLine2 = $clinic['address_line2'] ?? '';
$locality = $clinic['locality'] ?? 'Kalawad Road';
$city = $clinic['city'] ?? 'Rajkot';
$state = $clinic['state'] ?? 'Gujarat';
$pincode = $clinic['pincode'] ?? '360005';
$country = $clinic['country'] ?? 'India';
$areaCode = $clinic['area_code'] ?? '';
$phone = $clinic['phone'] ?? '+91 9723445566';

$primaryColor = $clinic['primary_color'] ?? '#05004E';
$secondaryColor = $clinic['secondary_color'] ?? '#0d6efd';

$statesList = [
    "Andhra Pradesh", "Arunachal Pradesh", "Assam", "Bihar", "Chhattisgarh", "Goa", "Gujarat", 
    "Haryana", "Himachal Pradesh", "Jharkhand", "Karnataka", "Kerala", "Madhya Pradesh", 
    "Maharashtra", "Manipur", "Meghalaya", "Mizoram", "Nagaland", "Odisha", "Punjab", 
    "Rajasthan", "Sikkim", "Tamil Nadu", "Telangana", "Tripura", "Uttar Pradesh", "Uttarakhand", "West Bengal", "Delhi"
];
?>

<div class="clinic-settings-container">
    <div class="mb-4">
        <h4 class="fw-bold mb-1 text-dark">Clinic & Center Settings</h4>
        <p class="text-muted small mb-0">Manage clinic branding, logos, theme colors, address & registration details</p>
    </div>

    <div class="clinic-settings-card">
        <form id="clinicSettingsForm" enctype="multipart/form-data">
            <input type="hidden" name="form_action" value="save_clinic_settings">

            <!-- SECTION 1: ORGANIZATION (Matching User Screenshot 1) -->
            <div class="clinic-settings-section-row">
                <div class="clinic-settings-label-col">
                    <h5 class="clinic-settings-section-title">Organization</h5>
                </div>
                <div class="clinic-settings-content-col">
                    <!-- Logo Row (Single Clinic Logo) -->
                    <div class="clinic-logos-flex">
                        <div class="clinic-logo-upload-box" onclick="document.getElementById('input_logo1').click()">
                            <input type="file" name="logo1" id="input_logo1" class="d-none" accept="image/*" onchange="previewLogo(this, 'preview_logo1')">
                            <div class="clinic-logo-preview-wrapper" id="preview_logo1">
                                <?php if (!empty($logo1) && file_exists(__DIR__ . '/../../../../uploads/clinic/' . $logo1)): ?>
                                    <img src="<?php echo BASE_URL . '/uploads/clinic/' . htmlspecialchars($logo1); ?>" alt="Clinic Logo" class="clinic-logo-img">
                                <?php else: ?>
                                    <i class="fa-solid fa-tooth clinic-logo-placeholder-icon"></i>
                                <?php endif; ?>
                                <span class="clinic-logo-edit-badge" title="Upload Logo"><i class="fa-solid fa-pen"></i></span>
                            </div>
                            <span class="clinic-logo-label-text">Upload Logo</span>
                        </div>
                    </div>

                    <!-- Clinic Name (Floating Label) -->
                    <div class="clinic-field-group">
                        <label class="clinic-field-label-floating">Clinic Name <span class="text-danger">*</span></label>
                        <input type="text" name="clinic_name" class="clinic-field-input" value="<?php echo htmlspecialchars($clinicName); ?>" required>
                    </div>

                    <!-- Billing Name (Floating Label) -->
                    <div class="clinic-field-group">
                        <label class="clinic-field-label-floating">Billing Name <span class="text-danger">*</span></label>
                        <input type="text" name="billing_name" class="clinic-field-input" value="<?php echo htmlspecialchars($billingName); ?>" required>
                    </div>

                    <!-- Tag Line (Floating Label) -->
                    <div class="clinic-field-group">
                        <label class="clinic-field-label-floating">Tag Line</label>
                        <input type="text" name="tagline" class="clinic-field-input" value="<?php echo htmlspecialchars($tagline); ?>" placeholder="Excellence in Dental Healthcare">
                    </div>

                    <!-- Owner Name (Floating Label) -->
                    <div class="clinic-field-group">
                        <label class="clinic-field-label-floating">Owner Name</label>
                        <input type="text" name="owner_name" class="clinic-field-input" value="<?php echo htmlspecialchars($ownerName); ?>">
                    </div>

                    <!-- Website (Floating Label) -->
                    <div class="clinic-field-group mb-0">
                        <label class="clinic-field-label-floating">Website</label>
                        <input type="text" name="website" class="clinic-field-input" value="<?php echo htmlspecialchars($website); ?>" placeholder="https://example.com">
                    </div>
                </div>
            </div>

            <!-- SECTION 2: LETTERHEAD (PDF only) -->
            <div class="clinic-settings-section-row">
                <div class="clinic-settings-label-col">
                    <h5 class="clinic-settings-section-title">Letterhead</h5>
                    <p class="text-muted small mb-0">Upload clinic letterhead (PDF only, max 10 MB)</p>
                </div>
                <div class="clinic-settings-content-col">
                    <input type="file" name="letterhead" id="input_letterhead" class="d-none" accept="application/pdf,.pdf" onchange="onLetterheadSelected(this)">
                    <input type="hidden" name="remove_letterhead" id="remove_letterhead" value="">
                    <div class="d-flex align-items-center flex-wrap gap-3 p-3 border rounded" style="border-style: dashed !important;">
                        <i class="fa-solid fa-file-pdf text-danger" style="font-size: 32px;"></i>
                        <div class="flex-grow-1" id="letterhead_info">
                            <?php if ($letterheadExists): ?>
                                <a href="<?php echo BASE_URL . '/uploads/clinic/' . htmlspecialchars($letterhead); ?>" target="_blank" class="fw-semibold text-decoration-none"><?php echo htmlspecialchars($letterhead); ?></a>
                                <div class="text-muted small">Current letterhead</div>
                            <?php else: ?>
                                <span class="fw-semibold text-muted">No letterhead uploaded</span>
                            <?php endif; ?>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-primary" onclick="document.getElementById('input_letterhead').click()">
                            <i class="fa-solid fa-upload me-1"></i><?php echo $letterheadExists ? 'Replace PDF' : 'Upload PDF'; ?>
                        </button>
                        <?php if ($letterheadExists): ?>
                            <button type="button" class="btn btn-sm btn-outline-danger" id="btn_remove_letterhead" onclick="removeLetterhead()">
                                <i class="fa-solid fa-trash me-1"></i>Remove
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- SECTION 3: THEME COLORS (User Requirement) -->
            <div class="clinic-settings-section-row">
                <div class="clinic-settings-label-col">
                    <h5 class="clinic-settings-section-title">Theme Colors</h5>
                    <p class="text-muted small mb-0">Controls system header, sidebar and buttons theme</p>
                </div>
                <div class="clinic-settings-content-col">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="fw-semibold text-muted small mb-1">Primary Color (Sidebar & Headers)</label>
                            <div class="clinic-color-picker-wrap">
                                <input type="color" id="primary_color_picker" class="clinic-color-swatch-input" value="<?php echo htmlspecialchars($primaryColor); ?>" onchange="syncColor('primary_color_text', this.value)">
                                <input type="text" name="primary_color" id="primary_color_text" class="clinic-color-text-input" value="<?php echo htmlspecialchars($primaryColor); ?>" onchange="syncColor('primary_color_picker', this.value)">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="fw-semibold text-muted small mb-1">Secondary Color (Active Buttons & Accents)</label>
                            <div class="clinic-color-picker-wrap">
                                <input type="color" id="secondary_color_picker" class="clinic-color-swatch-input" value="<?php echo htmlspecialchars($secondaryColor); ?>" onchange="syncColor('secondary_color_text', this.value)">
                                <input type="text" name="secondary_color" id="secondary_color_text" class="clinic-color-text-input" value="<?php echo htmlspecialchars($secondaryColor); ?>" onchange="syncColor('secondary_color_picker', this.value)">
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- SECTION 4: CENTER NAME (Matching User Screenshot 2) -->
            <div class="clinic-settings-section-row">
                <div class="clinic-settings-label-col">
                    <h5 class="clinic-settings-section-title">Center Name</h5>
                </div>
                <div class="clinic-settings-content-col">
                    <div class="row g-3">
                        <div class="col-md-8">
                            <div class="clinic-field-group mb-0">
                                <label class="clinic-field-label-floating">Center Name <span class="text-danger">*</span></label>
                                <input type="text" name="center_name" class="clinic-field-input" value="<?php echo htmlspecialchars($centerName); ?>" required>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="clinic-field-group mb-0">
                                <label class="clinic-field-label-floating">Short Name <span class="text-danger">*</span></label>
                                <input type="text" name="center_short_name" class="clinic-field-input" value="<?php echo htmlspecialchars($centerShortName); ?>" required>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- SECTION 5: ADDRESS (Matching User Screenshot 2) -->
            <div class="clinic-settings-section-row">
                <div class="clinic-settings-label-col">
                    <h5 class="clinic-settings-section-title">Address</h5>
                </div>
                <div class="clinic-settings-content-col">
                    <!-- Address Line 1 -->
                    <div class="clinic-field-group">
                        <label class="clinic-field-label-floating">Address Line 1</label>
                        <input type="text" name="address_line1" class="clinic-field-input" value="<?php echo htmlspecialchars($addressLine1); ?>">
                    </div>

                    <!-- Address Line 2 -->
                    <div class="clinic-field-group">
                        <label class="clinic-field-label-floating">Address Line 2</label>
                        <input type="text" name="address_line2" class="clinic-field-input" value="<?php echo htmlspecialchars($addressLine2); ?>">
                    </div>

                    <!-- Locality & City -->
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <div class="clinic-field-group mb-0">
                                <label class="clinic-field-label-floating">Locality</label>
                                <input type="text" name="locality" class="clinic-field-input" value="<?php echo htmlspecialchars($locality); ?>">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="clinic-field-group mb-0">
                                <label class="clinic-field-label-floating">City</label>
                                <input type="text" name="city" class="clinic-field-input" value="<?php echo htmlspecialchars($city); ?>">
                            </div>
                        </div>
                    </div>

                    <!-- State & Pin Code -->
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <div class="clinic-field-group mb-0">
                                <label class="clinic-field-label-floating">State</label>
                                <select name="state" class="clinic-field-select">
                                    <option value="">Select State</option>
                                    <?php foreach ($statesList as $st): ?>
                                        <option value="<?php echo $st; ?>" <?php echo ($state === $st) ? 'selected' : ''; ?>><?php echo $st; ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="clinic-field-group mb-0">
                                <label class="clinic-field-label-floating">Pin code</label>
                                <input type="text" name="pincode" class="clinic-field-input" value="<?php echo htmlspecialchars($pincode); ?>">
                            </div>
                        </div>
                    </div>

                    <!-- Country & Phone Number -->
                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="clinic-field-group mb-0">
                                <input type="text" name="country" class="clinic-field-input clinic-field-input-readonly" value="<?php echo htmlspecialchars($country); ?>" readonly>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="clinic-field-group mb-0">
                                <label class="clinic-field-label-floating">Phone Number</label>
                                <input type="text" name="phone" class="clinic-field-input" value="<?php echo htmlspecialchars($phone); ?>">
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Bottom Actions: CANCEL and SAVE (Matching Admin Submodules Standard) -->
            <div class="d-flex align-items-center justify-content-end gap-3 pt-4 border-top mt-4">
                <a href="<?php echo BASE_URL; ?>/clinic" class="btn-form-cancel">CANCEL</a>
                <button type="submit" class="btn-form-save">SAVE</button>
            </div>
        </form>
    </div>
</div>

<script>
function syncColor(targetId, val) {
    const el = document.getElementById(targetId);
    if (el) el.value = val;
}

function previewLogo(input, previewWrapId) {
    if (input.files && input.files[0]) {
        const reader = new FileReader();
        reader.onload = function(e) {
            const wrap = document.getElementById(previewWrapId);
            wrap.innerHTML = `<img src="${e.target.result}" alt="Preview" class="clinic-logo-img"><span class="clinic-logo-edit-badge"><i class="fa-solid fa-pen"></i></span>`;
        };
        reader.readAsDataURL(input.files[0]);
    }
}

function onLetterheadSelected(input) {
    const info = document.getElementById('letterhead_info');
    if (!input.files || !input.files[0]) return;
    const file = input.files[0];
    const isPdf = file.type === 'application/pdf' || file.name.toLowerCase().endsWith('.pdf');
    if (!isPdf) {
        alert('Only PDF files are allowed for letterhead.');
        input.value = '';
        return;
    }
    if (file.size > 10 * 1024 * 1024) {
        alert('Letterhead PDF must be 10 MB or smaller.');
        input.value = '';
        return;
    }
    document.getElementById('remove_letterhead').value = '';
    const nameEl = document.createElement('span');
    nameEl.className = 'fw-semibold';
    nameEl.textContent = file.name;
    info.innerHTML = '';
    info.appendChild(nameEl);
    info.insertAdjacentHTML('beforeend', '<div class="text-muted small">Selected - click SAVE to upload</div>');
}

function removeLetterhead() {
    document.getElementById('input_letterhead').value = '';
    document.getElementById('remove_letterhead').value = '1';
    document.getElementById('letterhead_info').innerHTML = '<span class="fw-semibold text-muted">Letterhead will be removed on SAVE</span>';
}

document.getElementById('clinicSettingsForm').addEventListener('submit', function(e) {
    e.preventDefault();
    const saveBtns = this.querySelectorAll('.btn-form-save');
    const origTexts = [];
    saveBtns.forEach(b => {
        origTexts.push(b.innerText);
        b.innerText = 'SAVING...';
        b.disabled = true;
    });

    const formData = new FormData(this);

    fetch('<?php echo BASE_URL; ?>/clinic/store.php', {
        method: 'POST',
        headers: {
            'X-Requested-With': 'XMLHttpRequest'
        },
        body: formData
    })
    .then(r => r.json())
    .then(data => {
        saveBtns.forEach((b, idx) => {
            b.innerText = origTexts[idx];
            b.disabled = false;
        });
        if (data.status === 'success') {
            if (typeof showToast === 'function') {
                showToast(data.message, 'success');
            } else {
                alert(data.message);
            }
            setTimeout(() => {
                window.location.reload();
            }, 1000);
        } else {
            alert('Error: ' + data.message);
        }
    })
    .catch(err => {
        saveBtns.forEach((b, idx) => {
            b.innerText = origTexts[idx];
            b.disabled = false;
        });
        alert('Server communication error.');
        console.error(err);
    });
});
</script>

<?php require_once __DIR__ . '/../../../../includes/footer.php'; ?>
