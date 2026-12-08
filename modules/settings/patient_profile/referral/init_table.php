<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\patient_profile\referral\init_table.php
require_once __DIR__ . '/../../../../config/db.php';

$sql = "CREATE TABLE IF NOT EXISTS patient_referrals (
    id INT AUTO_INCREMENT PRIMARY KEY,
    referral_name VARCHAR(150) NOT NULL,
    country_code VARCHAR(10) DEFAULT '+91',
    mobile VARCHAR(30) NULL,
    email VARCHAR(150) NULL,
    date_of_birth DATE NULL,
    anniversary_date DATE NULL,
    address_line1 VARCHAR(255) NULL,
    address_line2 VARCHAR(255) NULL,
    locality VARCHAR(150) NULL,
    city VARCHAR(100) NULL,
    zip_code VARCHAR(30) NULL,
    dnd_status TINYINT(1) DEFAULT 0,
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

$chk = mysqli_query($conn, "SELECT COUNT(*) as c FROM patient_referrals");
$cnt = mysqli_fetch_assoc($chk)['c'] ?? 0;
if ($cnt == 0) {
    $seed = [
        ['Dr. A. K. Sharma', '+91', '9876543210', 'sharma@example.com', 'Ahmedabad', 1],
        ['Smile Dental Care', '+91', '9898989898', 'smiledental@example.com', 'Surat', 1]
    ];
    $stmt = mysqli_prepare($conn, "INSERT INTO patient_referrals (referral_name, country_code, mobile, email, city, is_active) VALUES (?, ?, ?, ?, ?, ?)");
    foreach ($seed as $s) {
        mysqli_stmt_bind_param($stmt, "sssssi", $s[0], $s[1], $s[2], $s[3], $s[4], $s[5]);
        mysqli_stmt_execute($stmt);
    }
    echo "SEEDED_OK\n";
} else {
    echo "ALREADY_SEEDED\n";
}
