<?php
// C:\xampp\htdocs\roots_hospital\modules\admin\activity_log\index.php
require_once __DIR__ . '/../../../config/db.php';
require_once __DIR__ . '/../../../includes/pagination.php';
check_auth();

if (strtolower($_SESSION['user_role'] ?? '') !== 'admin') {
    set_flash('danger', 'Access denied! Only admin can view the activity log.');
    header('Location: ' . BASE_URL . '/dashboard');
    exit();
}
ensure_activity_logs_table($conn);

$pageTitle = 'Activity Log';
$pageUrl = BASE_URL . '/activity-log';

$isValidDate = fn($d) => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d);
$today = date('Y-m-d');
$fromDate = trim($_GET['from_date'] ?? $today);
$toDate = trim($_GET['to_date'] ?? $today);
if (!$isValidDate($fromDate)) $fromDate = $today;
if (!$isValidDate($toDate)) $toDate = $today;
if ($fromDate > $toDate) [$fromDate, $toDate] = [$toDate, $fromDate];

$filterUser = intval($_GET['user_id'] ?? 0);
$filterPatient = intval($_GET['patient_id'] ?? 0);
$search = trim($_GET['q'] ?? '');

$where = ["l.action IN ('login', 'logout', 'create', 'update', 'delete', 'status', 'excel', 'pdf', 'print')", "l.created_at BETWEEN '" . clean_input($conn, $fromDate) . " 00:00:00' AND '" . clean_input($conn, $toDate) . " 23:59:59'"];
if ($filterUser > 0) $where[] = "l.user_id = $filterUser";
if ($filterPatient > 0) $where[] = "l.patient_id = $filterPatient";
if ($search !== '') {
    $s = clean_input($conn, $search);
    $where[] = "(l.description LIKE '%$s%' OR l.user_name LIKE '%$s%' OR l.action_key LIKE '%$s%' OR l.url LIKE '%$s%')";
}
$whereSql = implode(' AND ', $where);

$summary = ['total' => 0, 'users' => 0];
$sumRes = mysqli_query($conn, "SELECT COUNT(*) AS total, COUNT(DISTINCT l.user_id) AS users FROM activity_logs l WHERE $whereSql");
if ($sumRes && ($row = mysqli_fetch_assoc($sumRes))) {
    $summary = ['total' => intval($row['total']), 'users' => intval($row['users'])];
}

$perPage = list_per_page(10);
$totalPages = max(1, (int) ceil($summary['total'] / $perPage));
$page = min($totalPages, max(1, intval($_GET['page'] ?? 1)));
$offset = ($page - 1) * $perPage;

$logs = [];
$res = mysqli_query($conn, "SELECT l.*, p.name AS patient_name
                            FROM activity_logs l
                            LEFT JOIN patients p ON p.id = l.patient_id
                            WHERE $whereSql
                            ORDER BY l.id DESC
                            LIMIT $offset, $perPage");
while ($res && ($row = mysqli_fetch_assoc($res))) {
    $logs[] = $row;
}

$users = [];
$uRes = mysqli_query($conn, "SELECT id, name, role FROM users ORDER BY name ASC");
while ($uRes && ($u = mysqli_fetch_assoc($uRes))) $users[] = $u;

$actionLabels = [
    'login' => 'Login', 'logout' => 'Logout', 'create' => 'Add', 'update' => 'Update', 'status' => 'Update',
    'delete' => 'Delete', 'excel' => 'Excel', 'pdf' => 'PDF', 'print' => 'Print',
];
$actionColors = [
    'login' => 'success', 'logout' => 'secondary', 'create' => 'primary', 'update' => 'info text-dark',
    'status' => 'info text-dark', 'delete' => 'danger', 'excel' => 'success', 'pdf' => 'warning text-dark', 'print' => 'dark',
];

$queryParams = array_filter([
    'from_date' => $fromDate, 'to_date' => $toDate, 'user_id' => $filterUser ?: '', 'patient_id' => $filterPatient ?: '', 'q' => $search,
], fn($v) => $v !== '');

require_once __DIR__ . '/../../../includes/header.php';
?>
<style>
    .al-filter-row { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 10px; }
    .al-filter-row .form-label { font-size: 0.72rem; color: #475569; margin-bottom: 2px; }
    .al-filter-row .form-control, .al-filter-row .form-select { min-width: 140px; }
    .al-stat { border: 1px solid #e2e8f0; border-radius: 8px; padding: 8px 16px; background: #fff; min-width: 140px; }
    .al-stat .num { font-size: 1.15rem; font-weight: 600; color: #0f172a; }
    .al-stat .lbl { font-size: 0.72rem; color: #64748b; text-transform: uppercase; }
    .al-table th { font-size: 0.72rem; font-weight: 600; color: #334155; white-space: nowrap; text-transform: uppercase; }
    .al-table td { font-size: 0.82rem; color: #334155; vertical-align: middle; }
    .al-table tr.al-failed td { background: #fef2f2; }
    .al-role { font-size: 0.7rem; color: #64748b; }
    .al-diff td, .al-diff th { font-size: 0.8rem; vertical-align: top; word-break: break-word; }
    .al-diff tr.changed td { background: #fffbeb; }
</style>

<div class="container-fluid py-3">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h5 class="mb-0 fw-semibold text-primary"><i class="fa-solid fa-clock-rotate-left me-2"></i>Activity Log</h5>
    </div>

    <form method="GET" action="<?php echo htmlspecialchars($pageUrl); ?>" class="al-filter-row mb-3">
        <div>
            <label class="form-label">From</label>
            <input type="date" name="from_date" class="form-control form-control-sm" value="<?php echo htmlspecialchars($fromDate); ?>">
        </div>
        <div>
            <label class="form-label">To</label>
            <input type="date" name="to_date" class="form-control form-control-sm" value="<?php echo htmlspecialchars($toDate); ?>">
        </div>
        <div>
            <label class="form-label">User</label>
            <select name="user_id" class="form-select form-select-sm">
                <option value="">All Users</option>
                <?php foreach ($users as $u): ?>
                    <option value="<?php echo intval($u['id']); ?>" <?php echo $filterUser === intval($u['id']) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($u['name'] . ' (' . $u['role'] . ')'); ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label class="form-label">Search</label>
            <input type="text" name="q" class="form-control form-control-sm" placeholder="Description, user..." value="<?php echo htmlspecialchars($search); ?>">
        </div>
        <?php if ($filterPatient > 0): ?>
            <input type="hidden" name="patient_id" value="<?php echo $filterPatient; ?>">
        <?php endif; ?>
        <div class="d-flex gap-2">
            <button type="submit" class="btn btn-primary btn-sm px-4">View</button>
            <a href="<?php echo htmlspecialchars($pageUrl); ?>" class="btn btn-secondary btn-sm px-4">Reset</a>
        </div>
    </form>

    <div class="d-flex flex-wrap gap-2 mb-3">
        <div class="al-stat"><div class="num"><?php echo number_format($summary['total']); ?></div><div class="lbl">Activities</div></div>
        <div class="al-stat"><div class="num"><?php echo number_format($summary['users']); ?></div><div class="lbl">Users</div></div>
        <?php if ($filterPatient > 0): ?>
            <div class="al-stat d-flex align-items-center gap-2">
                <div><div class="lbl">Patient filter</div><div>#<?php echo $filterPatient; ?></div></div>
                <a href="<?php echo htmlspecialchars($pageUrl . '?' . http_build_query(array_diff_key($queryParams, ['patient_id' => 1]))); ?>" class="btn btn-link btn-sm p-0" title="Clear"><i class="fa-solid fa-xmark"></i></a>
            </div>
        <?php endif; ?>
    </div>

    <div class="table-responsive border">
        <table class="table table-hover mb-0 al-table">
            <thead class="table-light">
                <tr>
                    <th>Date &amp; Time</th>
                    <th>User</th>
                    <th>Module</th>
                    <th>Action</th>
                    <th>Description</th>
                    <th>Status</th>
                    <th>IP</th>
                    <th style="width: 40px;"></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($logs)): ?>
                    <tr><td colspan="8" class="text-center text-muted py-4">No activity found for the selected filters.</td></tr>
                <?php endif; ?>
                <?php foreach ($logs as $log):
                    $detail = [
                        'when' => date('d M Y, h:i:s A', strtotime($log['created_at'])),
                        'user' => trim(($log['user_name'] ?? '') . ' (' . ($log['user_role'] ?? '') . ')'),
                        'module' => trim(($log['module_group'] ? $log['module_group'] . ' › ' : '') . $log['module']),
                        'action' => $actionLabels[$log['action']] ?? ucfirst($log['action']),
                        'action_key' => $log['action_key'],
                        'description' => $log['description'],
                        'status' => $log['status'],
                        'record_id' => $log['record_id'],
                        'method' => $log['method'],
                        'url' => $log['url'],
                        'ip' => activity_log_normalize_ip($log['ip_address'] ?? ''),
                        'agent' => $log['user_agent'],
                        'old' => $log['old_data'] ? json_decode($log['old_data'], true) : null,
                        'new' => $log['new_data'] ? json_decode($log['new_data'], true) : null,
                    ];
                ?>
                    <tr class="<?php echo $log['status'] === 'failed' ? 'al-failed' : ''; ?>">
                        <td class="text-nowrap"><?php echo date('d M Y', strtotime($log['created_at'])); ?><br><span class="text-muted small"><?php echo date('h:i:s A', strtotime($log['created_at'])); ?></span></td>
                        <td>
                            <?php if (!empty($log['user_id'])): ?>
                                <a href="<?php echo htmlspecialchars($pageUrl . '?' . http_build_query(array_merge($queryParams, ['user_id' => $log['user_id']]))); ?>" class="text-decoration-none text-dark fw-semibold"><?php echo htmlspecialchars($log['user_name'] ?: 'User #' . $log['user_id']); ?></a>
                            <?php else: ?>
                                <span class="text-muted">Unknown</span>
                            <?php endif; ?>
                            <div class="al-role"><?php echo htmlspecialchars(ucfirst($log['user_role'] ?? '')); ?></div>
                        </td>
                        <td>
                            <?php echo htmlspecialchars($log['module'] ?? ''); ?>
                            <?php if (!empty($log['module_group'])): ?><div class="al-role"><?php echo htmlspecialchars($log['module_group']); ?></div><?php endif; ?>
                        </td>
                        <td><span class="badge bg-<?php echo $actionColors[$log['action']] ?? 'secondary'; ?>"><?php echo htmlspecialchars($actionLabels[$log['action']] ?? ucfirst($log['action'])); ?></span></td>
                        <td>
                            <?php echo htmlspecialchars($log['description'] ?? ''); ?>
                            <?php if (!empty($log['patient_id'])): ?>
                                <div class="small">
                                    <a href="<?php echo BASE_URL; ?>/patients/view?id=<?php echo intval($log['patient_id']); ?>" class="text-decoration-none"><i class="fa-solid fa-user me-1"></i><?php echo htmlspecialchars($log['patient_name'] ?: 'Patient #' . $log['patient_id']); ?></a>
                                    <a href="<?php echo htmlspecialchars($pageUrl . '?' . http_build_query(array_merge($queryParams, ['patient_id' => $log['patient_id']]))); ?>" class="text-muted ms-2" title="All activity for this patient"><i class="fa-solid fa-filter"></i></a>
                                </div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <?php if ($log['status'] === 'failed'): ?>
                                <span class="badge bg-danger">Failed</span>
                            <?php else: ?>
                                <span class="badge bg-success-subtle text-success">Success</span>
                            <?php endif; ?>
                        </td>
                        <td class="small text-muted text-nowrap"><?php echo htmlspecialchars(activity_log_normalize_ip($log['ip_address'] ?? '')); ?></td>
                        <td class="text-center">
                            <button type="button" class="btn btn-sm btn-link p-0 al-detail-btn" title="Details" data-detail="<?php echo htmlspecialchars(json_encode($detail, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR), ENT_QUOTES, 'UTF-8'); ?>">
                                <i class="fa-solid fa-circle-info"></i>
                            </button>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <div class="mt-3">
        <?php render_pagination($summary['total'], $page, $perPage, $pageUrl, $queryParams); ?>
    </div>
</div>

<div class="modal fade" id="alDetailModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title fw-semibold">Activity Details</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="alDetailBody"></div>
        </div>
    </div>
</div>

<script>
    (function() {
        const esc = v => String(v ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        const show = v => (v !== null && typeof v === 'object') ? JSON.stringify(v) : (v ?? '');

        function dataTable(oldData, newData) {
            if (!oldData && !newData) return '<p class="text-muted small mb-0">No data captured.</p>';
            const keys = Array.from(new Set([...Object.keys(oldData || {}), ...Object.keys(newData || {})]));
            if (oldData && newData) {
                return '<table class="table table-sm table-bordered al-diff mb-0"><thead class="table-light"><tr><th>Field</th><th>Old</th><th>New</th></tr></thead><tbody>' +
                    keys.map(k => {
                        const o = show(oldData[k]), n = show(newData[k]);
                        return `<tr class="${String(o) !== String(n) ? 'changed' : ''}"><td class="fw-semibold">${esc(k)}</td><td>${esc(o)}</td><td>${esc(n)}</td></tr>`;
                    }).join('') + '</tbody></table>';
            }
            const data = oldData || newData;
            return `<table class="table table-sm table-bordered al-diff mb-0"><thead class="table-light"><tr><th>Field</th><th>${oldData ? 'Old Value (before)' : 'Value'}</th></tr></thead><tbody>` +
                keys.map(k => `<tr><td class="fw-semibold">${esc(k)}</td><td>${esc(show(data[k]))}</td></tr>`).join('') + '</tbody></table>';
        }

        document.querySelectorAll('.al-detail-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                const d = JSON.parse(btn.dataset.detail || '{}');
                const rows = [
                    ['When', d.when], ['User', d.user], ['Module', d.module], ['Action', d.action + (d.action_key ? ' (' + d.action_key + ')' : '')],
                    ['Description', d.description], ['Status', d.status], ['Record ID', d.record_id], ['Request', (d.method || '') + ' ' + (d.url || '')],
                    ['IP Address', d.ip], ['Browser', d.agent],
                ].filter(r => r[1] !== null && r[1] !== undefined && r[1] !== '');
                document.getElementById('alDetailBody').innerHTML =
                    '<table class="table table-sm mb-3 al-diff"><tbody>' + rows.map(r => `<tr><th style="width: 130px;">${esc(r[0])}</th><td>${esc(r[1])}</td></tr>`).join('') + '</tbody></table>' +
                    '<h6 class="fw-semibold small text-uppercase text-muted">Data</h6>' + dataTable(d.old, d.new);
                bootstrap.Modal.getOrCreateInstance(document.getElementById('alDetailModal')).show();
            });
        });
    })();
</script>

<?php require_once __DIR__ . '/../../../includes/footer.php'; ?>
