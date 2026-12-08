<?php
require_once __DIR__ . '/../../../../config/database.php';
require_once __DIR__ . '/../../../../includes/functions.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: " . BASE_URL . "/login.php");
    exit;
}

$status = isset($_GET['status']) ? trim($_GET['status']) : 'Active';

$whereClause = "WHERE 1=1";
$params = [];
$types = "";

if ($status === 'Active') {
    $whereClause .= " AND p.is_active = 1";
} elseif ($status === 'Inactive') {
    $whereClause .= " AND p.is_active = 0";
}

$sql = "SELECT p.*, t.name AS treatment_name 
        FROM packages p 
        LEFT JOIN treatments t ON p.treatment_id = t.id 
        $whereClause 
        ORDER BY p.id DESC";

$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();

$filename = "packages_export_" . date('Y-m-d_H-i-s') . ".xls";

header("Content-Type: application/vnd.ms-excel; charset=UTF-8");
header("Content-Disposition: attachment; filename=\"$filename\"");
header("Pragma: no-cache");
header("Expires: 0");

echo "\xEF\xBB\xBF"; // UTF-8 BOM
?>
<table border="1">
    <thead>
        <tr style="background-color: #0b2265; color: #ffffff;">
            <th>#</th>
            <th>Package Name</th>
            <th>Treatment</th>
            <th>Charges (INR)</th>
            <th>Notes</th>
            <th>Status</th>
            <th>Created At</th>
        </tr>
    </thead>
    <tbody>
        <?php 
        $sr = 1;
        while ($row = $result->fetch_assoc()): 
        ?>
        <tr>
            <td><?php echo $sr++; ?></td>
            <td><?php echo htmlspecialchars($row['package_name'] ?? ''); ?></td>
            <td><?php echo htmlspecialchars($row['treatment_name'] ?? 'N/A'); ?></td>
            <td><?php echo number_format((float)($row['charges'] ?? 0), 2); ?></td>
            <td><?php echo htmlspecialchars($row['notes'] ?? ''); ?></td>
            <td><?php echo ($row['is_active'] == 1) ? 'Active' : 'Inactive'; ?></td>
            <td><?php echo !empty($row['created_at']) ? date('d-m-Y H:i', strtotime($row['created_at'])) : ''; ?></td>
        </tr>
        <?php endwhile; ?>
    </tbody>
</table>
<?php
exit;
