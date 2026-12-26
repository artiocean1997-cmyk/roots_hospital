<?php
require_once __DIR__ . '/../../config/db.php';
check_report_access('accounting');

$pageTitle = 'Patient Receivables';

$groupFilter = trim($_GET['patient_group'] ?? '');
$rateCardFilter = trim($_GET['rate_card'] ?? '');
$balanceOptions = ['all' => 'All', 'due' => 'Due', 'advance' => 'Advance'];
$balanceFilter = isset($balanceOptions[$_GET['balance'] ?? '']) ? $_GET['balance'] : 'all';
$statusFilter = trim($_GET['status'] ?? 'Active');
if (!in_array($statusFilter, ['Active', 'Inactive', 'All'], true)) $statusFilter = 'Active';

$clinicTitle = 'Roots dental clinic';
$clinicPhone = '';
$clinicRes = @mysqli_query($conn, "SELECT clinic_name, phone FROM clinic_settings ORDER BY id ASC LIMIT 1");
if ($clinicRes && ($c = mysqli_fetch_assoc($clinicRes))) {
    $clinicTitle = $c['clinic_name'] ?: $clinicTitle;
    $clinicPhone = trim($c['phone'] ?? '');
}

$patientGroups = [];
$gRes = @mysqli_query($conn, "SELECT group_name FROM patient_groups WHERE is_active = 1 ORDER BY group_name ASC");
if ($gRes) {
    while ($g = mysqli_fetch_assoc($gRes)) $patientGroups[] = $g['group_name'];
}
$rateCards = [];
$rcRes = @mysqli_query($conn, "SELECT name FROM rate_cards WHERE is_active = 1 ORDER BY name ASC");
if ($rcRes) {
    while ($rc = mysqli_fetch_assoc($rcRes)) $rateCards[] = $rc['name'];
}

require __DIR__ . '/receivables_data.php';

$where = "WHERE 1=1";
if ($groupFilter !== '') {
    // Patients without a saved group are shown as None.
    $where .= strcasecmp($groupFilter, 'none') === 0
        ? " AND (p.patient_group = 'None' OR p.patient_group = '' OR p.patient_group IS NULL)"
        : " AND p.patient_group = '" . clean_input($conn, $groupFilter) . "'";
}
if ($rateCardFilter !== '') {
    // Patients without a saved rate card are billed (and shown) as Standard.
    $where .= strcasecmp($rateCardFilter, 'standard') === 0
        ? " AND (p.price_list = 'standard' OR p.price_list = '' OR p.price_list IS NULL)"
        : " AND p.price_list = '" . clean_input($conn, $rateCardFilter) . "'";
}
if ($statusFilter === 'Active') {
    $where .= " AND (p.is_active = 1 OR p.is_active IS NULL)";
} elseif ($statusFilter === 'Inactive') {
    $where .= " AND p.is_active = 0";
}

$formatPhone = function ($phone) {
    $phone = trim((string) $phone);
    return preg_match('/^\d{10}$/', $phone) ? '+91 ' . $phone : $phone;
};

$rows = [];
$totalBalance = 0.0;
$idList = $balances ? implode(',', array_keys($balances)) : '0';
$pRes = @mysqli_query($conn, "SELECT p.* FROM patients p $where AND p.id IN ($idList) ORDER BY p.id ASC");
if ($pRes) {
    while ($p = mysqli_fetch_assoc($pRes)) {
        $pid = intval($p['id']);
        $balance = $balances[$pid];
        if (($balanceFilter === 'due' && $balance <= 0) || ($balanceFilter === 'advance' && $balance >= 0)) continue;
        $nextDate = $nextVisits[$pid] ?? '';
        $rows[] = [
            'id' => $pid,
            'code' => trim($p['patient_code'] ?? ''),
            'title' => trim($p['title'] ?? ''),
            'name' => preg_replace('/\s+/', ' ', trim(($p['name'] ?? '') . ' ' . ($p['middle_name'] ?? '') . ' ' . ($p['surname'] ?? ''))),
            'phone' => $formatPhone($p['phone'] ?? ''),
            'group' => trim($p['patient_group'] ?? '') ?: 'None',
            'rate_card' => ucfirst(trim($p['price_list'] ?? '') ?: 'Standard'),
            'balance' => $balance,
            'active' => !isset($p['is_active']) || $p['is_active'] === null || intval($p['is_active']) === 1,
            'next_visit' => $nextDate !== '' ? date('d M, Y', strtotime($nextDate)) : '',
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
    header('Content-Disposition: attachment; filename="Patient_Receivables.csv"');
    header('Pragma: no-cache');
    header('Expires: 0');
    $output = fopen('php://output', 'w');
    fputs($output, "\xEF\xBB\xBF");
    fputcsv($output, ['PATIENT ID', 'TITLE', 'NAME', 'MOBILE', 'GROUP', 'RATE CARD', 'DUE/ADVANCE', 'ACTIVE', 'NEXT VISIT DATE']);
    foreach ($rows as $r) {
        fputcsv($output, [$r['code'], $r['title'], $r['name'], $r['phone'], $r['group'], $r['rate_card'],
            number_format($r['balance'], 2, '.', ''), $r['active'] ? 'Yes' : 'No', $r['next_visit']]);
    }
    fputcsv($output, ['Count: ' . count($rows), '', '', '', '', '', number_format($totalBalance, 2, '.', '')]);
    fclose($output);
    exit();
}

$baseQuery = ['patient_group' => $groupFilter, 'rate_card' => $rateCardFilter, 'balance' => $balanceFilter, 'status' => $statusFilter];
$pageUrl = BASE_URL . '/receivables';
$filterCols = [
    'code' => 'PATIENT ID', 'title' => 'TITLE', 'name' => 'NAME', 'phone' => 'MOBILE', 'group' => 'GROUP', 'rate_card' => 'RATE CARD',
];
$sortableCols = ['code', 'name'];

require_once __DIR__ . '/../../includes/header.php';
require_once __DIR__ . '/../../includes/pagination.php';
?>
<style>
    .rcv-filter-row { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 10px; }
    .rcv-filter-row .form-label { font-size: 0.7rem; color: #334155; margin-bottom: 2px; }
    .rcv-filter-row .form-select { min-width: 140px; }
    .rcv-table, .rcv-table table { width: 100%; }
    .rcv-table th { white-space: nowrap; font-size: 0.68rem; }
    .rcv-table td { font-size: 0.82rem; }
    .rcv-table td.rcv-name a { color: var(--theme-primary); text-decoration: none; }
    .rcv-table tfoot td { background: #e5e7eb; font-weight: 500; }
    .rcv-col-btn { background: none; border: 0; padding: 0 0 0 6px; color: #334155; font-size: 0.75rem; cursor: pointer; }
    .rcv-col-btn.active { color: var(--theme-primary); }
    .rcv-menu-btn { background: none; border: 0; padding: 0 4px; color: #475569; cursor: pointer; }
    .rcv-filter-pop { position: absolute; z-index: 20; background: #fff; border: 1px solid #e2e8f0; border-radius: 6px; padding: 8px; box-shadow: 0 6px 16px rgba(15, 23, 42, .12); min-width: 180px; }
    .rcv-print-header { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; }
    .rcv-print-clinic { text-align: right; color: var(--theme-primary); font-size: 0.9rem; }
    @media print {
        @page { size: A4 landscape; margin: 10mm; }
        .rcv-col-btn, .rcv-menu-col { display: none !important; }
    }
</style>

<div class="container-fluid py-3">
    <div class="d-flex align-items-start justify-content-between mb-3">
        <div>
            <h4 class="mb-2 fw-semibold text-primary">Patient Receivables</h4>
            <form method="GET" action="" class="rcv-filter-row no-print">
                <div>
                    <label class="form-label d-block">Patient Group</label>
                    <select name="patient_group" class="form-select form-select-sm">
                        <option value="">All</option>
                        <?php foreach ($patientGroups as $g): ?>
                            <option value="<?php echo htmlspecialchars($g); ?>" <?php echo $groupFilter === $g ? 'selected' : ''; ?>><?php echo htmlspecialchars($g); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="form-label d-block">Rate Card</label>
                    <select name="rate_card" class="form-select form-select-sm">
                        <option value="">All</option>
                        <?php foreach ($rateCards as $rc): ?>
                            <option value="<?php echo htmlspecialchars($rc); ?>" <?php echo $rateCardFilter === $rc ? 'selected' : ''; ?>><?php echo htmlspecialchars($rc); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="form-label d-block">Due/Advance</label>
                    <select name="balance" class="form-select form-select-sm">
                        <?php foreach ($balanceOptions as $bKey => $bLabel): ?>
                            <option value="<?php echo $bKey; ?>" <?php echo $balanceFilter === $bKey ? 'selected' : ''; ?>><?php echo $bLabel; ?></option>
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
            <a href="javascript:void(0);" onclick="downloadTableAsPDF('.rcv-table-box', 'Patient_Receivables.pdf', 'Patient Receivables')" class="export-icon-btn export-pdf" title="Download PDF">
                <i class="fa-solid fa-file-pdf"></i>
            </a>
            <a href="javascript:void(0);" onclick="printTableAsPDF('.rcv-table-box', 'Patient_Receivables.pdf', 'Patient Receivables')" class="export-icon-btn export-print" title="Print">
                <i class="fa-solid fa-print"></i>
            </a>
            <?php endif; ?>
        </div>
    </div>

    <div class="rcv-table-box printable-area">
        <div class="print-only-title d-none">
            <div class="rcv-print-header">
                <div>
                    <h3>Patient Receivables</h3>
                    <div class="small text-muted">
                        Group: <?php echo htmlspecialchars($groupFilter ?: 'All'); ?>
                        | Rate Card: <?php echo htmlspecialchars($rateCardFilter ?: 'All'); ?>
                        | Due/Advance: <?php echo $balanceOptions[$balanceFilter]; ?>
                        | Status: <?php echo $statusFilter; ?>
                    </div>
                </div>
                <div class="rcv-print-clinic">
                    <div class="fw-bold"><?php echo htmlspecialchars($clinicTitle); ?></div>
                    <?php if ($clinicPhone !== ''): ?><div class="text-dark"><?php echo htmlspecialchars($clinicPhone); ?></div><?php endif; ?>
                </div>
            </div>
        </div>

        <div class="operatory-table-box table-responsive mb-0 rcv-table">
            <table class="operatory-table" id="rcvTable">
                <thead>
                    <tr>
                        <th class="rcv-menu-col no-print"></th>
                        <?php foreach ($filterCols as $key => $label): ?>
                            <th>
                                <?php echo $label; ?>
                                <?php if (in_array($key, $sortableCols, true)): ?>
                                    <button type="button" class="rcv-col-btn" data-sort-key="<?php echo $key; ?>" title="Sort"><i class="fa-solid fa-arrow-down-up-across-line"></i></button>
                                <?php endif; ?>
                                <?php if ($key !== 'title'): ?>
                                    <button type="button" class="rcv-col-btn" data-filter-key="<?php echo $key; ?>" title="Filter"><i class="fa-solid fa-filter"></i></button>
                                <?php endif; ?>
                            </th>
                        <?php endforeach; ?>
                        <th class="text-end">DUE/ADVANCE</th>
                        <th>ACTIVE</th>
                        <th>NEXT VISIT DATE</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($rows)): ?>
                        <tr><td colspan="10" class="text-center text-muted py-4">No receivables found.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($pageRows as $r): ?>
                        <tr class="rcv-row" data-balance="<?php echo $r['balance']; ?>"
                            <?php foreach (array_keys($filterCols) as $key): ?>
                                data-<?php echo str_replace('_', '-', $key); ?>="<?php echo htmlspecialchars(strtolower($r[$key])); ?>"
                            <?php endforeach; ?>>
                            <td class="rcv-menu-col no-print">
                                <div class="dropdown">
                                    <button type="button" class="rcv-menu-btn" data-bs-toggle="dropdown" aria-expanded="false"><i class="fa-solid fa-ellipsis-vertical"></i></button>
                                    <ul class="dropdown-menu dropdown-menu-start shadow-sm">
                                        <li><a class="dropdown-item small" href="<?php echo BASE_URL; ?>/patients/view?id=<?php echo $r['id']; ?>">View Patient</a></li>
                                    </ul>
                                </div>
                            </td>
                            <td><?php echo htmlspecialchars($r['code']); ?></td>
                            <td><?php echo htmlspecialchars($r['title']); ?></td>
                            <td class="rcv-name"><a href="<?php echo BASE_URL; ?>/patients/view?id=<?php echo $r['id']; ?>"><?php echo htmlspecialchars($r['name']); ?></a></td>
                            <td><?php echo htmlspecialchars($r['phone']); ?></td>
                            <td><?php echo htmlspecialchars($r['group']); ?></td>
                            <td><?php echo htmlspecialchars($r['rate_card']); ?></td>
                            <td class="text-end"><?php echo $fmt($r['balance']); ?></td>
                            <td class="<?php echo $r['active'] ? 'text-success' : 'text-danger'; ?>"><?php echo $r['active'] ? 'Yes' : 'No'; ?></td>
                            <td><?php echo htmlspecialchars($r['next_visit']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <?php if (!empty($rows)): ?>
                    <tfoot>
                        <tr>
                            <td class="rcv-menu-col no-print"></td>
                            <td colspan="6">Count: <span id="rcvCount" data-all="<?php echo $totalCount; ?>"><?php echo $totalCount; ?></span></td>
                            <td class="text-end" id="rcvTotal" data-all="<?php echo $fmt($totalBalance); ?>"><?php echo $fmt($totalBalance); ?></td>
                            <td colspan="2"></td>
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
        const tbody = document.querySelector('#rcvTable tbody');
        const countEl = document.getElementById('rcvCount');
        const totalEl = document.getElementById('rcvTotal');
        const filters = {};
        const sortDir = {};
        let openPop = null;
        const dataKey = key => key.replace(/_([a-z])/g, (_, c) => c.toUpperCase());
        const money = n => n.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

        function applyFilters() {
            let visible = 0;
            let total = 0;
            tbody.querySelectorAll('tr.rcv-row').forEach(tr => {
                const show = Object.entries(filters).every(([key, text]) => !text || (tr.dataset[dataKey(key)] || '').includes(text));
                tr.style.display = show ? '' : 'none';
                if (!show) return;
                visible++;
                total += parseFloat(tr.dataset.balance) || 0;
            });
            const filtering = Object.values(filters).some(Boolean);
            if (countEl) countEl.textContent = filtering ? visible : countEl.dataset.all;
            if (totalEl) totalEl.textContent = filtering ? money(total) : totalEl.dataset.all;
        }

        document.querySelectorAll('#rcvTable [data-sort-key]').forEach(btn => {
            btn.addEventListener('click', () => {
                const key = dataKey(btn.dataset.sortKey);
                sortDir[key] = !sortDir[key];
                const asc = sortDir[key];
                const rows = Array.from(tbody.querySelectorAll('tr.rcv-row'));
                rows.sort((a, b) => {
                    const cmp = (a.dataset[key] || '').localeCompare(b.dataset[key] || '', undefined, { numeric: true });
                    return asc ? cmp : -cmp;
                });
                rows.forEach(tr => tbody.appendChild(tr));
                document.querySelectorAll('#rcvTable [data-sort-key]').forEach(b => b.classList.toggle('active', b === btn));
            });
        });

        document.querySelectorAll('#rcvTable [data-filter-key]').forEach(btn => {
            btn.addEventListener('click', e => {
                e.stopPropagation();
                const wasOpenFor = openPop && openPop.dataset.key;
                if (openPop) { openPop.remove(); openPop = null; }
                const key = btn.dataset.filterKey;
                if (wasOpenFor === key) return;
                const pop = document.createElement('div');
                pop.className = 'rcv-filter-pop';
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
