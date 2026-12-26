<?php
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/config/helper.php';

$messages = [];

// 1. patients: created_by, updated_by, created_at, updated_at
$pCols = [];
$r = mysqli_query($conn, "SHOW COLUMNS FROM patients");
while ($row = mysqli_fetch_assoc($r)) $pCols[] = $row['Field'];
$pAdds = [];
if (!in_array('created_by', $pCols)) $pAdds[] = "ADD COLUMN created_by INT NULL";
if (!in_array('updated_by', $pCols)) $pAdds[] = "ADD COLUMN updated_by INT NULL";
if (!in_array('created_at', $pCols)) $pAdds[] = "ADD COLUMN created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP";
if (!in_array('updated_at', $pCols)) $pAdds[] = "ADD COLUMN updated_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP";
if ($pAdds) {
    mysqli_query($conn, "ALTER TABLE patients " . implode(', ', $pAdds));
    $messages[] = "patients: added " . implode(', ', $pAdds);
}

// 2. patients: drop unique_patient_phone if exists
$idxRes = mysqli_query($conn, "SHOW INDEX FROM patients WHERE Column_name = 'phone' AND Non_unique = 0");
if ($idxRes) {
    while ($row = mysqli_fetch_assoc($idxRes)) {
        if ($row['Key_name'] !== 'PRIMARY') {
            mysqli_query($conn, "ALTER TABLE patients DROP INDEX `{$row['Key_name']}`");
            $messages[] = "patients: dropped unique index {$row['Key_name']}";
        }
    }
}

// 3. users: username
$uCols = [];
$r = mysqli_query($conn, "SHOW COLUMNS FROM users");
while ($row = mysqli_fetch_assoc($r)) $uCols[] = $row['Field'];
if (!in_array('username', $uCols)) {
    mysqli_query($conn, "ALTER TABLE users ADD COLUMN username VARCHAR(100) NULL DEFAULT NULL AFTER name, ADD UNIQUE KEY unique_username (username)");
    $messages[] = "users: added username column";
}

// 4. doctors: color
$dCols = [];
$r = mysqli_query($conn, "SHOW COLUMNS FROM doctors");
while ($row = mysqli_fetch_assoc($r)) $dCols[] = $row['Field'];
if (!in_array('color', $dCols)) {
    mysqli_query($conn, "ALTER TABLE doctors ADD COLUMN color VARCHAR(20) NULL DEFAULT '#09094E'");
    $messages[] = "doctors: added color column";
}

// 5. appointments: drop legacy FK appointments_ibfk_2 (doctor_id -> users.id)
$fkRes = mysqli_query($conn, "SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'appointments' AND CONSTRAINT_NAME = 'appointments_ibfk_2' AND CONSTRAINT_TYPE = 'FOREIGN KEY'");
if ($fkRes && mysqli_num_rows($fkRes) > 0) {
    mysqli_query($conn, "ALTER TABLE appointments DROP FOREIGN KEY `appointments_ibfk_2`");
    $messages[] = "appointments: dropped foreign key appointments_ibfk_2";
}

// 6. invoices: drop legacy FK invoices_ibfk_2 (doctor_id -> users.id)
$invFkRes = mysqli_query($conn, "SELECT CONSTRAINT_NAME FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'invoices' AND CONSTRAINT_NAME = 'invoices_ibfk_2' AND CONSTRAINT_TYPE = 'FOREIGN KEY'");
if ($invFkRes && mysqli_num_rows($invFkRes) > 0) {
    mysqli_query($conn, "ALTER TABLE invoices DROP FOREIGN KEY `invoices_ibfk_2`");
    $messages[] = "invoices: dropped foreign key invoices_ibfk_2";
}

// 7. invoices: payment_status Unpaid -> Pending
$psRes = mysqli_query($conn, "SHOW COLUMNS FROM invoices LIKE 'payment_status'");
$psRow = $psRes ? mysqli_fetch_assoc($psRes) : null;
if ($psRow && strpos($psRow['Type'], "'Pending'") === false) {
    mysqli_query($conn, "ALTER TABLE invoices MODIFY payment_status ENUM('Unpaid','Pending','Partially Paid','Paid') DEFAULT 'Pending'");
    mysqli_query($conn, "UPDATE invoices SET payment_status = 'Pending' WHERE payment_status = 'Unpaid'");
    mysqli_query($conn, "ALTER TABLE invoices MODIFY payment_status ENUM('Pending','Partially Paid','Paid') DEFAULT 'Pending'");
    $messages[] = "invoices: payment_status now uses Pending instead of Unpaid";
}

// 8. inventory_items: stock_count
$iiTbl = mysqli_query($conn, "SHOW TABLES LIKE 'inventory_items'");
if ($iiTbl && mysqli_num_rows($iiTbl) > 0) {
    $scRes = mysqli_query($conn, "SHOW COLUMNS FROM inventory_items LIKE 'stock_count'");
    if ($scRes && mysqli_num_rows($scRes) === 0) {
        mysqli_query($conn, "ALTER TABLE inventory_items ADD COLUMN stock_count INT NOT NULL DEFAULT 0 AFTER uom_description");
        $messages[] = "inventory_items: added stock_count column";
    }
    $rlRes = mysqli_query($conn, "SHOW COLUMNS FROM inventory_items LIKE 'reorder_qty'");
    if ($rlRes && mysqli_num_rows($rlRes) === 0) {
        ensure_inventory_item_reorder_columns($conn);
        $messages[] = "inventory_items: added reorder_level and reorder_qty columns";
    }
}

// 9. activity_logs table
$alTbl = mysqli_query($conn, "SHOW TABLES LIKE 'activity_logs'");
if ($alTbl && mysqli_num_rows($alTbl) === 0) {
    ensure_activity_logs_table($conn);
    $messages[] = "activity_logs: created table";
}

// 10. calendar_notes table (Task > Show on Calendar)
$cnTbl = mysqli_query($conn, "SHOW TABLES LIKE 'calendar_notes'");
if ($cnTbl && mysqli_num_rows($cnTbl) === 0) {
    ensure_calendar_notes_table($conn);
    $messages[] = "calendar_notes: created table";
}

// 11. recurring_tasks table + clinic_tasks.recurring_task_id (Task > Recurring Tasks)
$rtTbl = mysqli_query($conn, "SHOW TABLES LIKE 'recurring_tasks'");
$rtCol = mysqli_query($conn, "SHOW COLUMNS FROM clinic_tasks LIKE 'recurring_task_id'");
$rtDelCol = ($rtTbl && mysqli_num_rows($rtTbl) > 0) ? mysqli_query($conn, "SHOW COLUMNS FROM recurring_tasks LIKE 'is_deleted'") : false;
if (($rtTbl && mysqli_num_rows($rtTbl) === 0) || ($rtCol && mysqli_num_rows($rtCol) === 0) || ($rtDelCol && mysqli_num_rows($rtDelCol) === 0)) {
    ensure_recurring_tasks_table($conn);
    $messages[] = "recurring_tasks: created/updated table (is_deleted, updated_by, updated_at) and clinic_tasks.recurring_task_id column";
}

// 12. Tasks permission: Entry/Edit now editable on the Tasks row (copied once from Appointment)
$tmRes = mysqli_query($conn, "SHOW TABLES LIKE 'app_migrations'");
$tmDone = $tmRes && mysqli_num_rows($tmRes) > 0
    && ($tmRow = mysqli_query($conn, "SELECT 1 FROM app_migrations WHERE name = 'task_permissions_from_appointment'")) && mysqli_num_rows($tmRow) > 0;
if (!$tmDone) {
    ensure_task_permissions_migrated($conn);
    $messages[] = "user_permissions: Tasks Entry/Edit copied from Appointment permission";
}

echo $messages ? implode("\n", $messages) : "Database is already up to date.";
