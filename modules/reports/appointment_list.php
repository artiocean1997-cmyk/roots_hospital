<?php
require_once __DIR__ . '/../../config/db.php';
check_report_access('appointments');

$byBooked = ($_GET['by'] ?? '') === 'booked';
$pageTitle = $byBooked ? 'Appointments by Booked-on Dates' : 'Appointment List';
$pageUrl = BASE_URL . ($byBooked ? '/appointments-by-booked-date' : '/appointments-by-scheduled-date');
$exportName = $byBooked ? 'Appointments_By_Booked_Date' : 'Appointments_By_Scheduled_Date';

$isValidDate = fn($d) => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false;
$hasDates = isset($_GET['from_date']) || isset($_GET['to_date']);
$fromDate = trim($_GET['from_date'] ?? date('Y-m-01'));
$toDate = trim($_GET['to_date'] ?? date('Y-m-d'));
if (!$isValidDate($fromDate)) $fromDate = date('Y-m-01');
if (!$isValidDate($toDate)) $toDate = date('Y-m-d');
if ($fromDate > $toDate) [$fromDate, $toDate] = [$toDate, $fromDate];
$datePreset = trim($_GET['date_preset'] ?? ($hasDates ? '' : 'this_month'));

$statusOptions = ['Scheduled', 'Confirmed', 'In-Progress', 'Engaged', 'Completed', 'Cancelled', 'No-Show'];
$doctorFilter = intval($_GET['doctor_id'] ?? 0);
$categoryFilter = trim($_GET['category'] ?? '');
$statusFilter = trim($_GET['status'] ?? '');
if (!in_array($statusFilter, $statusOptions, true)) $statusFilter = '';

$clinicTitle = 'Roots dental clinic';
$clinicPhone = '';
$clinicRes = @mysqli_query($conn, "SELECT clinic_name, phone FROM clinic_settings ORDER BY id ASC LIMIT 1");
if ($clinicRes && ($c = mysqli_fetch_assoc($clinicRes))) {
    $clinicTitle = $c['clinic_name'] ?: $clinicTitle;
    $clinicPhone = trim($c['phone'] ?? '');
}

$doctors = get_active_doctors($conn);

$categories = [];
$tcRes = @mysqli_query($conn, "SELECT name FROM treatment_categories ORDER BY name ASC");
if ($tcRes) {
    while ($tc = mysqli_fetch_assoc($tcRes)) {
        $name = trim($tc['name'] ?? '');
        if ($name !== '' && $name !== 'Not Specified') $categories[] = $name;
    }
}
// Longest names first so "Orthodontics Review" wins over "Orthodontics" when matching purpose text.
$categoriesByLength = $categories;
usort($categoriesByLength, fn($a, $b) => strlen($b) - strlen($a));
$findCategory = function ($purpose) use ($categoriesByLength) {
    foreach ($categoriesByLength as $name) {
        if (stripos((string) $purpose, $name) !== false) return $name;
    }
    return '';
};

$operatoryByChair = [];
$opRes = @mysqli_query($conn, "SELECT name, chair_number FROM operatories ORDER BY id ASC");
if ($opRes) {
    while ($op = mysqli_fetch_assoc($opRes)) {
        $chair = intval($op['chair_number'] ?? 0);
        if ($chair > 0 && !isset($operatoryByChair[$chair])) $operatoryByChair[$chair] = trim($op['name'] ?? '');
    }
}

$formatPhone = function ($phone) {
    $phone = trim((string) $phone);
    return preg_match('/^\d{10}$/', $phone) ? '+91 ' . $phone : $phone;
};

$fromEsc = clean_input($conn, $fromDate);
$toEsc = clean_input($conn, $toDate);
$dateCol = $byBooked ? 'DATE(a.created_at)' : 'a.appointment_date';
$where = "WHERE $dateCol BETWEEN '$fromEsc' AND '$toEsc'";
if ($doctorFilter > 0) $where .= " AND a.doctor_id = $doctorFilter";
if ($statusFilter !== '') $where .= " AND a.status = '" . clean_input($conn, $statusFilter) . "'";
$orderBy = $byBooked ? 'a.created_at ASC, a.id ASC' : 'a.appointment_date ASC, a.start_time ASC, a.id ASC';

$sql = "SELECT a.id, a.patient_id, a.appointment_date, a.start_time, a.end_time, a.purpose, a.status, a.notes, a.chair_no, a.created_at,
               p.title AS p_title, p.name AS p_name, p.middle_name AS p_middle, p.surname AS p_surname, p.patient_code, p.phone,
               d.title, d.first_name, d.middle_name, d.surname, d.short_name,
               NOT EXISTS (SELECT 1 FROM appointments a2
                           WHERE a2.patient_id = a.patient_id
                             AND (a2.appointment_date < a.appointment_date
                                  OR (a2.appointment_date = a.appointment_date AND a2.start_time < a.start_time)
                                  OR (a2.appointment_date = a.appointment_date AND a2.start_time = a.start_time AND a2.id < a.id))) AS is_first
        FROM appointments a
        LEFT JOIN patients p ON p.id = a.patient_id
        LEFT JOIN doctors d ON d.id = a.doctor_id
        $where
        ORDER BY $orderBy";

$rows = [];
$res = @mysqli_query($conn, $sql);
if ($res) {
    while ($a = mysqli_fetch_assoc($res)) {
        $category = $findCategory($a['purpose'] ?? '');
        if ($categoryFilter !== '' && strcasecmp($category, $categoryFilter) !== 0) continue;

        $start = strtotime($a['start_time'] ?? '');
        $end = strtotime($a['end_time'] ?? '');
        $duration = ($start && $end && $end > $start) ? intval(($end - $start) / 60) : 0;
        $chair = intval($a['chair_no'] ?? 0);
        $patientName = preg_replace('/\s+/', ' ', trim(($a['p_name'] ?? '') . ' ' . ($a['p_middle'] ?? '') . ' ' . ($a['p_surname'] ?? '')));
        $code = trim($a['patient_code'] ?? '');
        $bookedTs = strtotime($a['created_at'] ?? '');

        $rows[] = [
            'id' => intval($a['id']),
            'patient_id' => intval($a['patient_id']),
            'sort_date' => ($a['appointment_date'] ?? '') . ' ' . ($a['start_time'] ?? ''),
            'date' => !empty($a['appointment_date']) ? date('j M, Y', strtotime($a['appointment_date'])) : '',
            'time' => $start ? date('g:i a', $start) : '',
            'duration' => $duration > 0 ? $duration . 'm' : '',
            'doctor' => format_doctor_display_name($a),
            'patient' => $patientName . ($code !== '' ? " ($code)" : ''),
            'is_new' => intval($a['is_first'] ?? 0) === 1,
            'notes' => trim($a['notes'] ?? ''),
            'phone' => $formatPhone($a['phone'] ?? ''),
            'category' => $category,
            'operatory' => $chair > 0 ? ($operatoryByChair[$chair] ?? ('Chair ' . $chair)) : '',
            'status' => trim($a['status'] ?? ''),
            'booked_sort' => $a['created_at'] ?? '',
            'booked_on' => $bookedTs ? date('j M, Y g:i a', $bookedTs) : '',
        ];
    }
}

$newCount = count(array_filter($rows, fn($r) => $r['is_new']));

if (($_GET['export'] ?? '') === 'excel') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $exportName . '.csv"');
    header('Pragma: no-cache');
    header('Expires: 0');
    $output = fopen('php://output', 'w');
    fputs($output, "\xEF\xBB\xBF");
    fputcsv($output, ['DATE', 'TIME', 'DURATION', 'DOCTOR', 'PATIENT NAME, ID', 'NEW', 'NOTES', 'MOBILE', 'CATEGORY', 'OPERATORY', 'STATUS', 'BOOKED ON']);
    foreach ($rows as $r) {
        fputcsv($output, [$r['date'], $r['time'], $r['duration'], $r['doctor'], $r['patient'], $r['is_new'] ? 'Yes' : '', $r['notes'], $r['phone'], $r['category'], $r['operatory'], $r['status'], $r['booked_on']]);
    }
    fputcsv($output, ['Count: ' . count($rows), 'New: ' . $newCount]);
    fclose($output);
    exit();
}

$baseQuery = [
    'from_date' => $fromDate, 'to_date' => $toDate, 'date_preset' => $datePreset,
    'doctor_id' => $doctorFilter ?: '', 'category' => $categoryFilter, 'status' => $statusFilter,
];
if ($byBooked) $baseQuery['by'] = 'booked';
$periodLabel = date('j M, Y', strtotime($fromDate)) . ' - ' . date('j M, Y', strtotime($toDate));
$filterCols = ['doctor' => 'DOCTOR', 'patient' => 'PATIENT NAME, ID'];

require_once __DIR__ . '/../../includes/header.php';
?>
<style>
    .apl-filter-row { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 10px; }
    .apl-filter-row .form-label { font-size: 0.7rem; color: #334155; margin-bottom: 2px; }
    .apl-filter-row .form-select { min-width: 130px; }
    .apl-filter-row .apl-doctor { min-width: 200px; }
    .apl-filter-row input[type="date"] { width: 140px; }
    .apl-label { font-size: 0.85rem; color: #334155; padding-bottom: 5px; }
    .apl-table, .apl-table table { width: 100%; }
    .apl-table th { white-space: nowrap; font-size: 0.68rem; }
    .apl-table td { font-size: 0.82rem; }
    .apl-table td.apl-name a { color: var(--theme-primary); text-decoration: none; }
    .apl-table td.apl-notes { max-width: 220px; white-space: pre-line; }
    .apl-table tfoot td { background: #e5e7eb; font-weight: 500; }
    .apl-col-btn { background: none; border: 0; padding: 0 0 0 6px; color: #334155; font-size: 0.75rem; cursor: pointer; }
    .apl-col-btn.active { color: var(--theme-primary); }
    .apl-menu-btn { background: none; border: 0; padding: 0 4px; color: #475569; cursor: pointer; }
    .apl-filter-pop { position: absolute; z-index: 20; background: #fff; border: 1px solid #e2e8f0; border-radius: 6px; padding: 8px; box-shadow: 0 6px 16px rgba(15, 23, 42, .12); min-width: 180px; }
    .apl-print-header { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; }
    .apl-print-clinic { text-align: right; color: var(--theme-primary); font-size: 0.9rem; }
    @media print {
        @page { size: A4 landscape; margin: 10mm; }
        .apl-col-btn, .apl-menu-col { display: none !important; }
    }
</style>

<div class="container-fluid py-3">
    <div class="d-flex align-items-start justify-content-between mb-3">
        <div>
            <h4 class="mb-2 fw-semibold text-primary"><?php echo htmlspecialchars($pageTitle); ?></h4>
            <form method="GET" action="" class="apl-filter-row no-print">
                <?php if ($byBooked): ?><input type="hidden" name="by" value="booked"><?php endif; ?>
                <span class="apl-label">From</span>
                <input type="date" name="from_date" id="aplFromDate" class="form-control form-control-sm" value="<?php echo htmlspecialchars($fromDate); ?>" onchange="document.getElementById('aplDatePreset').value = ''">
                <span class="apl-label">to</span>
                <input type="date" name="to_date" id="aplToDate" class="form-control form-control-sm" value="<?php echo htmlspecialchars($toDate); ?>" onchange="document.getElementById('aplDatePreset').value = ''">
                <div>
                    <label class="form-label d-block">Date</label>
                    <select name="date_preset" id="aplDatePreset" class="form-select form-select-sm" onchange="applyAplDatePreset(this.value)">
                        <option value="">Select</option>
                        <option value="today" <?php echo $datePreset === 'today' ? 'selected' : ''; ?>>Today</option>
                        <option value="yesterday" <?php echo $datePreset === 'yesterday' ? 'selected' : ''; ?>>Yesterday</option>
                        <option value="tomorrow" <?php echo $datePreset === 'tomorrow' ? 'selected' : ''; ?>>Tomorrow</option>
                        <option value="this_month" <?php echo $datePreset === 'this_month' ? 'selected' : ''; ?>>Current Month</option>
                        <option value="last_month" <?php echo $datePreset === 'last_month' ? 'selected' : ''; ?>>Last Month</option>
                        <option value="next_month" <?php echo $datePreset === 'next_month' ? 'selected' : ''; ?>>Next Month</option>
                        <option value="this_year" <?php echo $datePreset === 'this_year' ? 'selected' : ''; ?>>Current Year</option>
                    </select>
                </div>
                <div>
                    <label class="form-label d-block">Doctor</label>
                    <select name="doctor_id" class="form-select form-select-sm apl-doctor">
                        <option value="">All</option>
                        <?php foreach ($doctors as $d): ?>
                            <option value="<?php echo $d['id']; ?>" <?php echo $doctorFilter === $d['id'] ? 'selected' : ''; ?>><?php echo htmlspecialchars($d['name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="form-label d-block">Treatment Category</label>
                    <select name="category" class="form-select form-select-sm">
                        <option value="">All</option>
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?php echo htmlspecialchars($cat); ?>" <?php echo strcasecmp($categoryFilter, $cat) === 0 ? 'selected' : ''; ?>><?php echo htmlspecialchars($cat); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label class="form-label d-block">Status</label>
                    <select name="status" class="form-select form-select-sm">
                        <option value="">All</option>
                        <?php foreach ($statusOptions as $s): ?>
                            <option value="<?php echo $s; ?>" <?php echo $statusFilter === $s ? 'selected' : ''; ?>><?php echo $s; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <button type="submit" class="btn btn-primary btn-sm px-4">View</button>
                <a href="<?php echo htmlspecialchars($pageUrl); ?>" class="btn btn-secondary btn-sm px-4">Reset</a>
            </form>
        </div>
        <div class="d-flex gap-2 align-items-center no-print">
            <a href="<?php echo BASE_URL; ?>/calendar" class="btn btn-primary btn-sm px-3"><i class="fa-solid fa-plus me-1"></i> New</a>
            <?php if (can_export_report()): ?>
            <a href="<?php echo htmlspecialchars($pageUrl . '?' . http_build_query(array_merge($baseQuery, ['export' => 'excel']))); ?>" class="export-icon-btn export-excel" title="Export Excel">
                <i class="fa-solid fa-file-excel"></i>
            </a>
            <a href="javascript:void(0);" onclick="downloadTableAsPDF('.apl-table-box', '<?php echo $exportName; ?>.pdf', '<?php echo htmlspecialchars($pageTitle . ' (' . $periodLabel . ')', ENT_QUOTES); ?>')" class="export-icon-btn export-pdf" title="Download PDF">
                <i class="fa-solid fa-file-pdf"></i>
            </a>
            <a href="javascript:void(0);" onclick="printTableAsPDF('.apl-table-box', '<?php echo $exportName; ?>.pdf', '<?php echo htmlspecialchars($pageTitle . ' (' . $periodLabel . ')', ENT_QUOTES); ?>')" class="export-icon-btn export-print" title="Print">
                <i class="fa-solid fa-print"></i>
            </a>
            <?php endif; ?>
        </div>
    </div>

    <div class="apl-table-box printable-area">
        <div class="print-only-title d-none">
            <div class="apl-print-header">
                <div>
                    <h3><?php echo htmlspecialchars($pageTitle); ?></h3>
                    <div><?php echo htmlspecialchars($periodLabel); ?></div>
                </div>
                <div class="apl-print-clinic">
                    <div class="fw-bold"><?php echo htmlspecialchars($clinicTitle); ?></div>
                    <?php if ($clinicPhone !== ''): ?><div class="text-dark"><?php echo htmlspecialchars($clinicPhone); ?></div><?php endif; ?>
                </div>
            </div>
        </div>

        <div class="operatory-table-box table-responsive mb-0 apl-table">
            <table class="operatory-table" id="aplTable">
                <thead>
                    <tr>
                        <th class="apl-menu-col no-print"></th>
                        <th>DATE <button type="button" class="apl-col-btn" data-sort-key="sort_date" title="Sort"><i class="fa-solid fa-arrow-down-up-across-line"></i></button></th>
                        <th>TIME</th>
                        <th>DURATION</th>
                        <?php foreach ($filterCols as $key => $label): ?>
                            <th><?php echo $label; ?> <button type="button" class="apl-col-btn" data-filter-key="<?php echo $key; ?>" title="Filter"><i class="fa-solid fa-filter"></i></button></th>
                        <?php endforeach; ?>
                        <th>NEW</th>
                        <th>NOTES</th>
                        <th>MOBILE</th>
                        <th>CATEGORY</th>
                        <th>OPERATORY</th>
                        <th>STATUS</th>
                        <th>BOOKED ON <button type="button" class="apl-col-btn" data-sort-key="booked_sort" title="Sort"><i class="fa-solid fa-arrow-down-up-across-line"></i></button></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($rows)): ?>
                        <tr><td colspan="13" class="text-center text-muted py-4">No appointments found for the selected period.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($rows as $r): ?>
                        <tr class="apl-row"
                            data-sort-date="<?php echo htmlspecialchars($r['sort_date']); ?>"
                            data-booked-sort="<?php echo htmlspecialchars($r['booked_sort']); ?>"
                            data-doctor="<?php echo htmlspecialchars(strtolower($r['doctor'])); ?>"
                            data-patient="<?php echo htmlspecialchars(strtolower($r['patient'])); ?>"
                            data-new="<?php echo $r['is_new'] ? '1' : '0'; ?>">
                            <td class="apl-menu-col no-print">
                                <div class="dropdown">
                                    <button type="button" class="apl-menu-btn" data-bs-toggle="dropdown" aria-expanded="false"><i class="fa-solid fa-ellipsis-vertical"></i></button>
                                    <ul class="dropdown-menu dropdown-menu-start shadow-sm">
                                        <li><a class="dropdown-item small" href="<?php echo BASE_URL; ?>/patients/view?id=<?php echo $r['patient_id']; ?>">View Patient</a></li>
                                        <li><a class="dropdown-item small" href="<?php echo BASE_URL; ?>/calendar?view=day&date=<?php echo htmlspecialchars(substr($r['sort_date'], 0, 10)); ?>">Open in Calendar</a></li>
                                    </ul>
                                </div>
                            </td>
                            <td class="text-nowrap"><?php echo htmlspecialchars($r['date']); ?></td>
                            <td class="text-nowrap"><?php echo htmlspecialchars($r['time']); ?></td>
                            <td><?php echo htmlspecialchars($r['duration']); ?></td>
                            <td><?php echo htmlspecialchars($r['doctor']); ?></td>
                            <td class="apl-name"><a href="<?php echo BASE_URL; ?>/patients/view?id=<?php echo $r['patient_id']; ?>"><?php echo htmlspecialchars($r['patient']); ?></a></td>
                            <td class="text-success"><?php echo $r['is_new'] ? '<i class="fa-solid fa-check"></i>' : ''; ?></td>
                            <td class="apl-notes"><?php echo htmlspecialchars($r['notes']); ?></td>
                            <td class="text-nowrap"><?php echo htmlspecialchars($r['phone']); ?></td>
                            <td><?php echo htmlspecialchars($r['category']); ?></td>
                            <td><?php echo htmlspecialchars($r['operatory']); ?></td>
                            <td><?php echo htmlspecialchars($r['status']); ?></td>
                            <td class="text-nowrap"><?php echo htmlspecialchars($r['booked_on']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <?php if (!empty($rows)): ?>
                    <tfoot>
                        <tr>
                            <td class="apl-menu-col no-print"></td>
                            <td colspan="12">Count: <span id="aplCount"><?php echo count($rows); ?></span>, &nbsp; New Patients: <span id="aplNewCount"><?php echo $newCount; ?></span></td>
                        </tr>
                    </tfoot>
                <?php endif; ?>
            </table>
        </div>
    </div>
</div>

<script>
    function applyAplDatePreset(preset) {
        const fromEl = document.getElementById('aplFromDate');
        const toEl = document.getElementById('aplToDate');
        if (!preset) return;
        const now = new Date();
        const fmt = d => d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
        let from = now, to = now;
        if (preset === 'yesterday') {
            from = to = new Date(now.getFullYear(), now.getMonth(), now.getDate() - 1);
        } else if (preset === 'tomorrow') {
            from = to = new Date(now.getFullYear(), now.getMonth(), now.getDate() + 1);
        } else if (preset === 'this_month') {
            from = new Date(now.getFullYear(), now.getMonth(), 1);
        } else if (preset === 'last_month') {
            from = new Date(now.getFullYear(), now.getMonth() - 1, 1);
            to = new Date(now.getFullYear(), now.getMonth(), 0);
        } else if (preset === 'next_month') {
            from = new Date(now.getFullYear(), now.getMonth() + 1, 1);
            to = new Date(now.getFullYear(), now.getMonth() + 2, 0);
        } else if (preset === 'this_year') {
            from = new Date(now.getFullYear(), 0, 1);
            to = new Date(now.getFullYear(), 11, 31);
        }
        fromEl.value = fmt(from);
        toEl.value = fmt(to);
    }

    (function() {
        const tbody = document.querySelector('#aplTable tbody');
        const countEl = document.getElementById('aplCount');
        const newCountEl = document.getElementById('aplNewCount');
        const filters = {};
        const sortDir = {};
        let openPop = null;
        const dataKey = key => key.replace(/_([a-z])/g, (_, c) => c.toUpperCase());

        function applyFilters() {
            let visible = 0, visibleNew = 0;
            tbody.querySelectorAll('tr.apl-row').forEach(tr => {
                const show = Object.entries(filters).every(([key, text]) => !text || (tr.dataset[dataKey(key)] || '').includes(text));
                tr.style.display = show ? '' : 'none';
                if (show) {
                    visible++;
                    if (tr.dataset.new === '1') visibleNew++;
                }
            });
            if (countEl) countEl.textContent = visible;
            if (newCountEl) newCountEl.textContent = visibleNew;
        }

        document.querySelectorAll('#aplTable [data-sort-key]').forEach(btn => {
            btn.addEventListener('click', () => {
                const key = dataKey(btn.dataset.sortKey);
                sortDir[key] = !sortDir[key];
                const asc = sortDir[key];
                const rows = Array.from(tbody.querySelectorAll('tr.apl-row'));
                rows.sort((a, b) => {
                    const cmp = (a.dataset[key] || '').localeCompare(b.dataset[key] || '');
                    return asc ? cmp : -cmp;
                });
                rows.forEach(tr => tbody.appendChild(tr));
                document.querySelectorAll('#aplTable [data-sort-key]').forEach(b => b.classList.toggle('active', b === btn));
            });
        });

        document.querySelectorAll('#aplTable [data-filter-key]').forEach(btn => {
            btn.addEventListener('click', e => {
                e.stopPropagation();
                const wasOpenFor = openPop && openPop.dataset.key;
                if (openPop) { openPop.remove(); openPop = null; }
                const key = btn.dataset.filterKey;
                if (wasOpenFor === key) return;
                const pop = document.createElement('div');
                pop.className = 'apl-filter-pop';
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
