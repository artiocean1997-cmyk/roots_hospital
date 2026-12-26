<?php
// C:\xampp\htdocs\roots_hospital\modules\admin\accounting\payment_receive\index.php
require_once __DIR__ . '/../../../../config/db.php';
check_admin_module_access('accounting', 'view');

if (($_GET['ajax'] ?? '') === 'patients') {
    header('Content-Type: application/json; charset=utf-8');
    $q = trim($_GET['q'] ?? '');
    $where = '1';
    if ($q !== '') {
        $like = clean_input($conn, '%' . $q . '%');
        $where = "(CONCAT_WS(' ', name, middle_name, surname) LIKE '$like' OR phone LIKE '$like' OR patient_code LIKE '$like')";
    }
    $list = [];
    $res = mysqli_query($conn, "SELECT id, title, name, middle_name, surname, phone, patient_code FROM patients WHERE $where ORDER BY name ASC, surname ASC LIMIT 50");
    while ($res && ($p = mysqli_fetch_assoc($res))) {
        $list[] = [
            'id' => intval($p['id']),
            'name' => preg_replace('/\s+/', ' ', trim(($p['name'] ?? '') . ' ' . ($p['middle_name'] ?? '') . ' ' . ($p['surname'] ?? ''))),
            'phone' => $p['phone'] ?? '',
            'patient_code' => $p['patient_code'] ?? '',
        ];
    }
    echo json_encode($list);
    exit;
}

$pageTitle = 'Receive Payment';

$doctors = [];
$docRes = mysqli_query($conn, "SELECT id, title, first_name, middle_name, surname FROM doctors WHERE is_active = 1 ORDER BY first_name ASC, surname ASC");
while ($docRes && ($d = mysqli_fetch_assoc($docRes))) {
    $doctors[] = [
        'id' => intval($d['id']),
        'name' => preg_replace('/\s+/', ' ', trim(($d['title'] ?? '') . ' ' . ($d['first_name'] ?? '') . ' ' . ($d['middle_name'] ?? '') . ' ' . ($d['surname'] ?? ''))),
    ];
}
$defaultDoctorId = intval($_SESSION['doctor_id'] ?? 0);
if (!in_array($defaultDoctorId, array_column($doctors, 'id'), true)) {
    $defaultDoctorId = $doctors[0]['id'] ?? 0;
}

$bankAccounts = [];
$bnkRes = mysqli_query($conn, "SELECT bank_name, branch FROM bank_accounts WHERE is_active = 1 ORDER BY id ASC");
while ($bnkRes && ($b = mysqli_fetch_assoc($bnkRes))) {
    $lbl = trim($b['bank_name'] ?? '');
    if (!empty($b['branch'])) $lbl .= ' - ' . trim($b['branch']);
    if ($lbl !== '') $bankAccounts[] = $lbl;
}
$namedAccounts = ['cash_accounts' => [], 'wallets' => []];
foreach (array_keys($namedAccounts) as $table) {
    $accRes = mysqli_query($conn, "SELECT account_name FROM $table WHERE is_active = 1 ORDER BY is_default DESC, id ASC");
    while ($accRes && ($a = mysqli_fetch_assoc($accRes))) {
        $lbl = trim($a['account_name'] ?? '');
        if ($lbl !== '') $namedAccounts[$table][] = $lbl;
    }
}
$paymentModes = ['Bank', 'Cash', 'Wallet'];
$accountsByMode = [
    'Bank' => $bankAccounts,
    'Cash' => $namedAccounts['cash_accounts'],
    'Wallet' => $namedAccounts['wallets'],
];

require_once __DIR__ . '/../../../../includes/header.php';
?>
<style>
    .pr-form { max-width: 780px; }
    .pr-row { display: flex; align-items: flex-start; margin-bottom: 22px; }
    .pr-row-label { width: 140px; flex-shrink: 0; padding-top: 6px; font-size: 0.9rem; color: #334155; }
    .pr-row-body { flex: 1; max-width: 390px; }
    .pr-row-body.pr-wide { max-width: 390px; }
    .pr-field { position: relative; border: 1px solid #cbd5e1; border-radius: 4px; background: #fff; }
    .pr-field:focus-within { border-color: var(--theme-primary); }
    .pr-field > .pr-label { position: absolute; top: -7px; left: 8px; padding: 0 3px; background: #fff; font-size: 0.62rem; color: #64748b; line-height: 1; }
    .pr-field .form-control, .pr-field .form-select { border: 0; box-shadow: none; font-size: 0.82rem; padding: 6px 10px; background-color: transparent; }
    .pr-req { color: #dc2626; }
    .pr-inline { display: flex; gap: 12px; }
    .pr-inline > .pr-field { flex: 1; min-width: 0; }
    .pr-select-toggle { display: flex; align-items: center; justify-content: space-between; cursor: pointer; font-size: 0.82rem; padding: 6px 10px; min-height: 34px; }
    .pr-select-toggle .pr-placeholder { color: #94a3b8; }
    .pr-select-toggle .pr-select-text { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .pr-select-toggle i { font-size: 0.7rem; color: #475569; }
    .pr-patient-search { padding: 6px; border-bottom: 1px solid #e2e8f0; position: sticky; top: 0; background: #fff; }
    .pr-patient-list .dropdown-item.active { background: #eef2ff; color: inherit; }
    .pr-radios { display: flex; flex-wrap: wrap; gap: 14px; padding: 6px 10px; font-size: 0.78rem; color: #475569; }
    .pr-radios label { display: inline-flex; align-items: center; gap: 5px; cursor: pointer; margin: 0; }
    .pr-radios input { accent-color: var(--theme-primary); width: 15px; height: 15px; }
    .pr-patient-results { position: absolute; top: 100%; left: 0; right: 0; z-index: 30; max-height: 260px; overflow-y: auto; }
    .pr-patient-results .dropdown-item { white-space: normal; }
    .btn.pr-save { background: var(--theme-primary); border-color: var(--theme-primary); color: #fff; font-size: 0.8rem; font-weight: 600; padding: 5px 18px; }
    .btn.pr-save:hover, .btn.pr-save:focus, .btn.pr-save:active, .btn.pr-save:disabled { background: var(--theme-primary); border-color: var(--theme-primary); color: #fff; }
    .btn.pr-save:hover { opacity: .9; }
</style>

<div class="container-fluid py-3">
    <h6 class="mb-4 fw-semibold text-primary">Receive Payment</h6>

    <form id="prForm" class="pr-form" autocomplete="off" novalidate>
        <input type="hidden" name="form_action" value="receive_payment">

        <div class="pr-row">
            <div class="pr-row-label">Date</div>
            <div class="pr-row-body">
                <div class="pr-field">
                    <span class="pr-label">Date<span class="pr-req">*</span></span>
                    <input type="date" name="payment_date" id="prDate" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
                </div>
            </div>
        </div>

        <div class="pr-row">
            <div class="pr-row-label">Received From</div>
            <div class="pr-row-body">
                <div class="pr-inline">
                    <div class="pr-field" id="prPatientWrap">
                        <span class="pr-label">Patient<span class="pr-req">*</span></span>
                        <input type="hidden" name="patient_id" id="prPatientId">
                        <div class="pr-select-toggle" id="prPatientToggle" tabindex="0">
                            <span class="pr-select-text pr-placeholder" id="prPatientText">Select Patient</span>
                            <i class="fa-solid fa-chevron-down"></i>
                        </div>
                        <div class="dropdown-menu pr-patient-results shadow-sm p-0" id="prPatientResults">
                            <div class="pr-patient-search">
                                <input type="text" id="prPatientSearch" class="form-control form-control-sm" placeholder="Search name, mobile, code..." autocomplete="off">
                            </div>
                            <div class="pr-patient-list" id="prPatientList"></div>
                        </div>
                    </div>
                    <div class="pr-field">
                        <span class="pr-label">Doctor<span class="pr-req">*</span></span>
                        <select name="doctor_id" id="prDoctor" class="form-select" required>
                            <option value="">Select Doctor</option>
                            <?php foreach ($doctors as $doc): ?>
                                <option value="<?php echo $doc['id']; ?>" <?php echo $doc['id'] === $defaultDoctorId ? 'selected' : ''; ?>><?php echo htmlspecialchars($doc['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>
        </div>

        <div class="pr-row">
            <div class="pr-row-label">Payment</div>
            <div class="pr-row-body">
                <div class="pr-field mb-3" style="max-width: 195px;">
                    <input type="number" name="amount" id="prAmount" class="form-control" placeholder="Amount*" min="0.01" step="0.01" required>
                </div>
                <div class="pr-field">
                    <span class="pr-label">Payment Mode</span>
                    <div class="pr-radios">
                        <?php foreach ($paymentModes as $pm): ?>
                            <label><input type="radio" name="payment_mode" value="<?php echo htmlspecialchars($pm); ?>" <?php echo $pm === 'Cash' ? 'checked' : ''; ?>> <?php echo htmlspecialchars($pm); ?></label>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="pr-inline mt-3">
                    <div class="pr-field d-none" id="prAccountWrap">
                        <span class="pr-label">Account</span>
                        <select name="payment_account" id="prAccount" class="form-select"></select>
                    </div>
                    <div class="pr-field d-none" id="prAddInfoWrap">
                        <span class="pr-label" id="prAddInfoLabel">Additional Info</span>
                        <input type="text" name="payment_additional_info" id="prAddInfo" class="form-control" maxlength="255">
                    </div>
                </div>
            </div>
        </div>

        <div class="pr-row">
            <div class="pr-row-label">Notes</div>
            <div class="pr-row-body">
                <div class="pr-field">
                    <textarea name="notes" id="prNotes" class="form-control" rows="3" placeholder="Note"></textarea>
                </div>
            </div>
        </div>

        <div class="pr-row">
            <div class="pr-row-label"></div>
            <div class="pr-row-body text-end">
                <button type="submit" class="btn pr-save" id="prSaveBtn">SAVE</button>
            </div>
        </div>
    </form>
</div>

<script>
    (function() {
        const accountsByMode = <?php echo json_encode($accountsByMode); ?>;
        const addInfoLabels = { 'Bank': 'Cheque / Txn No.', 'Wallet': 'Txn No.' };
        const storeUrl = <?php echo json_encode(BASE_URL . '/payment-receive/store.php'); ?>;
        const form = document.getElementById('prForm');
        const patientWrap = document.getElementById('prPatientWrap');
        const patientIdEl = document.getElementById('prPatientId');
        const patientSearch = document.getElementById('prPatientSearch');
        const patientResults = document.getElementById('prPatientResults');
        const patientList = document.getElementById('prPatientList');
        const patientToggle = document.getElementById('prPatientToggle');
        const patientText = document.getElementById('prPatientText');
        const patientsUrl = <?php echo json_encode(BASE_URL . '/payment-receive?ajax=patients'); ?>;
        const accountWrap = document.getElementById('prAccountWrap');
        const accountEl = document.getElementById('prAccount');
        const addInfoWrap = document.getElementById('prAddInfoWrap');
        const addInfoEl = document.getElementById('prAddInfo');
        const saveBtn = document.getElementById('prSaveBtn');
        const escapeHtml = s => String(s || '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        const toast = (msg, type) => { if (typeof showToast === 'function') showToast(msg, type); else alert(msg); };

        function onPaymentModeChange() {
            const mode = form.querySelector('input[name="payment_mode"]:checked').value;
            const list = accountsByMode[mode] || [];
            accountEl.innerHTML = '';
            list.forEach(name => accountEl.add(new Option(name, name)));
            accountWrap.classList.toggle('d-none', list.length === 0);
            addInfoWrap.classList.toggle('d-none', mode === 'Cash');
            document.getElementById('prAddInfoLabel').textContent = addInfoLabels[mode] || 'Additional Info';
            if (mode === 'Cash') addInfoEl.value = '';
        }
        form.querySelectorAll('input[name="payment_mode"]').forEach(r => r.addEventListener('change', onPaymentModeChange));
        onPaymentModeChange();

        function hideResults() { patientResults.classList.remove('show'); }
        function selectPatient(id, label) {
            patientIdEl.value = id;
            patientText.textContent = label;
            patientText.classList.remove('pr-placeholder');
            hideResults();
        }
        function clearPatient() {
            patientIdEl.value = '';
            patientText.textContent = 'Select Patient';
            patientText.classList.add('pr-placeholder');
            patientSearch.value = '';
        }

        let searchTimer = null;
        let searchSeq = 0;
        async function loadPatients(q) {
            const seq = ++searchSeq;
            try {
                const res = await fetch(patientsUrl + '&q=' + encodeURIComponent(q));
                const data = await res.json();
                if (seq !== searchSeq) return;
                patientList.innerHTML = (!Array.isArray(data) || data.length === 0)
                    ? '<div class="dropdown-item-text text-muted small py-2">No patients found</div>'
                    : data.map(p => {
                        const meta = [p.patient_code, p.phone].filter(Boolean).join(' • ');
                        const label = p.name + (p.patient_code ? ' (' + p.patient_code + ')' : '');
                        return `<a href="#" class="dropdown-item py-2 border-bottom ${String(p.id) === patientIdEl.value ? 'active' : ''}" data-id="${p.id}" data-label="${escapeHtml(label)}">
                            <div class="fw-semibold small text-dark">${escapeHtml(p.name)}</div>
                            ${meta ? `<div class="text-muted small">${escapeHtml(meta)}</div>` : ''}
                        </a>`;
                    }).join('');
            } catch (e) {
                patientList.innerHTML = '<div class="dropdown-item-text text-danger small py-2">Unable to load patients</div>';
            }
        }
        function togglePatients() {
            if (patientResults.classList.contains('show')) return hideResults();
            patientResults.classList.add('show');
            patientSearch.value = '';
            loadPatients('');
            patientSearch.focus();
        }
        patientToggle.addEventListener('click', togglePatients);
        patientToggle.addEventListener('keydown', e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); togglePatients(); } });
        patientSearch.addEventListener('input', function() {
            clearTimeout(searchTimer);
            searchTimer = setTimeout(() => loadPatients(this.value.trim()), 200);
        });
        patientSearch.addEventListener('keydown', e => {
            if (e.key === 'Escape') hideResults();
            if (e.key === 'Enter') {
                e.preventDefault();
                const first = patientList.querySelector('a[data-id]');
                if (first) selectPatient(first.dataset.id, first.dataset.label);
            }
        });
        patientList.addEventListener('click', e => {
            const item = e.target.closest('a[data-id]');
            if (!item) return;
            e.preventDefault();
            selectPatient(item.dataset.id, item.dataset.label);
        });
        document.addEventListener('click', e => { if (!patientWrap.contains(e.target)) hideResults(); });

        form.addEventListener('submit', async e => {
            e.preventDefault();
            if (!form.payment_date.value) return toast('Please select a Date.', 'error');
            if (!patientIdEl.value) return toast('Please select a Patient.', 'error');
            if (!form.doctor_id.value) return toast('Please select a Doctor.', 'error');
            if (!(parseFloat(form.amount.value) > 0)) return toast('Please enter a valid Amount.', 'error');

            const fd = new FormData(form);
            if (accountWrap.classList.contains('d-none')) fd.delete('payment_account');
            saveBtn.disabled = true;
            try {
                const res = await fetch(storeUrl, { method: 'POST', body: fd });
                const data = await res.json();
                if (data.status !== 'success') throw new Error(data.message || 'Unable to save payment.');
                toast(data.message, 'success');
                const keepDate = form.payment_date.value;
                const keepDoctor = form.doctor_id.value;
                form.reset();
                form.payment_date.value = keepDate;
                form.doctor_id.value = keepDoctor;
                clearPatient();
                onPaymentModeChange();
            } catch (err) {
                toast(err.message || 'Unable to save payment.', 'error');
            } finally {
                saveBtn.disabled = false;
            }
        });
    })();
</script>

<?php require_once __DIR__ . '/../../../../includes/footer.php'; ?>
