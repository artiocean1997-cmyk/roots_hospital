<?php
// C:\xampp\htdocs\roots_hospital\modules\admin\team\doctor_unavailability\export.php
require_once __DIR__ . '/../../../../config/db.php';
check_admin_module_access('team', 'view');
ensure_doctor_unavailability_table($conn);
require_once __DIR__ . '/query.php';

$rows = du_fetch_rows($conn, du_list_filters());

$filename = 'Doctor_Unavailability_' . date('Ymd_His') . '.csv';
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Pragma: no-cache');
header('Expires: 0');

$output = fopen('php://output', 'w');
fputs($output, "\xEF\xBB\xBF");
fputcsv($output, ['SR NO', 'DOCTOR', 'ABSENT FROM', 'UP TO', 'REASON', 'STATUS']);

$sr = 1;
foreach ($rows as $item) {
    fputcsv($output, [
        $sr++,
        $item['doctor_name'] ?: 'Deleted Doctor',
        du_format_datetime($item['from_datetime']),
        du_format_datetime($item['to_datetime']),
        $item['reason'],
        $item['status'],
    ]);
}

fputcsv($output, ['Total Count', count($rows), '', '', '', '']);
fclose($output);
exit();
