<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\payment_mode\cash\export.php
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

$query = "SELECT * FROM cash_accounts $whereSql ORDER BY id DESC";
$res = mysqli_query($conn, $query);

$filename = "Cash_Accounts_List_" . date('Ymd_His');

if ($type === 'excel') {
    header("Content-Type: application/vnd.ms-excel; charset=utf-8");
    header("Content-Disposition: attachment; filename=\"$filename.xls\"");
    header("Pragma: no-cache");
    header("Expires: 0");

    echo "<table border='1'>";
    echo "<thead>";
    echo "<tr style='background-color:#1a237e; color:#ffffff;'>";
    echo "<th>ID</th>";
    echo "<th>ACCOUNT TYPE</th>";
    echo "<th>ACCOUNT</th>";
    echo "<th>SEARCH WORDS</th>";
    echo "<th>ACTIVE</th>";
    echo "<th>DEFAULT</th>";
    echo "<th>NOTES</th>";
    echo "</tr>";
    echo "</thead>";
    echo "<tbody>";

    if ($res && mysqli_num_rows($res) > 0) {
        while ($row = mysqli_fetch_assoc($res)) {
            $activeText = ($row['is_active'] == 1) ? 'Yes' : 'No';
            $defaultText = ($row['is_default'] == 1) ? 'Yes' : 'No';
            echo "<tr>";
            echo "<td>" . $row['id'] . "</td>";
            echo "<td>" . htmlspecialchars($row['account_type'] ?? 'Assets') . "</td>";
            echo "<td>" . htmlspecialchars($row['account_name'] ?? '') . "</td>";
            echo "<td>" . htmlspecialchars($row['search_words'] ?? '') . "</td>";
            echo "<td>" . $activeText . "</td>";
            echo "<td>" . $defaultText . "</td>";
            echo "<td>" . htmlspecialchars($row['notes'] ?? '') . "</td>";
            echo "</tr>";
        }
    } else {
        echo "<tr><td colspan='7' style='text-align:center;'>No cash accounts found.</td></tr>";
    }
    echo "</tbody></table>";
    exit;
}
