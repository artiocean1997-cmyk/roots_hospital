<?php
// C:\xampp\htdocs\roots_hospital\modules\admin\tasks\recurring_task\index.php
require_once __DIR__ . '/../../../../config/db.php';
check_admin_module_access('tasks', 'view');
ensure_recurring_tasks_table($conn);

$pageTitle = 'Recurring Task';
$canEdit = has_admin_module_access('tasks', 'entry');
$baseUrl = BASE_URL . '/recurring-task';
$weekDays = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

$sort = in_array($_GET['sort'] ?? '', ['start', 'end'], true) ? $_GET['sort'] : 'start';
$dir = strtolower($_GET['dir'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

$orderBy = ($sort === 'end' ? 'rt.end_date' : 'rt.start_date') . ' ' . strtoupper($dir) . ', rt.id DESC';

$rows = [];
$res = mysqli_query($conn, "SELECT rt.*, u.name AS assignee_name, pr.name AS project_name, pt.name AS patient_name
    FROM recurring_tasks rt
    LEFT JOIN users u ON u.id = rt.assigned_to_user_id
    LEFT JOIN projects pr ON pr.id = rt.project_id
    LEFT JOIN patients pt ON pt.id = rt.patient_id
    ORDER BY $orderBy");
while ($res && ($r = mysqli_fetch_assoc($res))) {
    $rows[] = $r;
}

$sortLink = function ($col) use ($sort, $dir, $baseUrl) {
    $newDir = ($sort === $col && $dir === 'asc') ? 'desc' : 'asc';
    return $baseUrl . '?' . http_build_query(array_merge($_GET, ['sort' => $col, 'dir' => $newDir]));
};
$sortIcon = function ($col) use ($sort, $dir) {
    if ($sort !== $col) {
        return 'fa-sort text-muted';
    }
    return $dir === 'asc' ? 'fa-sort-up' : 'fa-sort-down';
};
$frequencyLabel = function ($r) use ($weekDays) {
    if ($r['frequency'] === 'Weekly' && $r['day_of_week'] !== null && isset($weekDays[intval($r['day_of_week'])])) {
        return 'Weekly (' . substr($weekDays[intval($r['day_of_week'])], 0, 3) . ')';
    }
    return $r['frequency'];
};

require_once __DIR__ . '/../../../../includes/header.php';
?>
<style>
    .rt-sort { color: inherit; text-decoration: none; display: inline-flex; align-items: center; gap: 6px; }
    .rt-count { font-size: 0.72rem; color: #64748b; padding: 8px 12px; border-top: 1px solid #e2e8f0; }
    .rt-yes { color: #16a34a; font-weight: 600; }
    .rt-no { color: #dc2626; font-weight: 600; }
    .rt-deleted-row td { opacity: .6; }
</style>

<div class="operatory-page-container">
    <h4 class="operatory-title mb-3">Recurring Task</h4>

    <div class="operatory-table-box printable-area rt-table-box">
        <div class="print-only-title d-none">
            <h3><?php echo htmlspecialchars($clinicBrandName); ?> - Recurring Task</h3>
        </div>
        <table class="operatory-table">
            <thead>
                <tr>
                    <th class="no-print" style="width: 30px;"></th>
                    <th>RECURRING TASK NAME</th>
                    <th>ASSIGNEE</th>
                    <th>FREQUENCY</th>
                    <th><a class="rt-sort" href="<?php echo htmlspecialchars($sortLink('start')); ?>">START DATE <i class="fa-solid <?php echo $sortIcon('start'); ?>"></i></a></th>
                    <th><a class="rt-sort" href="<?php echo htmlspecialchars($sortLink('end')); ?>">END DATE <i class="fa-solid <?php echo $sortIcon('end'); ?>"></i></a></th>
                    <th class="text-center">IS DELETED</th>
                    <th>NOTES</th>
                </tr>
            </thead>
            <tbody>
                <?php if (!empty($rows)): ?>
                    <?php foreach ($rows as $item): ?>
                        <?php $isDeleted = !empty($item['is_deleted']); ?>
                        <tr class="<?php echo $isDeleted ? 'rt-deleted-row' : ''; ?>">
                            <td class="no-print">
                                <?php if ($canEdit): ?>
                                <div class="dropdown">
                                    <span class="operatory-row-actions" data-bs-toggle="dropdown" aria-expanded="false">
                                        <i class="fa-solid fa-ellipsis-vertical"></i>
                                    </span>
                                    <ul class="dropdown-menu table-action-dropdown-menu shadow-sm border">
                                        <?php if ($isDeleted): ?>
                                        <li>
                                            <a class="dropdown-item" href="javascript:void(0);" onclick="rtAction('restore_recurring_task', <?php echo intval($item['id']); ?>)">
                                                <i class="fa-solid fa-rotate-left me-2 text-success"></i> Restore
                                            </a>
                                        </li>
                                        <?php else: ?>
                                        <li>
                                            <a class="dropdown-item text-danger" href="javascript:void(0);" onclick="deleteRecurringTask(<?php echo intval($item['id']); ?>)">
                                                <i class="fa-regular fa-trash-can me-2"></i> Delete
                                            </a>
                                        </li>
                                        <?php endif; ?>
                                    </ul>
                                </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="text-dark"><?php echo htmlspecialchars($item['task_name']); ?></span>
                                <?php if (!empty($item['project_name']) || !empty($item['patient_name'])): ?>
                                    <div class="small text-muted">
                                        <?php echo htmlspecialchars(implode(' · ', array_filter([$item['project_name'], $item['patient_name']]))); ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td><span class="text-secondary"><?php echo htmlspecialchars($item['assignee_name'] ?? ''); ?></span></td>
                            <td><span class="text-secondary"><?php echo htmlspecialchars($frequencyLabel($item)); ?></span></td>
                            <td><span class="text-secondary"><?php echo date('d M, Y', strtotime($item['start_date'])); ?></span></td>
                            <td><span class="text-secondary"><?php echo date('d M, Y', strtotime($item['end_date'])); ?></span></td>
                            <td class="text-center"><span class="<?php echo $isDeleted ? 'rt-yes' : 'rt-no'; ?>"><?php echo $isDeleted ? 'Yes' : 'No'; ?></span></td>
                            <td><span class="text-secondary"><?php echo nl2br(htmlspecialchars((string) $item['notes'])); ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                <?php else: ?>
                    <tr>
                        <td colspan="8" class="text-center py-4 text-muted">No recurring tasks found.</td>
                    </tr>
                <?php endif; ?>
            </tbody>
        </table>
        <div class="rt-count">Count: <?php echo count($rows); ?></div>
    </div>
</div>

<?php if ($canEdit): ?>
<script>
(function () {
    const storeUrl = window.appUrl('recurring-task/store.php');

    window.rtAction = function (action, id) {
        const fd = new FormData();
        fd.append('form_action', action);
        fd.append('recurring_task_id', id);
        fetch(storeUrl, {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: fd
        }).then(res => res.json()).then(data => {
            showToast(data.message || 'Something went wrong!', data.status === 'success' ? 'success' : 'error');
            if (data.status === 'success') setTimeout(() => window.location.reload(), 700);
        }).catch(() => showToast('Server error!', 'error'));
    };

    window.deleteRecurringTask = function (id) {
        if (confirm('Delete this recurring task? All tasks created by it will also be deleted.')) {
            rtAction('delete_recurring_task', id);
        }
    };
})();
</script>
<?php endif; ?>

<?php require_once __DIR__ . '/../../../../includes/footer.php'; ?>
