<?php
// Expects $conn. Shared by the Daily Activity report page and the dashboard.

$reportDate = trim($_GET['date'] ?? date('Y-m-d'));
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $reportDate)) {
    $reportDate = date('Y-m-d');
}
$doctorFilter = intval($_GET['doctor_id'] ?? 0);
$tabKeys = ['appointment', 'plan', 'done'];
$activeTab = in_array($_GET['tab'] ?? '', $tabKeys, true) ? $_GET['tab'] : 'appointment';

$clinicSettingRes = @mysqli_query($conn, "SELECT clinic_name, phone FROM clinic_settings LIMIT 1");
$clinicSetting = $clinicSettingRes ? mysqli_fetch_assoc($clinicSettingRes) : null;
$clinicTitle = !empty($clinicSetting['clinic_name']) ? $clinicSetting['clinic_name'] : 'Roots dental clinic';
$clinicPhone = trim($clinicSetting['phone'] ?? '');

$doctors = [];
$doctorNames = [];
$docRes = @mysqli_query($conn, "SELECT id, first_name, middle_name, surname, is_active, role FROM doctors ORDER BY first_name ASC");
if ($docRes) {
    while ($d = mysqli_fetch_assoc($docRes)) {
        $dName = preg_replace('/\s+/', ' ', trim(($d['first_name'] ?? '') . ' ' . ($d['middle_name'] ?? '') . ' ' . ($d['surname'] ?? '')));
        $doctorNames[intval($d['id'])] = $dName;
        if (intval($d['is_active']) === 1 && ($d['role'] ?? '') !== 'Staff') {
            $doctors[] = ['id' => intval($d['id']), 'name' => $dName];
        }
    }
}

$formatPatient = function (array $p): array {
    $title = trim($p['title'] ?? '');
    $baseName = preg_replace('/\s+/', ' ', trim(($p['name'] ?? '') . ' ' . ($p['middle_name'] ?? '') . ' ' . ($p['surname'] ?? '')));
    $titleBare = rtrim($title, '.');
    if ($titleBare !== '' && preg_match('/^' . preg_quote($titleBare, '/') . '\.?(\s|$)/i', $baseName)) {
        $title = '';
    }
    $fullName = trim($title . ' ' . $baseName);
    $code = trim($p['patient_code'] ?? '');
    return [
        'patient_id' => intval($p['patient_id']),
        'patient' => $fullName . ($code !== '' ? ' (' . $code . ')' : ''),
    ];
};

$dateEsc = clean_input($conn, $reportDate);
$appointments = [];
$planRows = [];
$doneRows = [];

$aptSql = "SELECT a.patient_id, a.doctor_id, a.start_time, a.end_time, a.purpose, a.status, a.chair_no,
                  p.title, p.name, p.middle_name, p.surname, p.patient_code
           FROM appointments a
           INNER JOIN patients p ON p.id = a.patient_id
           WHERE a.appointment_date = '$dateEsc'" . ($doctorFilter > 0 ? " AND a.doctor_id = $doctorFilter" : "") . "
           ORDER BY a.start_time ASC, a.id ASC";
$aRes = @mysqli_query($conn, $aptSql);
if ($aRes) {
    while ($a = mysqli_fetch_assoc($aRes)) {
        $appointments[] = $formatPatient($a) + [
            'start' => !empty($a['start_time']) ? date('g:i a', strtotime($a['start_time'])) : '-',
            'end' => !empty($a['end_time']) ? date('g:i a', strtotime($a['end_time'])) : '',
            'purpose' => trim($a['purpose'] ?? '') !== '' ? trim($a['purpose']) : '-',
            'doctor' => $doctorNames[intval($a['doctor_id'])] ?? '-',
            'status' => trim($a['status'] ?? '') !== '' ? trim($a['status']) : 'Scheduled',
        ];
    }
}

$vRes = @mysqli_query($conn, "SELECT pv.patient_id, pv.doctor_id, pv.treatment_plan, pv.treatment_done, pv.package_details, pv.created_at,
                                     p.title, p.name, p.middle_name, p.surname, p.patient_code
                              FROM patient_visits pv
                              INNER JOIN patients p ON p.id = pv.patient_id
                              WHERE pv.visit_date = '$dateEsc'
                              ORDER BY pv.created_at ASC, pv.id ASC");
if ($vRes) {
    while ($v = mysqli_fetch_assoc($vRes)) {
        $patientInfo = $formatPatient($v);
        $visitDocId = intval($v['doctor_id']);
        $visitTime = !empty($v['created_at']) ? date('g:i a', strtotime($v['created_at'])) : '-';

        $buildRow = function (array $item, float $amount, string $extra = '') use ($patientInfo, $visitDocId, $visitTime, $doctorFilter, $doctorNames) {
            if (empty($item['treatment_name'])) {
                return null;
            }
            $docId = intval(!empty($item['doctor_id']) ? $item['doctor_id'] : $visitDocId);
            if ($doctorFilter > 0 && $docId !== $doctorFilter) {
                return null;
            }
            return $patientInfo + [
                'time' => $visitTime,
                'treatment' => $item['treatment_name'],
                'extra' => $extra,
                'tooth' => trim((string) ($item['tooth'] ?? '')),
                'doctor' => $doctorNames[$docId] ?? '-',
                'amount' => $amount,
            ];
        };

        $plans = json_decode($v['treatment_plan'] ?? '[]', true);
        if (is_array($plans)) {
            foreach ($plans as $planBlock) {
                if (!is_array($planBlock)) {
                    continue;
                }
                $hasItems = isset($planBlock['items']) && is_array($planBlock['items']);
                $planName = $hasItems ? trim($planBlock['plan_name'] ?? '') : '';
                foreach ($hasItems ? $planBlock['items'] : [$planBlock] as $pItem) {
                    if (is_array($pItem) && ($row = $buildRow($pItem, floatval($pItem['total'] ?? $pItem['charges'] ?? 0), $planName))) {
                        $planRows[] = $row;
                    }
                }
            }
        }

        $dones = json_decode($v['treatment_done'] ?? '[]', true);
        if (is_array($dones)) {
            foreach ($dones as $dItem) {
                if (is_array($dItem) && ($row = $buildRow($dItem, floatval($dItem['total'] ?? $dItem['charges'] ?? 0)))) {
                    $doneRows[] = $row;
                }
            }
        }

        $packages = json_decode($v['package_details'] ?? '[]', true);
        if (is_array($packages)) {
            foreach ($packages as $pkg) {
                $pkgItems = (is_array($pkg) && isset($pkg['items']) && is_array($pkg['items'])) ? $pkg['items'] : [];
                $pkgName = is_array($pkg) ? trim($pkg['package_name'] ?? $pkg['name'] ?? 'Package') : 'Package';
                foreach ($pkgItems as $pkItem) {
                    if (is_array($pkItem) && ($row = $buildRow($pkItem, floatval($pkItem['total'] ?? $pkItem['price'] ?? 0), $pkgName))) {
                        $doneRows[] = $row;
                    }
                }
            }
        }
    }
}

$planTotal = array_sum(array_column($planRows, 'amount'));
$doneTotal = array_sum(array_column($doneRows, 'amount'));

$statusBadges = [
    'Scheduled' => 'bg-primary-subtle text-primary',
    'Confirmed' => 'bg-info-subtle text-info',
    'In-Progress' => 'bg-warning-subtle text-warning',
    'Completed' => 'bg-success-subtle text-success',
    'Cancelled' => 'bg-danger-subtle text-danger',
    'No-Show' => 'bg-secondary-subtle text-secondary',
];
$tabLabels = ['appointment' => 'Appointment', 'plan' => 'Treatment Plan', 'done' => 'Treatment Done'];
