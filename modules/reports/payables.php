<?php
require_once __DIR__ . '/../../config/db.php';
check_report_access('accounting');
ensure_payments_made_table($conn);

$pageTitle = 'Vendor Payables';

$balanceOptions = ['all' => 'All', 'due' => 'Payment Due', 'advance' => 'Advance Payment'];
$balanceFilter = isset($balanceOptions[$_GET['balance'] ?? '']) ? $_GET['balance'] : 'all';
$typeOptions = ['all' => 'All', 'lab' => 'Lab'];
$typeFilter = isset($typeOptions[$_GET['type'] ?? '']) ? $_GET['type'] : 'all';
$statusFilter = trim($_GET['status'] ?? 'Active');
if (!in_array($statusFilter, ['Active', 'Inactive', 'All'], true)) $statusFilter = 'Active';

$clinicTitle = 'Roots dental clinic';
$clinicPhone = '';
$clinicRes = @mysqli_query($conn, "SELECT clinic_name, phone FROM clinic_settings ORDER BY id ASC LIMIT 1");
if ($clinicRes && ($c = mysqli_fetch_assoc($clinicRes))) {
    $clinicTitle = $c['clinic_name'] ?: $clinicTitle;
    $clinicPhone = trim($c['phone'] ?? '');
}

// Balance per vendor: positive = clinic owes the vendor, negative = advance paid to the vendor.
$balances = [];
$pmRes = @mysqli_query($conn, "SELECT vendor_id, COALESCE(SUM(amount), 0) AS paid FROM payments_made
                               WHERE made_to = 'vendor' AND vendor_id IS NOT NULL GROUP BY vendor_id");
if ($pmRes) {
    while ($pm = mysqli_fetch_assoc($pmRes)) {
        $vid = intval($pm['vendor_id']);
        $balances[$vid] = ($balances[$vid] ?? 0) - floatval($pm['paid']);
    }
}
$balances = array_filter(array_map(fn($v) => round($v, 2), $balances), fn($v) => abs($v) >= 0.01);

$where = "WHERE 1=1";
if ($typeFilter === 'lab') $where .= " AND v.is_lab = 1";
if ($statusFilter === 'Active') {
    $where .= " AND v.is_active = 1";
} elseif ($statusFilter === 'Inactive') {
    $where .= " AND v.is_active = 0";
}

$rows = [];
$totalBalance = 0.0;
$idList = $balances ? implode(',', array_keys($balances)) : '0';
$vRes = @mysqli_query($conn, "SELECT v.* FROM inventory_vendors v $where AND v.id IN ($idList) ORDER BY v.organization_name ASC");
if ($vRes) {
    while ($v = mysqli_fetch_assoc($vRes)) {
        $vid = intval($v['id']);
        $balance = $balances[$vid];
        if (($balanceFilter === 'due' && $balance <= 0) || ($balanceFilter === 'advance' && $balance >= 0)) continue;
        $mobile = trim($v['primary_mobile'] ?? '');
        $rows[] = [
            'id' => $vid,
            'name' => trim($v['organization_name'] ?? ''),
            'contact' => trim(trim($v['primary_contact_title'] ?? '') . ' ' . trim($v['primary_contact_name'] ?? '')),
            'mobile' => $mobile !== '' ? trim(($v['primary_country_code'] ?? '') . ' ' . $mobile) : '',
            'email' => trim($v['email_personal'] ?? ''),
            'balance' => $balance,
        ];
        $totalBalance += $balance;
    }
}
$fmt = fn($n) => number_format($n, 2);
$totalCount = count($rows);
$perPage = list_per_page(10);
$page = min(max(1, intval($_GET['page'] ?? 1)), max(1, (int) ceil($totalCount / $perPage)));
$pageRows = array_slice($rows, ($page - 1) * $perPage, $perPage);

if (($_GET['export'] ?? '') === 'excel') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="Vendor_Payables.csv"');
    header('Pragma: no-cache');
    header('Expires: 0');
    $output = fopen('php://output', 'w');
    fputs($output, "\xEF\xBB\xBF");
    fputcsv($output, ['VENDOR NAME', 'CONTACT PERSON NAME', 'MOBILE NO.', 'EMAIL ID', 'DUE/ADVANCE']);
    foreach ($rows as $r) {
        fputcsv($output, [$r['name'], $r['contact'], $r['mobile'], $r['email'], number_format($r['balance'], 2, '.', '')]);
    }
    fputcsv($output, ['Count: ' . count($rows), '', '', '', number_format($totalBalance, 2, '.', '')]);
    fclose($output);
    exit();
}

$baseQuery = ['balance' => $balanceFilter, 'type' => $typeFilter, 'status' => $statusFilter];
$pageUrl = BASE_URL . '/payables';

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/pagination.php';
?>
<style>
    .pay-filter-row { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 10px; }
    .pay-filter-row .form-label { font-size: 0.7rem; color: #334155; margin-bottom: 2px; }
    .pay-filter-row .form-select { min-width: 120px; }
    .pay-table, .pay-table table { width: 100%; }
    .pay-table th { white-space: nowrap; font-size: 0.68rem; }
    .pay-table td { font-size: 0.82rem; }
    .pay-table tfoot td { background: #e5e7eb; font-weight: 500; }
    .pay-col-btn { background: none; border: 0; padding: 0 0 0 6px; color: #334155; font-size: 0.75rem; cursor: pointer; }
    .pay-col-btn.active { color: var(--theme-primary); }
    .pay-filter-pop { position: absolute; z-index: 20; background: #fff; border: 1px solid #e2e8f0; border-radius: 6px; padding: 8px; box-shadow: 0 6px 16px rgba(15, 23, 42, .12); min-width: 180px; }
    .pay-print-header { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; }
    .pay-print-clinic { text-align: right; color: var(--theme-primary); font-size: 0.9rem; }
    @media print {
        @page { size: A4 portrait; margin: 10mm; }
        .pay-col-btn { display: none !important; }
    }
</style>

<div class="container-fluid py-3">
    <div class="d-flex align-items-start justify-content-between mb-3">
        <div>
            <h4 class="mb-2 fw-semibold text-primary">Vendor Payables</h4>
            <form method="GET" action="" class="pay-filter-row no-print">
                <div>
                    <label class="form-label d-block">Due/Advance</label>
                    <select name="balance" class="form-select form-select-sm" style="min-width: 180px;">
                        <?php foreach ($balanceOptions as $bKey => $bLabel): ?>
                            <option value="<?php echo $bKey; ?>" <?php echo $balanceFilter === $bKey ? 'selected' : ''; ?>><?php echo $bLabel; ?></option>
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
                    <label class="form-label d-block">Status</label>
                    <select name="status" class="form-select form-select-sm">
                        <?php foreach (['Active', 'All', 'Inactive'] as $s): ?>
                            <option value="<?php echo $s; ?>" <?php echo $statusFilter === $s ? 'selected' : ''; ?>><?php echo $s; ?></option>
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
            <a href="javascript:void(0);" onclick="downloadTableAsPDF('.pay-table-box', 'Vendor_Payables.pdf', 'Vendor Payables')" class="export-icon-btn export-pdf" title="Download PDF">
                <i class="fa-solid fa-file-pdf"></i>
            </a>
            <a href="javascript:void(0);" onclick="printTableAsPDF('.pay-table-box', 'Vendor_Payables.pdf', 'Vendor Payables')" class="export-icon-btn export-print" title="Print">
                <i class="fa-solid fa-print"></i>
            </a>
            <?php endif; ?>
        </div>
    </div>

    <div class="pay-table-box printable-area">
        <div class="print-only-title d-none">
            <div class="pay-print-header">
                <div>
                    <h3>Vendor Payables</h3>
                    <div class="small text-muted">
                        Due/Advance: <?php echo $balanceOptions[$balanceFilter]; ?>
                        | Type: <?php echo $typeOptions[$typeFilter]; ?>
                        | Status: <?php echo $statusFilter; ?>
                    </div>
                </div>
                <div class="pay-print-clinic">
                    <div class="fw-bold"><?php echo htmlspecialchars($clinicTitle); ?></div>
                    <?php if ($clinicPhone !== ''): ?><div class="text-dark"><?php echo htmlspecialchars($clinicPhone); ?></div><?php endif; ?>
                </div>
            </div>
        </div>

        <div class="operatory-table-box table-responsive mb-0 pay-table">
            <table class="operatory-table" id="payTable">
                <thead>
                    <tr>
                        <th>
                            VENDOR NAME
                            <button type="button" class="pay-col-btn" data-sort-key="name" title="Sort"><i class="fa-solid fa-arrow-down-up-across-line"></i></button>
                            <button type="button" class="pay-col-btn" data-filter-key="name" title="Filter"><i class="fa-solid fa-filter"></i></button>
                        </th>
                        <th>CONTACT PERSON NAME</th>
                        <th>MOBILE NO.</th>
                        <th>EMAIL ID</th>
                        <th class="text-end">DUE/ADVANCE</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($rows)): ?>
                        <tr><td colspan="5" class="text-center text-muted py-4">No payables found.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($pageRows as $r): ?>
                        <tr class="pay-row" data-balance="<?php echo $r['balance']; ?>" data-name="<?php echo htmlspecialchars(strtolower($r['name'])); ?>">
                            <td><?php echo htmlspecialchars($r['name']); ?></td>
                            <td><?php echo htmlspecialchars($r['contact']); ?></td>
                            <td><?php echo htmlspecialchars($r['mobile']); ?></td>
                            <td><?php echo htmlspecialchars($r['email']); ?></td>
                            <td class="text-end"><?php echo $fmt($r['balance']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <?php if (!empty($rows)): ?>
                    <tfoot>
                        <tr>
                            <td colspan="4">Count: <span id="payCount" data-all="<?php echo $totalCount; ?>"><?php echo $totalCount; ?></span></td>
                            <td class="text-end" id="payTotal" data-all="<?php echo $fmt($totalBalance); ?>"><?php echo $fmt($totalBalance); ?></td>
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
        const tbody = document.querySelector('#payTable tbody');
        const countEl = document.getElementById('payCount');
        const totalEl = document.getElementById('payTotal');
        const filters = {};
        const sortDir = {};
        let openPop = null;
        const money = n => n.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

        function applyFilters() {
            let visible = 0;
            let total = 0;
            tbody.querySelectorAll('tr.pay-row').forEach(tr => {
                const show = Object.entries(filters).every(([key, text]) => !text || (tr.dataset[key] || '').includes(text));
                tr.style.display = show ? '' : 'none';
                if (!show) return;
                visible++;
                total += parseFloat(tr.dataset.balance) || 0;
            });
            const filtering = Object.values(filters).some(Boolean);
            if (countEl) countEl.textContent = filtering ? visible : countEl.dataset.all;
            if (totalEl) totalEl.textContent = filtering ? money(total) : totalEl.dataset.all;
        }

        document.querySelectorAll('#payTable [data-sort-key]').forEach(btn => {
            btn.addEventListener('click', () => {
                const key = btn.dataset.sortKey;
                sortDir[key] = !sortDir[key];
                const asc = sortDir[key];
                const rows = Array.from(tbody.querySelectorAll('tr.pay-row'));
                rows.sort((a, b) => {
                    const cmp = (a.dataset[key] || '').localeCompare(b.dataset[key] || '', undefined, { numeric: true });
                    return asc ? cmp : -cmp;
                });
                rows.forEach(tr => tbody.appendChild(tr));
                btn.classList.add('active');
            });
        });

        document.querySelectorAll('#payTable [data-filter-key]').forEach(btn => {
            btn.addEventListener('click', e => {
                e.stopPropagation();
                const wasOpenFor = openPop && openPop.dataset.key;
                if (openPop) { openPop.remove(); openPop = null; }
                const key = btn.dataset.filterKey;
                if (wasOpenFor === key) return;
                const pop = document.createElement('div');
                pop.className = 'pay-filter-pop';
                pop.dataset.key = key;
                pop.innerHTML = '<input type="text" class="form-control form-control-sm" placeholder="Filter..."><div class="d-flex justify-content-end mt-2"><button type="button" class="btn btn-link btn-sm p-0">Clear</button></div>';
                const rect = btn.getBoundingClientRect();
                pop.style.top = (rect.bottom + window.scrollY + 4) + 'px';
                pop.style.left = (rect.left + window.scrollX) + 'px';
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
