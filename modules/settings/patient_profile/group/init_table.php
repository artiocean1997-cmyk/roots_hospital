<?php
require_once __DIR__ . '/../../../../config/db.php';

$sql = "CREATE TABLE IF NOT EXISTS patient_groups (
    id INT AUTO_INCREMENT PRIMARY KEY,
    group_name VARCHAR(150) NOT NULL,
    discount DECIMAL(5,2) DEFAULT 0.00,
    color VARCHAR(20) DEFAULT '#FF0000',
    is_active TINYINT(1) DEFAULT 1,
    notes TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";

if (mysqli_query($conn, $sql)) {
    echo "TABLE_OK\n";
} else {
    echo "ERROR: " . mysqli_error($conn) . "\n";
}

$chk = mysqli_query($conn, "SELECT COUNT(*) as c FROM patient_groups");
$cnt = mysqli_fetch_assoc($chk)['c'] ?? 0;
if ($cnt == 0) {
    $seed = [
        ['None', 0.00, '#000000', 1, ''],
        ['Doctor', 0.00, '#000000', 1, ''],
        ['VIP', 0.00, '#FF0000', 1, ''],
        ['Family', 0.00, '#000000', 1, ''],
        ['Prospect', 0.00, '#000000', 1, ''],
        ['Prospect - Inactive', 0.00, '#000000', 1, ''],
        ['Friends', 0.00, '#000000', 1, '']
    ];
    $stmt = mysqli_prepare($conn, "INSERT INTO patient_groups (group_name, discount, color, is_active, notes) VALUES (?, ?, ?, ?, ?)");
    foreach ($seed as $s) {
        mysqli_stmt_bind_param($stmt, 'sdsis', $s[0], $s[1], $s[2], $s[3], $s[4]);
        mysqli_stmt_execute($stmt);
    }
    echo "SEEDED_OK\n";
} else {
    echo "ALREADY_SEEDED\n";
}
