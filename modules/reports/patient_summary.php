<?php
require_once __DIR__ . '/../../config/db.php';
check_report_access('patients');

$pageTitle = 'Patient Summary';

$isValidDate = fn($d) => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false;
$hasDates = isset($_GET['from_date']) || isset($_GET['to_date']);
$fromDate = trim($_GET['from_date'] ?? date('Y-m-d'));
$toDate = trim($_GET['to_date'] ?? date('Y-m-d'));
if (!$isValidDate($fromDate)) $fromDate = date('Y-m-d');
if (!$isValidDate($toDate)) $toDate = date('Y-m-d');
if ($fromDate > $toDate) [$fromDate, $toDate] = [$toDate, $fromDate];
$datePreset = trim($_GET['date_preset'] ?? ($hasDates ? '' : 'today'));

$filterOptions = [
    'group' => ['label' => 'Patient Group Summary', 'col' => 'PATIENT GROUP NAME'],
    'ratecard' => ['label' => 'Patient Rate Card Summary', 'col' => 'RATE CARD NAME'],
    'gender' => ['label' => 'Patient Gender Summary', 'col' => 'GENDER'],
    'source_type' => ['label' => 'Patient Source Type Summary', 'col' => 'SOURCE TYPE'],
];
$filterBy = isset($filterOptions[$_GET['filter_by'] ?? '']) ? $_GET['filter_by'] : 'group';

$clinicTitle = 'Roots dental clinic';
$clinicPhone = '';
$clinicRes = @mysqli_query($conn, "SELECT clinic_name, phone FROM clinic_settings ORDER BY id ASC LIMIT 1");
if ($clinicRes && ($c = mysqli_fetch_assoc($clinicRes))) {
    $clinicTitle = $c['clinic_name'] ?: $clinicTitle;
    $clinicPhone = trim($c['phone'] ?? '');
}

$sourceTypeLabels = ['1' => 'Ref by External Drs/Other', '2' => 'Ref by Patient', '3' => 'Ref by Internal Drs/Staff'];
$columnByFilter = ['group' => 'patient_group', 'ratecard' => 'price_list', 'gender' => 'gender', 'source_type' => 'source_type'];
$column = $columnByFilter[$filterBy];

$fromEsc = clean_input($conn, $fromDate);
$toEsc = clean_input($conn, $toDate);
$summary = [];
$res = @mysqli_query($conn, "SELECT TRIM(COALESCE(p.`$column`, '')) AS label_val, COUNT(*) AS cnt
                             FROM patients p
                             WHERE DATE(p.created_at) BETWEEN '$fromEsc' AND '$toEsc'
                             GROUP BY label_val");
if ($res) {
    while ($r = mysqli_fetch_assoc($res)) {
        $raw = (string) $r['label_val'];
        if ($raw === '') continue;
        $label = $raw;
        if ($filterBy === 'source_type') {
            $label = $sourceTypeLabels[$raw] ?? $raw;
            foreach ($sourceTypeLabels as $knownLabel) {
                if (strcasecmp($raw, $knownLabel) === 0) $label = $knownLabel;
            }
        }
        $summary[$label] = ($summary[$label] ?? 0) + intval($r['cnt']);
    }
}
$rows = [];
foreach ($summary as $label => $cnt) $rows[] = ['label' => $label, 'count' => $cnt];
usort($rows, fn($a, $b) => strcasecmp($a['label'], $b['label']));
$totalCount = array_sum(array_column($rows, 'count'));

$firstColLabel = $filterOptions[$filterBy]['col'];
$periodLabel = date('d M, Y', strtotime($fromDate)) . ' - ' . date('d M, Y', strtotime($toDate));

if (($_GET['export'] ?? '') === 'excel') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="Patient_Summary_' . $filterBy . '_' . str_replace('-', '', $fromDate) . '_' . str_replace('-', '', $toDate) . '.csv"');
    header('Pragma: no-cache');
    header('Expires: 0');
    $output = fopen('php://output', 'w');
    fputs($output, "\xEF\xBB\xBF");
    fputcsv($output, [$firstColLabel, 'PATIENT COUNT']);
    foreach ($rows as $r) fputcsv($output, [$r['label'], $r['count']]);
    fputcsv($output, ['Total :', $totalCount]);
    fclose($output);
    exit();
}

$baseQuery = ['from_date' => $fromDate, 'to_date' => $toDate, 'date_preset' => $datePreset, 'filter_by' => $filterBy];
$pageUrl = BASE_URL . '/patient-summary';

require_once __DIR__ . '/../../includes/header.php';
?>
<style>
    .pts-filter-row { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 8px; }
    .pts-filter-row .pts-label { font-size: 0.85rem; color: #334155; padding-bottom: 6px; }
    .pts-filter-row .form-label { font-size: 0.7rem; color: #334155; margin-bottom: 2px; }
    .pts-filter-row input[type="date"] { width: 140px; }
    .pts-filter-row .form-select { min-width: 140px; }
    .pts-table, .pts-table table { width: 100%; }
    .pts-table th { white-space: nowrap; font-size: 0.68rem; }
    .pts-table th:last-child, .pts-table td:last-child { text-align: right; }
    .pts-table td { font-size: 0.82rem; }
    .pts-table tfoot td { background: #e5e7eb; font-weight: 500; }
    .pts-col-btn { background: none; border: 0; padding: 0 0 0 6px; color: #334155; font-size: 0.75rem; cursor: pointer; }
    .pts-col-btn.active { color: var(--theme-primary); }
    .pts-filter-pop { position: absolute; z-index: 20; background: #fff; border: 1px solid #e2e8f0; border-radius: 6px; padding: 8px; box-shadow: 0 6px 16px rgba(15, 23, 42, .12); min-width: 180px; }
    .pts-print-header { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; }
    .pts-print-clinic { text-align: right; color: var(--theme-primary); font-size: 0.9rem; }
    @media print {
        @page { size: A4 portrait; margin: 10mm; }
        .pts-col-btn { display: none !important; }
    }
</style>

<div class="container-fluid py-3">
    <div class="d-flex align-items-start justify-content-between mb-3">
        <div>
            <h4 class="mb-2 fw-semibold text-primary">Patient Summary</h4>
            <form method="GET" action="" class="pts-filter-row no-print">
                <span class="pts-label">From</span>
                <input type="date" name="from_date" id="ptsFromDate" class="form-control form-control-sm" value="<?php echo htmlspecialchars($fromDate); ?>" onchange="document.getElementById('ptsDatePreset').value = ''">
                <span class="pts-label">to</span>
                <input type="date" name="to_date" id="ptsToDate" class="form-control form-control-sm" value="<?php echo htmlspecialchars($toDate); ?>" onchange="document.getElementById('ptsDatePreset').value = ''">
                <div>
                    <label class="form-label d-block">Date</label>
                    <select name="date_preset" id="ptsDatePreset" class="form-select form-select-sm" onchange="applyPtsDatePreset(this.value)">
                        <option value="">Select</option>
                        <option value="today" <?php echo $datePreset === 'today' ? 'selected' : ''; ?>>Today</option>
                        <option value="yesterday" <?php echo $datePreset === 'yesterday' ? 'selected' : ''; ?>>Yesterday</option>
                        <option value="this_month" <?php echo $datePreset === 'this_month' ? 'selected' : ''; ?>>This Month</option>
                        <option value="last_month" <?php echo $datePreset === 'last_month' ? 'selected' : ''; ?>>Last Month</option>
                        <option value="this_year" <?php echo $datePreset === 'this_year' ? 'selected' : ''; ?>>This Year</option>
                    </select>
                </div>
                <div>
                    <label class="form-label d-block">Filter By</label>
                    <select name="filter_by" class="form-select form-select-sm">
                        <?php foreach ($filterOptions as $fKey => $fOpt): ?>
                            <option value="<?php echo $fKey; ?>" <?php echo $filterBy === $fKey ? 'selected' : ''; ?>><?php echo htmlspecialchars($fOpt['label']); ?></option>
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
            <a href="javascript:void(0);" onclick="downloadTableAsPDF('.pts-table-box', 'Patient_Summary.pdf', 'Patient Summary (<?php echo htmlspecialchars($periodLabel); ?>)')" class="export-icon-btn export-pdf" title="Download PDF">
                <i class="fa-solid fa-file-pdf"></i>
            </a>
            <a href="javascript:void(0);" onclick="printTableAsPDF('.pts-table-box', 'Patient_Summary.pdf', 'Patient Summary (<?php echo htmlspecialchars($periodLabel); ?>)')" class="export-icon-btn export-print" title="Print">
                <i class="fa-solid fa-print"></i>
            </a>
            <?php endif; ?>
        </div>
    </div>

    <div class="pts-table-box printable-area">
        <div class="print-only-title d-none">
            <div class="pts-print-header">
                <div>
                    <h3>Patient Summary</h3>
                    <div class="small text-muted"><?php echo htmlspecialchars($periodLabel); ?> | <?php echo htmlspecialchars($filterOptions[$filterBy]['label']); ?></div>
                </div>
                <div class="pts-print-clinic">
                    <div class="fw-bold"><?php echo htmlspecialchars($clinicTitle); ?></div>
                    <?php if ($clinicPhone !== ''): ?><div class="text-dark"><?php echo htmlspecialchars($clinicPhone); ?></div><?php endif; ?>
                </div>
            </div>
        </div>

        <div class="operatory-table-box table-responsive mb-0 pts-table">
            <table class="operatory-table" id="ptsTable">
                <thead>
                    <tr>
                        <th>
                            <?php echo htmlspecialchars($firstColLabel); ?>
                            <button type="button" class="pts-col-btn" id="ptsSortBtn" title="Sort"><i class="fa-solid fa-arrow-down-up-across-line"></i></button>
                            <button type="button" class="pts-col-btn" id="ptsFilterBtn" title="Filter"><i class="fa-solid fa-filter"></i></button>
                        </th>
                        <th>PATIENT COUNT</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($rows)): ?>
                        <tr class="pts-empty"><td colspan="2" class="text-center text-muted py-4">No patients found in the selected period.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($rows as $r): ?>
                        <tr class="pts-row" data-label="<?php echo htmlspecialchars(strtolower($r['label'])); ?>" data-count="<?php echo intval($r['count']); ?>">
                            <td><?php echo htmlspecialchars($r['label']); ?></td>
                            <td><?php echo intval($r['count']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <?php if (!empty($rows)): ?>
                    <tfoot>
                        <tr>
                            <td>Total :</td>
                            <td id="ptsTotal"><?php echo intval($totalCount); ?></td>
                        </tr>
                    </tfoot>
                <?php endif; ?>
            </table>
        </div>
    </div>
</div>

<script>
    function applyPtsDatePreset(preset) {
        const fromEl = document.getElementById('ptsFromDate');
        const toEl = document.getElementById('ptsToDate');
        if (!preset) return;
        const now = new Date();
        const fmt = d => d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
        let from = now, to = now;
        if (preset === 'yesterday') {
            from = to = new Date(now.getFullYear(), now.getMonth(), now.getDate() - 1);
        } else if (preset === 'this_month') {
            from = new Date(now.getFullYear(), now.getMonth(), 1);
            to = new Date(now.getFullYear(), now.getMonth() + 1, 0);
        } else if (preset === 'last_month') {
            from = new Date(now.getFullYear(), now.getMonth() - 1, 1);
            to = new Date(now.getFullYear(), now.getMonth(), 0);
        } else if (preset === 'this_year') {
            from = new Date(now.getFullYear(), 0, 1);
            to = new Date(now.getFullYear(), 11, 31);
        }
        fromEl.value = fmt(from);
        toEl.value = fmt(to);
    }

    (function() {
        const tbody = document.querySelector('#ptsTable tbody');
        const sortBtn = document.getElementById('ptsSortBtn');
        const filterBtn = document.getElementById('ptsFilterBtn');
        let sortAsc = true;
        let filterText = '';
        let openPop = null;

        function refreshTotal() {
            const totalEl = document.getElementById('ptsTotal');
            if (!totalEl) return;
            let sum = 0;
            tbody.querySelectorAll('tr.pts-row').forEach(tr => {
                if (tr.style.display !== 'none') sum += Number(tr.dataset.count);
            });
            totalEl.textContent = sum;
        }

        sortBtn.addEventListener('click', () => {
            sortAsc = !sortAsc;
            const rows = Array.from(tbody.querySelectorAll('tr.pts-row'));
            rows.sort((a, b) => sortAsc ? a.dataset.label.localeCompare(b.dataset.label) : b.dataset.label.localeCompare(a.dataset.label));
            rows.forEach(tr => tbody.appendChild(tr));
            sortBtn.classList.add('active');
        });

        filterBtn.addEventListener('click', e => {
            e.stopPropagation();
            if (openPop) { openPop.remove(); openPop = null; return; }
            const pop = document.createElement('div');
            pop.className = 'pts-filter-pop';
            pop.innerHTML = '<input type="text" class="form-control form-control-sm" placeholder="Filter..."><div class="d-flex justify-content-end mt-2"><button type="button" class="btn btn-link btn-sm p-0">Clear</button></div>';
            const rect = filterBtn.getBoundingClientRect();
            pop.style.top = (rect.bottom + window.scrollY + 4) + 'px';
            pop.style.left = (rect.left + window.scrollX) + 'px';
            document.body.appendChild(pop);
            openPop = pop;
            const input = pop.querySelector('input');
            input.value = filterText;
            input.focus();
            input.addEventListener('input', () => {
                filterText = input.value.trim().toLowerCase();
                filterBtn.classList.toggle('active', !!filterText);
                tbody.querySelectorAll('tr.pts-row').forEach(tr => {
                    tr.style.display = !filterText || tr.dataset.label.includes(filterText) ? '' : 'none';
                });
                refreshTotal();
            });
            pop.querySelector('button').addEventListener('click', () => {
                input.value = '';
                input.dispatchEvent(new Event('input'));
            });
            pop.addEventListener('click', ev => ev.stopPropagation());
        });
        document.addEventListener('click', () => { if (openPop) { openPop.remove(); openPop = null; } });
    })();
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
