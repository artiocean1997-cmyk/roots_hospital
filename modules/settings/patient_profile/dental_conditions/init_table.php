<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\patient_profile\dental_conditions\init_table.php
require_once __DIR__ . '/../../../../config/db.php';

$sql = "CREATE TABLE IF NOT EXISTS patient_dental_conditions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(191) NOT NULL,
    sort_order INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";

if (mysqli_query($conn, $sql)) {
    echo "TABLE_OK\n";
} else {
    echo "ERROR: " . mysqli_error($conn) . "\n";
}

$chk = mysqli_query($conn, "SELECT COUNT(*) as c FROM patient_dental_conditions");
$cnt = mysqli_fetch_assoc($chk)['c'] ?? 0;
if ($cnt == 0) {
    $seed = [
        'Bleeding Gums',
        'Sensitivity',
        'Bad Breath',
        'Cavity',
        'Toothache',
        'Loose Teeth',
        'Dry Mouth',
        'Clicking Jaw',
        'Discolored Teeth',
        'Broken Tooth'
    ];
    $stmt = mysqli_prepare($conn, "INSERT INTO patient_dental_conditions (name, sort_order) VALUES (?, ?)");
    $order = 1;
    foreach ($seed as $name) {
        mysqli_stmt_bind_param($stmt, "si", $name, $order);
        mysqli_stmt_execute($stmt);
        $order++;
    }
    echo "SEEDED_OK\n";
} else {
    echo "ALREADY_SEEDED\n";
}
