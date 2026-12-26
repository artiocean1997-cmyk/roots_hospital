<?php
require_once __DIR__ . '/../../config/db.php';
check_report_access('summary');

$pageTitle = 'Practice Summary';

$monthNames = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
$curYear = intval(date('Y'));
$curMonth = intval(date('n'));
$clampMonth = fn($m) => ($m >= 1 && $m <= 12) ? $m : $curMonth;
$clampYear = fn($y) => ($y >= 2000 && $y <= $curYear + 5) ? $y : $curYear;

$fromMonth = $clampMonth(intval($_GET['from_month'] ?? $curMonth));
$fromYear = $clampYear(intval($_GET['from_year'] ?? $curYear));
$toMonth = $clampMonth(intval($_GET['to_month'] ?? $curMonth));
$toYear = $clampYear(intval($_GET['to_year'] ?? $curYear));
$fromDate = sprintf('%04d-%02d-01', $fromYear, $fromMonth);
$toDate = date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $toYear, $toMonth)));
if ($fromDate > $toDate) {
    [$fromMonth, $fromYear, $toMonth, $toYear] = [$toMonth, $toYear, $fromMonth, $fromYear];
    $fromDate = sprintf('%04d-%02d-01', $fromYear, $fromMonth);
    $toDate = date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $toYear, $toMonth)));
}

$groupOptions = [
    'doctor' => ['tab' => 'Doctor', 'col' => 'DOCTOR'],
    'category' => ['tab' => 'Treatment Category', 'col' => 'TREATMENT CATEGORY'],
    'treatment' => ['tab' => 'Treatment', 'col' => 'TREATMENT'],
    'ratecard' => ['tab' => 'Ratecard', 'col' => 'RATECARD'],
    'group' => ['tab' => 'Group', 'col' => 'PATIENT GROUP'],
    'source_type' => ['tab' => 'Source Type', 'col' => 'SOURCE TYPE'],
];
$groupBy = isset($groupOptions[$_GET['group_by'] ?? '']) ? $_GET['group_by'] : 'doctor';

$clinics = [];
$clinicRes = @mysqli_query($conn, "SELECT id, clinic_name, phone FROM clinic_settings ORDER BY id ASC");
if ($clinicRes) {
    while ($c = mysqli_fetch_assoc($clinicRes)) $clinics[] = $c;
}
$centerId = intval($_GET['center_id'] ?? ($clinics[0]['id'] ?? 0));
$clinicTitle = 'Roots dental clinic';
$clinicPhone = '';
foreach ($clinics as $c) {
    if (intval($c['id']) === $centerId) {
        $clinicTitle = $c['clinic_name'] ?: $clinicTitle;
        $clinicPhone = trim($c['phone'] ?? '');
    }
}

$doctorNames = [];
$docRes = @mysqli_query($conn, "SELECT id, first_name, middle_name, surname FROM doctors");
if ($docRes) {
    while ($d = mysqli_fetch_assoc($docRes)) {
        $doctorNames[intval($d['id'])] = preg_replace('/\s+/', ' ', trim(($d['first_name'] ?? '') . ' ' . ($d['middle_name'] ?? '') . ' ' . ($d['surname'] ?? '')));
    }
}

$categoryNames = [];
$catRes = @mysqli_query($conn, "SELECT id, name FROM treatment_categories");
if ($catRes) {
    while ($c = mysqli_fetch_assoc($catRes)) $categoryNames[intval($c['id'])] = $c['name'];
}
$treatmentCategoryById = [];
$treatmentCategoryByName = [];
$trRes = @mysqli_query($conn, "SELECT id, name, treatment_category_id FROM treatments");
if ($trRes) {
    while ($t = mysqli_fetch_assoc($trRes)) {
        $catName = $categoryNames[intval($t['treatment_category_id'])] ?? '';
        $treatmentCategoryById[intval($t['id'])] = $catName;
        $treatmentCategoryByName[strtolower(trim($t['name']))] = $catName;
    }
}

$sourceTypeLabels = ['1' => 'Ref by External Drs/Other', '2' => 'Ref by Patient', '3' => 'Ref by Internal Drs/Staff'];
$sourceNameCache = [];

$fromEsc = clean_input($conn, $fromDate);
$toEsc = clean_input($conn, $toDate);
$visitSql = "SELECT v.doctor_id, v.treatment_done, v.package_details,
                    pt.id AS patient_id, pt.title, pt.name, pt.middle_name, pt.surname, pt.patient_code, pt.price_list, pt.patient_group, pt.source_type, pt.source_name
             FROM patient_visits v
             INNER JOIN patients pt ON pt.id = v.patient_id
             WHERE v.visit_date BETWEEN '$fromEsc' AND '$toEsc'";

$showPatients = in_array($groupBy, ['ratecard', 'group', 'source_type'], true);
$childNoun = $groupBy === 'source_type' ? 'Referrers' : 'Patients';
$emptyTotals = ['count' => 0, 'gross' => 0.0, 'discount' => 0.0, 'charged' => 0.0, 'lab' => 0.0];
$formatPatient = function (array $p): string {
    $baseName = preg_replace('/\s+/', ' ', trim(($p['name'] ?? '') . ' ' . ($p['middle_name'] ?? '') . ' ' . ($p['surname'] ?? '')));
    $title = rtrim(trim($p['title'] ?? ''), '.');
    if ($title !== '' && !preg_match('/^' . preg_quote($title, '/') . '\.?(\s|$)/i', $baseName)) {
        $baseName = trim($p['title']) . ' ' . $baseName;
    }
    $code = trim($p['patient_code'] ?? '');
    return $baseName . ($code !== '' ? ' (' . $code . ')' : '');
};

$summary = [];
$addItem = function (array $item, float $gross, float $charged, int $visitDoctorId, array $patient) use (
    &$summary, $groupBy, $showPatients, $emptyTotals, $formatPatient, $doctorNames, $treatmentCategoryById, $treatmentCategoryByName, $sourceTypeLabels, &$sourceNameCache, $conn
) {
    $name = trim($item['treatment_name'] ?? '');

    switch ($groupBy) {
        case 'category':
            $tid = intval($item['treatment_id'] ?? 0);
            $label = $treatmentCategoryById[$tid] ?? ($treatmentCategoryByName[strtolower($name)] ?? '');
            break;
        case 'treatment':
            $label = $name;
            break;
        case 'ratecard':
            $label = trim($patient['price_list'] ?? '');
            break;
        case 'group':
            $label = trim($patient['patient_group'] ?? '');
            break;
        case 'source_type':
            $rawType = trim($patient['source_type'] ?? '');
            $label = $sourceTypeLabels[$rawType] ?? '';
            foreach ($sourceTypeLabels as $knownLabel) {
                if (strcasecmp($rawType, $knownLabel) === 0) $label = $knownLabel;
            }
            if ($label === '') return;
            break;
        default:
            $docId = intval($item['doctor_id'] ?? 0) ?: $visitDoctorId;
            $label = $doctorNames[$docId] ?? '';
    }
    if ($label === '' && $showPatients) return;
    $label = $label !== '' ? $label : 'Not Specified';

    if (!isset($summary[$label])) {
        $summary[$label] = ['label' => $label, 'patients' => []] + $emptyTotals;
    }
    $buckets = [&$summary[$label]];
    if ($showPatients) {
        if ($groupBy === 'source_type') {
            $rawType = trim($patient['source_type'] ?? '');
            $cacheKey = $rawType . '|' . trim($patient['source_name'] ?? '');
            if (!isset($sourceNameCache[$cacheKey])) {
                $resolved = resolve_patient_source_name($conn, $rawType, $patient['source_name'] ?? '');
                $sourceNameCache[$cacheKey] = ($resolved === '-' || $resolved === '') ? 'Not Specified' : $resolved;
            }
            $childKey = 'ref:' . $sourceNameCache[$cacheKey];
            $childInit = ['id' => 0, 'label' => $sourceNameCache[$cacheKey]];
        } else {
            $pid = intval($patient['patient_id']);
            $childKey = $pid;
            $childInit = ['id' => $pid, 'label' => $formatPatient($patient)];
        }
        if (!isset($summary[$label]['patients'][$childKey])) {
            $summary[$label]['patients'][$childKey] = $childInit + $emptyTotals;
        }
        $buckets[] = &$summary[$label]['patients'][$childKey];
    }
    foreach ($buckets as &$b) {
        $b['count']++;
        $b['gross'] += $gross;
        $b['discount'] += max(0.0, $gross - $charged);
        $b['charged'] += $charged;
    }
    unset($b, $buckets);
};

$vRes = @mysqli_query($conn, $visitSql);
if ($vRes) {
    while ($v = mysqli_fetch_assoc($vRes)) {
        $visitDoctorId = intval($v['doctor_id']);

        $doneItems = json_decode($v['treatment_done'] ?? '[]', true);
        foreach (is_array($doneItems) ? $doneItems : [] as $item) {
            if (!is_array($item) || trim($item['treatment_name'] ?? '') === '') continue;
            $units = floatval($item['units'] ?? $item['qty'] ?? 1) ?: 1;
            $gross = isset($item['price']) ? floatval($item['price']) * $units : floatval($item['charges'] ?? 0);
            $charged = floatval($item['net_amount'] ?? $item['total'] ?? $item['charges'] ?? $gross);
            $addItem($item, $gross, $charged, $visitDoctorId, $v);
        }

        $packageBlocks = json_decode($v['package_details'] ?? '[]', true);
        foreach (is_array($packageBlocks) ? $packageBlocks : [] as $package) {
            $pkgItems = (is_array($package) && is_array($package['items'] ?? null)) ? $package['items'] : [];
            $pkgItems = array_values(array_filter($pkgItems, fn($it) => is_array($it) && trim($it['treatment_name'] ?? '') !== ''));
            if (!$pkgItems) continue;
            $itemGross = array_map(fn($it) => floatval($it['price'] ?? 0) * (floatval($it['units'] ?? $it['qty'] ?? 1) ?: 1), $pkgItems);
            $grossSum = array_sum($itemGross);
            $pkgNet = isset($package['net_amount']) ? floatval($package['net_amount']) : $grossSum;
            $ratio = $grossSum > 0 ? $pkgNet / $grossSum : 1;
            foreach ($pkgItems as $i => $item) {
                $addItem($item, $itemGross[$i], $itemGross[$i] * $ratio, $visitDoctorId, $v);
            }
        }
    }
}

$rows = array_values($summary);
foreach ($rows as &$r) {
    $r['net'] = $r['charged'] - $r['lab'];
    foreach ($r['patients'] as &$p) {
        $p['net'] = $p['charged'] - $p['lab'];
    }
    unset($p);
    $r['patients'] = array_values($r['patients']);
    usort($r['patients'], fn($a, $b) => strcasecmp($a['label'], $b['label']));
}
unset($r);
usort($rows, fn($a, $b) => strcasecmp($a['label'], $b['label']));

$totals = ['count' => 0, 'gross' => 0.0, 'discount' => 0.0, 'charged' => 0.0, 'lab' => 0.0, 'net' => 0.0];
foreach ($rows as $r) {
    foreach ($totals as $k => $_) $totals[$k] += $r[$k];
}

$periodLabel = $monthNames[$fromMonth] . ' ' . $fromYear . ' - ' . $monthNames[$toMonth] . ' ' . $toYear;
$firstColLabel = $groupOptions[$groupBy]['col'];

if (($_GET['export'] ?? '') === 'excel') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="Practice_Summary_' . $groupBy . '_' . date('Ym', strtotime($fromDate)) . '_' . date('Ym', strtotime($toDate)) . '.csv"');
    header('Pragma: no-cache');
    header('Expires: 0');
    $output = fopen('php://output', 'w');
    fputs($output, "\xEF\xBB\xBF");
    fputcsv($output, [$firstColLabel, 'TREATMENTS DONE', 'GROSS AMOUNT', 'DISCOUNT', 'CHARGED TO PATIENT', 'LAB CHARGES', 'NET REVENUES']);
    $money = fn($n) => number_format($n, 2, '.', '');
    foreach ($rows as $r) {
        fputcsv($output, [$r['label'], $r['count'], $money($r['gross']), $money($r['discount']), $money($r['charged']), $money($r['lab']), $money($r['net'])]);
        foreach ($r['patients'] as $p) {
            fputcsv($output, ['    ' . $p['label'], $p['count'], $money($p['gross']), $money($p['discount']), $money($p['charged']), $money($p['lab']), $money($p['net'])]);
        }
    }
    fputcsv($output, ['Count: ' . count($rows), $totals['count'], $money($totals['gross']), $money($totals['discount']), $money($totals['charged']), $money($totals['lab']), $money($totals['net'])]);
    fclose($output);
    exit();
}

$baseQuery = ['from_month' => $fromMonth, 'from_year' => $fromYear, 'to_month' => $toMonth, 'to_year' => $toYear, 'center_id' => $centerId, 'group_by' => $groupBy];
$pageUrl = BASE_URL . '/practice-summary';
$fmt = fn($n) => number_format($n, 2);
$yearRange = range($curYear - 10, $curYear + 1);

require_once __DIR__ . '/../../includes/header.php';
?>
<style>
    .ps-filter-row { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
    .ps-filter-row .form-select { width: auto; min-width: 90px; }
    .ps-filter-row .ps-label { font-size: 0.85rem; color: #334155; }
    .ps-tabs { display: flex; flex-wrap: wrap; gap: 6px; margin: 12px 0; }
    .ps-tab { border: 1px solid #cbd5e1; border-radius: 20px; padding: 3px 16px; font-size: 0.8rem; color: #94a3b8; text-decoration: none; background: #fff; }
    .ps-tab:hover { color: var(--theme-primary); border-color: var(--theme-primary); }
    .ps-tab.active { color: #0f172a; border-color: #0f172a; font-weight: 500; }
    .ps-table { width: 100%; }
    .ps-table table { width: 100%; }
    .ps-table th { white-space: nowrap; font-size: 0.68rem; text-align: right; }
    .ps-table td:first-child { white-space: nowrap; }
    .ps-table tr.ps-group-row td { background: #f1f5f9; font-weight: 600; }
    .ps-table tr.ps-patient-row td:first-child { padding-left: 32px; }
    .ps-table tr.ps-patient-row a { color: var(--theme-primary); }
    .ps-patient-count { font-weight: 400; color: #64748b; font-size: 0.75rem; }
    .ps-table th:first-child, .ps-table td:first-child { text-align: left; }
    .ps-table td { font-size: 0.82rem; text-align: right; }
    .ps-table tfoot td { background: #e5e7eb; font-weight: 500; }
    .ps-col-btn { background: none; border: 0; padding: 0 0 0 6px; color: #334155; font-size: 0.75rem; cursor: pointer; }
    .ps-col-btn.active { color: var(--theme-primary); }
    .ps-filter-pop { position: absolute; z-index: 20; background: #fff; border: 1px solid #e2e8f0; border-radius: 6px; padding: 8px; box-shadow: 0 6px 16px rgba(15, 23, 42, .12); min-width: 180px; }
    .ps-print-header { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; }
    .ps-print-clinic { text-align: right; color: var(--theme-primary); font-size: 0.9rem; }
    @media print {
        @page { size: A4 portrait; margin: 10mm; }
        .ps-col-btn { display: none !important; }
    }
</style>

<div class="container-fluid py-3">
    <div class="d-flex align-items-start justify-content-between mb-2">
        <div>
            <h4 class="mb-2 fw-semibold text-primary">Practice Summary</h4>
            <form method="GET" action="" class="ps-filter-row no-print">
                <input type="hidden" name="group_by" value="<?php echo htmlspecialchars($groupBy); ?>">
                <span class="ps-label">From</span>
                <select name="from_month" class="form-select form-select-sm">
                    <?php foreach ($monthNames as $mNum => $mName): ?>
                        <option value="<?php echo $mNum; ?>" <?php echo $fromMonth === $mNum ? 'selected' : ''; ?>><?php echo $mName; ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="from_year" class="form-select form-select-sm">
                    <?php foreach ($yearRange as $y): ?>
                        <option value="<?php echo $y; ?>" <?php echo $fromYear === $y ? 'selected' : ''; ?>><?php echo $y; ?></option>
                    <?php endforeach; ?>
                </select>
                <span class="ps-label">To</span>
                <select name="to_month" class="form-select form-select-sm">
                    <?php foreach ($monthNames as $mNum => $mName): ?>
                        <option value="<?php echo $mNum; ?>" <?php echo $toMonth === $mNum ? 'selected' : ''; ?>><?php echo $mName; ?></option>
                    <?php endforeach; ?>
                </select>
                <select name="to_year" class="form-select form-select-sm">
                    <?php foreach ($yearRange as $y): ?>
                        <option value="<?php echo $y; ?>" <?php echo $toYear === $y ? 'selected' : ''; ?>><?php echo $y; ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="btn btn-primary btn-sm px-4">View</button>
                <a href="<?php echo htmlspecialchars($pageUrl); ?>" class="btn btn-secondary btn-sm px-4">Reset</a>
            </form>
        </div>
        <div class="d-flex gap-2 no-print">
            <?php if (can_export_report()): ?>
            <a href="<?php echo htmlspecialchars($pageUrl . '?' . http_build_query(array_merge($baseQuery, ['export' => 'excel']))); ?>" class="export-icon-btn export-excel" title="Export Excel">
                <i class="fa-solid fa-file-excel"></i>
            </a>
            <a href="javascript:void(0);" onclick="downloadTableAsPDF('.ps-table-box', 'Practice_Summary.pdf', 'Practice Summary (<?php echo htmlspecialchars($periodLabel); ?>)')" class="export-icon-btn export-pdf" title="Download PDF">
                <i class="fa-solid fa-file-pdf"></i>
            </a>
            <a href="javascript:void(0);" onclick="printTableAsPDF('.ps-table-box', 'Practice_Summary.pdf', 'Practice Summary (<?php echo htmlspecialchars($periodLabel); ?>)')" class="export-icon-btn export-print" title="Print">
                <i class="fa-solid fa-print"></i>
            </a>
            <?php endif; ?>
        </div>
    </div>

    <div class="ps-tabs no-print">
        <?php foreach ($groupOptions as $gKey => $gOpt): ?>
            <a href="<?php echo htmlspecialchars($pageUrl . '?' . http_build_query(array_merge($baseQuery, ['group_by' => $gKey]))); ?>" class="ps-tab <?php echo $groupBy === $gKey ? 'active' : ''; ?>"><?php echo htmlspecialchars($gOpt['tab']); ?></a>
        <?php endforeach; ?>
    </div>

    <div class="ps-table-box printable-area">
        <div class="print-only-title d-none">
            <div class="ps-print-header">
                <div>
                    <h3>Practice Summary</h3>
                    <div class="small text-muted"><?php echo htmlspecialchars($periodLabel); ?> | By <?php echo htmlspecialchars($groupOptions[$groupBy]['tab']); ?></div>
                </div>
                <div class="ps-print-clinic">
                    <div class="fw-bold"><?php echo htmlspecialchars($clinicTitle); ?></div>
                    <?php if ($clinicPhone !== ''): ?><div class="text-dark"><?php echo htmlspecialchars($clinicPhone); ?></div><?php endif; ?>
                </div>
            </div>
        </div>

        <div class="operatory-table-box table-responsive mb-0 ps-table">
            <table class="operatory-table" id="psTable">
                <thead>
                    <tr>
                        <th>
                            <?php echo htmlspecialchars($firstColLabel); ?>
                            <button type="button" class="ps-col-btn" id="psFilterBtn" title="Filter"><i class="fa-solid fa-filter"></i></button>
                        </th>
                        <th>TREATMENTS DONE</th>
                        <th>GROSS<br>AMOUNT</th>
                        <th>DISCOUNT</th>
                        <th>CHARGED TO PATIENT</th>
                        <th>LAB CHARGES</th>
                        <th>NET REVENUES</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($rows)): ?>
                        <tr><td colspan="7" class="text-center text-muted py-4">No treatments done in the selected period.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($rows as $r): $rowLabel = strtolower($r['label']); ?>
                        <tr class="ps-row <?php echo $showPatients ? 'ps-group-row' : ''; ?>" data-label="<?php echo htmlspecialchars($rowLabel); ?>"
                            data-values="<?php echo htmlspecialchars(json_encode([$r['count'], $r['gross'], $r['discount'], $r['charged'], $r['lab'], $r['net']])); ?>">
                            <td><?php echo htmlspecialchars($r['label']); ?><?php if ($showPatients): ?> <span class="ps-patient-count">(<?php echo count($r['patients']) . ' ' . $childNoun; ?>)</span><?php endif; ?></td>
                            <td><?php echo intval($r['count']); ?></td>
                            <td><?php echo $fmt($r['gross']); ?></td>
                            <td><?php echo $fmt($r['discount']); ?></td>
                            <td><?php echo $fmt($r['charged']); ?></td>
                            <td><?php echo $fmt($r['lab']); ?></td>
                            <td><?php echo $fmt($r['net']); ?></td>
                        </tr>
                        <?php foreach ($r['patients'] as $p): ?>
                            <tr class="ps-patient-row" data-parent="<?php echo htmlspecialchars($rowLabel); ?>">
                                <td><?php if ($p['id'] > 0): ?><a href="<?php echo BASE_URL; ?>/patients/view?id=<?php echo $p['id']; ?>" class="text-decoration-none"><?php echo htmlspecialchars($p['label']); ?></a><?php else: echo htmlspecialchars($p['label']); endif; ?></td>
                                <td><?php echo intval($p['count']); ?></td>
                                <td><?php echo $fmt($p['gross']); ?></td>
                                <td><?php echo $fmt($p['discount']); ?></td>
                                <td><?php echo $fmt($p['charged']); ?></td>
                                <td><?php echo $fmt($p['lab']); ?></td>
                                <td><?php echo $fmt($p['net']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                </tbody>
                <?php if (!empty($rows)): ?>
                    <tfoot>
                        <tr id="psTotalRow">
                            <td>Count: <span data-total="rows"><?php echo count($rows); ?></span></td>
                            <td data-total="0"><?php echo intval($totals['count']); ?></td>
                            <td data-total="1"><?php echo $fmt($totals['gross']); ?></td>
                            <td data-total="2"><?php echo $fmt($totals['discount']); ?></td>
                            <td data-total="3"><?php echo $fmt($totals['charged']); ?></td>
                            <td data-total="4"><?php echo $fmt($totals['lab']); ?></td>
                            <td data-total="5"><?php echo $fmt($totals['net']); ?></td>
                        </tr>
                    </tfoot>
                <?php endif; ?>
            </table>
        </div>
    </div>
</div>

<script>
    (function() {
        const tbody = document.querySelector('#psTable tbody');
        const filterBtn = document.getElementById('psFilterBtn');
        const money = n => n.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        let filterText = '';
        let openPop = null;

        function refreshTotals() {
            const sums = [0, 0, 0, 0, 0, 0];
            let visible = 0;
            tbody.querySelectorAll('tr.ps-row').forEach(tr => {
                if (tr.style.display === 'none') return;
                visible++;
                JSON.parse(tr.dataset.values).forEach((v, i) => { sums[i] += Number(v); });
            });
            const footer = document.getElementById('psTotalRow');
            if (!footer) return;
            footer.querySelector('[data-total="rows"]').textContent = visible;
            sums.forEach((v, i) => {
                footer.querySelector('[data-total="' + i + '"]').textContent = i === 0 ? v : money(v);
            });
        }

        filterBtn.addEventListener('click', e => {
            e.stopPropagation();
            if (openPop) { openPop.remove(); openPop = null; return; }
            const pop = document.createElement('div');
            pop.className = 'ps-filter-pop';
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
                tbody.querySelectorAll('tr.ps-row').forEach(tr => {
                    tr.style.display = !filterText || tr.dataset.label.includes(filterText) ? '' : 'none';
                });
                tbody.querySelectorAll('tr.ps-patient-row').forEach(tr => {
                    tr.style.display = !filterText || tr.dataset.parent.includes(filterText) ? '' : 'none';
                });
                refreshTotals();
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
