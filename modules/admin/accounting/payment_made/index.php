<?php
// C:\xampp\htdocs\roots_hospital\modules\admin\accounting\payment_made\index.php
require_once __DIR__ . '/../../../../config/db.php';
check_admin_module_access('accounting', 'view');
ensure_payments_made_table($conn);

$clinicRes = mysqli_query($conn, "SELECT clinic_name, center_name, billing_name, address, phone FROM clinic_settings LIMIT 1");
$clinic = $clinicRes ? (mysqli_fetch_assoc($clinicRes) ?: []) : [];
$centerName = trim($clinic['center_name'] ?? '') ?: trim($clinic['clinic_name'] ?? '');

$printId = intval($_GET['print'] ?? 0);
if ($printId > 0) {
    $res = mysqli_query($conn, "SELECT pm.*, v.organization_name AS vendor_name,
            TRIM(CONCAT_WS(' ', d.title, d.first_name, d.middle_name, d.surname)) AS doctor_name,
            ea.account_name AS expense_account_name
        FROM payments_made pm
        LEFT JOIN inventory_vendors v ON v.id = pm.vendor_id
        LEFT JOIN doctors d ON d.id = pm.doctor_id
        LEFT JOIN accounts ea ON ea.id = pm.expense_account_id
        WHERE pm.id = $printId LIMIT 1");
    $pay = $res ? mysqli_fetch_assoc($res) : null;
    if (!$pay) {
        die('Payment not found.');
    }
    $paidTo = ['vendor' => $pay['vendor_name'], 'staff' => $pay['doctor_name'], 'expense' => $pay['expense_account_name']][$pay['made_to']] ?? '';
    $madeToLabel = ['vendor' => 'Vendor', 'staff' => 'Doctor/Staff', 'expense' => 'Expense Account'][$pay['made_to']] ?? '';
    $h = fn($s) => htmlspecialchars((string)$s);
    ?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Payment Voucher #<?php echo $pay['id']; ?></title>
    <style>
        body { font-family: Arial, sans-serif; font-size: 13px; color: #1e293b; margin: 30px; }
        .head { text-align: center; border-bottom: 2px solid #1e293b; padding-bottom: 10px; margin-bottom: 18px; }
        .head h2 { margin: 0 0 4px; }
        h3 { text-align: center; letter-spacing: 1px; margin: 0 0 18px; }
        table { width: 100%; border-collapse: collapse; }
        td { padding: 7px 8px; border: 1px solid #cbd5e1; vertical-align: top; }
        td.l { width: 30%; background: #f8fafc; font-weight: bold; }
        .sign { margin-top: 60px; display: flex; justify-content: space-between; }
        @media print { body { margin: 10mm; } }
    </style>
</head>
<body>
<div id="voucher">
    <div class="head lh-hide-with-letterhead">
        <h2><?php echo $h($clinic['billing_name'] ?? $clinic['clinic_name'] ?? ''); ?></h2>
        <div><?php echo $h($clinic['address'] ?? ''); ?></div>
        <div><?php echo $h($clinic['phone'] ?? ''); ?></div>
    </div>
    <h3>PAYMENT VOUCHER</h3>
    <table>
        <tr><td class="l">Voucher No.</td><td>PM-<?php echo str_pad($pay['id'], 5, '0', STR_PAD_LEFT); ?></td></tr>
        <tr><td class="l">Date</td><td><?php echo date('d/m/Y', strtotime($pay['payment_date'])); ?></td></tr>
        <tr><td class="l">Center</td><td><?php echo $h($pay['center_name']); ?></td></tr>
        <tr><td class="l">Paid To (<?php echo $h($madeToLabel); ?>)</td><td><?php echo $h($paidTo); ?></td></tr>
        <tr><td class="l">Payment Mode</td><td><?php echo $h($pay['payment_mode']); ?><?php echo $pay['payment_account'] ? ' - ' . $h($pay['payment_account']) : ''; ?></td></tr>
        <?php if (!empty($pay['reference_no'])): ?>
            <tr><td class="l">Reference No.</td><td><?php echo $h($pay['reference_no']); ?></td></tr>
        <?php endif; ?>
        <tr><td class="l">Amount</td><td><strong>&#8377; <?php echo number_format($pay['amount'], 2); ?></strong></td></tr>
        <?php if (!empty($pay['notes'])): ?>
            <tr><td class="l">Notes</td><td><?php echo nl2br($h($pay['notes'])); ?></td></tr>
        <?php endif; ?>
    </table>
    <div class="sign">
        <div>Receiver's Signature</div>
        <div>Authorised Signatory</div>
    </div>
</div>
    <?php require __DIR__ . '/../../../../includes/letterhead_config.php'; ?>
    <script>
        window.addEventListener('load', () => LetterheadPdf.print('#voucher', { mode: 'document', printCss: true }));
    </script>
</body>
</html>
    <?php
    exit;
}

$pageTitle = 'Payment Made';

$vendors = [];
$res = mysqli_query($conn, "SELECT id, organization_name FROM inventory_vendors WHERE is_active = 1 ORDER BY organization_name ASC");
while ($res && ($r = mysqli_fetch_assoc($res))) {
    $vendors[] = ['id' => intval($r['id']), 'name' => $r['organization_name']];
}

$staff = [];
$res = mysqli_query($conn, "SELECT id, title, first_name, middle_name, surname, role FROM doctors WHERE is_active = 1 ORDER BY first_name ASC, surname ASC");
while ($res && ($r = mysqli_fetch_assoc($res))) {
    $name = preg_replace('/\s+/', ' ', trim(($r['title'] ?? '') . ' ' . ($r['first_name'] ?? '') . ' ' . ($r['middle_name'] ?? '') . ' ' . ($r['surname'] ?? '')));
    $staff[] = ['id' => intval($r['id']), 'name' => $name . (!empty($r['role']) ? ' (' . $r['role'] . ')' : '')];
}

$expenseAccounts = [];
$res = mysqli_query($conn, "SELECT id, account_name, account_group FROM accounts WHERE is_active = 1 ORDER BY (account_type = 'Expenses') DESC, account_type ASC, account_group ASC, account_name ASC");
while ($res && ($r = mysqli_fetch_assoc($res))) {
    $expenseAccounts[] = ['id' => intval($r['id']), 'name' => $r['account_name'], 'group' => $r['account_group']];
}

$modeGroups = [
    'Bank' => 'Bank Accounts',
    'Cash' => 'Cash Accounts',
    'Wallet' => 'Online Wallets',
];
$accountsByMode = array_fill_keys(array_keys($modeGroups), []);
$groupToMode = array_flip($modeGroups);
$groupList = "'" . implode("','", array_map(fn($g) => mysqli_real_escape_string($conn, $g), $modeGroups)) . "'";
$res = mysqli_query($conn, "SELECT id, account_name, account_group FROM accounts WHERE is_active = 1 AND account_group IN ($groupList) ORDER BY is_default DESC, account_name ASC");
while ($res && ($r = mysqli_fetch_assoc($res))) {
    $accountsByMode[$groupToMode[$r['account_group']]][] = ['id' => intval($r['id']), 'name' => $r['account_name']];
}
$modeAccountLabels = [
    'Bank' => 'Bank Account',
    'Cash' => 'Cash Account',
    'Wallet' => 'Wallet Account',
];

require_once __DIR__ . '/../../../../includes/header.php';
?>
<style>
    .pm-form { max-width: 780px; }
    .pm-row { display: flex; align-items: flex-start; margin-bottom: 22px; }
    .pm-row-label { width: 150px; flex-shrink: 0; padding-top: 6px; font-size: 0.9rem; color: #334155; }
    .pm-row-body { flex: 1; max-width: 465px; }
    .pm-field { position: relative; border: 1px solid #cbd5e1; border-radius: 4px; background: #fff; }
    .pm-field:focus-within { border-color: var(--theme-primary); }
    .pm-field > .pm-label { position: absolute; top: -7px; left: 8px; padding: 0 3px; background: #fff; font-size: 0.62rem; color: #64748b; line-height: 1; }
    .pm-field .form-control, .pm-field .form-select { border: 0; box-shadow: none; font-size: 0.82rem; padding: 6px 10px; background-color: transparent; }
    .pm-req { color: #dc2626; }
    .pm-inline { display: flex; gap: 10px; }
    .pm-inline > .pm-field { flex: 1; min-width: 0; }
    .pm-upload { border: 1px solid #e2e8f0; border-radius: 10px; padding: 26px 16px 14px; text-align: center; }
    .pm-upload-btn { background: #f1f5f9; border: 1px solid #e2e8f0; border-radius: 6px; font-size: 0.82rem; color: #334155; padding: 7px 14px; }
    .pm-upload-btn:hover { background: #e2e8f0; }
    .pm-upload-hint { font-size: 0.66rem; color: #94a3b8; margin-top: 6px; }
    .pm-files { display: flex; flex-wrap: wrap; gap: 6px; justify-content: center; margin-top: 10px; }
    .pm-file { display: inline-flex; align-items: center; gap: 6px; background: #eef2ff; border-radius: 12px; padding: 2px 10px; font-size: 0.72rem; color: #334155; max-width: 100%; }
    .pm-file span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; max-width: 200px; }
    .pm-file button { border: 0; background: none; padding: 0; color: #64748b; line-height: 1; }
    .pm-madeto-label { font-size: 0.78rem; color: #94a3b8; margin-bottom: 4px; }
    .pm-madeto { display: flex; flex-direction: column; gap: 14px; padding: 4px 0 4px 62px; font-size: 0.84rem; color: #334155; }
    .pm-madeto label, .pm-radios label { display: inline-flex; align-items: center; gap: 8px; cursor: pointer; margin: 0; }
    .pm-madeto input, .pm-radios input { accent-color: var(--theme-primary); width: 15px; height: 15px; }
    .pm-radios { display: flex; flex-wrap: wrap; gap: 14px; padding: 8px 10px 6px; font-size: 0.8rem; color: #475569; }
    .pm-print { font-size: 0.84rem; color: #334155; display: inline-flex; align-items: center; gap: 8px; cursor: pointer; }
    .pm-print input { accent-color: var(--theme-primary); width: 15px; height: 15px; }
    .btn.pm-save { background: var(--theme-primary); border-color: var(--theme-primary); color: #fff; font-size: 0.8rem; font-weight: 600; padding: 5px 18px; }
    .btn.pm-save:hover, .btn.pm-save:focus, .btn.pm-save:active, .btn.pm-save:disabled { background: var(--theme-primary); border-color: var(--theme-primary); color: #fff; }
    .btn.pm-save:hover { opacity: .9; }
</style>

<div class="container-fluid py-3">
    <h6 class="mb-4 fw-semibold text-primary">Payment Made</h6>

    <form id="pmForm" class="pm-form" autocomplete="off" novalidate enctype="multipart/form-data">
        <input type="hidden" name="form_action" value="make_payment">

        <div class="pm-row">
            <div class="pm-row-label">Payment Made</div>
            <div class="pm-row-body">
                <div class="pm-inline mb-3">
                    <div class="pm-field">
                        <span class="pm-label">Date<span class="pm-req">*</span></span>
                        <input type="date" name="payment_date" id="pmDate" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
                    </div>
                    <input type="hidden" name="center_name" value="<?php echo htmlspecialchars($centerName); ?>">
                </div>

                <div class="pm-upload mb-4">
                    <input type="file" id="pmFileInput" class="d-none" multiple accept=".jpg,.jpeg,.png,.webp,.gif,.pdf,.doc,.docx,.xls,.xlsx">
                    <button type="button" class="pm-upload-btn" id="pmUploadBtn"><i class="fa-solid fa-arrow-up-from-bracket me-2"></i>Upload your Files</button>
                    <div class="pm-upload-hint">Maximum file size allowed is 3 MB</div>
                    <div class="pm-files" id="pmFiles"></div>
                </div>

                <div class="pm-madeto-label">Made to<span class="pm-req">*</span></div>
                <div class="pm-madeto mb-4">
                    <label><input type="radio" name="made_to" value="vendor" checked> Vendor</label>
                    <label><input type="radio" name="made_to" value="staff"> Doctor/Staff (payments other than compensation)</label>
                    <label><input type="radio" name="made_to" value="expense"> Expense Account (including compensation to Doctor/Staff)</label>
                </div>

                <div class="pm-field mb-3" data-made-to="vendor">
                    <span class="pm-label">Vendor<span class="pm-req">*</span></span>
                    <select name="vendor_id" id="pmVendor" class="form-select">
                        <option value="">Select Vendor</option>
                        <?php foreach ($vendors as $v): ?>
                            <option value="<?php echo $v['id']; ?>"><?php echo htmlspecialchars($v['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="pm-field mb-3 d-none" data-made-to="staff">
                    <span class="pm-label">Doctor/Staff<span class="pm-req">*</span></span>
                    <select name="doctor_id" id="pmStaff" class="form-select">
                        <option value="">Select Doctor/Staff</option>
                        <?php foreach ($staff as $s): ?>
                            <option value="<?php echo $s['id']; ?>"><?php echo htmlspecialchars($s['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="pm-field mb-3 d-none" data-made-to="expense">
                    <span class="pm-label">Expense Account<span class="pm-req">*</span></span>
                    <select name="expense_account_id" id="pmExpense" class="form-select">
                        <option value="">Select Expense Account</option>
                        <?php
                        $lastGroup = null;
                        foreach ($expenseAccounts as $a):
                            if ($a['group'] !== $lastGroup):
                                if ($lastGroup !== null) echo '</optgroup>';
                                echo '<optgroup label="' . htmlspecialchars($a['group']) . '">';
                                $lastGroup = $a['group'];
                            endif;
                        ?>
                            <option value="<?php echo $a['id']; ?>"><?php echo htmlspecialchars($a['name']); ?></option>
                        <?php endforeach; if ($lastGroup !== null) echo '</optgroup>'; ?>
                    </select>
                </div>

                <div class="pm-field mb-3">
                    <span class="pm-label">Payment Mode</span>
                    <div class="pm-radios">
                        <?php foreach (array_keys($modeGroups) as $mode): ?>
                            <label><input type="radio" name="payment_mode" value="<?php echo htmlspecialchars($mode); ?>" <?php echo $mode === 'Cash' ? 'checked' : ''; ?>> <?php echo htmlspecialchars($mode); ?></label>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="pm-inline mb-3">
                    <div class="pm-field">
                        <span class="pm-label"><span id="pmAccountLabel">Cash Account</span><span class="pm-req">*</span></span>
                        <select name="payment_account_id" id="pmAccount" class="form-select"></select>
                    </div>
                    <div class="pm-field d-none" id="pmRefWrap">
                        <span class="pm-label" id="pmRefLabel">Reference No.</span>
                        <input type="text" name="reference_no" id="pmRef" class="form-control" maxlength="255">
                    </div>
                </div>
                <div class="pm-field">
                    <input type="number" name="amount" id="pmAmount" class="form-control" placeholder="Amount*" min="0.01" step="0.01" required>
                </div>
            </div>
        </div>

        <div class="pm-row">
            <div class="pm-row-label">Notes</div>
            <div class="pm-row-body">
                <div class="pm-field mb-3">
                    <textarea name="notes" id="pmNotes" class="form-control" rows="3" placeholder="Note"></textarea>
                </div>
                <label class="pm-print"><input type="checkbox" id="pmPrint"> Print Payment</label>
            </div>
        </div>

        <div class="pm-row">
            <div class="pm-row-label"></div>
            <div class="pm-row-body text-end">
                <button type="submit" class="btn pm-save" id="pmSaveBtn">SAVE</button>
            </div>
        </div>
    </form>
</div>

<script>
    (function() {
        const accountsByMode = <?php echo json_encode($accountsByMode); ?>;
        const accountLabels = <?php echo json_encode($modeAccountLabels); ?>;
        const refLabels = { 'Bank': 'Cheque / Txn No.', 'Wallet': 'Txn No.' };
        const madeToSelects = { vendor: 'pmVendor', staff: 'pmStaff', expense: 'pmExpense' };
        const madeToNames = { vendor: 'Vendor', staff: 'Doctor/Staff', expense: 'Expense Account' };
        const storeUrl = <?php echo json_encode(BASE_URL . '/payment-made/store.php'); ?>;
        const printUrl = <?php echo json_encode(BASE_URL . '/payment-made?print='); ?>;
        const maxFileSize = 3 * 1024 * 1024;
        const form = document.getElementById('pmForm');
        const accountEl = document.getElementById('pmAccount');
        const refWrap = document.getElementById('pmRefWrap');
        const refEl = document.getElementById('pmRef');
        const fileInput = document.getElementById('pmFileInput');
        const filesWrap = document.getElementById('pmFiles');
        const saveBtn = document.getElementById('pmSaveBtn');
        const escapeHtml = s => String(s || '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        const toast = (msg, type) => { if (typeof showToast === 'function') showToast(msg, type); else alert(msg); };
        let files = [];

        const madeTo = () => form.querySelector('input[name="made_to"]:checked').value;

        function onMadeToChange() {
            const current = madeTo();
            form.querySelectorAll('[data-made-to]').forEach(el => {
                const active = el.dataset.madeTo === current;
                el.classList.toggle('d-none', !active);
                if (!active) el.querySelector('select').value = '';
            });
        }
        form.querySelectorAll('input[name="made_to"]').forEach(r => r.addEventListener('change', onMadeToChange));

        function onPaymentModeChange() {
            const mode = form.querySelector('input[name="payment_mode"]:checked').value;
            const list = accountsByMode[mode] || [];
            accountEl.innerHTML = '';
            if (list.length === 0) accountEl.add(new Option('No account configured', ''));
            list.forEach(a => accountEl.add(new Option(a.name, a.id)));
            document.getElementById('pmAccountLabel').textContent = accountLabels[mode] || 'Account';
            refWrap.classList.toggle('d-none', mode === 'Cash');
            document.getElementById('pmRefLabel').textContent = refLabels[mode] || 'Reference No.';
            if (mode === 'Cash') refEl.value = '';
        }
        form.querySelectorAll('input[name="payment_mode"]').forEach(r => r.addEventListener('change', onPaymentModeChange));
        onPaymentModeChange();

        function renderFiles() {
            filesWrap.innerHTML = files.map((f, i) => `<span class="pm-file"><span title="${escapeHtml(f.name)}">${escapeHtml(f.name)}</span><button type="button" data-idx="${i}" aria-label="Remove"><i class="fa-solid fa-xmark"></i></button></span>`).join('');
        }
        document.getElementById('pmUploadBtn').addEventListener('click', () => fileInput.click());
        fileInput.addEventListener('change', () => {
            Array.from(fileInput.files).forEach(f => {
                if (f.size > maxFileSize) toast(`"${f.name}" is larger than 3 MB.`, 'error');
                else files.push(f);
            });
            fileInput.value = '';
            renderFiles();
        });
        filesWrap.addEventListener('click', e => {
            const btn = e.target.closest('button[data-idx]');
            if (!btn) return;
            files.splice(parseInt(btn.dataset.idx, 10), 1);
            renderFiles();
        });

        form.addEventListener('submit', async e => {
            e.preventDefault();
            const current = madeTo();
            if (!form.payment_date.value) return toast('Please select a Date.', 'error');
            if (!document.getElementById(madeToSelects[current]).value) return toast('Please select a ' + madeToNames[current] + '.', 'error');
            if (!accountEl.value) return toast('Please select an account for the payment mode.', 'error');
            if (!(parseFloat(form.amount.value) > 0)) return toast('Please enter a valid Amount.', 'error');

            const fd = new FormData(form);
            files.forEach(f => fd.append('attachments[]', f));
            const printWin = document.getElementById('pmPrint').checked ? window.open('', '_blank') : null;
            saveBtn.disabled = true;
            try {
                const res = await fetch(storeUrl, { method: 'POST', body: fd });
                const data = await res.json();
                if (data.status !== 'success') throw new Error(data.message || 'Unable to save payment.');
                toast(data.message, 'success');
                if (printWin) printWin.location = printUrl + data.id;
                const keepDate = form.payment_date.value;
                const keepCenter = form.center_name.value;
                form.reset();
                form.payment_date.value = keepDate;
                form.center_name.value = keepCenter;
                files = [];
                renderFiles();
                onMadeToChange();
                onPaymentModeChange();
            } catch (err) {
                if (printWin) printWin.close();
                toast(err.message || 'Unable to save payment.', 'error');
            } finally {
                saveBtn.disabled = false;
            }
        });
    })();
</script>

<?php require_once __DIR__ . '/../../../../includes/footer.php'; ?>
