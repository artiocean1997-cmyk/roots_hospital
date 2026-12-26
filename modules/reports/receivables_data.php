<?php
// Expects $conn. Shared by the Patient Receivables report and the dashboard Payment Due tab.

// Balance per patient: positive = patient owes the clinic, negative = advance (paid more than billed).
$balances = [];
$bRes = @mysqli_query($conn, "SELECT patient_id,
                                     COALESCE(SUM(CASE WHEN due_amount > 0 THEN due_amount ELSE 0 END), 0) AS due,
                                     COALESCE(SUM(CASE WHEN paid_amount > total_amount THEN paid_amount - total_amount ELSE 0 END), 0) AS advance
                              FROM invoices GROUP BY patient_id");
if ($bRes) {
    while ($b = mysqli_fetch_assoc($bRes)) {
        $balances[intval($b['patient_id'])] = floatval($b['due']) - floatval($b['advance']);
    }
}

// Completed treatments not yet billed are also receivable.
$vRes = @mysqli_query($conn, "SELECT patient_id, treatment_done, package_details FROM patient_visits");
if ($vRes) {
    while ($visit = mysqli_fetch_assoc($vRes)) {
        $unbilled = 0.0;
        $doneItems = json_decode($visit['treatment_done'] ?? '[]', true);
        foreach (is_array($doneItems) ? $doneItems : [] as $item) {
            if (is_array($item) && !empty($item['treatment_name']) && empty($item['is_billed'])) {
                $unbilled += floatval($item['total'] ?? $item['charges'] ?? 0);
            }
        }
        $packageBlocks = json_decode($visit['package_details'] ?? '[]', true);
        foreach (is_array($packageBlocks) ? $packageBlocks : [] as $package) {
            foreach ((is_array($package) && is_array($package['items'] ?? null)) ? $package['items'] : [] as $item) {
                if (is_array($item) && !empty($item['treatment_name']) && empty($item['is_billed'])) {
                    $unbilled += floatval($item['total'] ?? $item['price'] ?? 0);
                }
            }
        }
        if ($unbilled != 0) {
            $pid = intval($visit['patient_id']);
            $balances[$pid] = ($balances[$pid] ?? 0) + $unbilled;
        }
    }
}
$balances = array_filter(array_map(fn($v) => round($v, 2), $balances), fn($v) => abs($v) >= 0.01);

$nextVisits = [];
$today = date('Y-m-d');
$nvRes = @mysqli_query($conn, "SELECT patient_id, MIN(appointment_date) AS next_date FROM appointments
                               WHERE appointment_date >= '$today' AND status NOT IN ('Cancelled', 'No-Show', 'Completed')
                               GROUP BY patient_id");
if ($nvRes) {
    while ($nv = mysqli_fetch_assoc($nvRes)) $nextVisits[intval($nv['patient_id'])] = $nv['next_date'];
}
