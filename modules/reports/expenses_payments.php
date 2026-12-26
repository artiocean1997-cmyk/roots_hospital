<?php
require_once __DIR__ . '/../../config/db.php';
check_report_access('accounting');
ensure_payments_made_table($conn);

$pageTitle = 'Expenses & Payments';

$isValidDate = fn($d) => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d);
$fromDate = trim($_GET['from_date'] ?? date('Y-m-d'));
$toDate = trim($_GET['to_date'] ?? date('Y-m-d'));
if (!$isValidDate($fromDate)) $fromDate = date('Y-m-d');
if (!$isValidDate($toDate)) $toDate = date('Y-m-d');
if ($fromDate > $toDate) [$fromDate, $toDate] = [$toDate, $fromDate];
$presetOptions = ['today' => 'Today', 'yesterday' => 'Yesterday', 'this_month' => 'This Month', 'last_month' => 'Last Month', 'this_year' => 'This Year'];
$datePreset = isset($presetOptions[$_GET['date_preset'] ?? '']) ? $_GET['date_preset'] : (isset($_GET['from_date']) ? '' : 'today');
$typeOptions = ['all' => 'All', 'expense' => 'Expense', 'payment' => 'Payments'];
$typeFilter = isset($typeOptions[$_GET['type'] ?? '']) ? $_GET['type'] : 'all';
$statusOptions = ['regular' => 'Regular'];
$statusFilter = 'regular';

$clinicTitle = 'Roots dental clinic';
$clinicPhone = '';
$clinicRes = @mysqli_query($conn, "SELECT clinic_name, phone FROM clinic_settings ORDER BY id ASC LIMIT 1");
if ($clinicRes && ($c = mysqli_fetch_assoc($clinicRes))) {
    $clinicTitle = $c['clinic_name'] ?: $clinicTitle;
    $clinicPhone = trim($c['phone'] ?? '');
}

$fromEsc = clean_input($conn, $fromDate);
$toEsc = clean_input($conn, $toDate);
$where = "WHERE pm.payment_date BETWEEN '$fromEsc' AND '$toEsc'";
if ($typeFilter === 'expense') $where .= " AND pm.made_to = 'expense'";
if ($typeFilter === 'payment') $where .= " AND pm.made_to IN ('vendor', 'staff')";

$rows = [];
$totalAmount = 0.0;
$res = @mysqli_query($conn, "SELECT pm.*, v.organization_name AS vendor_name, ea.account_name AS expense_name,
                                    TRIM(CONCAT_WS(' ', d.title, d.first_name, d.middle_name, d.surname)) AS doctor_name
                             FROM payments_made pm
                             LEFT JOIN inventory_vendors v ON v.id = pm.vendor_id
                             LEFT JOIN doctors d ON d.id = pm.doctor_id
                             LEFT JOIN accounts ea ON ea.id = pm.expense_account_id
                             $where
                             ORDER BY pm.payment_date ASC, pm.id ASC");
while ($res && ($r = mysqli_fetch_assoc($res))) {
    $mode = trim($r['payment_mode'] ?? '') ?: 'Cash';
    $info = array_filter([$mode !== 'Cash' ? trim($r['payment_account'] ?? '') : '', trim($r['reference_no'] ?? '')], 'strlen');
    $amount = round(floatval($r['amount']), 2);
    $rows[] = [
        'id' => intval($r['id']),
        'type' => $r['made_to'] === 'expense' ? 'Expense' : 'Payments',
        'date' => $r['payment_date'],
        'particular' => trim(['vendor' => $r['vendor_name'], 'staff' => $r['doctor_name'], 'expense' => $r['expense_name']][$r['made_to']] ?? ''),
        'mode' => $mode,
        'amount' => $amount,
        'info' => implode(' - ', $info),
        'notes' => trim($r['notes'] ?? ''),
        'attachments' => json_decode($r['attachments'] ?? '', true) ?: [],
    ];
    $totalAmount += $amount;
}
$fmt = fn($n) => number_format($n, 2);
$totalCount = count($rows);
$perPage = list_per_page(10);
$page = min(max(1, intval($_GET['page'] ?? 1)), max(1, (int) ceil($totalCount / $perPage)));
$pageRows = array_slice($rows, ($page - 1) * $perPage, $perPage);

if (($_GET['export'] ?? '') === 'excel') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="Expenses_Payments_' . date('Ymd', strtotime($fromDate)) . '_' . date('Ymd', strtotime($toDate)) . '.csv"');
    header('Pragma: no-cache');
    header('Expires: 0');
    $output = fopen('php://output', 'w');
    fputs($output, "\xEF\xBB\xBF");
    fputcsv($output, ['TYPE', 'VOUCHER ID', 'DATE', 'PARTICULARS', 'PAID BY', 'AMOUNT', 'ADDL INFO', 'NOTES']);
    foreach ($rows as $r) {
        fputcsv($output, [$r['type'], $r['id'], date('d-m-Y', strtotime($r['date'])), $r['particular'], $r['mode'], number_format($r['amount'], 2, '.', ''), $r['info'], $r['notes']]);
    }
    fputcsv($output, ['Total Amount', '', '', '', '', number_format($totalAmount, 2, '.', '')]);
    fclose($output);
    exit();
}

$baseQuery = ['from_date' => $fromDate, 'to_date' => $toDate, 'date_preset' => $datePreset, 'type' => $typeFilter, 'status' => $statusFilter];
$pageUrl = BASE_URL . '/expenses-payments';

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/pagination.php';
?>
<style>
    .ep-filter-row { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 10px; }
    .ep-filter-row .form-label { font-size: 0.7rem; color: #334155; margin-bottom: 2px; }
    .ep-filter-row .form-select { min-width: 120px; }
    .ep-filter-row .ep-sep { font-size: 0.85rem; color: #334155; padding-bottom: 5px; }
    .ep-table th { white-space: nowrap; font-size: 0.68rem; }
    .ep-table td { font-size: 0.82rem; }
    .ep-table tfoot td { background: #e5e7eb; font-weight: 500; }
    .ep-col-btn { background: none; border: 0; padding: 0 0 0 6px; color: #334155; font-size: 0.75rem; cursor: pointer; }
    .ep-col-btn.active { color: var(--theme-primary); }
    .ep-filter-pop { position: absolute; z-index: 20; background: #fff; border: 1px solid #e2e8f0; border-radius: 6px; padding: 8px; box-shadow: 0 6px 16px rgba(15, 23, 42, .12); min-width: 180px; }
    .ep-print-header { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; }
    .ep-print-clinic { text-align: right; color: var(--theme-primary); font-size: 0.9rem; }
    @media print {
        @page { size: A4 portrait; margin: 10mm; }
        .ep-col-btn, .ep-menu { display: none !important; }
    }
</style>

<div class="container-fluid py-3">
    <div class="d-flex align-items-start justify-content-between mb-3">
        <div>
            <h4 class="mb-2 fw-semibold text-primary">Expenses &amp; Payments</h4>
            <form method="GET" action="" class="ep-filter-row no-print">
                <span class="ep-sep">From</span>
                <div>
                    <input type="date" name="from_date" id="epFromDate" class="form-control form-control-sm" value="<?php echo htmlspecialchars($fromDate); ?>" required>
                </div>
                <span class="ep-sep">to</span>
                <div>
                    <input type="date" name="to_date" id="epToDate" class="form-control form-control-sm" value="<?php echo htmlspecialchars($toDate); ?>" required>
                </div>
                <div>
                    <label class="form-label d-block">Date</label>
                    <select name="date_preset" id="epDatePreset" class="form-select form-select-sm">
                        <option value="">Select</option>
                        <?php foreach ($presetOptions as $pKey => $pLabel): ?>
                            <option value="<?php echo $pKey; ?>" <?php echo $datePreset === $pKey ? 'selected' : ''; ?>><?php echo $pLabel; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="form-label d-block">Type</label>
                    <select name="type" class="form-select form-select-sm">
                        <?php foreach ($typeOptions as $tKey => $tLabel): ?>
                            <option value="<?php echo $tKey; ?>" <?php echo $typeFilter === $tKey ? 'selected' : ''; ?>><?php echo $tLabel; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="form-label d-block">Voucher Status</label>
                    <select name="status" class="form-select form-select-sm">
                        <?php foreach ($statusOptions as $sKey => $sLabel): ?>
                            <option value="<?php echo $sKey; ?>" <?php echo $statusFilter === $sKey ? 'selected' : ''; ?>><?php echo $sLabel; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="btn btn-primary btn-sm px-4">View</button>
                <a href="<?php echo htmlspecialchars($pageUrl); ?>" class="btn btn-secondary btn-sm px-4">Reset</a>
            </form>
        </div>
        <div class="d-flex gap-2 no-print">
            <?php if (can_export_report()): ?>
            <a href="<?php echo htmlspecialchars($pageUrl . '?' . http_build_query(array_merge($baseQuery, ['export' => 'excel']))); ?>" class="export-icon-btn export-excel" title="Export Excel">
                <i class="fa-solid fa-file-excel"></i>
            </a>
            <a href="javascript:void(0);" onclick="downloadTableAsPDF('.ep-table-box', 'Expenses_Payments.pdf', 'Expenses & Payments (<?php echo date('d M Y', strtotime($fromDate)) . ' - ' . date('d M Y', strtotime($toDate)); ?>)')" class="export-icon-btn export-pdf" title="Download PDF">
                <i class="fa-solid fa-file-pdf"></i>
            </a>
            <a href="javascript:void(0);" onclick="printTableAsPDF('.ep-table-box', 'Expenses_Payments.pdf', 'Expenses & Payments (<?php echo date('d M Y', strtotime($fromDate)) . ' - ' . date('d M Y', strtotime($toDate)); ?>)')" class="export-icon-btn export-print" title="Print">
                <i class="fa-solid fa-print"></i>
            </a>
            <?php endif; ?>
        </div>
    </div>

    <div class="ep-table-box printable-area">
        <div class="print-only-title d-none">
            <div class="ep-print-header">
                <div>
                    <h3>Expenses &amp; Payments</h3>
                    <div class="small text-muted">
                        <?php echo date('d/m/Y', strtotime($fromDate)) . ' to ' . date('d/m/Y', strtotime($toDate)); ?>
                        | Type: <?php echo $typeOptions[$typeFilter]; ?>
                        | Voucher Status: <?php echo $statusOptions[$statusFilter]; ?>
                    </div>
                </div>
                <div class="ep-print-clinic">
                    <div class="fw-bold"><?php echo htmlspecialchars($clinicTitle); ?></div>
                    <?php if ($clinicPhone !== ''): ?><div class="text-dark"><?php echo htmlspecialchars($clinicPhone); ?></div><?php endif; ?>
                </div>
            </div>
        </div>

        <div class="operatory-table-box table-responsive mb-0">
            <table class="operatory-table ep-table" id="epTable">
                <thead>
                    <tr>
                        <th class="no-print" style="width: 30px;"></th>
                        <th>TYPE</th>
                        <th>VOUCHER ID<button type="button" class="ep-col-btn" data-sort-key="id" title="Sort"><i class="fa-solid fa-arrow-down-up-across-line"></i></button></th>
                        <th>DATE<button type="button" class="ep-col-btn" data-sort-key="date" title="Sort"><i class="fa-solid fa-arrow-down-up-across-line"></i></button></th>
                        <th>PARTICULARS<button type="button" class="ep-col-btn" data-filter-key="particular" title="Filter"><i class="fa-solid fa-filter"></i></button></th>
                        <th>PAID BY<button type="button" class="ep-col-btn" data-filter-key="mode" title="Filter"><i class="fa-solid fa-filter"></i></button></th>
                        <th class="text-end">AMOUNT</th>
                        <th>ADDL INFO</th>
                        <th>NOTES</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($rows)): ?>
                        <tr><td colspan="9" class="text-center text-muted py-4">No expenses or payments found for the selected filters.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($pageRows as $r): ?>
                        <tr class="ep-row" data-id="<?php echo $r['id']; ?>" data-date="<?php echo $r['date']; ?>" data-amount="<?php echo $r['amount']; ?>"
                            data-particular="<?php echo htmlspecialchars(strtolower($r['particular'])); ?>" data-mode="<?php echo htmlspecialchars(strtolower($r['mode'] . ' ' . $r['info'])); ?>">
                            <td class="no-print">
                                <div class="dropdown ep-menu">
                                    <a href="#" class="text-muted px-1" data-bs-toggle="dropdown"><i class="fa-solid fa-ellipsis-vertical"></i></a>
                                    <ul class="dropdown-menu dropdown-menu-sm">
                                        <li><a class="dropdown-item small" href="<?php echo BASE_URL; ?>/payment-made?print=<?php echo $r['id']; ?>" target="_blank">Print Voucher</a></li>
                                        <?php foreach ($r['attachments'] as $a): ?>
                                            <li><a class="dropdown-item small" href="<?php echo BASE_URL; ?>/uploads/payments_made/<?php echo rawurlencode($a['file'] ?? ''); ?>" target="_blank"><i class="fa-solid fa-paperclip me-1"></i><?php echo htmlspecialchars($a['name'] ?? $a['file'] ?? ''); ?></a></li>
                                        <?php endforeach; ?>
                                    </ul>
                                </div>
                            </td>
                            <td><?php echo $r['type']; ?></td>
                            <td><?php echo $r['id']; ?></td>
                            <td class="text-nowrap"><?php echo date('j M, Y', strtotime($r['date'])); ?></td>
                            <td><?php echo htmlspecialchars($r['particular']); ?></td>
                            <td><?php echo htmlspecialchars($r['mode']); ?></td>
                            <td class="text-end"><?php echo $fmt($r['amount']); ?></td>
                            <td><?php echo htmlspecialchars($r['info']); ?></td>
                            <td><?php echo htmlspecialchars($r['notes']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <?php if (!empty($rows)): ?>
                    <tfoot>
                        <tr>
                            <td colspan="9">Total Amount: <span id="epTotal" data-all="<?php echo $fmt($totalAmount); ?>"><?php echo $fmt($totalAmount); ?></span></td>
                        </tr>
                    </tfoot>
                <?php endif; ?>
            </table>
            <div class="no-print">
                <?php render_pagination($totalCount, $page, $perPage, $pageUrl, $baseQuery); ?>
            </div>
        </div>
    </div>
</div>

<script>
    (function() {
        const fromEl = document.getElementById('epFromDate');
        const toEl = document.getElementById('epToDate');
        const presetEl = document.getElementById('epDatePreset');
        const pad = n => String(n).padStart(2, '0');
        const fmtDate = d => d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate());

        presetEl.addEventListener('change', function() {
            const now = new Date();
            const ranges = {
                today: [now, now],
                yesterday: [new Date(now.getFullYear(), now.getMonth(), now.getDate() - 1), new Date(now.getFullYear(), now.getMonth(), now.getDate() - 1)],
                this_month: [new Date(now.getFullYear(), now.getMonth(), 1), new Date(now.getFullYear(), now.getMonth() + 1, 0)],
                last_month: [new Date(now.getFullYear(), now.getMonth() - 1, 1), new Date(now.getFullYear(), now.getMonth(), 0)],
                this_year: [new Date(now.getFullYear(), 0, 1), new Date(now.getFullYear(), 11, 31)],
            };
            if (!ranges[this.value]) return;
            fromEl.value = fmtDate(ranges[this.value][0]);
            toEl.value = fmtDate(ranges[this.value][1]);
        });
        [fromEl, toEl].forEach(el => el.addEventListener('change', () => { presetEl.value = ''; }));

        const tbody = document.querySelector('#epTable tbody');
        const totalEl = document.getElementById('epTotal');
        const filters = {};
        const sortDir = {};
        let openPop = null;
        const money = n => n.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

        function applyFilters() {
            let total = 0;
            tbody.querySelectorAll('tr.ep-row').forEach(tr => {
                const show = Object.entries(filters).every(([key, text]) => !text || (tr.dataset[key] || '').includes(text));
                tr.style.display = show ? '' : 'none';
                if (show) total += parseFloat(tr.dataset.amount) || 0;
            });
            if (totalEl) totalEl.textContent = Object.values(filters).some(Boolean) ? money(total) : totalEl.dataset.all;
        }

        document.querySelectorAll('#epTable [data-sort-key]').forEach(btn => {
            btn.addEventListener('click', () => {
                const key = btn.dataset.sortKey;
                sortDir[key] = !sortDir[key];
                const asc = sortDir[key];
                const rows = Array.from(tbody.querySelectorAll('tr.ep-row'));
                rows.sort((a, b) => {
                    const cmp = (a.dataset[key] || '').localeCompare(b.dataset[key] || '', undefined, { numeric: true }) || (+a.dataset.id - +b.dataset.id);
                    return asc ? cmp : -cmp;
                });
                rows.forEach(tr => tbody.appendChild(tr));
                document.querySelectorAll('#epTable [data-sort-key]').forEach(b => b.classList.toggle('active', b === btn));
            });
        });

        document.querySelectorAll('#epTable [data-filter-key]').forEach(btn => {
            btn.addEventListener('click', e => {
                e.stopPropagation();
                const wasOpenFor = openPop && openPop.dataset.key;
                if (openPop) { openPop.remove(); openPop = null; }
                const key = btn.dataset.filterKey;
                if (wasOpenFor === key) return;
                const pop = document.createElement('div');
                pop.className = 'ep-filter-pop';
                pop.dataset.key = key;
                pop.innerHTML = '<input type="text" class="form-control form-control-sm" placeholder="Filter..."><div class="d-flex justify-content-end mt-2"><button type="button" class="btn btn-link btn-sm p-0">Clear</button></div>';
                const rect = btn.getBoundingClientRect();
                pop.style.top = (rect.bottom + window.scrollY + 4) + 'px';
                pop.style.left = Math.max(8, rect.left + window.scrollX - 150) + 'px';
                document.body.appendChild(pop);
                openPop = pop;
                const input = pop.querySelector('input');
                input.value = filters[key] || '';
                input.focus();
                input.addEventListener('input', () => {
                    filters[key] = input.value.trim().toLowerCase();
                    btn.classList.toggle('active', !!filters[key]);
                    applyFilters();
                });
                pop.querySelector('button').addEventListener('click', () => {
                    input.value = '';
                    input.dispatchEvent(new Event('input'));
                });
                pop.addEventListener('click', ev => ev.stopPropagation());
            });
        });
        document.addEventListener('click', () => { if (openPop) { openPop.remove(); openPop = null; } });
    })();
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
