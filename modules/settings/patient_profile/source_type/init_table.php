<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\patient_profile\source_type\init_table.php
require_once __DIR__ . '/../../../../config/db.php';

$sql = "CREATE TABLE IF NOT EXISTS patient_source_types (
    id INT AUTO_INCREMENT PRIMARY KEY,
    source_type_name VARCHAR(150) NOT NULL,
    is_active TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";

if (mysqli_query($conn, $sql)) {
    echo "TABLE_OK\n";
} else {
    echo "ERROR: " . mysqli_error($conn) . "\n";
}

$chk = mysqli_query($conn, "SELECT COUNT(*) as c FROM patient_source_types");
$cnt = mysqli_fetch_assoc($chk)['c'] ?? 0;
if ($cnt == 0) {
    $seed = [
        ['Google', 1],
        ['WhatsApp', 1],
        ['Email', 1],
        ['SMS', 1],
        ['Instagram', 1],
        ['Shared via Media', 1],
        ['Practo.com', 1],
        ['JustDial', 1],
        ['Pamphlets', 1],
        ['Camp', 1],
        ['Walk-in', 1],
        ['Word of Mouth', 1],
        ['ECHS', 1],
        ['Clinic Board', 1],
        ['CGHS', 1],
        ['Internet/online', 1],
        ['Friends and Relatives', 1],
        ['GrowUp AI', 1]
    ];
    $stmt = mysqli_prepare($conn, "INSERT INTO patient_source_types (source_type_name, is_active) VALUES (?, ?)");
    foreach ($seed as $s) {
        mysqli_stmt_bind_param($stmt, "si", $s[0], $s[1]);
        mysqli_stmt_execute($stmt);
    }
    echo "SEEDED_OK\n";
} else {
    echo "ALREADY_SEEDED\n";
}
