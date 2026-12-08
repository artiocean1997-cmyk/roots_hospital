<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\patient_profile\source\init_table.php
require_once __DIR__ . '/../../../../config/db.php';

$sql = "CREATE TABLE IF NOT EXISTS patient_sources (
    id INT AUTO_INCREMENT PRIMARY KEY,
    source_name VARCHAR(150) NOT NULL,
    valid_from DATE NULL,
    valid_to DATE NULL,
    is_active TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";

if (mysqli_query($conn, $sql)) {
    echo "TABLE_OK\n";
} else {
    echo "ERROR: " . mysqli_error($conn) . "\n";
}

$chk = mysqli_query($conn, "SELECT COUNT(*) as c FROM patient_sources");
$cnt = mysqli_fetch_assoc($chk)['c'] ?? 0;
if ($cnt == 0) {
    $seed = [
        ['Test', null, null, 1],
        ['Walk-in', null, null, 1],
        ['Google Search', null, null, 1],
        ['Social Media', null, null, 1],
        ['Friend / Family Referral', null, null, 1]
    ];
    $stmt = mysqli_prepare($conn, "INSERT INTO patient_sources (source_name, valid_from, valid_to, is_active) VALUES (?, ?, ?, ?)");
    foreach ($seed as $s) {
        mysqli_stmt_bind_param($stmt, "sssi", $s[0], $s[1], $s[2], $s[3]);
        mysqli_stmt_execute($stmt);
    }
    echo "SEEDED_OK\n";
} else {
    echo "ALREADY_SEEDED\n";
}
