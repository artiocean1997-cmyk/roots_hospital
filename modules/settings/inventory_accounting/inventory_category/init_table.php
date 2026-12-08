<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\inventory_accounting\inventory_category\init_table.php
require_once __DIR__ . '/../../../../config/db.php';

$sql = "CREATE TABLE IF NOT EXISTS inventory_categories (
    id INT AUTO_INCREMENT PRIMARY KEY,
    category_name VARCHAR(150) NOT NULL,
    notes TEXT NULL,
    is_active TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";

if (mysqli_query($conn, $sql)) {
    echo "TABLE_OK\n";
} else {
    echo "ERROR: " . mysqli_error($conn) . "\n";
}

$chk = mysqli_query($conn, "SELECT COUNT(*) as c FROM inventory_categories");
$cnt = mysqli_fetch_assoc($chk)['c'] ?? 0;
if ($cnt == 0) {
    $seed = [
        ['Others', '', 1],
        ['Ortho Wires Lower', '', 1],
        ['Ortho Braces', '', 1],
        ['Ortho Wires Upper', '', 1],
        ['Disposables', '', 1],
        ['General', '', 1],
        ['Oral Surgery', '', 1],
        ['Prosthodontics', '', 1],
        ['Restorative', '', 1],
        ['Endodontics', '', 1]
    ];
    $stmt = mysqli_prepare($conn, "INSERT INTO inventory_categories (category_name, notes, is_active) VALUES (?, ?, ?)");
    foreach ($seed as $s) {
        mysqli_stmt_bind_param($stmt, "ssi", $s[0], $s[1], $s[2]);
        mysqli_stmt_execute($stmt);
    }
    echo "SEEDED_OK\n";
} else {
    echo "ALREADY_SEEDED\n";
}
