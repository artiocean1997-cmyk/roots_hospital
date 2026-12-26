<?php
require_once __DIR__ . '/../../config/db.php';
check_report_access('treatments');

$pageTitle = 'Prescription List';

$isValidDate = fn($d) => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false;
$fromDate = trim($_GET['from_date'] ?? date('Y-m-01'));
$toDate = trim($_GET['to_date'] ?? date('Y-m-d'));
if (!$isValidDate($fromDate)) $fromDate = date('Y-m-01');
if (!$isValidDate($toDate)) $toDate = date('Y-m-d');
if ($fromDate > $toDate) [$fromDate, $toDate] = [$toDate, $fromDate];
$datePreset = trim($_GET['date_preset'] ?? '');

$doctorFilter = intval($_GET['doctor_id'] ?? 0);

$clinicTitle = 'Roots dental clinic';
$clinicPhone = '';
$clinicRes = @mysqli_query($conn, "SELECT clinic_name, phone FROM clinic_settings ORDER BY id ASC LIMIT 1");
if ($clinicRes && ($c = mysqli_fetch_assoc($clinicRes))) {
    $clinicTitle = $c['clinic_name'] ?: $clinicTitle;
    $clinicPhone = trim($c['phone'] ?? '');
}

$doctors = get_active_doctors($conn);
$doctorNames = [];
$dRes = @mysqli_query($conn, "SELECT id, title, first_name, middle_name, surname, short_name FROM doctors");
if ($dRes) {
    while ($d = mysqli_fetch_assoc($dRes)) $doctorNames[intval($d['id'])] = format_doctor_display_name($d);
}

$rows = [];
$fromEsc = clean_input($conn, $fromDate);
$toEsc = clean_input($conn, $toDate);
$visitSql = "SELECT v.id, v.patient_id, v.doctor_id, v.visit_date, v.prescriptions,
                    pt.name, pt.middle_name, pt.surname, pt.patient_code
             FROM patient_visits v
             INNER JOIN patients pt ON pt.id = v.patient_id
             WHERE v.visit_date BETWEEN '$fromEsc' AND '$toEsc'
               AND v.prescriptions IS NOT NULL AND v.prescriptions NOT IN ('', '[]')
             ORDER BY v.visit_date ASC, v.id ASC";
$vRes = @mysqli_query($conn, $visitSql);
if ($vRes) {
    while ($v = mysqli_fetch_assoc($vRes)) {
        foreach (json_decode($v['prescriptions'] ?? '[]', true) ?: [] as $item) {
            if (!is_array($item) || trim($item['drug_name'] ?? '') === '') continue;
            $docId = intval(!empty($item['doctor_id']) ? $item['doctor_id'] : $v['doctor_id']);
            if ($doctorFilter > 0 && $docId !== $doctorFilter) continue;
            $rows[] = [
                'patient_id' => intval($v['patient_id']),
                'date_raw' => $v['visit_date'],
                'date' => date('j M, Y', strtotime($v['visit_date'])),
                'patient_code' => trim($v['patient_code'] ?? ''),
                'name' => preg_replace('/\s+/', ' ', trim(($v['name'] ?? '') . ' ' . ($v['middle_name'] ?? '') . ' ' . ($v['surname'] ?? ''))),
                'doctor' => $doctorNames[$docId] ?? '',
                'medicine' => trim($item['drug_name']),
                'total_qty' => trim((string) ($item['total_qty'] ?? '')),
            ];
        }
    }
}

$periodLabel = date('j M, Y', strtotime($fromDate)) . ' - ' . date('j M, Y', strtotime($toDate));

if (($_GET['export'] ?? '') === 'excel') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="Prescription_List_' . str_replace('-', '', $fromDate) . '_' . str_replace('-', '', $toDate) . '.csv"');
    header('Pragma: no-cache');
    header('Expires: 0');
    $output = fopen('php://output', 'w');
    fputs($output, "\xEF\xBB\xBF");
    fputcsv($output, ['DATE', 'PATIENT ID', 'PATIENT NAME', 'DOCTOR', 'MEDICINE', 'TOTAL QUANTITY']);
    foreach ($rows as $r) {
        fputcsv($output, [$r['date'], $r['patient_code'], $r['name'], $r['doctor'], $r['medicine'], $r['total_qty']]);
    }
    fputcsv($output, ['Count : ' . count($rows)]);
    fclose($output);
    exit();
}

$baseQuery = [
    'from_date' => $fromDate, 'to_date' => $toDate, 'date_preset' => $datePreset,
    'doctor_id' => $doctorFilter ?: '',
];
$pageUrl = BASE_URL . '/prescription-list';

require_once __DIR__ . '/../../includes/header.php';
?>
<style>
    .rxl-filter-row { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 10px; }
    .rxl-filter-row .form-label { font-size: 0.7rem; color: #334155; margin-bottom: 2px; }
    .rxl-filter-row .form-select { min-width: 130px; }
    .rxl-filter-row .rxl-doctor { min-width: 260px; }
    .rxl-filter-row input[type="date"] { width: 140px; }
    .rxl-label { font-size: 0.85rem; color: #334155; padding-bottom: 5px; }
    .rxl-table th { white-space: nowrap; font-size: 0.68rem; }
    .rxl-table td { font-size: 0.82rem; }
    .rxl-table td.rxl-name a { color: var(--theme-primary); text-decoration: none; }
    .rxl-table tfoot td { background: #e5e7eb; font-weight: 600; }
    .rxl-empty { text-align: center; color: #9ca3af; font-size: 1.6rem; padding: 120px 0; }
    .rxl-col-btn { background: none; border: 0; padding: 0 0 0 6px; color: #334155; font-size: 0.75rem; cursor: pointer; }
    .rxl-col-btn.active { color: var(--theme-primary); }
    .rxl-filter-pop { position: absolute; z-index: 20; background: #fff; border: 1px solid #e2e8f0; border-radius: 6px; padding: 8px; box-shadow: 0 6px 16px rgba(15, 23, 42, .12); min-width: 180px; }
    .rxl-print-header { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; }
    .rxl-print-clinic { text-align: right; color: var(--theme-primary); font-size: 0.9rem; }
    @media print {
        @page { size: A4 portrait; margin: 10mm; }
        .rxl-col-btn { display: none !important; }
    }
</style>

<div class="container-fluid py-3">
    <div class="d-flex align-items-start justify-content-between mb-3">
        <div>
            <h4 class="mb-2 fw-semibold text-primary">Prescription List</h4>
            <form method="GET" action="" class="rxl-filter-row no-print">
                <span class="rxl-label">From</span>
                <input type="date" name="from_date" id="rxlFromDate" class="form-control form-control-sm" value="<?php echo htmlspecialchars($fromDate); ?>" onchange="document.getElementById('rxlDatePreset').value = ''">
                <span class="rxl-label">to</span>
                <input type="date" name="to_date" id="rxlToDate" class="form-control form-control-sm" value="<?php echo htmlspecialchars($toDate); ?>" onchange="document.getElementById('rxlDatePreset').value = ''">
                <div>
                    <label class="form-label d-block">Date</label>
                    <select name="date_preset" id="rxlDatePreset" class="form-select form-select-sm" onchange="applyRxlDatePreset(this.value)">
                        <option value="">Select</option>
                        <option value="today" <?php echo $datePreset === 'today' ? 'selected' : ''; ?>>Today</option>
                        <option value="yesterday" <?php echo $datePreset === 'yesterday' ? 'selected' : ''; ?>>Yesterday</option>
                        <option value="this_month" <?php echo $datePreset === 'this_month' ? 'selected' : ''; ?>>Current Month</option>
                        <option value="last_month" <?php echo $datePreset === 'last_month' ? 'selected' : ''; ?>>Last Month</option>
                        <option value="this_year" <?php echo $datePreset === 'this_year' ? 'selected' : ''; ?>>Current Year</option>
                    </select>
                </div>
                <div>
                    <label class="form-label d-block">Doctor</label>
                    <select name="doctor_id" class="form-select form-select-sm rxl-doctor">
                        <option value="">All</option>
                        <?php foreach ($doctors as $d): ?>
                            <option value="<?php echo $d['id']; ?>" <?php echo $doctorFilter === $d['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($d['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="btn btn-primary btn-sm px-4">View</button>
                <a href="<?php echo htmlspecialchars($pageUrl); ?>" class="btn btn-secondary btn-sm px-4">Reset</a>
            </form>
        </div>
        <?php if (!empty($rows)): ?>
            <div class="d-flex gap-2 no-print">
                <?php if (can_export_report()): ?>
                <a href="<?php echo htmlspecialchars($pageUrl . '?' . http_build_query(array_merge($baseQuery, ['export' => 'excel']))); ?>" class="export-icon-btn export-excel" title="Export Excel">
                    <i class="fa-solid fa-file-excel"></i>
                </a>
                <a href="javascript:void(0);" onclick="downloadTableAsPDF('.rxl-table-box', 'Prescription_List.pdf', <?php echo htmlspecialchars(json_encode('Prescription List (' . $periodLabel . ')'), ENT_QUOTES); ?>)" class="export-icon-btn export-pdf" title="Download PDF">
                    <i class="fa-solid fa-file-pdf"></i>
                </a>
                <a href="javascript:void(0);" onclick="printTableAsPDF('.rxl-table-box', 'Prescription_List.pdf', <?php echo htmlspecialchars(json_encode('Prescription List (' . $periodLabel . ')'), ENT_QUOTES); ?>)" class="export-icon-btn export-print" title="Print">
                    <i class="fa-solid fa-print"></i>
                </a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>

    <?php if (empty($rows)): ?>
        <div class="rxl-empty">Looks like there's nothing to show here</div>
    <?php else: ?>
        <div class="rxl-table-box printable-area">
            <div class="print-only-title d-none">
                <div class="rxl-print-header">
                    <div>
                        <h3>Prescription List</h3>
                        <div><?php echo htmlspecialchars($periodLabel); ?></div>
                    </div>
                    <div class="rxl-print-clinic">
                        <div class="fw-bold"><?php echo htmlspecialchars($clinicTitle); ?></div>
                        <?php if ($clinicPhone !== ''): ?><div class="text-dark"><?php echo htmlspecialchars($clinicPhone); ?></div><?php endif; ?>
                    </div>
                </div>
            </div>

            <div class="operatory-table-box table-responsive mb-0 rxl-table">
                <table class="operatory-table" id="rxlTable">
                    <thead>
                        <tr>
                            <th>DATE <button type="button" class="rxl-col-btn" data-sort-key="date_raw" title="Sort"><i class="fa-solid fa-arrow-down-up-across-line"></i></button></th>
                            <th>PATIENT ID <button type="button" class="rxl-col-btn" data-sort-key="code" title="Sort"><i class="fa-solid fa-arrow-down-up-across-line"></i></button><button type="button" class="rxl-col-btn" data-filter-key="code" title="Filter"><i class="fa-solid fa-filter"></i></button></th>
                            <th>PATIENT NAME <button type="button" class="rxl-col-btn" data-sort-key="name" title="Sort"><i class="fa-solid fa-arrow-down-up-across-line"></i></button><button type="button" class="rxl-col-btn" data-filter-key="name" title="Filter"><i class="fa-solid fa-filter"></i></button></th>
                            <th>DOCTOR</th>
                            <th>MEDICINE <button type="button" class="rxl-col-btn" data-sort-key="medicine" title="Sort"><i class="fa-solid fa-arrow-down-up-across-line"></i></button><button type="button" class="rxl-col-btn" data-filter-key="medicine" title="Filter"><i class="fa-solid fa-filter"></i></button></th>
                            <th>TOTAL QUANTITY</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r): ?>
                            <tr class="rxl-row"
                                data-date-raw="<?php echo htmlspecialchars($r['date_raw']); ?>"
                                data-code="<?php echo htmlspecialchars(strtolower($r['patient_code'])); ?>"
                                data-name="<?php echo htmlspecialchars(strtolower($r['name'])); ?>"
                                data-medicine="<?php echo htmlspecialchars(strtolower($r['medicine'])); ?>">
                                <td class="text-nowrap"><?php echo htmlspecialchars($r['date']); ?></td>
                                <td><?php echo htmlspecialchars($r['patient_code']); ?></td>
                                <td class="rxl-name"><a href="<?php echo BASE_URL; ?>/patients/view?id=<?php echo $r['patient_id']; ?>"><?php echo htmlspecialchars($r['name']); ?></a></td>
                                <td><?php echo htmlspecialchars($r['doctor']); ?></td>
                                <td><?php echo htmlspecialchars($r['medicine']); ?></td>
                                <td><?php echo htmlspecialchars($r['total_qty']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="6">Count : <span id="rxlCount"><?php echo count($rows); ?></span></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>

<script>
    function applyRxlDatePreset(preset) {
        const fromEl = document.getElementById('rxlFromDate');
        const toEl = document.getElementById('rxlToDate');
        if (!preset) return;
        const now = new Date();
        const fmt = d => d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
        let from = now, to = now;
        if (preset === 'yesterday') {
            from = to = new Date(now.getFullYear(), now.getMonth(), now.getDate() - 1);
        } else if (preset === 'this_month') {
            from = new Date(now.getFullYear(), now.getMonth(), 1);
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
        const table = document.getElementById('rxlTable');
        if (!table) return;
        const tbody = table.querySelector('tbody');
        const countEl = document.getElementById('rxlCount');
        const filters = {};
        const sortDir = {};
        let openPop = null;
        const dataKey = key => key.replace(/_([a-z])/g, (_, c) => c.toUpperCase());

        function applyFilters() {
            let visible = 0;
            tbody.querySelectorAll('tr.rxl-row').forEach(tr => {
                const show = Object.entries(filters).every(([key, text]) => !text || (tr.dataset[dataKey(key)] || '').includes(text));
                tr.style.display = show ? '' : 'none';
                if (show) visible++;
            });
            if (countEl) countEl.textContent = visible;
        }

        table.querySelectorAll('[data-sort-key]').forEach(btn => {
            btn.addEventListener('click', () => {
                const key = dataKey(btn.dataset.sortKey);
                sortDir[key] = !sortDir[key];
                const asc = sortDir[key];
                const rows = Array.from(tbody.querySelectorAll('tr.rxl-row'));
                rows.sort((a, b) => {
                    const cmp = (a.dataset[key] || '').localeCompare(b.dataset[key] || '', undefined, { numeric: true });
                    return asc ? cmp : -cmp;
                });
                rows.forEach(tr => tbody.appendChild(tr));
                btn.classList.add('active');
            });
        });

        table.querySelectorAll('[data-filter-key]').forEach(btn => {
            btn.addEventListener('click', e => {
                e.stopPropagation();
                const wasOpenFor = openPop && openPop.dataset.key;
                if (openPop) { openPop.remove(); openPop = null; }
                const key = btn.dataset.filterKey;
                if (wasOpenFor === key) return;
                const pop = document.createElement('div');
                pop.className = 'rxl-filter-pop';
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
