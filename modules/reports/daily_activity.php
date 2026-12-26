<?php
require_once __DIR__ . '/../../config/db.php';
check_report_access('summary');

$pageTitle = 'Daily Activity Details';

require __DIR__ . '/daily_activity_data.php';

if (($_GET['export'] ?? '') === 'excel') {
    $fileLabels = ['appointment' => 'Appointments', 'plan' => 'Treatment_Plan', 'done' => 'Treatment_Done'];
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="Daily_' . $fileLabels[$activeTab] . '_' . date('Ymd', strtotime($reportDate)) . '.csv"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $output = fopen('php://output', 'w');
    fputs($output, "\xEF\xBB\xBF");
    if ($activeTab === 'appointment') {
        fputcsv($output, ['#', 'PATIENT', 'TIME', 'PURPOSE', 'DOCTOR', 'STATUS']);
        foreach ($appointments as $i => $r) {
            fputcsv($output, [$i + 1, $r['patient'], $r['start'] . ($r['end'] !== '' ? ' - ' . $r['end'] : ''), $r['purpose'], $r['doctor'], $r['status']]);
        }
        fputcsv($output, ['Total : ' . count($appointments), '', '', '', '', '']);
    } else {
        $rows = $activeTab === 'plan' ? $planRows : $doneRows;
        fputcsv($output, ['#', 'PATIENT', 'TIME', 'TREATMENT', 'TOOTH', 'DOCTOR', 'AMOUNT']);
        foreach ($rows as $i => $r) {
            fputcsv($output, [$i + 1, $r['patient'], $r['time'], $r['treatment'] . ($r['extra'] !== '' ? ' (' . $r['extra'] . ')' : ''), $r['tooth'], $r['doctor'], number_format($r['amount'], 2, '.', '')]);
        }
        fputcsv($output, ['Total : ' . count($rows), '', '', '', '', '', number_format($activeTab === 'plan' ? $planTotal : $doneTotal, 2, '.', '')]);
    }
    fclose($output);
    exit();
}

require_once __DIR__ . '/../../includes/header.php';

$daResetUrl = BASE_URL . '/daily-activity';
require __DIR__ . '/daily_activity_view.php';

require_once __DIR__ . '/../../includes/footer.php';
