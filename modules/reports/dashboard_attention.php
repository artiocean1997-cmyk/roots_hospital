<?php
// Dashboard "Things that need your attention" section. Expects $conn and the daily activity filters ($reportDate, $doctorFilter, $activeTab).

$attTabs = ['inventory' => 'Inventory', 'lab' => 'Lab Order', 'tasks' => 'Tasks', 'payment' => 'Payment Due'];
$attTab = isset($attTabs[$_GET['att_tab'] ?? '']) ? $_GET['att_tab'] : 'inventory';
$attUrl = BASE_URL . '/dashboard';
// Daily Activity filters live on the same page, so every attention form/link carries them along.
$attKeep = ['date' => $reportDate, 'doctor_id' => $doctorFilter ?: '', 'tab' => $activeTab];
$attTabUrl = fn(string $tab, array $extra = []) => $attUrl . '?' . http_build_query(array_merge($attKeep, ['att_tab' => $tab], $extra));
$attIsDate = fn($d) => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d);
$attDateRange = function (string $fromKey, string $toKey) use ($attIsDate): array {
    $from = trim($_GET[$fromKey] ?? '');
    $to = trim($_GET[$toKey] ?? '');
    if (!$attIsDate($from)) $from = date('Y-m-01');
    if (!$attIsDate($to)) $to = date('Y-m-t');
    return $from > $to ? [$to, $from] : [$from, $to];
};
$attQty = fn($n) => rtrim(rtrim(number_format($n, 2, '.', ''), '0'), '.');
$attHidden = function (string $tab) use ($attKeep) {
    foreach (array_merge($attKeep, ['att_tab' => $tab]) as $k => $v) {
        echo '<input type="hidden" name="' . htmlspecialchars($k) . '" value="' . htmlspecialchars((string) $v) . '">';
    }
};

// ---------- Inventory: purchases and consumptions ----------
$canInventory = has_report_access('inventory');
$invTypes = ['all' => 'All', 'purchase' => 'Purchase', 'consumption' => 'Consumption'];
$invType = isset($invTypes[$_GET['inv_type'] ?? '']) ? $_GET['inv_type'] : 'all';
[$invFrom, $invTo] = $attDateRange('inv_from', 'inv_to');
$invRows = [];
$invTotals = ['purchase' => 0.0, 'consumption' => 0.0, 'amount' => 0.0];
if ($canInventory) {
    ensure_inventory_purchase_tables($conn);
    ensure_inventory_consume_tables($conn);
    $fromEsc = clean_input($conn, $invFrom);
    $toEsc = clean_input($conn, $invTo);
    $itemLabel = fn($r) => trim($r['item_name'] ?? '') . (!empty($r['uom_code']) ? ' (' . $r['uom_code'] . ')' : '');

    if ($invType !== 'consumption') {
        $res = @mysqli_query($conn, "SELECT p.id, p.bill_date, p.bill_no, p.created_at, v.organization_name AS vendor_name,
                                            pi.id AS line_id, pi.qty, pi.total_amount, i.item_name, i.uom_code
                                     FROM inventory_purchase_items pi
                                     INNER JOIN inventory_purchases p ON p.id = pi.purchase_id
                                     LEFT JOIN inventory_vendors v ON v.id = p.vendor_id
                                     LEFT JOIN inventory_items i ON i.id = pi.item_id
                                     WHERE p.bill_date BETWEEN '$fromEsc' AND '$toEsc'");
        while ($res && ($r = mysqli_fetch_assoc($res))) {
            $invRows[] = [
                'type' => 'purchase', 'date' => $r['bill_date'], 'created' => $r['created_at'] ?? '', 'line_id' => intval($r['line_id']),
                'item' => $itemLabel($r), 'vendor' => trim($r['vendor_name'] ?? ''), 'doctor' => '', 'bill_no' => trim($r['bill_no'] ?? ''),
                'qty' => floatval($r['qty']), 'amount' => floatval($r['total_amount']),
            ];
        }
    }
    if ($invType !== 'purchase') {
        $invDoctors = [];
        $dRes = @mysqli_query($conn, "SELECT id, title, first_name, middle_name, surname, short_name FROM doctors");
        while ($dRes && ($d = mysqli_fetch_assoc($dRes))) $invDoctors[intval($d['id'])] = format_doctor_display_name($d);
        $res = @mysqli_query($conn, "SELECT c.consume_date, c.created_at, c.doctor_id, ci.id AS line_id, ci.qty, i.item_name, i.uom_code
                                     FROM inventory_consumption_items ci
                                     INNER JOIN inventory_consumptions c ON c.id = ci.consumption_id
                                     LEFT JOIN inventory_items i ON i.id = ci.item_id
                                     WHERE c.consume_date BETWEEN '$fromEsc' AND '$toEsc'");
        while ($res && ($r = mysqli_fetch_assoc($res))) {
            $invRows[] = [
                'type' => 'consumption', 'date' => $r['consume_date'], 'created' => $r['created_at'] ?? '', 'line_id' => intval($r['line_id']),
                'item' => $itemLabel($r), 'vendor' => '', 'doctor' => $invDoctors[intval($r['doctor_id'])] ?? '', 'bill_no' => '',
                'qty' => floatval($r['qty']), 'amount' => 0.0,
            ];
        }
    }
    usort($invRows, fn($a, $b) => [$b['date'], $b['created'], $b['line_id']] <=> [$a['date'], $a['created'], $a['line_id']]);
    foreach ($invRows as $r) {
        $invTotals[$r['type']] += $r['qty'];
        $invTotals['amount'] += $r['amount'];
    }
}

// ---------- Tasks ----------
$canTasks = has_task_access('view');
$canEditTask = $canTasks && has_task_access('edit');
$taskStatuses = ['New', 'In Progress', 'Done', 'Cancel'];
[$taskFrom, $taskTo] = $attDateRange('task_from', 'task_to');
$taskPreset = trim($_GET['task_preset'] ?? '');
$taskAssigned = intval($_GET['task_assigned'] ?? 0);
$taskProject = intval($_GET['task_project'] ?? 0);
$taskStatus = in_array($_GET['task_status'] ?? '', $taskStatuses, true) ? $_GET['task_status'] : '';
$taskUsers = [];
$taskProjects = [];
$taskRows = [];
if ($canTasks) {
    $uRes = @mysqli_query($conn, "SELECT id, name FROM users WHERE status = 'active' ORDER BY name ASC");
    while ($uRes && ($u = mysqli_fetch_assoc($uRes))) $taskUsers[intval($u['id'])] = $u['name'];
    $prRes = @mysqli_query($conn, "SELECT id, name FROM projects ORDER BY name ASC");
    while ($prRes && ($pr = mysqli_fetch_assoc($prRes))) $taskProjects[intval($pr['id'])] = $pr['name'];

    $where = ["t.task_date BETWEEN '" . clean_input($conn, $taskFrom) . "' AND '" . clean_input($conn, $taskTo) . "'"];
    if ($taskAssigned) $where[] = "t.assigned_to_user_id = $taskAssigned";
    if ($taskProject) $where[] = "t.project_id = $taskProject";
    if ($taskStatus !== '') $where[] = "t.status = '" . clean_input($conn, $taskStatus) . "'";
    $res = @mysqli_query($conn, "SELECT t.*, pr.name AS project_name, u.name AS assigned_to_name, pt.title, pt.name, pt.middle_name, pt.surname
                                 FROM clinic_tasks t
                                 LEFT JOIN projects pr ON pr.id = t.project_id
                                 LEFT JOIN users u ON u.id = t.assigned_to_user_id
                                 LEFT JOIN patients pt ON pt.id = t.patient_id
                                 WHERE " . implode(' AND ', $where) . "
                                 ORDER BY t.task_date ASC, t.is_all_day DESC, t.start_time ASC, t.id ASC");
    while ($res && ($t = mysqli_fetch_assoc($res))) {
        $allDay = !empty($t['is_all_day']);
        $start = $t['task_date'] . ' ' . ($allDay ? '00:00:00' : $t['start_time']);
        $end = $t['task_date'] . ' ' . ($allDay ? '23:59:00' : $t['end_time']);
        $due = !empty($t['due_date']) ? $t['due_date'] . ' ' . ($t['due_time'] ?: '00:00:00') : '';
        $title = trim($t['title'] ?? '');
        $baseName = preg_replace('/\s+/', ' ', trim(($t['name'] ?? '') . ' ' . ($t['middle_name'] ?? '') . ' ' . ($t['surname'] ?? '')));
        if ($title !== '' && preg_match('/^' . preg_quote(rtrim($title, '.'), '/') . '\.?(\s|$)/i', $baseName)) $title = '';
        $taskRows[] = [
            'id' => intval($t['id']),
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
            'patient' => !empty($t['patient_id']) ? trim($title . ' ' . $baseName) : '',
            'patient_id' => intval($t['patient_id'] ?? 0),
            'status' => $t['status'] ?: 'New',
        ];
    }
}
$taskQuery = ['task_from' => $taskFrom, 'task_to' => $taskTo, 'task_preset' => $taskPreset, 'task_assigned' => $taskAssigned ?: '', 'task_project' => $taskProject ?: '', 'task_status' => $taskStatus];
$taskReportQuery = ['from_date' => $taskFrom, 'to_date' => $taskTo, 'date_preset' => $taskPreset, 'assigned_to' => $taskAssigned ?: '', 'project_id' => $taskProject ?: '', 'status' => $taskStatus];

// ---------- Payment Due (patients who owe the clinic) ----------
$canPayment = has_report_access('accounting');
$payGroup = trim($_GET['pay_group'] ?? '');
$payRateCard = trim($_GET['pay_rate_card'] ?? '');
$payStatus = in_array($_GET['pay_status'] ?? '', ['Active', 'Inactive', 'All'], true) ? $_GET['pay_status'] : 'Active';
$payGroups = [];
$payRateCards = [];
$payRows = [];
$payTotal = 0.0;
if ($canPayment) {
    $gRes = @mysqli_query($conn, "SELECT group_name FROM patient_groups WHERE is_active = 1 ORDER BY group_name ASC");
    while ($gRes && ($g = mysqli_fetch_assoc($gRes))) $payGroups[] = $g['group_name'];
    $rcRes = @mysqli_query($conn, "SELECT name FROM rate_cards WHERE is_active = 1 ORDER BY name ASC");
    while ($rcRes && ($rc = mysqli_fetch_assoc($rcRes))) $payRateCards[] = $rc['name'];

    require __DIR__ . '/receivables_data.php';
    $dueIds = array_keys(array_filter($balances, fn($b) => $b > 0));
    $where = "p.id IN (" . ($dueIds ? implode(',', $dueIds) : '0') . ")";
    if ($payGroup !== '') {
        $where .= strcasecmp($payGroup, 'none') === 0
            ? " AND (p.patient_group = 'None' OR p.patient_group = '' OR p.patient_group IS NULL)"
            : " AND p.patient_group = '" . clean_input($conn, $payGroup) . "'";
    }
    if ($payRateCard !== '') {
        $where .= strcasecmp($payRateCard, 'standard') === 0
            ? " AND (p.price_list = 'standard' OR p.price_list = '' OR p.price_list IS NULL)"
            : " AND p.price_list = '" . clean_input($conn, $payRateCard) . "'";
    }
    if ($payStatus === 'Active') $where .= " AND (p.is_active = 1 OR p.is_active IS NULL)";
    elseif ($payStatus === 'Inactive') $where .= " AND p.is_active = 0";
    $res = @mysqli_query($conn, "SELECT p.* FROM patients p WHERE $where ORDER BY p.id ASC");
    while ($res && ($p = mysqli_fetch_assoc($res))) {
        $pid = intval($p['id']);
        $phone = trim((string) ($p['phone'] ?? ''));
        $nextDate = $nextVisits[$pid] ?? '';
        $payRows[] = [
            'id' => $pid,
            'code' => trim($p['patient_code'] ?? ''),
            'title' => trim($p['title'] ?? ''),
            'name' => preg_replace('/\s+/', ' ', trim(($p['name'] ?? '') . ' ' . ($p['middle_name'] ?? '') . ' ' . ($p['surname'] ?? ''))),
            'phone' => preg_match('/^\d{10}$/', $phone) ? '+91 ' . $phone : $phone,
            'group' => trim($p['patient_group'] ?? '') ?: 'None',
            'rate_card' => ucfirst(trim($p['price_list'] ?? '') ?: 'Standard'),
            'due' => $balances[$pid],
            'active' => !isset($p['is_active']) || intval($p['is_active']) === 1,
            'next_visit' => $nextDate !== '' ? date('d M, Y', strtotime($nextDate)) : '',
        ];
        $payTotal += $balances[$pid];
    }
}
$payReportQuery = ['patient_group' => $payGroup, 'rate_card' => $payRateCard, 'balance' => 'due', 'status' => $payStatus];

$attNoAccess = '<div class="empty-state-box">You do not have permission to view this section.</div>';
?>
<style>
    .att-pane { display: none; }
    .att-pane.active { display: block; }
    .att-toolbar { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: flex-end; gap: 10px; margin-bottom: 12px; }
    .att-filter-row { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 10px; }
    .att-filter-row .form-label { font-size: 0.7rem; color: #334155; margin-bottom: 2px; }
    .att-filter-row .att-sep { font-size: 0.8rem; color: #334155; padding-bottom: 5px; }
    .att-filter-row .form-select { min-width: 110px; }
    .att-scroll { max-height: 420px; overflow: auto; }
    .att-table th { white-space: nowrap; font-size: 0.68rem; position: sticky; top: 0; z-index: 1; }
    .att-table td { font-size: 0.8rem; vertical-align: middle; }
    .att-table a.att-link { color: var(--theme-primary); font-weight: 500; text-decoration: none; }
    .att-table tfoot td { background: #e5e7eb; font-weight: 500; position: sticky; bottom: 0; }
    .att-yes { color: #16a34a; }
    .att-no { color: #dc2626; }
    .att-overdue { color: #dc2626; }
    .att-overdue-badge { display: inline-block; margin-left: 6px; padding: 1px 6px; border-radius: 4px; background: #fee2e2; color: #dc2626; font-size: 0.68rem; font-weight: 600; }
    .att-menu-btn { background: none; border: 0; padding: 0 6px; color: #64748b; cursor: pointer; }
    .att-type-badge { font-size: 0.68rem; }
</style>

<div class="section-title">Things that need your attention</div>

<div class="section-subtabs mt-2 att-tabs">
    <?php foreach ($attTabs as $key => $label): ?>
        <span class="section-subtab <?php echo $attTab === $key ? 'active' : ''; ?>" data-att-tab="<?php echo $key; ?>"><?php echo $label; ?></span>
    <?php endforeach; ?>
</div>

<!-- Inventory -->
<div class="att-pane <?php echo $attTab === 'inventory' ? 'active' : ''; ?>" data-att-pane="inventory">
    <?php if (!$canInventory): echo $attNoAccess; else: ?>
    <div class="att-toolbar">
        <form method="GET" action="<?php echo htmlspecialchars($attUrl); ?>" class="att-filter-row">
            <?php $attHidden('inventory'); ?>
            <span class="att-sep">From</span>
            <input type="date" name="inv_from" class="form-control form-control-sm" style="width: auto;" value="<?php echo htmlspecialchars($invFrom); ?>" required>
            <span class="att-sep">to</span>
            <input type="date" name="inv_to" class="form-control form-control-sm" style="width: auto;" value="<?php echo htmlspecialchars($invTo); ?>" required>
            <div>
                <label class="form-label d-block">Type</label>
                <select name="inv_type" class="form-select form-select-sm">
                    <?php foreach ($invTypes as $k => $l): ?>
                        <option value="<?php echo $k; ?>" <?php echo $invType === $k ? 'selected' : ''; ?>><?php echo $l; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="btn btn-primary btn-sm px-3">View</button>
            <a href="<?php echo htmlspecialchars($attTabUrl('inventory')); ?>" class="btn btn-secondary btn-sm px-3">Reset</a>
        </form>
        <div class="d-flex gap-2">
            <a href="<?php echo BASE_URL; ?>/item-purchase-consumption-report?<?php echo http_build_query(['from_date' => $invFrom, 'to_date' => $invTo, 'item_id' => 'all']); ?>" class="btn btn-outline-primary btn-sm px-3">Stock Report</a>
            <?php if (can_export_report('inventory')): ?>
            <a href="javascript:void(0);" onclick="downloadTableAsPDF('.att-inv-box', 'Inventory_Purchase_Consumption.pdf', 'Inventory Purchase & Consumption')" class="export-icon-btn export-pdf" title="Download PDF"><i class="fa-solid fa-file-pdf"></i></a>
            <a href="javascript:void(0);" onclick="printTableAsPDF('.att-inv-box', 'Inventory_Purchase_Consumption.pdf', 'Inventory Purchase & Consumption')" class="export-icon-btn export-print" title="Print"><i class="fa-solid fa-print"></i></a>
            <?php endif; ?>
        </div>
    </div>
    <div class="att-inv-box printable-area">
        <div class="operatory-table-box table-responsive mb-0 att-scroll">
            <table class="operatory-table att-table">
                <thead>
                    <tr>
                        <th class="no-print"></th>
                        <th>DATE</th>
                        <th>TYPE</th>
                        <th>ITEM NAME</th>
                        <th>VENDOR NAME</th>
                        <th>DOCTOR NAME</th>
                        <th>BILL NO.</th>
                        <th class="text-end">PURCHASE</th>
                        <th class="text-end">CONSUMPTION</th>
                        <th class="text-end">AMOUNT</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($invRows)): ?>
                        <tr><td colspan="10" class="text-center text-muted py-4">No inventory purchases or consumptions in this period.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($invRows as $r): $isPurchase = $r['type'] === 'purchase'; ?>
                        <tr>
                            <td class="no-print">
                                <div class="dropdown">
                                    <button type="button" class="att-menu-btn" data-bs-toggle="dropdown" aria-expanded="false"><i class="fa-solid fa-ellipsis-vertical"></i></button>
                                    <ul class="dropdown-menu shadow-sm">
                                        <li><a class="dropdown-item small" href="<?php echo BASE_URL . ($isPurchase ? '/inventory-purchase-report' : '/inventory-consumption-report') . '?' . http_build_query(['from_date' => $r['date'], 'to_date' => $r['date']]); ?>">View <?php echo $isPurchase ? 'Purchase' : 'Consumption'; ?></a></li>
                                    </ul>
                                </div>
                            </td>
                            <td class="text-nowrap"><?php echo date('d M, Y', strtotime($r['date'])); ?></td>
                            <td><span class="badge att-type-badge <?php echo $isPurchase ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning'; ?>"><?php echo $isPurchase ? 'Purchase' : 'Consumption'; ?></span></td>
                            <td><?php echo htmlspecialchars($r['item']); ?></td>
                            <td><?php echo $r['vendor'] !== '' ? htmlspecialchars($r['vendor']) : '-'; ?></td>
                            <td><?php echo $r['doctor'] !== '' ? htmlspecialchars($r['doctor']) : '-'; ?></td>
                            <td><?php echo $r['bill_no'] !== '' ? htmlspecialchars($r['bill_no']) : '-'; ?></td>
                            <td class="text-end"><?php echo $isPurchase ? $attQty($r['qty']) : '-'; ?></td>
                            <td class="text-end"><?php echo $isPurchase ? '-' : $attQty($r['qty']); ?></td>
                            <td class="text-end"><?php echo $isPurchase ? number_format($r['amount'], 2) : '-'; ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <td class="no-print"></td>
                        <td colspan="6">Count: <?php echo count($invRows); ?></td>
                        <td class="text-end"><?php echo $attQty($invTotals['purchase']); ?></td>
                        <td class="text-end"><?php echo $attQty($invTotals['consumption']); ?></td>
                        <td class="text-end"><?php echo number_format($invTotals['amount'], 2); ?></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
    <?php endif; ?>
</div>

<!-- Lab Order -->
<div class="att-pane <?php echo $attTab === 'lab' ? 'active' : ''; ?>" data-att-pane="lab">
    <div class="empty-state-box">Looks like there's nothing to show here</div>
</div>

<!-- Tasks -->
<div class="att-pane <?php echo $attTab === 'tasks' ? 'active' : ''; ?>" data-att-pane="tasks">
    <?php if (!$canTasks): echo $attNoAccess; else: ?>
    <div class="att-toolbar">
        <form method="GET" action="<?php echo htmlspecialchars($attUrl); ?>" class="att-filter-row">
            <?php $attHidden('tasks'); ?>
            <span class="att-sep">From</span>
            <input type="date" name="task_from" id="attTaskFrom" class="form-control form-control-sm" style="width: auto;" value="<?php echo htmlspecialchars($taskFrom); ?>" required>
            <span class="att-sep">to</span>
            <input type="date" name="task_to" id="attTaskTo" class="form-control form-control-sm" style="width: auto;" value="<?php echo htmlspecialchars($taskTo); ?>" required>
            <div>
                <label class="form-label d-block">Date</label>
                <select name="task_preset" id="attTaskPreset" class="form-select form-select-sm">
                    <option value="">Select</option>
                    <?php foreach (['today' => 'Today', 'yesterday' => 'Yesterday', 'tomorrow' => 'Tomorrow', 'this_week' => 'This Week', 'this_month' => 'This Month', 'last_month' => 'Last Month', 'this_year' => 'This Year'] as $k => $l): ?>
                        <option value="<?php echo $k; ?>" <?php echo $taskPreset === $k ? 'selected' : ''; ?>><?php echo $l; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="form-label d-block">Assigned to</label>
                <select name="task_assigned" class="form-select form-select-sm" style="min-width: 200px;">
                    <option value="">All</option>
                    <?php foreach ($taskUsers as $uid => $uname): ?>
                        <option value="<?php echo $uid; ?>" <?php echo $taskAssigned === $uid ? 'selected' : ''; ?>><?php echo htmlspecialchars($uname); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="form-label d-block">Project</label>
                <select name="task_project" class="form-select form-select-sm">
                    <option value="">All</option>
                    <?php foreach ($taskProjects as $pid => $pname): ?>
                        <option value="<?php echo $pid; ?>" <?php echo $taskProject === $pid ? 'selected' : ''; ?>><?php echo htmlspecialchars($pname); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="form-label d-block">Status</label>
                <select name="task_status" class="form-select form-select-sm">
                    <option value="">All</option>
                    <?php foreach ($taskStatuses as $st): ?>
                        <option value="<?php echo $st; ?>" <?php echo $taskStatus === $st ? 'selected' : ''; ?>><?php echo $st; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="btn btn-primary btn-sm px-3">View</button>
            <a href="<?php echo htmlspecialchars($attTabUrl('tasks')); ?>" class="btn btn-secondary btn-sm px-3">Reset</a>
        </form>
        <div class="d-flex align-items-center gap-2">
            <?php if (has_task_access('entry')): ?>
            <a href="<?php echo BASE_URL; ?>/calendar?new_task=1" class="btn btn-primary btn-sm px-3"><i class="fa-solid fa-plus me-1"></i> New</a>
            <?php endif; ?>
            <?php if (can_export_report('tasks')): ?>
            <a href="<?php echo htmlspecialchars(BASE_URL . '/tasks-report?' . http_build_query(array_merge($taskReportQuery, ['export' => 'excel']))); ?>" class="export-icon-btn export-excel" title="Export Excel"><i class="fa-solid fa-file-excel"></i></a>
            <a href="javascript:void(0);" onclick="downloadTableAsPDF('.att-task-box', 'Tasks.pdf', 'Tasks')" class="export-icon-btn export-pdf" title="Download PDF"><i class="fa-solid fa-file-pdf"></i></a>
            <a href="javascript:void(0);" onclick="printTableAsPDF('.att-task-box', 'Tasks.pdf', 'Tasks')" class="export-icon-btn export-print" title="Print"><i class="fa-solid fa-print"></i></a>
            <?php endif; ?>
        </div>
    </div>
    <div class="att-task-box printable-area">
        <div class="operatory-table-box table-responsive mb-0 att-scroll">
            <table class="operatory-table att-table">
                <thead>
                    <tr>
                        <th class="no-print"></th>
                        <th>TASK NAME</th>
                        <th>PROJECT</th>
                        <th>START TIME</th>
                        <th>END TIME</th>
                        <th>ASSIGNED TO</th>
                        <th>DUE BY</th>
                        <th class="text-center">DND</th>
                        <th class="text-center">ALL DAY</th>
                        <th>PATIENT</th>
                        <th>STATUS</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($taskRows)): ?>
                        <tr><td colspan="11" class="text-center text-muted py-4">No tasks found for the selected filters.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($taskRows as $r): ?>
                        <tr>
                            <td class="no-print">
                                <div class="dropdown">
                                    <button type="button" class="att-menu-btn" data-bs-toggle="dropdown" aria-expanded="false"><i class="fa-solid fa-ellipsis-vertical"></i></button>
                                    <ul class="dropdown-menu shadow-sm">
                                        <li><a class="dropdown-item small" href="<?php echo htmlspecialchars(BASE_URL . '/tasks-report?' . http_build_query($taskReportQuery)); ?>"><i class="fa-regular fa-pen-to-square me-2"></i>Open in Tasks Report</a></li>
                                        <?php if ($canEditTask): ?>
                                            <?php foreach ($taskStatuses as $st): if ($st === $r['status']) continue; ?>
                                            <li><a class="dropdown-item small" href="javascript:void(0);" onclick="attTaskAction('update_task_status', <?php echo $r['id']; ?>, '<?php echo $st; ?>')"><i class="fa-solid fa-arrow-right me-2"></i>Mark as <?php echo $st; ?></a></li>
                                            <?php endforeach; ?>
                                            <li><hr class="dropdown-divider"></li>
                                            <li><a class="dropdown-item small text-danger" href="javascript:void(0);" onclick="attTaskAction('delete_task', <?php echo $r['id']; ?>, '', <?php echo htmlspecialchars(json_encode($r['name']), ENT_QUOTES); ?>)"><i class="fa-regular fa-trash-can me-2"></i>Delete</a></li>
                                        <?php endif; ?>
                                    </ul>
                                </div>
                            </td>
                            <td><?php echo htmlspecialchars($r['name']); ?></td>
                            <td><?php echo htmlspecialchars($r['project']); ?></td>
                            <td class="text-nowrap"><?php echo $r['start_label']; ?></td>
                            <td class="text-nowrap"><?php echo $r['end_label']; ?></td>
                            <td><?php echo htmlspecialchars($r['assigned']); ?></td>
                            <td class="text-nowrap <?php echo $r['overdue'] ? 'att-overdue' : ''; ?>"><?php echo $r['due_label']; ?><?php if ($r['overdue']): ?><span class="att-overdue-badge">Overdue</span><?php endif; ?></td>
                            <td class="text-center <?php echo $r['dnd'] ? 'att-yes' : 'att-no'; ?>"><?php echo $r['dnd'] ? 'Yes' : 'No'; ?></td>
                            <td class="text-center <?php echo $r['all_day'] ? 'att-yes' : 'att-no'; ?>"><?php echo $r['all_day'] ? 'Yes' : 'No'; ?></td>
                            <td>
                                <?php if ($r['patient_id']): ?>
                                <a href="<?php echo BASE_URL; ?>/patients/view?id=<?php echo $r['patient_id']; ?>" class="att-link"><?php echo htmlspecialchars($r['patient']); ?></a>
                                <?php endif; ?>
                            </td>
                            <td><?php echo htmlspecialchars($r['status']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr><td colspan="11">Count: <?php echo count($taskRows); ?></td></tr>
                </tfoot>
            </table>
        </div>
    </div>
    <?php if ($canEditTask): ?>
    <form method="POST" action="<?php echo BASE_URL; ?>/tasks-report" id="attTaskActionForm" class="d-none">
        <input type="hidden" name="action">
        <input type="hidden" name="task_id">
        <input type="hidden" name="task_status">
        <input type="hidden" name="return_to" value="dashboard">
        <input type="hidden" name="redirect_query" value="<?php echo htmlspecialchars(http_build_query(array_merge($attKeep, ['att_tab' => 'tasks'], $taskQuery))); ?>">
    </form>
    <?php endif; ?>
    <?php endif; ?>
</div>

<!-- Payment Due -->
<div class="att-pane <?php echo $attTab === 'payment' ? 'active' : ''; ?>" data-att-pane="payment">
    <?php if (!$canPayment): echo $attNoAccess; else: ?>
    <div class="att-toolbar">
        <form method="GET" action="<?php echo htmlspecialchars($attUrl); ?>" class="att-filter-row">
            <?php $attHidden('payment'); ?>
            <div>
                <label class="form-label d-block">Patient Group</label>
                <select name="pay_group" class="form-select form-select-sm">
                    <option value="">All</option>
                    <?php foreach ($payGroups as $g): ?>
                        <option value="<?php echo htmlspecialchars($g); ?>" <?php echo $payGroup === $g ? 'selected' : ''; ?>><?php echo htmlspecialchars($g); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="form-label d-block">Rate Card</label>
                <select name="pay_rate_card" class="form-select form-select-sm">
                    <option value="">All</option>
                    <?php foreach ($payRateCards as $rc): ?>
                        <option value="<?php echo htmlspecialchars($rc); ?>" <?php echo $payRateCard === $rc ? 'selected' : ''; ?>><?php echo htmlspecialchars($rc); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label class="form-label d-block">Status</label>
                <select name="pay_status" class="form-select form-select-sm">
                    <?php foreach (['Active', 'All', 'Inactive'] as $s): ?>
                        <option value="<?php echo $s; ?>" <?php echo $payStatus === $s ? 'selected' : ''; ?>><?php echo $s; ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <button type="submit" class="btn btn-primary btn-sm px-3">View</button>
            <a href="<?php echo htmlspecialchars($attTabUrl('payment')); ?>" class="btn btn-secondary btn-sm px-3">Reset</a>
        </form>
        <?php if (can_export_report('accounting')): ?>
        <div class="d-flex gap-2">
            <a href="<?php echo htmlspecialchars(BASE_URL . '/receivables?' . http_build_query(array_merge($payReportQuery, ['export' => 'excel']))); ?>" class="export-icon-btn export-excel" title="Export Excel"><i class="fa-solid fa-file-excel"></i></a>
            <a href="javascript:void(0);" onclick="downloadTableAsPDF('.att-pay-box', 'Payment_Due.pdf', 'Payment Due')" class="export-icon-btn export-pdf" title="Download PDF"><i class="fa-solid fa-file-pdf"></i></a>
            <a href="javascript:void(0);" onclick="printTableAsPDF('.att-pay-box', 'Payment_Due.pdf', 'Payment Due')" class="export-icon-btn export-print" title="Print"><i class="fa-solid fa-print"></i></a>
        </div>
        <?php endif; ?>
    </div>
    <div class="att-pay-box printable-area">
        <div class="operatory-table-box table-responsive mb-0 att-scroll">
            <table class="operatory-table att-table">
                <thead>
                    <tr>
                        <th>PATIENT ID</th>
                        <th>TITLE</th>
                        <th>NAME</th>
                        <th>MOBILE</th>
                        <th>GROUP</th>
                        <th>RATE CARD</th>
                        <th class="text-end">DUE</th>
                        <th>ACTIVE</th>
                        <th>NEXT VISIT DATE</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($payRows)): ?>
                        <tr><td colspan="9" class="text-center text-muted py-4">No payments due.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($payRows as $r): ?>
                        <tr>
                            <td><?php echo htmlspecialchars($r['code']); ?></td>
                            <td><?php echo htmlspecialchars($r['title']); ?></td>
                            <td><a href="<?php echo BASE_URL; ?>/patients/view?id=<?php echo $r['id']; ?>" class="att-link"><?php echo htmlspecialchars($r['name']); ?></a></td>
                            <td><?php echo htmlspecialchars($r['phone']); ?></td>
                            <td><?php echo htmlspecialchars($r['group']); ?></td>
                            <td><?php echo htmlspecialchars($r['rate_card']); ?></td>
                            <td class="text-end"><?php echo number_format($r['due'], 2); ?></td>
                            <td class="<?php echo $r['active'] ? 'att-yes' : 'att-no'; ?>"><?php echo $r['active'] ? 'Yes' : 'No'; ?></td>
                            <td><?php echo htmlspecialchars($r['next_visit']); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="6">Count: <?php echo count($payRows); ?></td>
                        <td class="text-end"><?php echo number_format($payTotal, 2); ?></td>
                        <td colspan="2"></td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>
    <?php endif; ?>
</div>

<script>
    (function() {
        document.querySelectorAll('.att-tabs [data-att-tab]').forEach(tabEl => {
            tabEl.addEventListener('click', () => {
                const tab = tabEl.dataset.attTab;
                document.querySelectorAll('.att-tabs [data-att-tab]').forEach(t => t.classList.toggle('active', t === tabEl));
                document.querySelectorAll('.att-pane').forEach(p => p.classList.toggle('active', p.dataset.attPane === tab));
                const url = new URL(window.location.href);
                url.searchParams.set('att_tab', tab);
                history.replaceState(null, '', url);
            });
        });

        const fromEl = document.getElementById('attTaskFrom');
        const toEl = document.getElementById('attTaskTo');
        const presetEl = document.getElementById('attTaskPreset');
        if (presetEl) {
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
        }
    })();

    function attTaskAction(action, taskId, status, taskName) {
        if (action === 'delete_task' && !confirm('Delete task "' + taskName + '"?')) return;
        const form = document.getElementById('attTaskActionForm');
        form.elements['action'].value = action;
        form.elements['task_id'].value = taskId;
        form.elements['task_status'].value = status || '';
        form.submit();
    }
</script>
