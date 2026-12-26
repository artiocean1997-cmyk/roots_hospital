<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\inventory_accounting\inventory_item\export.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

$type = $_GET['type'] ?? 'excel';
$statusFilter = isset($_GET['status']) ? clean_input($conn, $_GET['status']) : 'Active';
$categoryFilter = isset($_GET['category']) ? clean_input($conn, $_GET['category']) : '';

$whereSql = "WHERE 1=1";
if ($statusFilter === 'Active') {
    $whereSql .= " AND i.is_active = 1";
} elseif ($statusFilter === 'Inactive') {
    $whereSql .= " AND i.is_active = 0";
}

if (!empty($categoryFilter)) {
    $whereSql .= " AND i.category_id = '" . intval($categoryFilter) . "'";
}

$query = "SELECT i.*, c.category_name 
          FROM inventory_items i 
          LEFT JOIN inventory_categories c ON i.category_id = c.id 
          $whereSql 
          ORDER BY i.id DESC";
$res = mysqli_query($conn, $query);

$filename = "Inventory_Item_List_" . date('Ymd_His');

if ($type === 'excel') {
    header("Content-Type: application/vnd.ms-excel; charset=utf-8");
    header("Content-Disposition: attachment; filename=\"$filename.xls\"");
    header("Pragma: no-cache");
    header("Expires: 0");

    echo "<table border='1'>";
    echo "<thead>";
    echo "<tr style='background-color:#1a237e; color:#ffffff;'>";
    echo "<th>ID</th>";
    echo "<th>INVENTORY ITEM</th>";
    echo "<th>CATEGORY</th>";
    echo "<th>PREFERRED BRANDS</th>";
    echo "<th>HSNCODE</th>";
    echo "<th>TAX RATE</th>";
    echo "<th>UNIT OF MEASURE CODE</th>";
    echo "<th>UNIT OF MEASURE DESCRIPTION</th>";
    echo "<th>STOCK COUNT</th>";
    echo "<th>NOTES</th>";
    echo "<th>ACTIVE</th>";
    echo "</tr>";
    echo "</thead>";
    echo "<tbody>";

    if ($res && mysqli_num_rows($res) > 0) {
        while ($row = mysqli_fetch_assoc($res)) {
            $activeText = ($row['is_active'] == 1) ? 'Yes' : 'No';
            echo "<tr>";
            echo "<td>" . $row['id'] . "</td>";
            echo "<td>" . htmlspecialchars($row['item_name'] ?? '') . "</td>";
            echo "<td>" . htmlspecialchars($row['category_name'] ?? '-') . "</td>";
            echo "<td>" . htmlspecialchars($row['preferred_brands'] ?? '') . "</td>";
            echo "<td>" . htmlspecialchars($row['hsn_code'] ?? '') . "</td>";
            echo "<td>" . number_format($row['tax_rate'] ?? 0, 2) . "</td>";
            echo "<td>" . htmlspecialchars($row['uom_code'] ?? '') . "</td>";
            echo "<td>" . htmlspecialchars($row['uom_description'] ?? '') . "</td>";
            echo "<td>" . intval($row['stock_count'] ?? 0) . "</td>";
            echo "<td>" . htmlspecialchars($row['notes'] ?? '') . "</td>";
            echo "<td>" . $activeText . "</td>";
            echo "</tr>";
        }
    } else {
        echo "<tr><td colspan='11' style='text-align:center;'>No inventory items found.</td></tr>";
    }

    echo "</tbody>";
    echo "</table>";
    exit;
}
