<?php
require_once __DIR__ . '/config/db.php';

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

echo $messages ? implode("\n", $messages) : "Database is already up to date.";
