<?php
require_once __DIR__ . '/../../config/db.php';
check_report_access('patients');

$pageTitle = 'Never Visited Patients';

$genderFilter = trim($_GET['gender'] ?? '');
$groupFilter = trim($_GET['patient_group'] ?? '');
$rateCardFilter = trim($_GET['rate_card'] ?? '');
$statusFilter = trim($_GET['status'] ?? 'Active');
if (!in_array($genderFilter, ['', 'Male', 'Female', 'Other'], true)) $genderFilter = '';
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

// A patient counts as "visited" once any visit has at least one named treatment (direct or inside a package).
$treatedIds = [];
$emptyJson = "('', '[]', '{}', 'null')";
$tRes = @mysqli_query($conn, "SELECT patient_id, treatment_done, package_details FROM patient_visits
                              WHERE COALESCE(TRIM(treatment_done), '') NOT IN $emptyJson
                                 OR COALESCE(TRIM(package_details), '') NOT IN $emptyJson");
if ($tRes) {
    $hasNamed = fn($items) => is_array($items) && array_filter($items, fn($it) => is_array($it) && trim($it['treatment_name'] ?? '') !== '');
    while ($t = mysqli_fetch_assoc($tRes)) {
        $pid = intval($t['patient_id']);
        if (isset($treatedIds[$pid])) continue;
        if ($hasNamed(json_decode($t['treatment_done'] ?? '[]', true))) {
            $treatedIds[$pid] = true;
            continue;
        }
        foreach (json_decode($t['package_details'] ?? '[]', true) ?: [] as $package) {
            if (is_array($package) && $hasNamed($package['items'] ?? null)) {
                $treatedIds[$pid] = true;
                break;
            }
        }
    }
}

$where = "WHERE 1=1";
if ($genderFilter !== '') $where .= " AND p.gender = '" . clean_input($conn, $genderFilter) . "'";
if ($groupFilter !== '') $where .= " AND p.patient_group = '" . clean_input($conn, $groupFilter) . "'";
if ($rateCardFilter !== '') $where .= " AND p.price_list = '" . clean_input($conn, $rateCardFilter) . "'";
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
$pRes = @mysqli_query($conn, "SELECT p.* FROM patients p $where ORDER BY p.id ASC");
if ($pRes) {
    while ($p = mysqli_fetch_assoc($pRes)) {
        $pid = intval($p['id']);
        if (isset($treatedIds[$pid])) continue;
        $rows[] = [
            'id' => $pid,
            'code' => trim($p['patient_code'] ?? ''),
            'title' => trim($p['title'] ?? ''),
            'name' => preg_replace('/\s+/', ' ', trim(($p['name'] ?? '') . ' ' . ($p['middle_name'] ?? '') . ' ' . ($p['surname'] ?? ''))),
            'gender' => trim($p['gender'] ?? ''),
            'phone' => $formatPhone($p['phone'] ?? ''),
            'active' => !isset($p['is_active']) || $p['is_active'] === null || intval($p['is_active']) === 1,
        ];
    }
}

if (($_GET['export'] ?? '') === 'excel') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="Never_Visited_Patients.csv"');
    header('Pragma: no-cache');
    header('Expires: 0');
    $output = fopen('php://output', 'w');
    fputs($output, "\xEF\xBB\xBF");
    fputcsv($output, ['PATIENT ID', 'TITLE', 'NAME', 'GENDER', 'MOBILE', 'ACTIVE']);
    foreach ($rows as $r) {
        fputcsv($output, [$r['code'], $r['title'], $r['name'], $r['gender'], $r['phone'], $r['active'] ? 'Yes' : 'No']);
    }
    fputcsv($output, ['Count: ' . count($rows)]);
    fclose($output);
    exit();
}

$baseQuery = ['gender' => $genderFilter, 'patient_group' => $groupFilter, 'rate_card' => $rateCardFilter, 'status' => $statusFilter];
$pageUrl = BASE_URL . '/never-visited-patients';
$filterCols = [
    'code' => 'PATIENT ID', 'title' => 'TITLE', 'name' => 'NAME', 'gender' => 'GENDER', 'phone' => 'MOBILE',
];
$sortableCols = ['code', 'name'];

require_once __DIR__ . '/../../includes/header.php';
?>
<style>
    .nvp-filter-row { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 10px; }
    .nvp-filter-row .form-label { font-size: 0.7rem; color: #334155; margin-bottom: 2px; }
    .nvp-filter-row .form-select { min-width: 140px; }
    .nvp-table, .nvp-table table { width: 100%; }
    .nvp-table th { white-space: nowrap; font-size: 0.68rem; }
    .nvp-table td { font-size: 0.82rem; }
    .nvp-table td.nvp-name a { color: var(--theme-primary); text-decoration: none; }
    .nvp-table tfoot td { background: #e5e7eb; font-weight: 500; }
    .nvp-col-btn { background: none; border: 0; padding: 0 0 0 6px; color: #334155; font-size: 0.75rem; cursor: pointer; }
    .nvp-col-btn.active { color: var(--theme-primary); }
    .nvp-menu-btn { background: none; border: 0; padding: 0 4px; color: #475569; cursor: pointer; }
    .nvp-filter-pop { position: absolute; z-index: 20; background: #fff; border: 1px solid #e2e8f0; border-radius: 6px; padding: 8px; box-shadow: 0 6px 16px rgba(15, 23, 42, .12); min-width: 180px; }
    .nvp-print-header { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; }
    .nvp-print-clinic { text-align: right; color: var(--theme-primary); font-size: 0.9rem; }
    @media print {
        @page { size: A4 landscape; margin: 10mm; }
        .nvp-col-btn, .nvp-menu-col { display: none !important; }
    }
</style>

<div class="container-fluid py-3">
    <div class="d-flex align-items-start justify-content-between mb-3">
        <div>
            <h4 class="mb-2 fw-semibold text-primary">Never Visited Patients</h4>
            <form method="GET" action="" class="nvp-filter-row no-print">
                <div>
                    <label class="form-label d-block">Gender</label>
                    <select name="gender" class="form-select form-select-sm">
                        <option value="">All</option>
                        <?php foreach (['Male', 'Female'] as $g): ?>
                            <option value="<?php echo $g; ?>" <?php echo $genderFilter === $g ? 'selected' : ''; ?>><?php echo $g; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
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
            <a href="javascript:void(0);" onclick="downloadTableAsPDF('.nvp-table-box', 'Never_Visited_Patients.pdf', 'Never Visited Patients')" class="export-icon-btn export-pdf" title="Download PDF">
                <i class="fa-solid fa-file-pdf"></i>
            </a>
            <a href="javascript:void(0);" onclick="printTableAsPDF('.nvp-table-box', 'Never_Visited_Patients.pdf', 'Never Visited Patients')" class="export-icon-btn export-print" title="Print">
                <i class="fa-solid fa-print"></i>
            </a>
            <?php endif; ?>
        </div>
    </div>

    <div class="nvp-table-box printable-area">
        <div class="print-only-title d-none">
            <div class="nvp-print-header">
                <div>
                    <h3>Never Visited Patients</h3>
                </div>
                <div class="nvp-print-clinic">
                    <div class="fw-bold"><?php echo htmlspecialchars($clinicTitle); ?></div>
                    <?php if ($clinicPhone !== ''): ?><div class="text-dark"><?php echo htmlspecialchars($clinicPhone); ?></div><?php endif; ?>
                </div>
            </div>
        </div>

        <div class="operatory-table-box table-responsive mb-0 nvp-table">
            <table class="operatory-table" id="nvpTable">
                <thead>
                    <tr>
                        <th class="nvp-menu-col no-print"></th>
                        <?php foreach ($filterCols as $key => $label): ?>
                            <th>
                                <?php echo $label; ?>
                                <?php if (in_array($key, $sortableCols, true)): ?>
                                    <button type="button" class="nvp-col-btn" data-sort-key="<?php echo $key; ?>" title="Sort"><i class="fa-solid fa-arrow-down-up-across-line"></i></button>
                                <?php endif; ?>
                                <?php if ($key !== 'title'): ?>
                                    <button type="button" class="nvp-col-btn" data-filter-key="<?php echo $key; ?>" title="Filter"><i class="fa-solid fa-filter"></i></button>
                                <?php endif; ?>
                            </th>
                        <?php endforeach; ?>
                        <th>ACTIVE</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($rows)): ?>
                        <tr><td colspan="7" class="text-center text-muted py-4">No never-visited patients found.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($rows as $r): ?>
                        <tr class="nvp-row"
                            <?php foreach (array_keys($filterCols) as $key): ?>
                                data-<?php echo str_replace('_', '-', $key); ?>="<?php echo htmlspecialchars(strtolower($r[$key])); ?>"
                            <?php endforeach; ?>>
                            <td class="nvp-menu-col no-print">
                                <div class="dropdown">
                                    <button type="button" class="nvp-menu-btn" data-bs-toggle="dropdown" aria-expanded="false"><i class="fa-solid fa-ellipsis-vertical"></i></button>
                                    <ul class="dropdown-menu dropdown-menu-start shadow-sm">
                                        <li><a class="dropdown-item small" href="<?php echo BASE_URL; ?>/patients/view?id=<?php echo $r['id']; ?>">View Patient</a></li>
                                    </ul>
                                </div>
                            </td>
                            <td><?php echo htmlspecialchars($r['code']); ?></td>
                            <td><?php echo htmlspecialchars($r['title']); ?></td>
                            <td class="nvp-name"><a href="<?php echo BASE_URL; ?>/patients/view?id=<?php echo $r['id']; ?>"><?php echo htmlspecialchars($r['name']); ?></a></td>
                            <td><?php echo htmlspecialchars($r['gender']); ?></td>
                            <td><?php echo htmlspecialchars($r['phone']); ?></td>
                            <td class="<?php echo $r['active'] ? 'text-success' : 'text-danger'; ?>"><?php echo $r['active'] ? 'Yes' : 'No'; ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <?php if (!empty($rows)): ?>
                    <tfoot>
                        <tr>
                            <td class="nvp-menu-col no-print"></td>
                            <td colspan="6">Count: <span id="nvpCount"><?php echo count($rows); ?></span></td>
                        </tr>
                    </tfoot>
                <?php endif; ?>
            </table>
        </div>
    </div>
</div>

<script>
    (function() {
        const tbody = document.querySelector('#nvpTable tbody');
        const countEl = document.getElementById('nvpCount');
        const filters = {};
        const sortDir = {};
        let openPop = null;
        const dataKey = key => key.replace(/_([a-z])/g, (_, c) => c.toUpperCase());

        function applyFilters() {
            let visible = 0;
            tbody.querySelectorAll('tr.nvp-row').forEach(tr => {
                const show = Object.entries(filters).every(([key, text]) => !text || (tr.dataset[dataKey(key)] || '').includes(text));
                tr.style.display = show ? '' : 'none';
                if (show) visible++;
            });
            if (countEl) countEl.textContent = visible;
        }

        document.querySelectorAll('#nvpTable [data-sort-key]').forEach(btn => {
            btn.addEventListener('click', () => {
                const key = dataKey(btn.dataset.sortKey);
                sortDir[key] = !sortDir[key];
                const asc = sortDir[key];
                const rows = Array.from(tbody.querySelectorAll('tr.nvp-row'));
                rows.sort((a, b) => {
                    const cmp = (a.dataset[key] || '').localeCompare(b.dataset[key] || '', undefined, { numeric: true });
                    return asc ? cmp : -cmp;
                });
                rows.forEach(tr => tbody.appendChild(tr));
                document.querySelectorAll('#nvpTable [data-sort-key]').forEach(b => b.classList.toggle('active', b === btn));
            });
        });

        document.querySelectorAll('#nvpTable [data-filter-key]').forEach(btn => {
            btn.addEventListener('click', e => {
                e.stopPropagation();
                const wasOpenFor = openPop && openPop.dataset.key;
                if (openPop) { openPop.remove(); openPop = null; }
                const key = btn.dataset.filterKey;
                if (wasOpenFor === key) return;
                const pop = document.createElement('div');
                pop.className = 'nvp-filter-pop';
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
