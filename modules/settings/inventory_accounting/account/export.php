<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\inventory_accounting\account\export.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

$accountTypeFilter = isset($_GET['account_type']) ? clean_input($conn, $_GET['account_type']) : 'All';
$statusFilter = isset($_GET['status']) ? clean_input($conn, $_GET['status']) : 'Active';

$whereSql = "WHERE 1=1";
if ($statusFilter === 'Active') {
    $whereSql .= " AND is_active = 1";
} elseif ($statusFilter === 'Inactive') {
    $whereSql .= " AND is_active = 0";
}

if (!empty($accountTypeFilter) && $accountTypeFilter !== 'All') {
    $whereSql .= " AND account_type = '$accountTypeFilter'";
}

$query = "SELECT * FROM accounts $whereSql ORDER BY id DESC";
$res = mysqli_query($conn, $query);

$filename = "Account_List_" . date('Y-m-d_H-i') . ".xls";
header("Content-Type: application/vnd.ms-excel; charset=utf-8");
header("Content-Disposition: attachment; filename=\"$filename\"");
header("Pragma: no-cache");
header("Expires: 0");

echo "<table border='1'>";
echo "<thead>
        <tr style='background-color:#4a5477; color:#fff;'>
            <th>ACCOUNT TYPE</th>
            <th>ACCOUNT</th>
            <th>ACCOUNT GROUP</th>
            <th>SEARCH WORDS</th>
            <th>ACTIVE</th>
            <th>DEFAULT</th>
            <th>NOTES</th>
        </tr>
      </thead>";
echo "<tbody>";

if ($res) {
    while ($row = mysqli_fetch_assoc($res)) {
        $activeText = ($row['is_active'] == 1) ? 'Yes' : 'No';
        $defaultText = ($row['is_default'] == 1) ? 'Yes' : 'No';
        echo "<tr>";
        echo "<td>" . htmlspecialchars($row['account_type']) . "</td>";
        echo "<td>" . htmlspecialchars($row['account_name']) . "</td>";
        echo "<td>" . htmlspecialchars($row['account_group']) . "</td>";
        echo "<td>" . htmlspecialchars($row['search_words'] ?? '') . "</td>";
        echo "<td>" . $activeText . "</td>";
        echo "<td>" . $defaultText . "</td>";
        echo "<td>" . htmlspecialchars($row['notes'] ?? '') . "</td>";
        echo "</tr>";
    }
}
echo "</tbody></table>";
exit;
