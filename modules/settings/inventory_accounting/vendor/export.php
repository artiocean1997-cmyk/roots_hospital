<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\inventory_accounting\vendor\export.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

$type = $_GET['type'] ?? 'excel';
$statusFilter = isset($_GET['status']) ? clean_input($conn, $_GET['status']) : 'Active';

$whereSql = "WHERE 1=1";
if ($statusFilter === 'Active') {
    $whereSql .= " AND is_active = 1";
} elseif ($statusFilter === 'Inactive') {
    $whereSql .= " AND is_active = 0";
}

$query = "SELECT * FROM inventory_vendors $whereSql ORDER BY id DESC";
$res = mysqli_query($conn, $query);

$filename = "Vendor_List_" . date('Ymd_His');

if ($type === 'excel') {
    header("Content-Type: application/vnd.ms-excel; charset=utf-8");
    header("Content-Disposition: attachment; filename=\"$filename.xls\"");
    header("Pragma: no-cache");
    header("Expires: 0");

    echo "<table border='1'>";
    echo "<thead>";
    echo "<tr style='background-color:#1a237e; color:#ffffff;'>";
    echo "<th>ID</th>";
    echo "<th>VENDOR ORGANIZATION NAME</th>";
    echo "<th>LAB</th>";
    echo "<th>ACTIVE</th>";
    echo "<th>TITLE</th>";
    echo "<th>PRIMARY CONTACT NAME</th>";
    echo "<th>CONTACT NO.</th>";
    echo "<th>EMAIL ID (PERSONAL)</th>";
    echo "</tr>";
    echo "</thead>";
    echo "<tbody>";

    if ($res && mysqli_num_rows($res) > 0) {
        while ($row = mysqli_fetch_assoc($res)) {
            $isLabText = ($row['is_lab'] == 1) ? 'Yes' : 'No';
            $isActiveText = ($row['is_active'] == 1) ? 'Yes' : 'No';
            $contact = !empty($row['primary_mobile']) ? ($row['primary_country_code'] . ' ' . $row['primary_mobile']) : '-';
            echo "<tr>";
            echo "<td>" . $row['id'] . "</td>";
            echo "<td>" . htmlspecialchars($row['organization_name'] ?? '') . "</td>";
            echo "<td>" . $isLabText . "</td>";
            echo "<td>" . $isActiveText . "</td>";
            echo "<td>" . htmlspecialchars($row['primary_contact_title'] ?? '') . "</td>";
            echo "<td>" . htmlspecialchars($row['primary_contact_name'] ?? '') . "</td>";
            echo "<td>" . htmlspecialchars($contact) . "</td>";
            echo "<td>" . htmlspecialchars($row['email_personal'] ?? '') . "</td>";
            echo "</tr>";
        }
    } else {
        echo "<tr><td colspan='8' style='text-align:center;'>No vendors found.</td></tr>";
    }

    echo "</tbody>";
    echo "</table>";
    exit;
}
