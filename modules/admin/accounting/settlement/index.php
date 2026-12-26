<?php
// C:\xampp\htdocs\roots_hospital\modules\admin\accounting\settlement\index.php
require_once __DIR__ . '/../../../../config/db.php';
check_admin_module_access('accounting', 'view');
ensure_payment_settlements_table($conn);

$pageTitle = 'Settlements';

$isValidDate = fn($d) => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d);
$today = date('Y-m-d');
$fromDate = trim($_GET['from_date'] ?? $today);
$toDate = trim($_GET['to_date'] ?? $today);
if (!$isValidDate($fromDate)) $fromDate = $today;
if (!$isValidDate($toDate)) $toDate = $today;
if ($fromDate > $toDate) [$fromDate, $toDate] = [$toDate, $fromDate];
$datePresets = ['today' => 'Today', 'yesterday' => 'Yesterday', 'this_month' => 'This Month', 'last_month' => 'Last Month', 'this_year' => 'This Year'];
$datePreset = isset($_GET['date_preset']) ? trim($_GET['date_preset']) : 'today';
if ($datePreset !== '' && !isset($datePresets[$datePreset])) $datePreset = '';

$accountTypes = ['Bank' => 'Bank', 'Cash' => 'Cash', 'Wallet' => 'Wallet'];
$accountType = isset($accountTypes[$_GET['account_type'] ?? '']) ? $_GET['account_type'] : 'Bank';

$accountsByType = ['Bank' => [], 'Cash' => [], 'Wallet' => []];
$bnkRes = mysqli_query($conn, "SELECT bank_name, branch FROM bank_accounts WHERE is_active = 1 ORDER BY id ASC");
while ($bnkRes && ($b = mysqli_fetch_assoc($bnkRes))) {
    $lbl = trim($b['bank_name'] ?? '');
    if (!empty($b['branch'])) $lbl .= ' - ' . trim($b['branch']);
    if ($lbl !== '') $accountsByType['Bank'][] = $lbl;
}
foreach (['Cash' => 'cash_accounts', 'Wallet' => 'wallets'] as $type => $table) {
    $accRes = mysqli_query($conn, "SELECT account_name FROM $table WHERE is_active = 1 ORDER BY is_default DESC, id ASC");
    while ($accRes && ($a = mysqli_fetch_assoc($accRes))) {
        $lbl = trim($a['account_name'] ?? '');
        if ($lbl !== '') $accountsByType[$type][] = $lbl;
    }
}
$account = trim($_GET['account'] ?? '');
if ($account !== '' && !in_array($account, $accountsByType[$accountType], true)) $account = '';

$fromEsc = clean_input($conn, $fromDate);
$toEsc = clean_input($conn, $toDate);
$typeEsc = clean_input($conn, strtolower($accountType));
$where = "p.payment_date BETWEEN '$fromEsc' AND '$toEsc' AND LOWER(TRIM(COALESCE(NULLIF(p.payment_method, ''), 'Cash'))) = '$typeEsc'";
if ($account !== '') {
    $accEsc = clean_input($conn, strtolower($account));
    $where .= " AND LOWER(TRIM(p.payment_account)) = '$accEsc'";
}

$rows = [];
$res = mysqli_query($conn, "SELECT p.id, p.patient_id, p.amount, p.payment_method, p.payment_account, p.payment_additional_info,
                                   p.payment_date, p.notes, ps.settled_at,
                                   pt.title, pt.name, pt.middle_name, pt.surname, pt.patient_code
                            FROM payments p
                            INNER JOIN patients pt ON pt.id = p.patient_id
                            LEFT JOIN payment_settlements ps ON ps.payment_id = p.id
                            WHERE $where
                            ORDER BY p.payment_date ASC, p.id ASC");
while ($res && ($r = mysqli_fetch_assoc($res))) {
    $title = trim($r['title'] ?? '');
    $baseName = preg_replace('/\s+/', ' ', trim(($r['name'] ?? '') . ' ' . ($r['middle_name'] ?? '') . ' ' . ($r['surname'] ?? '')));
    $titleBare = rtrim($title, '.');
    if ($titleBare !== '' && preg_match('/^' . preg_quote($titleBare, '/') . '\.?(\s|$)/i', $baseName)) $title = '';
    $infoParts = ['Mode: ' . (trim($r['payment_method'] ?? '') ?: 'Cash')];
    if (trim($r['payment_account'] ?? '') !== '') $infoParts[] = 'Account: ' . trim($r['payment_account']);
    $infoParts[] = !empty($r['settled_at']) ? 'Settled on: ' . date('j M, Y h:i A', strtotime($r['settled_at'])) : 'Not settled';
    $rows[] = [
        'id' => intval($r['id']),
        'patient_id' => intval($r['patient_id']),
        'date' => $r['payment_date'],
        'code' => trim($r['patient_code'] ?? ''),
        'name' => trim($title . ' ' . $baseName),
        'amount' => round(floatval($r['amount']), 2),
        'additional' => trim($r['payment_additional_info'] ?? ''),
        'notes' => trim($r['notes'] ?? ''),
        'settled' => !empty($r['settled_at']),
        'tooltip' => implode("\n", $infoParts),
    ];
}
$totalAmount = array_sum(array_column($rows, 'amount'));

$pageUrl = BASE_URL . '/settlements';
$fmt = fn($n) => number_format($n, 2);

require_once __DIR__ . '/../../../../includes/header.php';
?>
<style>
    .st-filter-row { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 12px; }
    .st-filter-row .form-label { font-size: 0.72rem; color: #475569; margin-bottom: 2px; }
    .st-filter-row .form-control, .st-filter-row .form-select { min-width: 150px; }
    .st-range-label { font-size: 0.85rem; color: #334155; padding-bottom: 6px; }
    .st-table-box { width: 100%; border: 1px solid #cbd5e1; }
    .st-table th { font-size: 0.72rem; font-weight: 600; color: #334155; white-space: nowrap; text-transform: uppercase; }
    .st-table td { font-size: 0.82rem; color: #334155; vertical-align: middle; }
    .st-table a.st-patient { color: inherit; text-decoration: none; }
    .st-table a.st-patient:hover { color: var(--theme-primary); text-decoration: underline; }
    .st-sort-btn, .st-filter-btn { background: none; border: 0; padding: 0 0 0 8px; color: #475569; font-size: 0.78rem; cursor: pointer; }
    .st-sort-btn.active, .st-filter-btn.active { color: var(--theme-primary); }
    .st-filter-pop { position: absolute; z-index: 20; background: #fff; border: 1px solid #e2e8f0; border-radius: 6px; padding: 8px; box-shadow: 0 6px 16px rgba(15, 23, 42, .12); min-width: 180px; }
    .st-info { color: #94a3b8; cursor: help; }
    .st-check { width: 18px; height: 18px; cursor: pointer; }
    .st-total-row td { background: #e5e7eb; font-weight: 500; }
</style>

<div class="container-fluid py-3">
    <h5 class="mb-3 fw-semibold text-primary">Settlements</h5>

    <form method="GET" action="<?php echo htmlspecialchars($pageUrl); ?>" class="st-filter-row mb-4" id="stFilterForm">
        <span class="st-range-label">From</span>
        <div>
            <input type="date" name="from_date" id="stFromDate" class="form-control form-control-sm" value="<?php echo htmlspecialchars($fromDate); ?>" required>
        </div>
        <span class="st-range-label">to</span>
        <div>
            <input type="date" name="to_date" id="stToDate" class="form-control form-control-sm" value="<?php echo htmlspecialchars($toDate); ?>" required>
        </div>
        <div>
            <label class="form-label" for="stDatePreset">Date</label>
            <select name="date_preset" id="stDatePreset" class="form-select form-select-sm">
                <option value="">Custom</option>
                <?php foreach ($datePresets as $pKey => $pLabel): ?>
                    <option value="<?php echo $pKey; ?>" <?php echo $datePreset === $pKey ? 'selected' : ''; ?>><?php echo $pLabel; ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="form-label" for="stAccountType">Account Type</label>
            <select name="account_type" id="stAccountType" class="form-select form-select-sm">
                <?php foreach ($accountTypes as $tKey => $tLabel): ?>
                    <option value="<?php echo $tKey; ?>" <?php echo $accountType === $tKey ? 'selected' : ''; ?>><?php echo $tLabel; ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="form-label" for="stAccount">Account</label>
            <select name="account" id="stAccount" class="form-select form-select-sm"></select>
        </div>
        <div class="d-flex gap-2">
            <button type="submit" class="btn btn-primary btn-sm px-4">View</button>
            <a href="<?php echo htmlspecialchars($pageUrl); ?>" class="btn btn-secondary btn-sm px-4">Reset</a>
        </div>
    </form>

    <div class="st-table-box table-responsive">
        <table class="table mb-0 st-table" id="stTable">
            <thead>
                <tr>
                    <th>Receipt #<button type="button" class="st-sort-btn" data-sort="id" title="Sort"><i class="fa-solid fa-arrow-down-up-across-line"></i></button></th>
                    <th>Date<button type="button" class="st-sort-btn" data-sort="date" title="Sort"><i class="fa-solid fa-arrow-down-up-across-line"></i></button><button type="button" class="st-filter-btn" data-col="date" title="Filter"><i class="fa-solid fa-filter"></i></button></th>
                    <th>Patient ID</th>
                    <th>Name</th>
                    <th class="text-end">Amount</th>
                    <th>Additional Info</th>
                    <th>Notes</th>
                    <th style="width: 40px;"></th>
                    <th class="text-center" style="width: 50px;"><input type="checkbox" class="form-check-input st-check" id="stCheckAll" title="Settle all" <?php echo empty($rows) ? 'disabled' : ''; ?>></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr><td colspan="9" class="text-center text-muted py-4">No receipts found for the selected filters.</td></tr>
                <?php endif; ?>
                <?php foreach ($rows as $r): ?>
                    <tr class="st-row" data-id="<?php echo $r['id']; ?>" data-date="<?php echo htmlspecialchars($r['date']); ?>" data-amount="<?php echo $r['amount']; ?>"
                        data-date-text="<?php echo htmlspecialchars(strtolower(date('j M, Y', strtotime($r['date'])))); ?>">
                        <td><?php echo $r['id']; ?></td>
                        <td class="text-nowrap"><?php echo date('j M, Y', strtotime($r['date'])); ?></td>
                        <td><?php echo htmlspecialchars($r['code']); ?></td>
                        <td><a href="<?php echo BASE_URL; ?>/patients/view?id=<?php echo $r['patient_id']; ?>" class="st-patient"><?php echo htmlspecialchars($r['name']); ?></a></td>
                        <td class="text-end"><?php echo $fmt($r['amount']); ?></td>
                        <td><?php echo htmlspecialchars($r['additional']); ?></td>
                        <td><?php echo htmlspecialchars($r['notes']); ?></td>
                        <td class="text-center"><i class="fa-solid fa-circle-info st-info" title="<?php echo htmlspecialchars($r['tooltip']); ?>"></i></td>
                        <td class="text-center"><input type="checkbox" class="form-check-input st-check st-row-check" value="<?php echo $r['id']; ?>" <?php echo $r['settled'] ? 'checked' : ''; ?>></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <?php if (!empty($rows)): ?>
                <tfoot>
                    <tr class="st-total-row">
                        <td colspan="4" id="stCount">Count: <?php echo count($rows); ?></td>
                        <td class="text-end" id="stTotal"><?php echo $fmt($totalAmount); ?></td>
                        <td colspan="4"></td>
                    </tr>
                </tfoot>
            <?php endif; ?>
        </table>
    </div>
</div>

<script>
    (function() {
        const accountsByType = <?php echo json_encode($accountsByType); ?>;
        const selectedAccount = <?php echo json_encode($account); ?>;
        const storeUrl = <?php echo json_encode(BASE_URL . '/settlements/store.php'); ?>;
        const typeEl = document.getElementById('stAccountType');
        const accountEl = document.getElementById('stAccount');
        const fromEl = document.getElementById('stFromDate');
        const toEl = document.getElementById('stToDate');
        const presetEl = document.getElementById('stDatePreset');
        const tbody = document.querySelector('#stTable tbody');
        const checkAll = document.getElementById('stCheckAll');

        function fillAccounts(selected) {
            const list = accountsByType[typeEl.value] || [];
            accountEl.innerHTML = '';
            accountEl.add(new Option('All', ''));
            list.forEach(name => accountEl.add(new Option(name, name, false, name === selected)));
        }
        fillAccounts(selectedAccount);
        typeEl.addEventListener('change', () => fillAccounts(''));

        const pad = n => String(n).padStart(2, '0');
        const fmtDate = d => d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate());
        presetEl.addEventListener('change', function() {
            const now = new Date();
            const y = now.getFullYear(), m = now.getMonth(), d = now.getDate();
            const ranges = {
                today: [now, now],
                yesterday: [new Date(y, m, d - 1), new Date(y, m, d - 1)],
                this_month: [new Date(y, m, 1), new Date(y, m + 1, 0)],
                last_month: [new Date(y, m - 1, 1), new Date(y, m, 0)],
                this_year: [new Date(y, 0, 1), new Date(y, 11, 31)],
            };
            if (!ranges[this.value]) return;
            fromEl.value = fmtDate(ranges[this.value][0]);
            toEl.value = fmtDate(ranges[this.value][1]);
        });
        [fromEl, toEl].forEach(el => el.addEventListener('change', () => { presetEl.value = ''; }));

        const rows = () => Array.from(tbody.querySelectorAll('tr.st-row'));
        const visibleRows = () => rows().filter(tr => tr.style.display !== 'none');

        function refreshSummary() {
            const vis = visibleRows();
            const countEl = document.getElementById('stCount');
            const totalEl = document.getElementById('stTotal');
            if (countEl) countEl.textContent = 'Count: ' + vis.length;
            if (totalEl) totalEl.textContent = vis.reduce((s, tr) => s + parseFloat(tr.dataset.amount || 0), 0).toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            if (checkAll) {
                const checks = vis.map(tr => tr.querySelector('.st-row-check'));
                checkAll.checked = checks.length > 0 && checks.every(c => c.checked);
                checkAll.indeterminate = !checkAll.checked && checks.some(c => c.checked);
            }
        }
        refreshSummary();

        const sortState = { key: null, dir: 1 };
        document.querySelectorAll('.st-sort-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                const key = btn.dataset.sort;
                sortState.dir = sortState.key === key ? -sortState.dir : 1;
                sortState.key = key;
                document.querySelectorAll('.st-sort-btn').forEach(b => b.classList.toggle('active', b === btn));
                rows().sort((a, b) => {
                    const av = key === 'id' ? parseInt(a.dataset.id, 10) : a.dataset.date;
                    const bv = key === 'id' ? parseInt(b.dataset.id, 10) : b.dataset.date;
                    return (av > bv ? 1 : av < bv ? -1 : 0) * sortState.dir || (parseInt(a.dataset.id, 10) - parseInt(b.dataset.id, 10));
                }).forEach(tr => tbody.appendChild(tr));
            });
        });

        let openPop = null;
        let dateFilter = '';
        document.querySelectorAll('.st-filter-btn').forEach(btn => {
            btn.addEventListener('click', e => {
                e.stopPropagation();
                if (openPop) { openPop.remove(); openPop = null; }
                const pop = document.createElement('div');
                pop.className = 'st-filter-pop';
                pop.innerHTML = '<input type="text" class="form-control form-control-sm" placeholder="e.g. 23 Dec"><div class="d-flex justify-content-end mt-2"><button type="button" class="btn btn-link btn-sm p-0">Clear</button></div>';
                const rect = btn.getBoundingClientRect();
                pop.style.top = (rect.bottom + window.scrollY + 4) + 'px';
                pop.style.left = Math.max(8, rect.left + window.scrollX - 80) + 'px';
                document.body.appendChild(pop);
                openPop = pop;
                const input = pop.querySelector('input');
                input.value = dateFilter;
                input.focus();
                input.addEventListener('input', () => {
                    dateFilter = input.value.trim().toLowerCase();
                    btn.classList.toggle('active', !!dateFilter);
                    rows().forEach(tr => { tr.style.display = !dateFilter || tr.dataset.dateText.includes(dateFilter) ? '' : 'none'; });
                    refreshSummary();
                });
                pop.querySelector('button').addEventListener('click', () => {
                    input.value = '';
                    input.dispatchEvent(new Event('input'));
                });
                pop.addEventListener('click', ev => ev.stopPropagation());
            });
        });
        document.addEventListener('click', () => { if (openPop) { openPop.remove(); openPop = null; } });

        async function saveSettlement(checks, settled) {
            checks.forEach(c => { c.checked = settled; c.disabled = true; });
            const fd = new FormData();
            fd.append('form_action', 'set_settled');
            fd.append('settled', settled ? '1' : '0');
            checks.forEach(c => fd.append('payment_ids[]', c.value));
            try {
                const res = await fetch(storeUrl, { method: 'POST', body: fd });
                const data = await res.json();
                if (data.status !== 'success') throw new Error(data.message || 'Unable to update settlement.');
                if (typeof showToast === 'function') showToast(data.message, 'success');
            } catch (err) {
                checks.forEach(c => { c.checked = !settled; });
                if (typeof showToast === 'function') showToast(err.message || 'Unable to update settlement.', 'error');
            } finally {
                checks.forEach(c => { c.disabled = false; });
                refreshSummary();
            }
        }

        tbody.addEventListener('change', e => {
            if (e.target.classList.contains('st-row-check')) saveSettlement([e.target], e.target.checked);
        });
        if (checkAll) {
            checkAll.addEventListener('change', () => {
                const checks = visibleRows().map(tr => tr.querySelector('.st-row-check')).filter(c => c.checked !== checkAll.checked);
                if (checks.length) saveSettlement(checks, checkAll.checked);
            });
        }
    })();
</script>

<?php require_once __DIR__ . '/../../../../includes/footer.php'; ?>
