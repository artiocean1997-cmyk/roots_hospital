<?php
require_once __DIR__ . '/../../config/db.php';
check_report_access('tasks');

$pageTitle = 'Tasks Report';
$pageUrl = BASE_URL . '/tasks-report';
$taskStatuses = ['New', 'In Progress', 'Done', 'Cancel'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['update_task', 'update_task_status', 'delete_task'], true)) {
    $taskId = intval($_POST['task_id'] ?? 0);
    $redirect = (($_POST['return_to'] ?? '') === 'dashboard' ? BASE_URL . '/dashboard' : $pageUrl)
        . (!empty($_POST['redirect_query']) ? '?' . $_POST['redirect_query'] : '');
    $tRes = $taskId > 0 ? mysqli_query($conn, "SELECT * FROM clinic_tasks WHERE id = $taskId LIMIT 1") : false;
    $task = $tRes ? mysqli_fetch_assoc($tRes) : null;
    if (!$task) {
        set_flash('error', "Task not found.");
    } elseif ($_POST['action'] === 'update_task') {
        $task_name = clean_input($conn, trim($_POST['task_name'] ?? ''));
        $project_id = intval($_POST['task_project_id'] ?? 0) ?: 'NULL';
        $assigned_to = intval($_POST['task_assigned_to'] ?? 0) ?: 'NULL';
        $patient_id = intval($_POST['task_patient_id'] ?? 0);
        $pIdSql = $patient_id > 0 ? $patient_id : 'NULL';
        $task_date = trim($_POST['task_date'] ?? '');
        $start_time = clean_input($conn, $_POST['task_start_time'] ?? '') ?: '09:00';
        $end_time = clean_input($conn, $_POST['task_end_time'] ?? '');
        $is_all_day = isset($_POST['task_is_all_day']) ? 1 : 0;
        $disallow_appointments = isset($_POST['task_disallow_appointments']) ? 1 : 0;
        $due_date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $_POST['task_due_date'] ?? '') ? "'" . $_POST['task_due_date'] . "'" : 'NULL';
        $due_time = !empty($_POST['task_due_time']) ? "'" . clean_input($conn, $_POST['task_due_time']) . "'" : 'NULL';
        $status = in_array($_POST['task_status'] ?? '', $taskStatuses, true) ? $_POST['task_status'] : 'New';
        $notes = clean_input($conn, $_POST['task_notes'] ?? '');

        if ($is_all_day) {
            $start_time = '00:00';
            $end_time = '23:59';
        } elseif ($end_time === '' || $end_time <= $start_time) {
            $end_time = date('H:i', strtotime($start_time) + 3600);
            if ($end_time <= $start_time) $end_time = '23:59';
        }

        if (!has_task_access('edit')) {
            set_flash('danger', "You do not have permission to update this task!");
        } elseif ($task_name === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $task_date)) {
            set_flash('error', "Task Name and Date are required.");
        } elseif (mysqli_query($conn, "UPDATE clinic_tasks SET task_name = '$task_name', project_id = $project_id, assigned_to_user_id = $assigned_to, patient_id = $pIdSql,
                                        task_date = '$task_date', start_time = '$start_time', end_time = '$end_time', is_all_day = $is_all_day, disallow_appointments = $disallow_appointments,
                                        due_date = $due_date, due_time = $due_time, status = '$status', notes = '$notes' WHERE id = $taskId")) {
            log_activity('update', 'Calendar', "Updated task '$task_name' (" . date('d M Y', strtotime($task_date)) . ")", ['record_id' => $taskId, 'patient_id' => $patient_id ?: null, 'old_data' => $task]);
            set_flash('success', "Task '$task_name' updated successfully!");
        } else {
            set_flash('error', "Unable to update task. Please try again.");
        }
    } elseif ($_POST['action'] === 'delete_task') {
        if (!has_task_access('edit')) {
            set_flash('danger', "You do not have permission to delete this task!");
        } elseif (mysqli_query($conn, "DELETE FROM clinic_tasks WHERE id = $taskId")) {
            log_activity('delete', 'Calendar', "Deleted task '{$task['task_name']}'", ['record_id' => $taskId, 'patient_id' => $task['patient_id'], 'old_data' => $task]);
            set_flash('success', "Task deleted successfully!");
        }
    } else {
        $newStatus = $_POST['task_status'] ?? '';
        if (!has_task_access('edit')) {
            set_flash('danger', "You do not have permission to update this task!");
        } elseif (in_array($newStatus, $taskStatuses, true)
            && mysqli_query($conn, "UPDATE clinic_tasks SET status = '$newStatus' WHERE id = $taskId")) {
            log_activity('update', 'Calendar', "Task '{$task['task_name']}' status: {$task['status']} → $newStatus", ['record_id' => $taskId, 'patient_id' => $task['patient_id'], 'old_data' => ['status' => $task['status']], 'new_data' => ['status' => $newStatus]]);
            set_flash('success', "Task status updated to $newStatus!");
        }
    }
    header("Location: " . $redirect);
    exit();
}

$isValidDate = fn($d) => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d);
$fromDate = trim($_GET['from_date'] ?? date('Y-m-01'));
$toDate = trim($_GET['to_date'] ?? date('Y-m-t'));
if (!$isValidDate($fromDate)) $fromDate = date('Y-m-01');
if (!$isValidDate($toDate)) $toDate = date('Y-m-t');
if ($fromDate > $toDate) [$fromDate, $toDate] = [$toDate, $fromDate];
$datePreset = trim($_GET['date_preset'] ?? '');
$assignedTo = intval($_GET['assigned_to'] ?? 0);
$projectId = intval($_GET['project_id'] ?? 0);
$statusFilter = in_array($_GET['status'] ?? '', $taskStatuses, true) ? $_GET['status'] : '';

$clinicSettingRes = @mysqli_query($conn, "SELECT clinic_name, center_name, phone FROM clinic_settings LIMIT 1");
$clinicSetting = $clinicSettingRes ? mysqli_fetch_assoc($clinicSettingRes) : null;
$clinicTitle = !empty($clinicSetting['clinic_name']) ? $clinicSetting['clinic_name'] : 'Roots dental clinic';
$clinicPhone = trim($clinicSetting['phone'] ?? '');

$users = [];
$userRoles = [];
$uRes = @mysqli_query($conn, "SELECT id, name, role FROM users WHERE status = 'active' ORDER BY name ASC");
if ($uRes) {
    while ($u = mysqli_fetch_assoc($uRes)) {
        $users[intval($u['id'])] = $u['name'];
        $userRoles[intval($u['id'])] = $u['role'];
    }
}
$projects = [];
$prRes = @mysqli_query($conn, "SELECT id, name FROM projects ORDER BY name ASC");
if ($prRes) {
    while ($pr = mysqli_fetch_assoc($prRes)) $projects[intval($pr['id'])] = $pr['name'];
}

$formatName = function (array $p): string {
    $title = trim($p['title'] ?? '');
    $baseName = preg_replace('/\s+/', ' ', trim(($p['name'] ?? '') . ' ' . ($p['middle_name'] ?? '') . ' ' . ($p['surname'] ?? '')));
    $titleBare = rtrim($title, '.');
    if ($titleBare !== '' && preg_match('/^' . preg_quote($titleBare, '/') . '\.?(\s|$)/i', $baseName)) {
        $title = '';
    }
    return trim($title . ' ' . $baseName);
};

$fromEsc = clean_input($conn, $fromDate);
$toEsc = clean_input($conn, $toDate);
$where = ["t.task_date BETWEEN '$fromEsc' AND '$toEsc'"];
if ($assignedTo) $where[] = "t.assigned_to_user_id = $assignedTo";
if ($projectId) $where[] = "t.project_id = $projectId";
if ($statusFilter !== '') $where[] = "t.status = '" . clean_input($conn, $statusFilter) . "'";

$rows = [];
$res = @mysqli_query($conn, "SELECT t.*, pr.name AS project_name, u.name AS assigned_to_name,
                                    pt.title, pt.name, pt.middle_name, pt.surname
                             FROM clinic_tasks t
                             LEFT JOIN projects pr ON pr.id = t.project_id
                             LEFT JOIN users u ON u.id = t.assigned_to_user_id
                             LEFT JOIN patients pt ON pt.id = t.patient_id
                             WHERE " . implode(' AND ', $where) . "
                             ORDER BY t.task_date ASC, t.is_all_day DESC, t.start_time ASC, t.id ASC");
if ($res) {
    while ($t = mysqli_fetch_assoc($res)) {
        $allDay = !empty($t['is_all_day']);
        $start = $t['task_date'] . ' ' . ($allDay ? '00:00:00' : $t['start_time']);
        $end = $t['task_date'] . ' ' . ($allDay ? '23:59:00' : $t['end_time']);
        $due = !empty($t['due_date']) ? $t['due_date'] . ' ' . ($t['due_time'] ?: '00:00:00') : '';
        $rows[] = [
            'id' => intval($t['id']),
            'task' => $t,
            'name' => $t['task_name'],
            'project' => $t['project_name'] ?? '',
            'start' => $start,
            'end' => $end,
            'due' => $due,
            'start_label' => date('j M, Y g:i a', strtotime($start)),
            'end_label' => date('j M, Y g:i a', strtotime($end)),
            'due_label' => $due !== '' ? date('j M, Y g:i a', strtotime($due)) : '',
            'overdue' => $due !== '' && strtotime($due) < time() && !in_array($t['status'], ['Done', 'Cancel'], true),
            'assigned' => $t['assigned_to_name'] ?? '',
            'dnd' => !empty($t['disallow_appointments']),
            'all_day' => $allDay,
            'patient' => !empty($t['patient_id']) ? $formatName($t) : '',
            'patient_id' => intval($t['patient_id'] ?? 0),
            'status' => $t['status'] ?: 'New',
        ];
    }
}

if (($_GET['export'] ?? '') === 'excel') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="Tasks_Report_' . date('Ymd', strtotime($fromDate)) . '_' . date('Ymd', strtotime($toDate)) . '.csv"');
    header('Pragma: no-cache');
    header('Expires: 0');
    $output = fopen('php://output', 'w');
    fputs($output, "\xEF\xBB\xBF");
    fputcsv($output, ['TASK NAME', 'PROJECT', 'START TIME', 'END TIME', 'ASSIGNED TO', 'DUE BY', 'DND', 'ALL DAY', 'PATIENT', 'STATUS']);
    foreach ($rows as $r) {
        fputcsv($output, [$r['name'], $r['project'], $r['start_label'], $r['end_label'], $r['assigned'], $r['due_label'] . ($r['overdue'] ? ' (Overdue)' : ''),
            $r['dnd'] ? 'Yes' : 'No', $r['all_day'] ? 'Yes' : 'No', $r['patient'], $r['status']]);
    }
    fputcsv($output, []);
    fputcsv($output, ['Count: ' . count($rows)]);
    fclose($output);
    exit();
}

$baseQuery = ['from_date' => $fromDate, 'to_date' => $toDate, 'date_preset' => $datePreset, 'assigned_to' => $assignedTo ?: '', 'project_id' => $projectId ?: '', 'status' => $statusFilter];
$canEditTask = has_task_access('edit');
$canDeleteTask = $canEditTask;

$allPatients = [];
if ($canEditTask) {
    $pRes = @mysqli_query($conn, "SELECT id, name, patient_code FROM patients ORDER BY name ASC");
    if ($pRes) {
        while ($pt = mysqli_fetch_assoc($pRes)) $allPatients[] = $pt;
    }
}
// The PDF export forces cells to wrap, so non-breaking spaces keep it to "26 Dec, 2026" / "9:00 am".
$keepDateTimeTogether = fn(string $label) => preg_replace('/^(\S+) (\S+) (\S+) (\S+) (\S+)$/', '$1&nbsp;$2&nbsp;$3 $4&nbsp;$5', $label);
$reportTitle = 'Tasks Report (' . date('d M Y', strtotime($fromDate)) . ' - ' . date('d M Y', strtotime($toDate)) . ')';

require_once __DIR__ . '/../../includes/header.php';
?>
<style>
    .task-rpt-table th { white-space: nowrap; font-size: 0.72rem; }
    .task-rpt-table td { font-size: 0.82rem; vertical-align: middle; }
    .task-rpt-table a.task-rpt-patient { color: var(--theme-primary); font-weight: 500; }
    .task-rpt-table tfoot td { background: #e5e7eb; font-weight: 500; }
    .task-rpt-yes { color: #16a34a; }
    .task-rpt-no { color: #dc2626; }
    .task-rpt-overdue { color: #dc2626; }
    .task-rpt-overdue-badge { display: inline-block; margin-left: 6px; padding: 1px 6px; border-radius: 4px; background: #fee2e2; color: #dc2626; font-size: 0.68rem; font-weight: 600; }
    .task-rpt-menu-btn { background: none; border: 0; padding: 0 6px; color: #64748b; cursor: pointer; }
    .task-rpt-head-btn { background: none; border: 0; padding: 0 0 0 6px; color: #64748b; font-size: 0.7rem; cursor: pointer; }
    .task-rpt-head-btn.active { color: var(--theme-primary); }
    .task-rpt-filter-pop { position: absolute; z-index: 20; background: #fff; border: 1px solid #e2e8f0; border-radius: 6px; padding: 8px; box-shadow: 0 6px 16px rgba(15, 23, 42, .12); min-width: 180px; }
    .task-rpt-print-header { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; }
    .task-rpt-print-clinic { text-align: right; color: var(--theme-primary); font-size: 0.9rem; }
    @media print {
        @page { size: A4 landscape; margin: 10mm; }
        .task-rpt-head-btn, .task-rpt-menu-col { display: none !important; }
    }
</style>

<div class="container-fluid py-3">
    <div class="d-flex align-items-center justify-content-between mb-3">
        <h4 class="mb-0 fw-semibold text-primary">Tasks Report</h4>
        <div class="d-flex align-items-center gap-2 no-print">
            <?php if (has_task_access('entry')): ?>
            <a href="<?php echo BASE_URL; ?>/calendar?new_task=1" class="btn btn-primary btn-sm px-3"><i class="fa-solid fa-plus me-1"></i> New</a>
            <?php endif; ?>
            <?php if (can_export_report()): ?>
            <a href="<?php echo htmlspecialchars($pageUrl . '?' . http_build_query(array_merge($baseQuery, ['export' => 'excel']))); ?>" class="export-icon-btn export-excel" title="Export Excel">
                <i class="fa-solid fa-file-excel"></i>
            </a>
            <a href="javascript:void(0);" onclick="downloadTableAsPDF('.task-rpt-table-box', 'Tasks_Report.pdf', <?php echo htmlspecialchars(json_encode($reportTitle), ENT_QUOTES); ?>)" class="export-icon-btn export-pdf" title="Download PDF">
                <i class="fa-solid fa-file-pdf"></i>
            </a>
            <a href="javascript:void(0);" onclick="printTableAsPDF('.task-rpt-table-box', 'Tasks_Report.pdf', <?php echo htmlspecialchars(json_encode($reportTitle), ENT_QUOTES); ?>)" class="export-icon-btn export-print" title="Print">
                <i class="fa-solid fa-print"></i>
            </a>
            <?php endif; ?>
        </div>
    </div>

    <form method="GET" action="" class="card border-0 shadow-sm mb-3 no-print">
        <div class="card-body py-3">
            <div class="row g-2 align-items-end">
                <div class="col-md-2 col-sm-6">
                    <label class="form-label small text-muted mb-1">From</label>
                    <input type="date" name="from_date" id="taskRptFromDate" class="form-control form-control-sm" value="<?php echo htmlspecialchars($fromDate); ?>" required>
                </div>
                <div class="col-md-2 col-sm-6">
                    <label class="form-label small text-muted mb-1">To</label>
                    <input type="date" name="to_date" id="taskRptToDate" class="form-control form-control-sm" value="<?php echo htmlspecialchars($toDate); ?>" required>
                </div>
                <div class="col-md-1 col-sm-6">
                    <label class="form-label small text-muted mb-1">Date</label>
                    <select name="date_preset" id="taskRptDatePreset" class="form-select form-select-sm">
                        <option value="">Select</option>
                        <?php foreach (['today' => 'Today', 'yesterday' => 'Yesterday', 'tomorrow' => 'Tomorrow', 'this_week' => 'This Week', 'this_month' => 'This Month', 'last_month' => 'Last Month', 'this_year' => 'This Year'] as $pKey => $pLabel): ?>
                            <option value="<?php echo $pKey; ?>" <?php echo $datePreset === $pKey ? 'selected' : ''; ?>><?php echo $pLabel; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2 col-sm-6">
                    <label class="form-label small text-muted mb-1">Assigned to</label>
                    <select name="assigned_to" class="form-select form-select-sm">
                        <option value="">All</option>
                        <?php foreach ($users as $uid => $uname): ?>
                            <option value="<?php echo $uid; ?>" <?php echo $assignedTo === $uid ? 'selected' : ''; ?>><?php echo htmlspecialchars($uname); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-1 col-sm-6">
                    <label class="form-label small text-muted mb-1">Project</label>
                    <select name="project_id" class="form-select form-select-sm">
                        <option value="">All</option>
                        <?php foreach ($projects as $pid => $pname): ?>
                            <option value="<?php echo $pid; ?>" <?php echo $projectId === $pid ? 'selected' : ''; ?>><?php echo htmlspecialchars($pname); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-1 col-sm-6">
                    <label class="form-label small text-muted mb-1">Status</label>
                    <select name="status" class="form-select form-select-sm">
                        <option value="">All</option>
                        <?php foreach ($taskStatuses as $st): ?>
                            <option value="<?php echo $st; ?>" <?php echo $statusFilter === $st ? 'selected' : ''; ?>><?php echo $st; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2 col-sm-6 d-flex gap-2">
                    <button type="submit" class="btn btn-primary btn-sm px-3">View</button>
                    <a href="<?php echo htmlspecialchars($pageUrl); ?>" class="btn btn-secondary btn-sm px-3">Reset</a>
                </div>
            </div>
        </div>
    </form>

    <div class="task-rpt-table-box printable-area">
        <div class="print-only-title d-none">
            <div class="task-rpt-print-header">
                <div>
                    <h3>Tasks Report</h3>
                    <div class="small text-muted">
                        <?php echo date('d/m/Y', strtotime($fromDate)) . ' to ' . date('d/m/Y', strtotime($toDate)); ?>
                    </div>
                </div>
                <div class="task-rpt-print-clinic">
                    <div class="fw-bold"><?php echo htmlspecialchars($clinicTitle); ?></div>
                    <?php if ($clinicPhone !== ''): ?><div class="text-dark"><?php echo htmlspecialchars($clinicPhone); ?></div><?php endif; ?>
                </div>
            </div>
        </div>

        <div class="operatory-table-box table-responsive mb-0">
            <table class="operatory-table task-rpt-table" id="taskRptTable">
                <thead>
                    <tr>
                        <th class="task-rpt-menu-col no-print"></th>
                        <th>TASK NAME<button type="button" class="task-rpt-head-btn task-rpt-filter" data-col="name"><i class="fa-solid fa-filter"></i></button></th>
                        <th>PROJECT</th>
                        <th>START TIME<button type="button" class="task-rpt-head-btn task-rpt-sort" data-sort="start"><i class="fa-solid fa-sort"></i></button></th>
                        <th>END TIME<button type="button" class="task-rpt-head-btn task-rpt-sort" data-sort="end"><i class="fa-solid fa-sort"></i></button></th>
                        <th>ASSIGNED TO<button type="button" class="task-rpt-head-btn task-rpt-sort" data-sort="assigned"><i class="fa-solid fa-sort"></i></button><button type="button" class="task-rpt-head-btn task-rpt-filter" data-col="assigned"><i class="fa-solid fa-filter"></i></button></th>
                        <th>DUE BY<button type="button" class="task-rpt-head-btn task-rpt-sort" data-sort="due"><i class="fa-solid fa-sort"></i></button></th>
                        <th class="text-center">DND</th>
                        <th class="text-center">ALL DAY</th>
                        <th>PATIENT<button type="button" class="task-rpt-head-btn task-rpt-filter" data-col="patient"><i class="fa-solid fa-filter"></i></button></th>
                        <th>STATUS</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($rows)): ?>
                        <tr><td colspan="11" class="text-center text-muted py-4">No tasks found for the selected filters.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($rows as $i => $r): ?>
                        <tr class="task-rpt-row" data-idx="<?php echo $i; ?>"
                            data-name="<?php echo htmlspecialchars(strtolower($r['name'])); ?>" data-assigned="<?php echo htmlspecialchars(strtolower($r['assigned'])); ?>"
                            data-patient="<?php echo htmlspecialchars(strtolower($r['patient'])); ?>"
                            data-start="<?php echo htmlspecialchars($r['start']); ?>" data-end="<?php echo htmlspecialchars($r['end']); ?>" data-due="<?php echo htmlspecialchars($r['due']); ?>">
                            <td class="task-rpt-menu-col no-print">
                                <?php if ($canEditTask || $canDeleteTask): ?>
                                <div class="dropdown">
                                    <button type="button" class="task-rpt-menu-btn" data-bs-toggle="dropdown" aria-expanded="false"><i class="fa-solid fa-ellipsis-vertical"></i></button>
                                    <ul class="dropdown-menu dropdown-menu-start shadow-sm">
                                        <?php if ($canEditTask): ?>
                                        <?php $editData = array_intersect_key($r['task'], array_flip(['id', 'task_name', 'project_id', 'assigned_to_user_id', 'patient_id', 'task_date', 'start_time', 'end_time', 'is_all_day', 'disallow_appointments', 'due_date', 'due_time', 'status', 'notes'])); ?>
                                        <li><a class="dropdown-item small" href="javascript:void(0);" onclick="openTaskRptEdit(<?php echo htmlspecialchars(json_encode($editData), ENT_QUOTES); ?>)"><i class="fa-regular fa-pen-to-square me-2"></i>Edit</a></li>
                                        <?php foreach ($taskStatuses as $st): if ($st === $r['status']) continue; ?>
                                        <li><a class="dropdown-item small" href="javascript:void(0);" onclick="taskRptAction('update_task_status', <?php echo $r['id']; ?>, '<?php echo $st; ?>')"><i class="fa-solid fa-arrow-right me-2"></i>Mark as <?php echo $st; ?></a></li>
                                        <?php endforeach; ?>
                                        <?php endif; ?>
                                        <?php if ($canDeleteTask): ?>
                                        <li><hr class="dropdown-divider"></li>
                                        <li><a class="dropdown-item small text-danger" href="javascript:void(0);" onclick="taskRptAction('delete_task', <?php echo $r['id']; ?>, '', <?php echo htmlspecialchars(json_encode($r['name']), ENT_QUOTES); ?>)"><i class="fa-regular fa-trash-can me-2"></i>Delete</a></li>
                                        <?php endif; ?>
                                    </ul>
                                </div>
                                <?php endif; ?>
                            </td>
                            <td><?php echo htmlspecialchars($r['name']); ?></td>
                            <td><?php echo htmlspecialchars($r['project']); ?></td>
                            <td class="text-nowrap"><?php echo $keepDateTimeTogether($r['start_label']); ?></td>
                            <td class="text-nowrap"><?php echo $keepDateTimeTogether($r['end_label']); ?></td>
                            <td><?php echo htmlspecialchars($r['assigned']); ?></td>
                            <td class="text-nowrap <?php echo $r['overdue'] ? 'task-rpt-overdue' : ''; ?>"><?php echo $keepDateTimeTogether($r['due_label']); ?><?php if ($r['overdue']): ?><span class="task-rpt-overdue-badge">Overdue</span><?php endif; ?></td>
                            <td class="text-center <?php echo $r['dnd'] ? 'task-rpt-yes' : 'task-rpt-no'; ?>"><?php echo $r['dnd'] ? 'Yes' : 'No'; ?></td>
                            <td class="text-center <?php echo $r['all_day'] ? 'task-rpt-yes' : 'task-rpt-no'; ?>"><?php echo $r['all_day'] ? 'Yes' : 'No'; ?></td>
                            <td>
                                <?php if ($r['patient_id']): ?>
                                <a href="<?php echo BASE_URL; ?>/patients/view?id=<?php echo $r['patient_id']; ?>" class="task-rpt-patient text-decoration-none"><?php echo htmlspecialchars($r['patient']); ?></a>
                                <?php endif; ?>
                            </td>
                            <td><?php echo htmlspecialchars($r['status']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="11">Count: <span id="taskRptCount"><?php echo count($rows); ?></span></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
</div>

<form method="POST" id="taskRptActionForm" class="d-none">
    <input type="hidden" name="action">
    <input type="hidden" name="task_id">
    <input type="hidden" name="task_status">
    <input type="hidden" name="redirect_query" value="<?php echo htmlspecialchars(http_build_query($baseQuery)); ?>">
</form>

<?php if ($canEditTask): ?>
<div class="modal fade" id="taskRptEditModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form method="POST" class="modal-content" id="taskRptEditForm">
            <input type="hidden" name="action" value="update_task">
            <input type="hidden" name="task_id" id="taskRptEditId">
            <input type="hidden" name="redirect_query" value="<?php echo htmlspecialchars(http_build_query($baseQuery)); ?>">
            <div class="modal-header">
                <h5 class="modal-title fw-semibold text-primary">Update Task</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label small text-muted mb-1">Task Name <span class="text-danger">*</span></label>
                        <input type="text" name="task_name" id="taskRptEditName" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small text-muted mb-1">Project</label>
                        <select name="task_project_id" id="taskRptEditProject" class="form-select form-select-sm">
                            <option value="">Select Project</option>
                            <?php foreach ($projects as $pid => $pname): ?>
                                <option value="<?php echo $pid; ?>"><?php echo htmlspecialchars($pname); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small text-muted mb-1">Assigned To</label>
                        <select name="task_assigned_to" id="taskRptEditAssigned" class="form-select form-select-sm">
                            <option value="">Select Assigned To</option>
                            <?php foreach ($users as $uid => $uname): ?>
                                <option value="<?php echo $uid; ?>"><?php echo htmlspecialchars($uname); ?> (<?php echo htmlspecialchars(ucfirst($userRoles[$uid] ?? '')); ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small text-muted mb-1">Patient</label>
                        <select name="task_patient_id" id="taskRptEditPatient" class="form-select form-select-sm">
                            <option value="">Patient</option>
                            <?php foreach ($allPatients as $p): ?>
                                <option value="<?php echo $p['id']; ?>"><?php echo htmlspecialchars($p['name']); ?><?php echo !empty($p['patient_code']) ? ' (' . htmlspecialchars($p['patient_code']) . ')' : ''; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small text-muted mb-1">Date <span class="text-danger">*</span></label>
                        <input type="date" name="task_date" id="taskRptEditDate" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small text-muted mb-1">Start Time</label>
                        <input type="time" name="task_start_time" id="taskRptEditStart" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small text-muted mb-1">End Time</label>
                        <input type="time" name="task_end_time" id="taskRptEditEnd" class="form-control form-control-sm">
                    </div>
                    <div class="col-12 d-flex flex-wrap gap-4">
                        <label class="form-check-label small"><input type="checkbox" name="task_is_all_day" id="taskRptEditAllDay" value="1" class="form-check-input me-1"> All Day</label>
                        <label class="form-check-label small"><input type="checkbox" name="task_disallow_appointments" id="taskRptEditDnd" value="1" class="form-check-input me-1"> Disallow appointments and show task to all</label>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small text-muted mb-1">Due By Date</label>
                        <input type="date" name="task_due_date" id="taskRptEditDueDate" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small text-muted mb-1">Due By Time</label>
                        <input type="time" name="task_due_time" id="taskRptEditDueTime" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small text-muted mb-1">Status</label>
                        <select name="task_status" id="taskRptEditStatus" class="form-select form-select-sm">
                            <?php foreach ($taskStatuses as $st): ?>
                                <option value="<?php echo $st; ?>"><?php echo $st; ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-12">
                        <label class="form-label small text-muted mb-1">Notes</label>
                        <textarea name="task_notes" id="taskRptEditNotes" class="form-control form-control-sm" rows="3"></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm px-3" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm px-3">Update</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<script>
    function openTaskRptEdit(task) {
        const hhmm = t => t ? String(t).substring(0, 5) : '';
        const setVal = (id, val) => { document.getElementById(id).value = val ?? ''; };
        setVal('taskRptEditId', task.id);
        setVal('taskRptEditName', task.task_name);
        setVal('taskRptEditProject', task.project_id);
        setVal('taskRptEditAssigned', task.assigned_to_user_id);
        setVal('taskRptEditPatient', task.patient_id);
        setVal('taskRptEditDate', task.task_date);
        setVal('taskRptEditStart', hhmm(task.start_time));
        setVal('taskRptEditEnd', hhmm(task.end_time));
        setVal('taskRptEditDueDate', task.due_date);
        setVal('taskRptEditDueTime', hhmm(task.due_time));
        setVal('taskRptEditStatus', task.status || 'New');
        setVal('taskRptEditNotes', task.notes);
        document.getElementById('taskRptEditAllDay').checked = Number(task.is_all_day) === 1;
        document.getElementById('taskRptEditDnd').checked = Number(task.disallow_appointments) === 1;
        taskRptToggleAllDay();
        bootstrap.Modal.getOrCreateInstance(document.getElementById('taskRptEditModal')).show();
    }

    function taskRptToggleAllDay() {
        const allDay = document.getElementById('taskRptEditAllDay').checked;
        ['taskRptEditStart', 'taskRptEditEnd'].forEach(id => { document.getElementById(id).disabled = allDay; });
    }
    document.getElementById('taskRptEditAllDay')?.addEventListener('change', taskRptToggleAllDay);
    document.getElementById('taskRptEditStart')?.addEventListener('change', function() {
        if (!this.value) return;
        const [h, m] = this.value.split(':').map(Number);
        document.getElementById('taskRptEditEnd').value = h >= 23 ? '23:59' : `${String(h + 1).padStart(2, '0')}:${String(m).padStart(2, '0')}`;
    });

    function taskRptAction(action, taskId, status, taskName) {
        if (action === 'delete_task' && !confirm('Delete task "' + taskName + '"?')) return;
        const form = document.getElementById('taskRptActionForm');
        form.elements['action'].value = action;
        form.elements['task_id'].value = taskId;
        form.elements['task_status'].value = status || '';
        form.submit();
    }

    (function() {
        const fromEl = document.getElementById('taskRptFromDate');
        const toEl = document.getElementById('taskRptToDate');
        const presetEl = document.getElementById('taskRptDatePreset');
        const pad = n => String(n).padStart(2, '0');
        const fmtDate = d => d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate());

        presetEl.addEventListener('change', function() {
            const now = new Date();
            const y = now.getFullYear(), m = now.getMonth(), d = now.getDate();
            const ranges = {
                today: [now, now],
                yesterday: [new Date(y, m, d - 1), new Date(y, m, d - 1)],
                tomorrow: [new Date(y, m, d + 1), new Date(y, m, d + 1)],
                this_week: [new Date(y, m, d - now.getDay()), new Date(y, m, d - now.getDay() + 6)],
                this_month: [new Date(y, m, 1), new Date(y, m + 1, 0)],
                last_month: [new Date(y, m - 1, 1), new Date(y, m, 0)],
                this_year: [new Date(y, 0, 1), new Date(y, 11, 31)],
            };
            if (!ranges[this.value]) return;
            fromEl.value = fmtDate(ranges[this.value][0]);
            toEl.value = fmtDate(ranges[this.value][1]);
        });
        [fromEl, toEl].forEach(el => el.addEventListener('change', () => { presetEl.value = ''; }));

        const tbody = document.querySelector('#taskRptTable tbody');
        const rowsEls = Array.from(tbody.querySelectorAll('tr.task-rpt-row'));
        const filters = {};
        let openPop = null;

        function applyFilters() {
            let count = 0;
            rowsEls.forEach(tr => {
                const show = Object.keys(filters).every(col => !filters[col] || (tr.dataset[col] || '').includes(filters[col]));
                tr.style.display = show ? '' : 'none';
                if (show) count++;
            });
            document.getElementById('taskRptCount').textContent = count;
        }

        let sortState = { key: null, dir: 1 };
        document.querySelectorAll('.task-rpt-sort').forEach(btn => {
            btn.addEventListener('click', function() {
                const key = btn.dataset.sort;
                sortState = { key, dir: sortState.key === key ? -sortState.dir : 1 };
                rowsEls.sort((a, b) => (a.dataset[key] || '').localeCompare(b.dataset[key] || '') * sortState.dir
                    || (a.dataset.idx - b.dataset.idx));
                rowsEls.forEach(tr => tbody.appendChild(tr));
                document.querySelectorAll('.task-rpt-sort').forEach(b => b.classList.toggle('active', b === btn));
            });
        });

        document.querySelectorAll('.task-rpt-filter').forEach(btn => {
            btn.addEventListener('click', function(e) {
                e.stopPropagation();
                if (openPop) { openPop.remove(); openPop = null; }
                const col = btn.dataset.col;
                const pop = document.createElement('div');
                pop.className = 'task-rpt-filter-pop';
                pop.innerHTML = '<input type="text" class="form-control form-control-sm" placeholder="Filter..."><div class="d-flex justify-content-end mt-2"><button type="button" class="btn btn-link btn-sm p-0">Clear</button></div>';
                const rect = btn.getBoundingClientRect();
                pop.style.top = (rect.bottom + window.scrollY + 4) + 'px';
                pop.style.left = Math.max(8, rect.left + window.scrollX - 150) + 'px';
                document.body.appendChild(pop);
                openPop = pop;
                const input = pop.querySelector('input');
                input.value = filters[col] || '';
                input.focus();
                input.addEventListener('input', () => {
                    filters[col] = input.value.trim().toLowerCase();
                    btn.classList.toggle('active', !!filters[col]);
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
