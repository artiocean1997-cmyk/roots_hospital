<?php
// C:\xampp\htdocs\roots_hospital\modules\admin\tasks\recurring_task\store.php
require_once __DIR__ . '/../../../../config/db.php';
check_admin_module_access('tasks', 'entry');
ensure_recurring_tasks_table($conn);

header('Content-Type: application/json');

function rt_fail($msg)
{
    echo json_encode(['status' => 'error', 'message' => $msg]);
    exit();
}

function rt_find($conn, $id)
{
    $res = $id > 0 ? mysqli_query($conn, "SELECT * FROM recurring_tasks WHERE id = $id LIMIT 1") : false;
    $row = $res ? mysqli_fetch_assoc($res) : null;
    if (!$row) {
        rt_fail('Recurring task not found!');
    }
    return $row;
}

function rt_save_and_regenerate($conn, $id, $sql)
{
    mysqli_begin_transaction($conn);
    if (!mysqli_query($conn, $sql)) {
        mysqli_rollback($conn);
        return false;
    }
    $count = recurring_task_regenerate_upcoming($conn, $id);
    if ($count === false) {
        mysqli_rollback($conn);
        return false;
    }
    mysqli_commit($conn);
    return $count;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    rt_fail('Invalid request method!');
}

$action = $_POST['form_action'] ?? '';
$rtId = intval($_POST['recurring_task_id'] ?? 0);
$currentUserId = intval($_SESSION['user_id'] ?? 0) ?: 'NULL';

if ($action === 'delete_recurring_task') {
    $old = rt_find($conn, $rtId);
    mysqli_begin_transaction($conn);
    $ok = mysqli_query($conn, "UPDATE recurring_tasks SET is_deleted = 1, updated_by = $currentUserId WHERE id = $rtId")
        && mysqli_query($conn, "DELETE FROM clinic_tasks WHERE recurring_task_id = $rtId");
    $removed = $ok ? mysqli_affected_rows($conn) : 0;
    if (!$ok) {
        mysqli_rollback($conn);
        rt_fail('Database error while deleting recurring task!');
    }
    mysqli_commit($conn);
    log_activity('delete', 'Recurring Task', "Deleted recurring task '{$old['task_name']}' and its $removed tasks", ['record_id' => $rtId, 'old_data' => $old]);
    echo json_encode(['status' => 'success', 'message' => "Recurring task deleted along with its $removed tasks!"]);
    exit();
}

if ($action === 'restore_recurring_task') {
    $old = rt_find($conn, $rtId);
    $count = rt_save_and_regenerate($conn, $rtId, "UPDATE recurring_tasks SET is_deleted = 0, updated_by = $currentUserId WHERE id = $rtId");
    if ($count === false) {
        rt_fail('Database error while restoring recurring task!');
    }
    log_activity('update', 'Recurring Task', "Restored recurring task '{$old['task_name']}' ($count upcoming tasks created)", ['record_id' => $rtId]);
    echo json_encode(['status' => 'success', 'message' => "Recurring task restored! $count upcoming tasks created."]);
    exit();
}

rt_fail('Action not recognized!');
