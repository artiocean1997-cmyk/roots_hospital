<?php
// C:\xampp\htdocs\roots_hospital\modules\admin\team\doctor_unavailability\query.php

function du_list_filters()
{
    $status = $_GET['status'] ?? 'Active';
    $sort = $_GET['sort'] ?? 'from';
    $dir = strtolower($_GET['dir'] ?? 'desc') === 'asc' ? 'asc' : 'desc';
    return [
        'status' => in_array($status, ['Active', 'Inactive', 'All'], true) ? $status : 'Active',
        'doctor_id' => intval($_GET['doctor_id'] ?? 0),
        'sort' => in_array($sort, ['doctor', 'from', 'to'], true) ? $sort : 'from',
        'dir' => $dir,
    ];
}

function du_fetch_rows($conn, array $filters)
{
    $where = ['1=1'];
    if ($filters['status'] !== 'All') {
        $where[] = "u.status = '" . mysqli_real_escape_string($conn, $filters['status']) . "'";
    }
    if ($filters['doctor_id'] > 0) {
        $where[] = 'u.doctor_id = ' . intval($filters['doctor_id']);
    }

    $sortCols = [
        'doctor' => 'd.first_name %1$s, d.surname %1$s',
        'from' => 'u.from_datetime %1$s',
        'to' => 'u.to_datetime %1$s',
    ];
    $orderBy = sprintf($sortCols[$filters['sort']], strtoupper($filters['dir'])) . ', u.id DESC';

    $res = mysqli_query($conn, "SELECT u.*,
            TRIM(CONCAT_WS(' ', NULLIF(d.title, ''), d.first_name, NULLIF(d.middle_name, ''), d.surname)) AS doctor_name
        FROM doctor_unavailability u
        LEFT JOIN doctors d ON d.id = u.doctor_id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY $orderBy");

    $rows = [];
    while ($res && ($r = mysqli_fetch_assoc($res))) {
        $r['doctor_name'] = preg_replace('/\s+/', ' ', (string) $r['doctor_name']);
        $rows[] = $r;
    }
    return $rows;
}

function du_format_datetime($value)
{
    $ts = strtotime((string) $value);
    if (!$ts) {
        return '';
    }
    return date('H:i', $ts) === '00:00' ? date('d M, Y', $ts) : date('d M, Y g:i A', $ts);
}
