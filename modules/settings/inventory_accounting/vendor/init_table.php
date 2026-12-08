<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\inventory_accounting\vendor\init_table.php
require_once __DIR__ . '/../../../../config/db.php';

$sql = "CREATE TABLE IF NOT EXISTS inventory_vendors (
    id INT AUTO_INCREMENT PRIMARY KEY,
    organization_name VARCHAR(200) NOT NULL,
    primary_contact_title VARCHAR(20) NULL,
    primary_contact_name VARCHAR(150) NULL,
    primary_country_code VARCHAR(10) DEFAULT '+91',
    primary_mobile VARCHAR(30) NULL,
    email_personal VARCHAR(150) NULL,
    is_lab TINYINT(1) DEFAULT 0,
    is_active TINYINT(1) DEFAULT 1,
    special_instructions TEXT NULL,
    payment_terms VARCHAR(255) NULL,
    notes TEXT NULL,
    bank1_name VARCHAR(150) NULL,
    bank1_branch VARCHAR(150) NULL,
    bank1_account_no VARCHAR(100) NULL,
    bank1_ifsc VARCHAR(50) NULL,
    address_line1 VARCHAR(255) NULL,
    address_line2 VARCHAR(255) NULL,
    locality VARCHAR(150) NULL,
    city VARCHAR(100) NULL,
    pin_code VARCHAR(30) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_organization_name (organization_name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;";

if (mysqli_query($conn, $sql)) {
    echo "TABLE_OK\n";
} else {
    echo "ERROR: " . mysqli_error($conn) . "\n";
}

$chk = mysqli_query($conn, "SELECT COUNT(*) as c FROM inventory_vendors");
$cnt = mysqli_fetch_assoc($chk)['c'] ?? 0;
if ($cnt == 0) {
    $seed = [
        ['Purchase at Conference', null, null, null, null, 0, 1],
        ['Test trading', 'Mr.', '9865986598', '9865986598', 'Ahmedabad', 1, 1]
    ];
    $stmt = mysqli_prepare($conn, "INSERT INTO inventory_vendors (organization_name, primary_contact_title, primary_contact_name, primary_mobile, city, is_lab, is_active) VALUES (?, ?, ?, ?, ?, ?, ?)");
    foreach ($seed as $s) {
        mysqli_stmt_bind_param($stmt, "sssssii", $s[0], $s[1], $s[2], $s[3], $s[4], $s[5], $s[6]);
        mysqli_stmt_execute($stmt);
    }
    echo "SEEDED_OK\n";
} else {
    echo "ALREADY_SEEDED\n";
}
