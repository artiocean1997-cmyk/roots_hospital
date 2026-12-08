<?php
// C:\xampp\htdocs\roots_hospital\modules\settings\emr\_simple_master\export_template.php
require_once __DIR__ . '/../../../../config/db.php';
check_auth();

$table = $masterConfig['table'];
$title = $masterConfig['title'];
$fieldLabel = $masterConfig['field_label'] ?? 'NAME';

$statusFilter = isset($_GET['status']) ? clean_input($conn, $_GET['status']) : 'Active';
$search = isset($_GET['search']) ? clean_input($conn, $_GET['search']) : '';

$whereSql = "WHERE 1=1";
if ($statusFilter === 'Active') {
    $whereSql .= " AND is_active = 1";
} elseif ($statusFilter === 'Inactive') {
    $whereSql .= " AND is_active = 0";
}
if (!empty($search)) {
    $whereSql .= " AND name LIKE '%$search%'";
}

$res = mysqli_query($conn, "SELECT * FROM `$table` $whereSql ORDER BY sort_order ASC, id DESC");
$rows = [];
if ($res) {
    while ($r = mysqli_fetch_assoc($res)) {
        $rows[] = $r;
    }
}

$filename = str_replace(' ', '_', $title) . "_" . date('Ymd_His') . ".csv";
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Pragma: no-cache');
header('Expires: 0');

$output = fopen('php://output', 'w');
fputs($output, "\xEF\xBB\xBF");
fputcsv($output, ['SR NO', strtoupper($fieldLabel), 'ACTIVE']);

$sr = 1;
foreach ($rows as $row) {
    fputcsv($output, [
        $sr++,
        $row['name'] ?? '',
        !empty($row['is_active']) ? 'Yes' : 'No'
    ]);
}
fputcsv($output, ['Total Count', count($rows), '']);
fclose($output);
exit();
