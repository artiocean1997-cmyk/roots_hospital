<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\inventory_accounting\inventory_item\init_table.php
require_once __DIR__ . '/../../../../config/db.php';

$sql = "CREATE TABLE IF NOT EXISTS inventory_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    item_name VARCHAR(200) NOT NULL,
    category_id INT NULL,
    preferred_brands VARCHAR(255) NULL,
    uom_code VARCHAR(50) NULL,
    uom_description VARCHAR(150) NULL,
    stock_count INT NOT NULL DEFAULT 0,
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

$colRes = mysqli_query($conn, "SHOW COLUMNS FROM inventory_items LIKE 'stock_count'");
if ($colRes && mysqli_num_rows($colRes) === 0) {
    mysqli_query($conn, "ALTER TABLE inventory_items ADD COLUMN stock_count INT NOT NULL DEFAULT 0 AFTER uom_description");
    echo "STOCK_COUNT_ADDED\n";
}

// Get a category id if exists
$catRes = mysqli_query($conn, "SELECT id FROM inventory_categories LIMIT 1");
$firstCatId = ($catRes && mysqli_num_rows($catRes) > 0) ? intval(mysqli_fetch_assoc($catRes)['id']) : null;

$chk = mysqli_query($conn, "SELECT COUNT(*) as c FROM inventory_items");
$cnt = mysqli_fetch_assoc($chk)['c'] ?? 0;
if ($cnt == 0) {
    $seed = [
        ['Test', $firstCatId, '', 'Carton', '', '', 1]
    ];
    $stmt = mysqli_prepare($conn, "INSERT INTO inventory_items (item_name, category_id, preferred_brands, uom_code, uom_description, notes, is_active) VALUES (?, ?, ?, ?, ?, ?, ?)");
    foreach ($seed as $s) {
        mysqli_stmt_bind_param($stmt, "sissssi", $s[0], $s[1], $s[2], $s[3], $s[4], $s[5], $s[6]);
        mysqli_stmt_execute($stmt);
    }
    echo "SEEDED_OK\n";
} else {
    echo "ALREADY_SEEDED\n";
}
