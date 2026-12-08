<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\practice_growth\rate_card\export.php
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

$query = "SELECT name, value, status FROM rate_cards $whereSql ORDER BY id DESC";
$res = mysqli_query($conn, $query);

if ($type === 'excel') {
    header("Content-Type: application/vnd.ms-excel; charset=utf-8");
    header("Content-Disposition: attachment; filename=Rate_Card_List_" . date('Y-m-d') . ".xls");
    header("Pragma: no-cache");
    header("Expires: 0");

    echo "<table border='1'>";
    echo "<thead><tr><th>NAME</th><th>VALUE (%)</th><th>STATUS</th></tr></thead>";
    echo "<tbody>";
    if ($res && mysqli_num_rows($res) > 0) {
        while ($row = mysqli_fetch_assoc($res)) {
            echo "<tr>";
            echo "<td>" . htmlspecialchars($row['name']) . "</td>";
            echo "<td>" . number_format($row['value'], 2) . "%</td>";
            echo "<td>" . htmlspecialchars($row['status']) . "</td>";
            echo "</tr>";
        }
    } else {
        echo "<tr><td colspan='3'>No records found</td></tr>";
    }
    echo "</tbody></table>";
    exit();
}
