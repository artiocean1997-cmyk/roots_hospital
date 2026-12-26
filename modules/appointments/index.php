<?php
// C:\xampp\htdocs\roots_hospital\modules\appointments\index.php
require_once __DIR__ . '/../../config/db.php';
check_auth();

function calendar_log_snapshot($conn, $aptId)
{
    $res = mysqli_query($conn, "SELECT a.id, a.patient_id, p.name AS patient_name, a.doctor_id, a.appointment_date, a.start_time, a.end_time,
                                       a.purpose, a.status, a.chair_no, a.notes
                                FROM appointments a LEFT JOIN patients p ON p.id = a.patient_id
                                WHERE a.id = " . intval($aptId) . " LIMIT 1");
    return ($res && ($row = mysqli_fetch_assoc($res))) ? $row : null;
}

function calendar_log_when($apt)
{
    return date('d M Y', strtotime($apt['appointment_date'])) . ' ' . date('h:i A', strtotime($apt['start_time']));
}

function calendar_log($action, $description, $apt, array $opts = [])
{
    log_activity($action, 'Calendar', $description, $opts + [
        'record_id' => $apt['id'] ?? null,
        'patient_id' => $apt['patient_id'] ?? null,
        'action_key' => $_POST['action'] ?? null,
    ]);
}

if (isset($_POST['ajax_save_note']) && isset($_POST['appointment_id'])) {
    header('Content-Type: application/json');
    $aptId = intval($_POST['appointment_id']);
    $newNote = trim($_POST['note'] ?? '');
    if ($aptId > 0 && $newNote !== '') {
        $existingNote = '';
        $exRes = mysqli_query($conn, "SELECT notes FROM appointments WHERE id = $aptId LIMIT 1");
        if ($exRes && ($exRow = mysqli_fetch_assoc($exRes))) {
            $existingNote = trim($exRow['notes'] ?? '');
        }
        $stampedNote = '[' . date('d M Y, h:i A') . '] ' . $newNote;
        $combined = $existingNote !== '' ? ($existingNote . "\n" . $stampedNote) : $stampedNote;
        $noteEsc = clean_input($conn, $combined);
        if (mysqli_query($conn, "UPDATE appointments SET notes = '$noteEsc' WHERE id = $aptId")) {
            $apt = calendar_log_snapshot($conn, $aptId);
            calendar_log('update', 'Added note to appointment of ' . ($apt['patient_name'] ?? 'patient') . ': ' . $newNote, $apt ?? ['id' => $aptId], [
                'action_key' => 'ajax_save_note',
                'old_data' => ['notes' => $existingNote],
                'new_data' => ['notes' => $combined],
            ]);
            echo json_encode(['status' => 'success', 'message' => 'Note added!']);
        } else {
            echo json_encode(['status' => 'error', 'message' => 'Unable to save note.']);
        }
    } else {
        echo json_encode(['status' => 'error', 'message' => 'Please enter a note.']);
    }
    exit();
}

$pageTitle = "Calendar";

// Handle Direct Modal Appointment Submission via POST (Must execute before sending HTML headers)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && in_array($_POST['action'], ['quick_appointment', 'update_appointment', 'delete_appointment'])) {
    if ($_POST['action'] === 'delete_appointment') {
        $delId = intval($_POST['appointment_id'] ?? 0);
        if ($delId > 0) {
            // Check delete permission
            $chkApt = mysqli_query($conn, "SELECT doctor_id, appointment_date FROM appointments WHERE id = $delId LIMIT 1");
            if ($chkApt && $aptRow = mysqli_fetch_assoc($chkApt)) {
                if (!has_permission('appointment', 'delete', $aptRow['appointment_date'], $aptRow['doctor_id'])) {
                    set_flash('danger', "You do not have permission to delete this appointment!");
                    header("Location: " . BASE_URL . "/calendar?date=" . clean_input($conn, $_POST['appointment_date'] ?? date('Y-m-d')));
                    exit();
                }
            }
            $oldApt = calendar_log_snapshot($conn, $delId);
            if (mysqli_query($conn, "DELETE FROM appointments WHERE id = $delId") && $oldApt) {
                calendar_log('delete', 'Deleted appointment of ' . ($oldApt['patient_name'] ?? 'patient') . ' (' . calendar_log_when($oldApt) . ')', $oldApt, ['old_data' => $oldApt]);
            }
            set_flash('success', "Appointment deleted successfully!");
        }
        header("Location: " . BASE_URL . "/calendar?date=" . clean_input($conn, $_POST['appointment_date'] ?? date('Y-m-d')));
        exit();
    }

    $apt_mode = clean_input($conn, $_POST['apt_mode'] ?? 'single');
    $editAptId = intval($_POST['edit_appointment_id'] ?? 0);

    if ($apt_mode === 'series') {
        $doctor_id = intval($_POST['series_doctor_id'] ?? 1);
        $patient_id = intval($_POST['series_patient_id'] ?? 0);
        $series_id = intval($_POST['appointment_series_id'] ?? 0);
        $treatment_cat_id = intval($_POST['series_treatment_cat_id'] ?? 0);
        $start_date = clean_input($conn, $_POST['series_start_date'] ?? date('Y-m-d'));
        $start_time = clean_input($conn, $_POST['series_start_time'] ?? '09:00');
        $operatory = clean_input($conn, $_POST['series_operatory'] ?? 'Chair 1');
        $chair_no = (strpos($operatory, 'Chair 2') !== false) ? 2 : 1;
        $reminder_when = clean_input($conn, $_POST['series_reminder_when'] ?? 'on Prev day');
        $reminder_time = clean_input($conn, $_POST['series_reminder_time'] ?? '09:00 AM');

        // Series details
        $seriesName = 'Series Treatment';
        $numAppointments = 3;
        if ($series_id > 0) {
            $sQ = mysqli_query($conn, "SELECT name, num_appointments FROM appointment_series_templates WHERE id = $series_id");
            if ($sQ && $sRow = mysqli_fetch_assoc($sQ)) {
                $seriesName = $sRow['name'];
                $numAppointments = intval($sRow['num_appointments']) ?: 3;
            }
        }

        // Treatment Category name
        $catName = 'General';
        if ($treatment_cat_id > 0) {
            $cQ = mysqli_query($conn, "SELECT name FROM treatment_categories WHERE id = $treatment_cat_id");
            if ($cQ && $cRow = mysqli_fetch_assoc($cQ)) {
                $catName = $cRow['name'];
            }
        }

        // Check if visits schedule submitted from live visits table
        $visitDates = $_POST['series_visit_dates'] ?? [];
        $visitTimes = $_POST['series_visit_times'] ?? [];
        $visitDurations = $_POST['series_visit_durations'] ?? [];
        $visitNotes = $_POST['series_visit_notes'] ?? [];

        $seriesSlots = [];
        if (!empty($visitDates) && is_array($visitDates)) {
            foreach ($visitDates as $vIdx => $vDate) {
                if (empty($vDate)) continue;
                $vStart = date('H:i:s', strtotime($visitTimes[$vIdx] ?? $start_time));
                $vDur = intval(filter_var($visitDurations[$vIdx] ?? '30 min', FILTER_SANITIZE_NUMBER_INT)) ?: 30;
                $seriesSlots[] = [$vDate, $vStart, date('H:i:s', strtotime("+$vDur minutes", strtotime($vStart)))];
            }
        } else {
            $seriesSlots[] = [$start_date, $start_time, date('H:i:s', strtotime("+45 minutes", strtotime($start_time)))];
        }
        foreach ($seriesSlots as [$sDate, $sStart, $sEnd]) {
            $unavail = find_doctor_unavailability($conn, $doctor_id, $sDate, $sStart, $sEnd);
            if ($unavail) {
                set_flash('error', doctor_unavailability_message($conn, $doctor_id, $unavail));
                header("Location: " . BASE_URL . "/calendar?date=" . $sDate);
                exit();
            }
        }

        $bookedVisits = 0;
        if (!empty($visitDates) && is_array($visitDates) && $patient_id > 0) {
            foreach ($visitDates as $vIdx => $vDate) {
                $vDate = clean_input($conn, $vDate);
                if (empty($vDate)) continue;
                $vTime = clean_input($conn, $visitTimes[$vIdx] ?? $start_time);
                $vParsedTime = date('H:i:s', strtotime($vTime));
                
                $vDurStr = clean_input($conn, $visitDurations[$vIdx] ?? '30 min');
                $durMin = intval(filter_var($vDurStr, FILTER_SANITIZE_NUMBER_INT)) ?: 30;
                $vEndTime = date('H:i:s', strtotime("+$durMin minutes", strtotime($vParsedTime)));
                
                $vNote = clean_input($conn, $visitNotes[$vIdx] ?? '');
                $visitNum = $vIdx + 1;
                $purpose = "Series: $seriesName ($catName) - Visit $visitNum of " . count($visitDates);
                $finalNotes = "Series: $seriesName (Visit $visitNum). Note: $vNote. Reminder: $reminder_when at $reminder_time";

                $ins = mysqli_query($conn, "INSERT INTO appointments (patient_id, doctor_id, appointment_date, start_time, end_time, purpose, status, chair_no, notes) 
                                            VALUES ($patient_id, $doctor_id, '$vDate', '$vParsedTime', '$vEndTime', '$purpose', 'Scheduled', $chair_no, '$finalNotes')");
                if ($ins) $bookedVisits++;
            }
        } elseif ($patient_id > 0) {
            $end_time = date('H:i:s', strtotime("+45 minutes", strtotime($start_time)));
            $purpose = "Series: $seriesName ($catName) - Visit 1 of $numAppointments";
            $notes = "Series booking: $seriesName. Total visits: $numAppointments. Reminder: $reminder_when at $reminder_time";
            $ins = mysqli_query($conn, "INSERT INTO appointments (patient_id, doctor_id, appointment_date, start_time, end_time, purpose, status, chair_no, notes) 
                                        VALUES ($patient_id, $doctor_id, '$start_date', '$start_time', '$end_time', '$purpose', 'Scheduled', $chair_no, '$notes')");
            if ($ins) $bookedVisits = 1;
        }

        if ($bookedVisits > 0) {
            set_flash('success', "Appointment Series '$seriesName' with $bookedVisits visit(s) scheduled successfully!");
            header("Location: " . BASE_URL . "/calendar?date=" . $start_date);
            exit();
        }
    } elseif ($apt_mode === 'group') {
        $doctor_id = intval($_POST['group_doctor_id'] ?? ($_POST['doctor_id'] ?? 0));
        $group_date = clean_input($conn, $_POST['group_start_date'] ?? date('Y-m-d'));
        $duration_min = intval($_POST['group_duration'] ?? 30);
        $patient_ids = $_POST['group_patient_ids'] ?? [];
        $times = $_POST['group_patient_times'] ?? [];
        $notes = $_POST['group_patient_notes'] ?? [];

        if (is_array($patient_ids)) {
            foreach ($patient_ids as $idx => $pId) {
                if (intval($pId) <= 0) continue;
                $gStart = date('H:i:s', strtotime($times[$idx] ?? '18:00'));
                $gEnd = date('H:i:s', strtotime("+$duration_min minutes", strtotime($gStart)));
                $unavail = find_doctor_unavailability($conn, $doctor_id, $group_date, $gStart, $gEnd);
                if ($unavail) {
                    set_flash('error', doctor_unavailability_message($conn, $doctor_id, $unavail));
                    header("Location: " . BASE_URL . "/calendar?date=" . $group_date);
                    exit();
                }
            }
        }

        $bookedCount = 0;
        if (is_array($patient_ids)) {
            foreach ($patient_ids as $idx => $pId) {
                $pId = intval($pId);
                if ($pId <= 0) continue;
                
                $pTime = clean_input($conn, $times[$idx] ?? '18:00');
                // Convert 12h AM/PM to 24h if needed
                $parsedTime = date('H:i:s', strtotime($pTime));
                $pEndTime = date('H:i:s', strtotime("+$duration_min minutes", strtotime($parsedTime)));
                $pNote = clean_input($conn, $notes[$idx] ?? '');

                $ins = mysqli_query($conn, "INSERT INTO appointments (patient_id, doctor_id, appointment_date, start_time, end_time, purpose, status, chair_no, notes) 
                                            VALUES ($pId, $doctor_id, '$group_date', '$parsedTime', '$pEndTime', 'Group Consultation', 'Scheduled', 1, '$pNote')");
                if ($ins) $bookedCount++;
            }
        }

        if ($bookedCount > 0) {
            set_flash('success', "$bookedCount Group Appointments booked successfully!");
            header("Location: " . BASE_URL . "/calendar?date=" . $group_date);
            exit();
        }
    } elseif ($apt_mode === 'calendar_note') {
        ensure_calendar_notes_table($conn);
        $note_date = clean_input($conn, $_POST['cal_note_date'] ?? '');
        $title = clean_input($conn, trim($_POST['cal_note_title'] ?? ''));
        $notes = clean_input($conn, trim($_POST['cal_note_notes'] ?? ''));
        $redirectUrl = BASE_URL . "/calendar?view=" . urlencode($_POST['redirect_view'] ?? 'week') . "&date=" . ($note_date ?: date('Y-m-d'));

        if ($title === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $note_date)) {
            set_flash('error', "Date and Text to show are required.");
        } elseif (!has_task_access('entry')) {
            set_flash('danger', "You do not have permission to add to the calendar!");
        } else {
            $createdBy = intval($_SESSION['user_id'] ?? 0) ?: 'NULL';
            if (mysqli_query($conn, "INSERT INTO calendar_notes (note_date, title, notes, created_by) VALUES ('$note_date', '$title', '$notes', $createdBy)")) {
                log_activity('create', 'Calendar', "Added calendar note '$title' (" . date('d M Y', strtotime($note_date)) . ")", ['record_id' => mysqli_insert_id($conn)]);
                set_flash('success', "Added to calendar successfully!");
            } else {
                set_flash('error', "Unable to save. Please try again.");
            }
        }
        header("Location: " . $redirectUrl);
        exit();
    } elseif ($apt_mode === 'recurring_task') {
        ensure_recurring_tasks_table($conn);
        $task_name = clean_input($conn, trim($_POST['rtask_name'] ?? ''));
        $project_id = intval($_POST['rtask_project_id'] ?? 0) ?: 'NULL';
        $assigned_to = intval($_POST['rtask_assigned_to'] ?? 0) ?: 'NULL';
        $patient_id = intval($_POST['rtask_patient_id'] ?? 0);
        $pIdSql = ($patient_id > 0) ? $patient_id : 'NULL';
        $frequency = $_POST['rtask_frequency'] ?? 'Weekly';
        if (!in_array($frequency, ['Daily', 'Weekly', 'Monthly'], true)) $frequency = 'Weekly';
        $day_of_week = intval($_POST['rtask_day_of_week'] ?? 1);
        if ($day_of_week < 0 || $day_of_week > 6) $day_of_week = 1;
        $start_date = clean_input($conn, $_POST['rtask_start_date'] ?? '');
        $end_date = clean_input($conn, $_POST['rtask_end_date'] ?? '');
        $start_time = clean_input($conn, $_POST['rtask_start_time'] ?? '') ?: '09:00';
        $end_time = clean_input($conn, $_POST['rtask_end_time'] ?? '');
        if ($end_time === '' || $end_time <= $start_time) {
            $end_time = date('H:i', strtotime($start_time) + 3600);
            if ($end_time <= $start_time) $end_time = '23:59';
        }
        $due_same_day = isset($_POST['rtask_due_same_day']) ? 1 : 0;
        $due_after_days = (!$due_same_day && ($_POST['rtask_due_after_days'] ?? '') !== '') ? max(0, intval($_POST['rtask_due_after_days'])) : null;
        $disallow_appointments = isset($_POST['rtask_disallow_appointments']) ? 1 : 0;
        $notes = clean_input($conn, trim($_POST['rtask_notes'] ?? ''));
        $redirectUrl = BASE_URL . "/calendar?view=" . urlencode($_POST['redirect_view'] ?? 'week') . "&date=" . ($start_date ?: date('Y-m-d'));

        $validDates = preg_match('/^\d{4}-\d{2}-\d{2}$/', $start_date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $end_date);
        $dates = $validDates ? recurring_task_dates($frequency, $start_date, $end_date, $frequency === 'Weekly' ? $day_of_week : null) : [];

        if ($task_name === '' || !$validDates) {
            set_flash('error', "Recurring Task Name, Start date and End date are required.");
        } elseif (!has_task_access('entry')) {
            set_flash('danger', "You do not have permission to add tasks!");
        } elseif ($end_date < $start_date) {
            set_flash('error', "End date must be on or after Start date.");
        } elseif ((new DateTime($start_date))->diff(new DateTime($end_date))->days > 731) {
            set_flash('error', "Recurring tasks can span at most 2 years.");
        } elseif (empty($dates)) {
            set_flash('error', "No task dates fall between the selected Start and End dates.");
        } else {
            $createdBy = intval($_SESSION['user_id'] ?? 0) ?: 'NULL';
            $dowSql = $frequency === 'Weekly' ? $day_of_week : 'NULL';
            $dueAfterSql = $due_after_days === null ? 'NULL' : $due_after_days;
            mysqli_begin_transaction($conn);
            $ok = mysqli_query($conn, "INSERT INTO recurring_tasks (task_name, project_id, assigned_to_user_id, patient_id, frequency, day_of_week, start_date, end_date, start_time, end_time, due_same_day, due_after_days, disallow_appointments, notes, created_by)
                                       VALUES ('$task_name', $project_id, $assigned_to, $pIdSql, '$frequency', $dowSql, '$start_date', '$end_date', '$start_time', '$end_time', $due_same_day, $dueAfterSql, $disallow_appointments, '$notes', $createdBy)");
            $recurringId = $ok ? mysqli_insert_id($conn) : 0;
            if ($ok) {
                $rows = [];
                foreach ($dates as $d) {
                    if ($due_same_day) {
                        $dueSql = "'$d'";
                    } elseif ($due_after_days !== null) {
                        $dueSql = "'" . date('Y-m-d', strtotime("$d +$due_after_days days")) . "'";
                    } else {
                        $dueSql = 'NULL';
                    }
                    $rows[] = "('$task_name', $project_id, $assigned_to, $pIdSql, '$d', '$start_time', '$end_time', 0, $disallow_appointments, $dueSql, NULL, 'New', '$notes', $recurringId)";
                }
                foreach (array_chunk($rows, 200) as $chunk) {
                    if (!mysqli_query($conn, "INSERT INTO clinic_tasks (task_name, project_id, assigned_to_user_id, patient_id, task_date, start_time, end_time, is_all_day, disallow_appointments, due_date, due_time, status, notes, recurring_task_id) VALUES " . implode(', ', $chunk))) {
                        $ok = false;
                        break;
                    }
                }
            }
            if ($ok) {
                mysqli_commit($conn);
                $count = count($dates);
                log_activity('create', 'Calendar', "Created recurring task '$task_name' ($frequency, $count tasks from " . date('d M Y', strtotime($dates[0])) . " to " . date('d M Y', strtotime(end($dates))) . ")", ['record_id' => $recurringId, 'patient_id' => $patient_id ?: null]);
                set_flash('success', "Recurring task '$task_name' saved. $count tasks created.");
                $redirectUrl = BASE_URL . "/calendar?view=" . urlencode($_POST['redirect_view'] ?? 'week') . "&date=" . $dates[0];
            } else {
                mysqli_rollback($conn);
                set_flash('error', "Unable to save recurring task. Please try again.");
            }
        }
        header("Location: " . $redirectUrl);
        exit();
    } elseif ($apt_mode === 'task') {
        $task_name = clean_input($conn, $_POST['task_name'] ?? '');
        $project_id = intval($_POST['task_project_id'] ?? 0) ?: 'NULL';
        $assigned_to = intval($_POST['task_assigned_to'] ?? 0) ?: 'NULL';
        $patient_search = clean_input($conn, $_POST['task_patient_search'] ?? '');
        $patient_id = intval($_POST['task_patient_id'] ?? 0);
        $task_date = clean_input($conn, $_POST['task_date'] ?? date('Y-m-d'));
        $start_time = clean_input($conn, $_POST['task_start_time'] ?? '') ?: '09:00';
        $end_time = clean_input($conn, $_POST['task_end_time'] ?? '');
        $is_all_day = isset($_POST['task_is_all_day']) ? 1 : 0;
        $disallow_appointments = isset($_POST['task_disallow_appointments']) ? 1 : 0;
        $due_date = !empty($_POST['task_due_date']) ? "'" . clean_input($conn, $_POST['task_due_date']) . "'" : 'NULL';
        $due_time = !empty($_POST['task_due_time']) ? "'" . clean_input($conn, $_POST['task_due_time']) . "'" : 'NULL';
        $status = clean_input($conn, $_POST['task_status'] ?? 'New');
        if (!in_array($status, ['New', 'In Progress', 'Done', 'Cancel'], true)) $status = 'New';
        $notes = clean_input($conn, $_POST['task_notes'] ?? '');

        if ($is_all_day) {
            $start_time = '00:00';
            $end_time = '23:59';
        } elseif ($end_time === '' || $end_time <= $start_time) {
            $end_time = date('H:i', strtotime($start_time) + 3600);
            if ($end_time <= $start_time) $end_time = '23:59';
        }

        if (empty($task_name) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $task_date)) {
            set_flash('error', "Task Name and Date are required.");
            header("Location: " . BASE_URL . "/calendar?date=" . date('Y-m-d'));
            exit();
        }

        if ($patient_id <= 0 && !empty($patient_search)) {
            $findP = mysqli_query($conn, "SELECT id FROM patients WHERE name LIKE '%$patient_search%' OR phone LIKE '%$patient_search%' LIMIT 1");
            if ($findP && mysqli_num_rows($findP) > 0) {
                $patient_id = mysqli_fetch_assoc($findP)['id'];
            }
        }
        $pIdSql = ($patient_id > 0) ? $patient_id : 'NULL';

        $editTaskId = intval($_POST['edit_task_id'] ?? 0);
        if ($editTaskId > 0) {
            $redirectUrl = BASE_URL . "/calendar?view=" . urlencode($_POST['redirect_view'] ?? 'week') . "&date=" . $task_date;
            $oldRes = mysqli_query($conn, "SELECT * FROM clinic_tasks WHERE id = $editTaskId LIMIT 1");
            $oldTask = $oldRes ? mysqli_fetch_assoc($oldRes) : null;
            if (!$oldTask) {
                set_flash('error', "Task not found.");
            } elseif (!has_task_access('edit')) {
                set_flash('danger', "You do not have permission to update this task!");
            } elseif (mysqli_query($conn, "UPDATE clinic_tasks SET task_name = '$task_name', project_id = $project_id, assigned_to_user_id = $assigned_to, patient_id = $pIdSql,
                                            task_date = '$task_date', start_time = '$start_time', end_time = '$end_time', is_all_day = $is_all_day, disallow_appointments = $disallow_appointments,
                                            due_date = $due_date, due_time = $due_time, status = '$status', notes = '$notes' WHERE id = $editTaskId")) {
                log_activity('update', 'Calendar', "Updated task '$task_name' (" . date('d M Y', strtotime($task_date)) . ")", ['record_id' => $editTaskId, 'patient_id' => $patient_id ?: null, 'old_data' => $oldTask]);
                set_flash('success', "Task '$task_name' updated successfully!");
            } else {
                set_flash('error', "Unable to update task. Please try again.");
            }
            header("Location: " . $redirectUrl);
            exit();
        }

        if (!has_task_access('entry')) {
            set_flash('danger', "You do not have permission to add tasks!");
            header("Location: " . BASE_URL . "/calendar?view=" . urlencode($_POST['redirect_view'] ?? 'week') . "&date=" . $task_date);
            exit();
        }

        if (!empty($task_name)) {
            $insTask = mysqli_query($conn, "INSERT INTO clinic_tasks (task_name, project_id, assigned_to_user_id, patient_id, task_date, start_time, end_time, is_all_day, disallow_appointments, due_date, due_time, status, notes) 
                                           VALUES ('$task_name', $project_id, $assigned_to, $pIdSql, '$task_date', '$start_time', '$end_time', $is_all_day, $disallow_appointments, $due_date, $due_time, '$status', '$notes')");
            if ($insTask) {
                log_activity('create', 'Calendar', "Created task '$task_name' (" . date('d M Y', strtotime($task_date)) . ")", ['record_id' => mysqli_insert_id($conn), 'patient_id' => $patient_id ?: null]);
                set_flash('success', "Task '$task_name' created successfully!");
            } else {
                set_flash('error', "Unable to save task. Please try again.");
            }
            header("Location: " . BASE_URL . "/calendar?view=" . urlencode($_POST['redirect_view'] ?? 'week') . "&date=" . $task_date);
            exit();
        }
    } else {
        $doctor_id = intval($_POST['doctor_id'] ?? 0);
        if ($doctor_id <= 0) {
            set_flash('error', "Please select a doctor.");
            header("Location: " . BASE_URL . "/calendar?date=" . clean_input($conn, $_POST['appointment_date'] ?? date('Y-m-d')));
            exit();
        }
        $patient_id = intval($_POST['patient_id'] ?? 0);
        $patient_search = clean_input($conn, $_POST['patient_search'] ?? '');
        
        // If patient not selected from dropdown, look up by search text or create temporary patient
        if ($patient_id <= 0 && !empty($patient_search)) {
            $findP = mysqli_query($conn, "SELECT id FROM patients WHERE name LIKE '%$patient_search%' OR phone LIKE '%$patient_search%' OR patient_code LIKE '%$patient_search%' LIMIT 1");
            if ($findP && mysqli_num_rows($findP) > 0) {
                $patient_id = mysqli_fetch_assoc($findP)['id'];
            } else {
                // Auto create quick patient
                mysqli_query($conn, "INSERT INTO patients (name, phone) VALUES ('$patient_search', '0000000000')");
                $patient_id = mysqli_insert_id($conn);
            }
        }

        $appointment_date = clean_input($conn, $_POST['appointment_date'] ?? date('Y-m-d'));
        $start_time = clean_input($conn, $_POST['start_time'] ?? '17:24');
        $duration_min = intval($_POST['duration_min'] ?? 30);
        $end_time = date('H:i:s', strtotime("+$duration_min minutes", strtotime($start_time)));
        $operatory = clean_input($conn, $_POST['operatory'] ?? 'Chair 1');
        $chair_no = ($operatory === 'Chair 2') ? 2 : 1;
        $treatment_cat = clean_input($conn, $_POST['treatment_cat'] ?? 'General');
        $treatment = clean_input($conn, $_POST['treatment'] ?? '');
        $notes = clean_input($conn, $_POST['notes'] ?? '');
        $purpose = trim("$treatment_cat - $treatment");
        if (empty($purpose) || $purpose === 'General -') {
            $purpose = 'General Dental Consultation';
        }

        if ($patient_id > 0) {
            // Check for past date and time (cannot book earlier than current time if today)
            $currentDateStr = date('Y-m-d');
            $currentTimeStr = date('H:i');
            if ($appointment_date < $currentDateStr || ($appointment_date === $currentDateStr && $start_time < $currentTimeStr)) {
                set_flash('error', "Cannot book appointment in past time! Please select current or future time.");
                header("Location: " . BASE_URL . "/calendar?date=" . $appointment_date);
                exit();
            }

            // Check if selected time falls within doctor's working hours
            $dayOfWeek = date('l', strtotime($appointment_date));
            $docWhQ = mysqli_query($conn, "SELECT dwh.* FROM doctor_working_hours dwh 
                                          JOIN doctors d ON dwh.doctor_id = d.id 
                                          LEFT JOIN users u ON (u.email COLLATE utf8mb4_unicode_ci = d.email_personal COLLATE utf8mb4_unicode_ci OR u.id = d.user_id) 
                                          WHERE (u.id = $doctor_id OR d.id = $doctor_id) AND dwh.day_of_week = '$dayOfWeek' LIMIT 1");
            if ($docWhQ && mysqli_num_rows($docWhQ) > 0) {
                $wh = mysqli_fetch_assoc($docWhQ);
                if (empty($wh['is_working'])) {
                    set_flash('error', "The selected doctor does not work on $dayOfWeek!");
                    header("Location: " . BASE_URL . "/calendar?date=" . $appointment_date);
                    exit();
                }

                $sTimeVal = substr($start_time, 0, 5);
                $shift1Start = substr($wh['start_time'], 0, 5);
                $shift1End = substr($wh['end_time'], 0, 5);
                $shift2Start = substr($wh['start_time_2'], 0, 5);
                $shift2End = substr($wh['end_time_2'], 0, 5);

                $inShift1 = ($sTimeVal >= $shift1Start && $sTimeVal < $shift1End);
                $inShift2 = (!empty($wh['session_2_enabled']) && $sTimeVal >= $shift2Start && $sTimeVal < $shift2End);

                if (!$inShift1 && !$inShift2) {
                    set_flash('error', "Selected time ($start_time) is outside doctor's working shifts ($shift1Start-$shift1End, $shift2Start-$shift2End)!");
                    header("Location: " . BASE_URL . "/calendar?date=" . $appointment_date);
                    exit();
                }
            }

            $unavail = find_doctor_unavailability($conn, $doctor_id, $appointment_date, $start_time, $end_time);
            if ($unavail) {
                set_flash('error', doctor_unavailability_message($conn, $doctor_id, $unavail));
                header("Location: " . BASE_URL . "/calendar?date=" . $appointment_date);
                exit();
            }

            // Check for duplicate / slot collision on same date, doctor/operatory and overlapping time
            $overlapCheckQuery = "SELECT a.id, a.start_time, a.end_time, p.name as patient_name 
                                  FROM appointments a 
                                  LEFT JOIN patients p ON a.patient_id = p.id 
                                  WHERE a.appointment_date = '$appointment_date' 
                                    AND (a.doctor_id = $doctor_id OR a.chair_no = $chair_no) 
                                    AND a.status NOT IN ('Cancelled', 'No-Show') 
                                    AND (
                                        (a.start_time <= '$start_time' AND a.end_time > '$start_time') OR 
                                        (a.start_time < '$end_time' AND a.end_time >= '$end_time') OR 
                                        (a.start_time >= '$start_time' AND a.end_time <= '$end_time')
                                    )" . ($editAptId > 0 ? " AND a.id != $editAptId" : "") . " LIMIT 1";

            $overlapRes = mysqli_query($conn, $overlapCheckQuery);
            if ($overlapRes && mysqli_num_rows($overlapRes) > 0) {
                $conflict = mysqli_fetch_assoc($overlapRes);
                $cPatient = htmlspecialchars($conflict['patient_name'] ?? 'another patient');
                $cTime = date('h:i A', strtotime($conflict['start_time']));
                set_flash('error', "Cannot book appointment! An appointment is already scheduled at $cTime with $cPatient on this date.");
                header("Location: " . BASE_URL . "/calendar?date=" . $appointment_date);
                exit();
            }

            if ($editAptId > 0) {
                // Check edit permission
                $chkApt = mysqli_query($conn, "SELECT doctor_id, appointment_date FROM appointments WHERE id = $editAptId LIMIT 1");
                if ($chkApt && $aptRow = mysqli_fetch_assoc($chkApt)) {
                    if (!has_permission('appointment', 'edit', $aptRow['appointment_date'], $aptRow['doctor_id'])) {
                        set_flash('danger', "You do not have permission to edit this appointment!");
                        header("Location: " . BASE_URL . "/calendar?date=" . $appointment_date);
                        exit();
                    }
                }

                $oldApt = calendar_log_snapshot($conn, $editAptId);
                $upd = mysqli_query($conn, "UPDATE appointments 
                                            SET patient_id = $patient_id, 
                                                doctor_id = $doctor_id, 
                                                appointment_date = '$appointment_date', 
                                                start_time = '$start_time', 
                                                end_time = '$end_time', 
                                                purpose = '$purpose', 
                                                chair_no = $chair_no, 
                                                notes = '$notes' 
                                            WHERE id = $editAptId");
                if ($upd) {
                    $newApt = calendar_log_snapshot($conn, $editAptId);
                    if ($newApt) {
                        $desc = 'Updated appointment of ' . ($newApt['patient_name'] ?? 'patient');
                        if ($oldApt && calendar_log_when($oldApt) !== calendar_log_when($newApt)) {
                            $desc = 'Rescheduled appointment of ' . ($newApt['patient_name'] ?? 'patient') . ': ' . calendar_log_when($oldApt) . ' → ' . calendar_log_when($newApt);
                        }
                        calendar_log('update', $desc, $newApt, ['old_data' => $oldApt, 'new_data' => $newApt]);
                    }
                    set_flash('success', "Appointment updated successfully!");
                    header("Location: " . BASE_URL . "/calendar?date=" . $appointment_date . "&new_apt_id=" . $editAptId . "&is_rescheduled=1");
                    exit();
                }
            } else {
                // Check entry permission
                if (!has_permission('appointment', 'entry', $appointment_date, $doctor_id)) {
                    set_flash('danger', "You do not have permission to book an appointment!");
                    header("Location: " . BASE_URL . "/calendar?date=" . $appointment_date);
                    exit();
                }

                $ins = mysqli_query($conn, "INSERT INTO appointments (patient_id, doctor_id, appointment_date, start_time, end_time, purpose, status, chair_no, notes) 
                                            VALUES ($patient_id, $doctor_id, '$appointment_date', '$start_time', '$end_time', '$purpose', 'Scheduled', $chair_no, '$notes')");
                if ($ins) {
                    $newAptId = mysqli_insert_id($conn);
                    $newApt = calendar_log_snapshot($conn, $newAptId);
                    if ($newApt) {
                        calendar_log('create', 'Booked appointment for ' . ($newApt['patient_name'] ?? 'patient') . ' on ' . calendar_log_when($newApt), $newApt, ['new_data' => $newApt]);
                    }
                    set_flash('success', "Appointment booked successfully!");
                    header("Location: " . BASE_URL . "/calendar?date=" . $appointment_date . "&new_apt_id=" . $newAptId);
                    exit();
                }
            }
        }
    }
}

// Handle Ajax Slot Conflict Check
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'check_slot_conflict') {
    header('Content-Type: application/json');
    $checkDate = clean_input($conn, $_POST['date'] ?? date('Y-m-d'));
    $checkStart = clean_input($conn, $_POST['start_time'] ?? '10:00');
    $checkDur = intval($_POST['duration_min'] ?? 30);
    $checkEnd = date('H:i:s', strtotime("+$checkDur minutes", strtotime($checkStart)));
    $checkDoc = intval($_POST['doctor_id'] ?? 1);
    $checkChair = intval($_POST['chair_no'] ?? 1);
    $excludeAptId = intval($_POST['exclude_id'] ?? 0);

    // Check if appointment is in the past (date in past or today with past time)
    $nowDate = date('Y-m-d');
    $nowTime = date('H:i');
    if ($checkDate < $nowDate || ($checkDate === $nowDate && $checkStart < $nowTime)) {
        echo json_encode([
            'conflict' => true,
            'message' => 'Cannot book appointment in past time! Please select current or future time.'
        ]);
        exit();
    }

    $unavail = find_doctor_unavailability($conn, $checkDoc, $checkDate, $checkStart, $checkEnd);
    if ($unavail) {
        echo json_encode([
            'conflict' => true,
            'message' => doctor_unavailability_message($conn, $checkDoc, $unavail)
        ]);
        exit();
    }

    $conflictQ = "SELECT a.id, a.start_time, a.end_time, p.name as patient_name,
                         TRIM(CONCAT_WS(' ', NULLIF(d.title, ''), d.first_name, NULLIF(d.middle_name, ''), d.surname)) as doctor_name
                  FROM appointments a 
                  LEFT JOIN patients p ON a.patient_id = p.id 
                  LEFT JOIN doctors d ON a.doctor_id = d.id 
                  WHERE a.appointment_date = '$checkDate' 
                    AND (a.doctor_id = $checkDoc OR a.chair_no = $checkChair) 
                    AND a.status NOT IN ('Cancelled', 'No-Show') 
                    AND (
                        (a.start_time <= '$checkStart' AND a.end_time > '$checkStart') OR 
                        (a.start_time < '$checkEnd' AND a.end_time >= '$checkEnd') OR 
                        (a.start_time >= '$checkStart' AND a.end_time <= '$checkEnd')
                    )" . ($excludeAptId > 0 ? " AND a.id != $excludeAptId" : "") . " LIMIT 1";

    $conflictRes = mysqli_query($conn, $conflictQ);
    if ($conflictRes && mysqli_num_rows($conflictRes) > 0) {
        $row = mysqli_fetch_assoc($conflictRes);
        echo json_encode([
            'conflict' => true,
            'message' => 'An appointment already exists for ' . ($row['patient_name'] ?? 'another patient') . ' (' . date('h:i A', strtotime($row['start_time'])) . ' - ' . date('h:i A', strtotime($row['end_time'])) . '). Cannot book 2 appointments at the same date and time!'
        ]);
    } else {
        echo json_encode(['conflict' => false]);
    }
    exit();
}

// Handle Appointment Status Update / Actions via POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_appointment_status') {
    $aptId = intval($_POST['appointment_id'] ?? 0);
    $newStatus = clean_input($conn, $_POST['new_status'] ?? '');
    $validStatuses = ['Scheduled', 'Confirmed', 'In-Progress', 'Engaged', 'Completed', 'Cancelled', 'No-Show'];

    if ($aptId > 0 && in_array($newStatus, $validStatuses)) {
        // Check edit permission for status change
        $chkApt = mysqli_query($conn, "SELECT doctor_id, appointment_date FROM appointments WHERE id = $aptId LIMIT 1");
        if ($chkApt && $aptRow = mysqli_fetch_assoc($chkApt)) {
            $isCancel = ($newStatus === 'Cancelled');
            $actToCheck = $isCancel ? 'delete' : 'edit';
            if (!has_permission('appointment', $actToCheck, $aptRow['appointment_date'], $aptRow['doctor_id'])) {
                if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
                    header('Content-Type: application/json');
                    echo json_encode(['status' => 'error', 'message' => "You do not have permission to $actToCheck this appointment!"]);
                    exit();
                }
                set_flash('danger', "You do not have permission to update this appointment!");
                header("Location: " . BASE_URL . "/calendar?date=" . clean_input($conn, $_POST['redirect_date'] ?? date('Y-m-d')));
                exit();
            }
        }

        $oldApt = calendar_log_snapshot($conn, $aptId);
        if (mysqli_query($conn, "UPDATE appointments SET status = '$newStatus' WHERE id = $aptId") && $oldApt) {
            calendar_log('update', 'Status of ' . ($oldApt['patient_name'] ?? 'patient') . ' (' . calendar_log_when($oldApt) . '): ' . $oldApt['status'] . ' → ' . $newStatus, $oldApt, [
                'old_data' => ['status' => $oldApt['status']],
                'new_data' => ['status' => $newStatus],
            ]);
        }
        if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') {
            header('Content-Type: application/json');
            echo json_encode(['status' => 'success', 'new_status' => $newStatus]);
            exit();
        }
        set_flash('success', "Appointment status updated to $newStatus!");
        header("Location: " . BASE_URL . "/calendar?date=" . clean_input($conn, $_POST['redirect_date'] ?? date('Y-m-d')));
        exit();
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array($_POST['action'] ?? '', ['update_task_status', 'delete_task'], true)) {
    $taskId = intval($_POST['task_id'] ?? 0);
    $redirect = BASE_URL . "/calendar?view=" . urlencode($_POST['redirect_view'] ?? 'week') . "&date=" . urlencode($_POST['redirect_date'] ?? date('Y-m-d'));
    $tRes = $taskId > 0 ? mysqli_query($conn, "SELECT id, task_name, status, patient_id FROM clinic_tasks WHERE id = $taskId LIMIT 1") : false;
    $task = $tRes ? mysqli_fetch_assoc($tRes) : null;
    if (!$task) {
        set_flash('error', "Task not found.");
    } elseif ($_POST['action'] === 'delete_task') {
        if (!has_task_access('edit')) {
            set_flash('danger', "You do not have permission to delete this task!");
        } elseif (mysqli_query($conn, "DELETE FROM clinic_tasks WHERE id = $taskId")) {
            log_activity('delete', 'Calendar', "Deleted task '{$task['task_name']}'", ['record_id' => $taskId, 'patient_id' => $task['patient_id'], 'old_data' => $task]);
            set_flash('success', "Task deleted successfully!");
        }
    } else {
        $newStatus = $_POST['task_status'] ?? '';
        if (!has_task_access('edit')) {
            set_flash('danger', "You do not have permission to update this task!");
        } elseif (in_array($newStatus, ['New', 'In Progress', 'Done', 'Cancel'], true)
            && mysqli_query($conn, "UPDATE clinic_tasks SET status = '$newStatus' WHERE id = $taskId")) {
            log_activity('update', 'Calendar', "Task '{$task['task_name']}' status: {$task['status']} → $newStatus", ['record_id' => $taskId, 'patient_id' => $task['patient_id'], 'old_data' => ['status' => $task['status']], 'new_data' => ['status' => $newStatus]]);
            set_flash('success', "Task status updated to $newStatus!");
        }
    }
    header("Location: " . $redirect);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete_calendar_note') {
    ensure_calendar_notes_table($conn);
    $noteId = intval($_POST['note_id'] ?? 0);
    $nRes = $noteId > 0 ? mysqli_query($conn, "SELECT * FROM calendar_notes WHERE id = $noteId LIMIT 1") : false;
    $note = $nRes ? mysqli_fetch_assoc($nRes) : null;
    if (!$note) {
        set_flash('error', "Calendar note not found.");
    } elseif (!has_task_access('edit')) {
        set_flash('danger', "You do not have permission to delete this calendar note!");
    } elseif (mysqli_query($conn, "DELETE FROM calendar_notes WHERE id = $noteId")) {
        log_activity('delete', 'Calendar', "Deleted calendar note '{$note['title']}'", ['record_id' => $noteId, 'old_data' => $note]);
        set_flash('success', "Calendar note deleted successfully!");
    }
    header("Location: " . BASE_URL . "/calendar?view=" . urlencode($_POST['redirect_view'] ?? 'week') . "&date=" . urlencode($_POST['redirect_date'] ?? date('Y-m-d')));
    exit();
}

// Now include header to output layout & HTML after all redirect logic
require_once __DIR__ . '/../../includes/header.php';

// Base date selection
$selectedDate = isset($_GET['date']) ? clean_input($conn, $_GET['date']) : date('Y-m-d');
$view = isset($_GET['view']) ? clean_input($conn, $_GET['view']) : 'week';
$timestamp = strtotime($selectedDate);

// Fetch Doctors from doctors table (never static / users-table names)
$doctors = get_active_doctors($conn);
$canAddUnavailability = has_admin_module_access('team', 'entry');

// Fetch Treatments with category and duration
$treatmentsList = [];
$tRes = mysqli_query($conn, "SELECT t.id, t.name, COALESCE(tc.name, 'Not Specified') AS category, 30 AS duration_min, t.default_charges AS cost FROM treatments t LEFT JOIN treatment_categories tc ON t.treatment_category_id = tc.id WHERE t.is_active = 1 ORDER BY t.name ASC");
if ($tRes) {
    while ($tr = mysqli_fetch_assoc($tRes)) {
        $treatmentsList[] = $tr;
    }
}

// Fetch Treatment Categories (Exactly matching Appointment Series Master - Active categories)
$treatmentCategories = [];
$tcRes = mysqli_query($conn, "SELECT id, name, color_code FROM treatment_categories WHERE status = 'Active' ORDER BY id ASC");
if ($tcRes) {
    while ($tc = mysqli_fetch_assoc($tcRes)) {
        $treatmentCategories[] = $tc;
    }
}

// Fetch Appointment Series Templates (Only show if present in master with Active status and not deleted)
$seriesTemplates = [];
$stRes = mysqli_query($conn, "SELECT id, name, treatment_category_id, num_appointments, visits_json, reminder_when, reminder_time FROM appointment_series_templates WHERE status = 'Active' AND is_deleted = 0 ORDER BY name ASC");
if ($stRes) {
    while ($st = mysqli_fetch_assoc($stRes)) {
        $seriesTemplates[] = $st;
    }
}

// Fetch only Treatment Categories that actually have at least one active Appointment Series template in Master
$seriesTreatmentCategories = [];
$stcRes = mysqli_query($conn, "SELECT DISTINCT tc.id, tc.name 
                               FROM treatment_categories tc 
                               INNER JOIN appointment_series_templates ast ON ast.treatment_category_id = tc.id 
                               WHERE tc.status = 'Active' AND ast.status = 'Active' AND ast.is_deleted = 0 
                               ORDER BY tc.name ASC");
if ($stcRes) {
    while ($row = mysqli_fetch_assoc($stcRes)) {
        $seriesTreatmentCategories[] = $row;
    }
}

// Fetch Operatories from database
$allOperatories = [];
$opRes = mysqli_query($conn, "SELECT id, name, chair_number, is_default FROM operatories WHERE status = 'Active' OR is_active = 1 ORDER BY id ASC");
if ($opRes) {
    while ($op = mysqli_fetch_assoc($opRes)) {
        $allOperatories[] = $op;
    }
}

// Fetch active patients for dropdown
$allPatients = [];
$pRes = mysqli_query($conn, "SELECT id, name, phone, patient_code FROM patients ORDER BY name ASC");
if ($pRes) {
    while ($pt = mysqli_fetch_assoc($pRes)) {
        $allPatients[] = $pt;
    }
}

// Fetch Projects for Task modal
$allProjects = [];
$projRes = mysqli_query($conn, "SELECT id, name FROM projects WHERE status = 'Active' ORDER BY name ASC");
if ($projRes) {
    while ($pr = mysqli_fetch_assoc($projRes)) {
        $allProjects[] = $pr;
    }
}

$quickAddTasks = [];
$tmRes = mysqli_query($conn, "SELECT name FROM task_masters WHERE is_active = 1 AND status = 'Active' ORDER BY name ASC");
if ($tmRes) {
    while ($tm = mysqli_fetch_assoc($tmRes)) {
        $quickAddTasks[] = $tm['name'];
    }
}

// Fetch Users / Staff for Task Assigned To
$allUsersList = [];
$uRes = mysqli_query($conn, "SELECT id, name, role FROM users WHERE status = 'active' ORDER BY name ASC");
if ($uRes) {
    while ($u = mysqli_fetch_assoc($uRes)) {
        $allUsersList[] = $u;
    }
}

// Fetch Doctor Working Hours mapped by user ID and doctor ID
$doctorWorkingHoursMap = [];
$whSql = "SELECT dwh.*, d.id as doc_table_id, u.id as user_id 
          FROM doctor_working_hours dwh 
          JOIN doctors d ON dwh.doctor_id = d.id 
          LEFT JOIN users u ON (u.email COLLATE utf8mb4_unicode_ci = d.email_personal COLLATE utf8mb4_unicode_ci OR u.id = d.user_id)";
$whRes = mysqli_query($conn, $whSql);
if ($whRes) {
    while ($whRow = mysqli_fetch_assoc($whRes)) {
        $uId = intval($whRow['user_id'] ?: $whRow['doc_table_id']);
        $docTableId = intval($whRow['doc_table_id']);
        $day = $whRow['day_of_week'];

        $itemData = [
            'is_working' => intval($whRow['is_working']),
            'start_time' => substr($whRow['start_time'], 0, 5),
            'end_time' => substr($whRow['end_time'], 0, 5),
            'start_time_2' => substr($whRow['start_time_2'], 0, 5),
            'end_time_2' => substr($whRow['end_time_2'], 0, 5),
        ];

        if (!isset($doctorWorkingHoursMap[$uId])) $doctorWorkingHoursMap[$uId] = [];
        $doctorWorkingHoursMap[$uId][$day] = $itemData;

        if (!isset($doctorWorkingHoursMap[$docTableId])) $doctorWorkingHoursMap[$docTableId] = [];
        $doctorWorkingHoursMap[$docTableId][$day] = $itemData;
    }
}

// Calculate pixel top & height based on start_time and end_time
function getCalendarSlotStyle($startTimeStr, $endTimeStr = null) {
    $baseTime = strtotime('00:00:00');
    $aptTime = strtotime($startTimeStr);
    $diffMinutes = max(0, ($aptTime - $baseTime) / 60);

    // Each 15-minute slot has 38px height (approx 2.533px per minute)
    $pixelPerMin = 80 / 30;
    $top = round($diffMinutes * $pixelPerMin);

    $durationMin = 30;
    if (!empty($endTimeStr)) {
        $endParsed = strtotime($endTimeStr);
        if ($endParsed > $aptTime) {
            $durationMin = max(15, ($endParsed - $aptTime) / 60);
        }
    }
    $height = max(36, round($durationMin * $pixelPerMin) - 2);

    return "top: {$top}px; height: {$height}px;";
}

function getAptStatusClass($status) {
    switch (strtolower(trim($status))) {
        case 'in-progress':
        case 'in progress':
            return 'apt-in-progress';
        case 'engaged':
            return 'apt-engaged';
        case 'completed':
            return 'apt-completed';
        case 'cancelled':
            return 'apt-cancelled';
        default:
            return 'apt-scheduled';
    }
}

/**
 * Returns treatment category color and background style for an appointment
 */
function getAptCategoryColorStyle($purpose, $treatmentCategories, $alpha = 0.18, $doctorColor = '') {
    $matchedColor = trim((string)$doctorColor) !== '' ? trim((string)$doctorColor) : null;
    $purpose = trim($purpose ?? '');
    
    // Check if purpose matches any category when doctor color is not set
    if ($matchedColor === null && !empty($treatmentCategories)) {
        foreach ($treatmentCategories as $tc) {
            if (!empty($tc['name']) && $tc['name'] !== 'Not Specified' && stripos($purpose, $tc['name']) !== false) {
                if (!empty($tc['color_code'])) {
                    $matchedColor = $tc['color_code'];
                }
                break;
            }
        }
    }

    if (!$matchedColor) {
        return '';
    }

    $hex = ltrim($matchedColor, '#');
    if (strlen($hex) === 3) {
        $r = hexdec(str_repeat(substr($hex, 0, 1), 2));
        $g = hexdec(str_repeat(substr($hex, 1, 1), 2));
        $b = hexdec(str_repeat(substr($hex, 2, 1), 2));
    } elseif (strlen($hex) === 6) {
        $r = hexdec(substr($hex, 0, 2));
        $g = hexdec(substr($hex, 2, 2));
        $b = hexdec(substr($hex, 4, 2));
    } else {
        return '';
    }

    $bgRgba = "rgba($r, $g, $b, $alpha)";
    // Calculate relative luminance for text contrast
    $luminance = (0.299 * $r + 0.587 * $g + 0.114 * $b) / 255;
    $textColor = ($luminance > 0.65) ? '#1f2937' : $matchedColor;

    return "background-color: $bgRgba !important; border-left: 3px solid $matchedColor !important; color: $textColor !important;";
}

// 30-minute time slots for full 24 hours (00:00 AM to 11:30 PM - 48 slots)
$timeSlots = [];
$slotStart = strtotime('00:00:00');
for ($i = 0; $i < 48; $i++) {
    $timeSlots[] = date('g:i a', $slotStart);
    $slotStart = strtotime('+30 minutes', $slotStart);
}

// Prepare date windows depending on view
if ($view === 'day') {
    $startDateStr = $selectedDate;
    $endDateStr = $selectedDate;
    $prevDate = date('Y-m-d', strtotime('-1 day', $timestamp));
    $nextDate = date('Y-m-d', strtotime('+1 day', $timestamp));
    $dateLabel = date('l, d F Y', $timestamp);
} elseif ($view === 'month') {
    $firstDayOfMonth = date('Y-m-01', $timestamp);
    $lastDayOfMonth = date('Y-m-t', $timestamp);
    $startDateStr = $firstDayOfMonth;
    $endDateStr = $lastDayOfMonth;
    $prevDate = date('Y-m-d', strtotime('-1 month', $timestamp));
    $nextDate = date('Y-m-d', strtotime('+1 month', $timestamp));
    $dateLabel = date('F Y', $timestamp);
} elseif ($view === 'doctor') {
    $startDateStr = $selectedDate;
    $endDateStr = $selectedDate;
    $prevDate = date('Y-m-d', strtotime('-1 day', $timestamp));
    $nextDate = date('Y-m-d', strtotime('+1 day', $timestamp));
    $dateLabel = "Doctors & Operatories - " . date('d M, Y', $timestamp);
} elseif ($view === 'schedule') {
    $startDateStr = $selectedDate;
    $endDateStr = date('Y-m-d', strtotime('+30 days', $timestamp));
    $prevDate = date('Y-m-d', strtotime('-7 days', $timestamp));
    $nextDate = date('Y-m-d', strtotime('+7 days', $timestamp));
    $dateLabel = "Agenda Schedule (" . date('d M', $timestamp) . " - " . date('d M Y', strtotime('+30 days', $timestamp)) . ")";
} else {
    $view = 'week';
    $dayOfWeek = date('w', $timestamp);
    $startOfWeek = strtotime("-2 days", $timestamp);
    $weekDays = [];
    for ($i = 0; $i < 4; $i++) {
        $cur = strtotime("+$i days", $startOfWeek);
        $weekDays[] = [
            'date' => date('Y-m-d', $cur),
            'day_name' => strtoupper(date('D', $cur)),
            'day_num' => date('d', $cur),
            'is_today' => (date('Y-m-d', $cur) === date('Y-m-d')),
            'is_sunday' => (date('w', $cur) == 0)
        ];
    }
    $startDateStr = $weekDays[0]['date'];
    $endDateStr = $weekDays[3]['date'];
    $prevDate = date('Y-m-d', strtotime('-4 days', $timestamp));
    $nextDate = date('Y-m-d', strtotime('+4 days', $timestamp));
    $dateLabel = date('l M, d Y', $timestamp) . " -";
}

// Fetch all appointments for the current range with patient gender, age and invoices due
$appQuery = "SELECT a.*, p.name as patient_name, p.phone as patient_phone, p.patient_code, p.gender, p.age,
                    TRIM(CONCAT_WS(' ', NULLIF(d.title, ''), d.first_name, NULLIF(d.middle_name, ''), d.surname)) as doctor_name,
                    d.color as doctor_color,
                    COALESCE((SELECT SUM(due_amount) FROM invoices WHERE patient_id = a.patient_id), 0) AS total_due
             FROM appointments a 
             LEFT JOIN patients p ON a.patient_id = p.id 
             LEFT JOIN doctors d ON a.doctor_id = d.id 
             WHERE a.appointment_date BETWEEN '$startDateStr' AND '$endDateStr'
             ORDER BY a.appointment_date ASC, a.start_time ASC";
$appRes = mysqli_query($conn, $appQuery);
$appointmentsByDate = [];
$appointmentsByDoctor = [];
$scheduleList = [];

if ($appRes) {
    while ($app = mysqli_fetch_assoc($appRes)) {
        $d = $app['appointment_date'];
        $docId = $app['doctor_id'];
        
        if (!isset($appointmentsByDate[$d])) $appointmentsByDate[$d] = [];
        $appointmentsByDate[$d][] = $app;

        if (!isset($appointmentsByDoctor[$docId])) $appointmentsByDoctor[$docId] = [];
        $appointmentsByDoctor[$docId][] = $app;

        $scheduleList[] = $app;
    }
}

$tasksByDate = [];
$taskVisibilitySql = has_task_access('view') ? '' : " AND (t.disallow_appointments = 1 OR t.assigned_to_user_id = " . intval($_SESSION['user_id'] ?? 0) . ")";
$taskRes = mysqli_query($conn, "SELECT t.*, p.name AS patient_name, u.name AS assigned_to_name, pr.name AS project_name
                                FROM clinic_tasks t
                                LEFT JOIN patients p ON t.patient_id = p.id
                                LEFT JOIN users u ON t.assigned_to_user_id = u.id
                                LEFT JOIN projects pr ON t.project_id = pr.id
                                WHERE t.task_date BETWEEN '$startDateStr' AND '$endDateStr'$taskVisibilitySql
                                ORDER BY t.task_date ASC, t.is_all_day DESC, t.start_time ASC");
if ($taskRes) {
    while ($task = mysqli_fetch_assoc($taskRes)) {
        $tasksByDate[$task['task_date']][] = $task;
    }
}

ensure_calendar_notes_table($conn);
$calendarNotesByDate = [];
$cnRes = mysqli_query($conn, "SELECT id, note_date, title, notes FROM calendar_notes WHERE note_date BETWEEN '$startDateStr' AND '$endDateStr' ORDER BY note_date ASC, id ASC");
if ($cnRes) {
    while ($cn = mysqli_fetch_assoc($cnRes)) {
        $calendarNotesByDate[$cn['note_date']][] = $cn;
    }
}

function renderCalendarNotePill($note) {
    $tooltip = $note['title'] . (trim($note['notes'] ?? '') !== '' ? "\n" . $note['notes'] : '');
    return '<a href="javascript:void(0);" class="cal-task-pill cal-note-pill" title="' . htmlspecialchars($tooltip) . '" onclick="event.stopPropagation(); deleteCalendarNote(' . intval($note['id']) . ', ' . htmlspecialchars(json_encode($note['title']), ENT_QUOTES, 'UTF-8') . ');"><i class="fa-regular fa-calendar me-1"></i>' . htmlspecialchars($note['title']) . '</a>';
}

function getTaskBlockClass($status) {
    return 'cal-task-block task-status-' . strtolower(str_replace(' ', '-', $status ?: 'New'));
}

function getTaskTimeLabel($task) {
    return !empty($task['is_all_day']) ? 'All Day' : date('h:i A', strtotime($task['start_time'])) . ' - ' . date('h:i A', strtotime($task['end_time']));
}

function renderTaskTimeBlock($task) {
    $json = htmlspecialchars(json_encode($task), ENT_QUOTES, 'UTF-8');
    $style = getCalendarSlotStyle($task['start_time'], $task['end_time']);
    $html = '<div class="cal-appointment-block ' . getTaskBlockClass($task['status']) . '" style="' . $style . '" title="Task: ' . htmlspecialchars($task['task_name']) . '" onclick="event.stopPropagation(); openTaskDetails(' . $json . ');">';
    $html .= '<div class="fw-bold text-truncate"><i class="fa-solid fa-list-check me-1"></i>' . htmlspecialchars($task['task_name']) . '</div>';
    $html .= '<div class="small text-truncate">' . getTaskTimeLabel($task) . ' • ' . htmlspecialchars($task['status']) . '</div>';
    if (!empty($task['assigned_to_name'])) {
        $html .= '<div class="small text-truncate"><i class="fa-regular fa-user me-1"></i>' . htmlspecialchars($task['assigned_to_name']) . '</div>';
    }
    return $html . '</div>';
}

function renderTaskPill($task, $withTime = true) {
    $json = htmlspecialchars(json_encode($task), ENT_QUOTES, 'UTF-8');
    $label = ($withTime && empty($task['is_all_day']) ? date('h:i A', strtotime($task['start_time'])) . ' ' : '') . $task['task_name'];
    return '<a href="javascript:void(0);" class="cal-task-pill ' . getTaskBlockClass($task['status']) . '" title="Task: ' . htmlspecialchars($task['task_name']) . ' (' . getTaskTimeLabel($task) . ')" onclick="event.stopPropagation(); openTaskDetails(' . $json . ');"><i class="fa-solid fa-list-check me-1"></i>' . htmlspecialchars($label) . '</a>';
}

// ALWAYS fetch Today's appointments independently so the right panel always reflects real-time Today data
$todayDateActual = date('Y-m-d');
$todayQuery = "SELECT a.*, p.name as patient_name, p.phone as patient_phone, p.patient_code, p.gender, p.age,
                      TRIM(CONCAT_WS(' ', NULLIF(d.title, ''), d.first_name, NULLIF(d.middle_name, ''), d.surname)) as doctor_name,
                      d.color as doctor_color,
                      COALESCE((SELECT SUM(due_amount) FROM invoices WHERE patient_id = a.patient_id), 0) AS total_due
               FROM appointments a 
               LEFT JOIN patients p ON a.patient_id = p.id 
               LEFT JOIN doctors d ON a.doctor_id = d.id 
               WHERE a.appointment_date = '$todayDateActual'
               ORDER BY a.start_time ASC";
$todayRes = mysqli_query($conn, $todayQuery);
$todayAppointmentsList = [];
if ($todayRes) {
    while ($tRow = mysqli_fetch_assoc($todayRes)) {
        $todayAppointmentsList[] = $tRow;
    }
}

// Side panel summary counters for Today's appointments
$totalToday = count($todayAppointmentsList);
$scheduledCount = 0;
$inProgressCount = 0;
$engagedCount = 0;
$outCount = 0;
$cancelledCount = 0;
$todayCategoriesMap = [];
$todayDoctorsMap = [];

foreach ($todayAppointmentsList as $item) {
    $st = strtolower($item['status'] ?? '');
    if ($st === 'scheduled' || $st === 'confirmed') $scheduledCount++;
    elseif ($st === 'in-progress' || $st === 'in progress') $inProgressCount++;
    elseif ($st === 'engaged') $engagedCount++;
    elseif ($st === 'completed' || $st === 'out') $outCount++;
    elseif ($st === 'cancelled') $cancelledCount++;

    // Find category for this today's appointment
    $itemPurpose = $item['purpose'] ?? '';
    $matchedCat = 'Consultation';
    foreach ($treatmentCategories as $tc) {
        if (!empty($tc['name']) && $tc['name'] !== 'Not Specified' && stripos($itemPurpose, $tc['name']) !== false) {
            $matchedCat = $tc['name'];
            break;
        }
    }
    if (!isset($todayCategoriesMap[$matchedCat])) {
        $todayCategoriesMap[$matchedCat] = 0;
    }
    $todayCategoriesMap[$matchedCat]++;

    // Find doctor for this today's appointment
    $docName = trim($item['doctor_name'] ?? '') !== '' ? $item['doctor_name'] : 'Doctor';
    if (!isset($todayDoctorsMap[$docName])) {
        $todayDoctorsMap[$docName] = 0;
    }
    $todayDoctorsMap[$docName]++;
}
?>

<div class="calendar-layout-wrapper">
    <!-- Left Main Calendar Grid Area -->
    <div class="calendar-main-area">
        <!-- Calendar Sub-toolbar -->
        <div class="calendar-toolbar">
            <div class="calendar-nav-controls">
                <a href="<?php echo BASE_URL; ?>/calendar?view=<?php echo $view; ?>&date=<?php echo $prevDate; ?>" class="calendar-arrow-btn" title="Previous">
                    <i class="fa-solid fa-chevron-left"></i>
                </a>
                <a href="<?php echo BASE_URL; ?>/calendar?view=<?php echo $view; ?>&date=<?php echo $nextDate; ?>" class="calendar-arrow-btn" title="Next">
                    <i class="fa-solid fa-chevron-right"></i>
                </a>
                <span class="calendar-date-display">
                    <?php echo $dateLabel; ?>
                </span>
            </div>

            <!-- View switchers -->
            <div class="calendar-view-buttons">
                <a href="<?php echo BASE_URL; ?>/calendar?view=day&date=<?php echo date('Y-m-d'); ?>" class="cal-view-btn <?php echo ($view === 'day' && $selectedDate === date('Y-m-d')) ? 'active fw-bold' : ''; ?>">Today</a>
                <a href="<?php echo BASE_URL; ?>/calendar?view=day&date=<?php echo $selectedDate; ?>" class="cal-view-btn <?php echo ($view === 'day' && $selectedDate !== date('Y-m-d')) ? 'active' : ''; ?>">Day</a>
                <a href="<?php echo BASE_URL; ?>/calendar?view=week&date=<?php echo $selectedDate; ?>" class="cal-view-btn <?php echo ($view === 'week') ? 'active' : ''; ?>">Week</a>
                <a href="<?php echo BASE_URL; ?>/calendar?view=month&date=<?php echo $selectedDate; ?>" class="cal-view-btn <?php echo ($view === 'month') ? 'active' : ''; ?>">Month</a>
                <a href="<?php echo BASE_URL; ?>/calendar?view=schedule&date=<?php echo $selectedDate; ?>" class="cal-view-btn <?php echo ($view === 'schedule') ? 'active' : ''; ?>">Schedule</a>
                <a href="<?php echo BASE_URL; ?>/calendar?view=doctor&date=<?php echo $selectedDate; ?>" class="cal-view-btn <?php echo ($view === 'doctor') ? 'active' : ''; ?>">Doctor / Operatory</a>
                <!-- Open Quick Appointment Modal Button -->
                <?php if (has_permission('appointment', 'entry')): ?>
                <button type="button" class="btn-step-next ms-2" onclick="openAptModal('<?php echo ($selectedDate >= date('Y-m-d')) ? $selectedDate : date('Y-m-d'); ?>', '<?php echo date('H:i'); ?>')">
                    <i class="fa-solid fa-plus small"></i> Book
                </button>
                <?php endif; ?>
            </div>
        </div>

        <!-- ================= VIEW 1: WEEK VIEW ================= -->
        <?php if ($view === 'week'): ?>
            <div class="calendar-days-header">
                <div class="cal-day-cell-header text-muted small fw-bold"></div>
                <?php foreach ($weekDays as $day): ?>
                    <div class="cal-day-cell-header">
                        <div class="cal-day-name"><?php echo $day['day_name']; ?></div>
                        <div class="cal-day-number <?php echo $day['is_today'] ? 'current-active-day' : ''; ?>">
                            <?php echo $day['day_num']; ?>
                        </div>
                        <?php foreach ($calendarNotesByDate[$day['date']] ?? [] as $calNote) echo renderCalendarNotePill($calNote); ?>
                        <?php foreach ($tasksByDate[$day['date']] ?? [] as $task): ?>
                            <?php if (!empty($task['is_all_day'])) echo renderTaskPill($task, false); ?>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="calendar-grid-body">
                <div class="time-slot-label-col">
                    <?php foreach ($timeSlots as $slot): ?>
                        <div class="time-slot-label"><?php echo $slot; ?></div>
                    <?php endforeach; ?>
                </div>

                <?php foreach ($weekDays as $day): ?>
                    <div class="cal-day-column <?php echo $day['is_today'] ? 'today-col' : ''; ?> <?php echo $day['is_sunday'] ? 'off-col' : ''; ?>">
                        <?php if ($day['is_sunday']): ?>
                            <div class="off-col-banner">Weekly Off</div>
                        <?php endif; ?>

                        <?php foreach ($timeSlots as $slot): ?>
                            <?php $slot24 = date('H:i', strtotime($slot)); ?>
                            <div class="cal-hour-cell" onclick="openAptModal('<?php echo $day['date']; ?>', '<?php echo $slot24; ?>')"></div>
                        <?php endforeach; ?>

                        <?php if (isset($appointmentsByDate[$day['date']])): ?>
                            <?php foreach ($appointmentsByDate[$day['date']] as $idx => $apt): ?>
                                <?php 
                                $slotStyle = getCalendarSlotStyle($apt['start_time'], $apt['end_time']);
                                $statusClass = getAptStatusClass($apt['status']);
                                $catColorStyle = getAptCategoryColorStyle($apt['purpose'] ?? '', $treatmentCategories, 0.18, $apt['doctor_color'] ?? '');
                                $combinedStyle = $slotStyle . ' ' . $catColorStyle;
                                ?>
                                <?php
                                $noteTooltipHtml = '';
                                if (!empty($apt['notes'])) {
                                    $noteLines = array_filter(array_map('trim', explode("\n", $apt['notes'])));
                                    $noteTooltipHtml = implode('<br>', array_map('htmlspecialchars', $noteLines));
                                }
                                ?>
                                <div class="cal-appointment-block <?php echo $statusClass; ?>" style="<?php echo htmlspecialchars($combinedStyle, ENT_QUOTES, 'UTF-8'); ?>" <?php if ($noteTooltipHtml !== ''): ?>data-bs-toggle="tooltip" data-bs-html="true" data-bs-placement="top" title="<?php echo htmlspecialchars($noteTooltipHtml, ENT_QUOTES, 'UTF-8'); ?>"<?php endif; ?> onclick="event.stopPropagation(); showAppointmentPopover(event, <?php echo htmlspecialchars(json_encode($apt), ENT_QUOTES, 'UTF-8'); ?>);">
                                    <div class="fw-bold text-truncate">
                                        <a href="<?php echo BASE_URL; ?>/patients/view?id=<?php echo intval($apt['patient_id']); ?>" class="text-reset text-decoration-none cal-apt-patient-link" onclick="event.stopPropagation();"><?php echo htmlspecialchars($apt['patient_name']); ?></a>
                                    </div>
                                    <div class="small text-truncate"><?php echo date('h:i A', strtotime($apt['start_time'])); ?> • <?php echo htmlspecialchars($apt['purpose'] ?? 'Consultation'); ?></div>
                                    <?php if (!empty($apt['doctor_name'])): ?>
                                        <div class="small text-truncate fw-semibold"><i class="fa-solid fa-user-doctor me-1"></i><?php echo htmlspecialchars($apt['doctor_name']); ?></div>
                                    <?php endif; ?>
                                    <?php if (!empty($apt['notes'])): ?>
                                        <div class="small fst-italic">
                                            <?php foreach (array_filter(array_map('trim', explode("\n", $apt['notes']))) as $nLine): ?>
                                                <div class="text-truncate"><i class="fa-regular fa-note-sticky me-1"></i><?php echo htmlspecialchars($nLine); ?></div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                        <?php foreach ($tasksByDate[$day['date']] ?? [] as $task): ?>
                            <?php if (empty($task['is_all_day'])) echo renderTaskTimeBlock($task); ?>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            </div>

        <!-- ================= VIEW 2: DAY VIEW ================= -->
        <?php elseif ($view === 'day'): ?>
            <div class="day-view-header-col">
                <span class="fs-6"><?php echo date('l, d F Y', $timestamp); ?></span>
                <?php if ($selectedDate === date('Y-m-d')): ?>
                    <span class="badge bg-primary ms-2">Today</span>
                <?php endif; ?>
                <?php foreach ($calendarNotesByDate[$selectedDate] ?? [] as $calNote) echo renderCalendarNotePill($calNote); ?>
                <?php foreach ($tasksByDate[$selectedDate] ?? [] as $task): ?>
                    <?php if (!empty($task['is_all_day'])) echo renderTaskPill($task, false); ?>
                <?php endforeach; ?>
            </div>

            <div class="calendar-grid-body cal-grid-day-view">
                <div class="time-slot-label-col">
                    <?php foreach ($timeSlots as $slot): ?>
                        <div class="time-slot-label"><?php echo $slot; ?></div>
                    <?php endforeach; ?>
                </div>

                <div class="cal-day-column today-col">
                    <?php foreach ($timeSlots as $slot): ?>
                        <?php $slot24 = date('H:i', strtotime($slot)); ?>
                        <div class="cal-hour-cell" onclick="openAptModal('<?php echo $selectedDate; ?>', '<?php echo $slot24; ?>')"></div>
                    <?php endforeach; ?>

                    <?php if (isset($appointmentsByDate[$selectedDate])): ?>
                        <?php foreach ($appointmentsByDate[$selectedDate] as $idx => $apt): ?>
                            <?php 
                            $slotStyle = getCalendarSlotStyle($apt['start_time'], $apt['end_time']);
                            $statusClass = getAptStatusClass($apt['status']);
                            $catColorStyle = getAptCategoryColorStyle($apt['purpose'] ?? '', $treatmentCategories, 0.18, $apt['doctor_color'] ?? '');
                            $combinedStyle = $slotStyle . ' ' . $catColorStyle;
                            ?>
                            <?php
                            $dayNoteTooltipHtml = '';
                            if (!empty($apt['notes'])) {
                                $dayNoteLines = array_filter(array_map('trim', explode("\n", $apt['notes'])));
                                $dayNoteTooltipHtml = implode('<br>', array_map('htmlspecialchars', $dayNoteLines));
                            }
                            ?>
                            <div class="cal-appointment-block <?php echo $statusClass; ?>" style="<?php echo htmlspecialchars($combinedStyle, ENT_QUOTES, 'UTF-8'); ?>" <?php if ($dayNoteTooltipHtml !== ''): ?>data-bs-toggle="tooltip" data-bs-html="true" data-bs-placement="top" title="<?php echo htmlspecialchars($dayNoteTooltipHtml, ENT_QUOTES, 'UTF-8'); ?>"<?php endif; ?> onclick="event.stopPropagation(); showAppointmentPopover(event, <?php echo htmlspecialchars(json_encode($apt), ENT_QUOTES, 'UTF-8'); ?>);">
                                <div class="fw-bold text-truncate">
                                    <a href="<?php echo BASE_URL; ?>/patients/view?id=<?php echo intval($apt['patient_id']); ?>" class="text-reset text-decoration-none cal-apt-patient-link" onclick="event.stopPropagation();"><?php echo htmlspecialchars($apt['patient_name']); ?><?php echo !empty($apt['patient_code']) ? ' (' . htmlspecialchars($apt['patient_code']) . ')' : ''; ?></a>
                                </div>
                                <div class="small text-truncate"><i class="fa-regular fa-clock me-1"></i><?php echo date('h:i A', strtotime($apt['start_time'])); ?> - <?php echo htmlspecialchars($apt['purpose'] ?? 'Dental Consultation'); ?></div>
                                <?php if (!empty($apt['doctor_name'])): ?>
                                    <div class="small text-truncate fw-semibold"><i class="fa-solid fa-user-doctor me-1"></i><?php echo htmlspecialchars($apt['doctor_name']); ?></div>
                                <?php endif; ?>
                                <?php if (!empty($apt['notes'])): ?>
                                    <div class="small fst-italic">
                                        <?php foreach (array_filter(array_map('trim', explode("\n", $apt['notes']))) as $nLine): ?>
                                            <div class="text-truncate"><i class="fa-regular fa-note-sticky me-1"></i><?php echo htmlspecialchars($nLine); ?></div>
                                        <?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    <?php foreach ($tasksByDate[$selectedDate] ?? [] as $task): ?>
                        <?php if (empty($task['is_all_day'])) echo renderTaskTimeBlock($task); ?>
                    <?php endforeach; ?>
                </div>
            </div>

        <!-- ================= VIEW 3: MONTH VIEW ================= -->
        <?php elseif ($view === 'month'): ?>
            <div class="cal-month-grid">
                <div class="cal-month-days-header">
                    <div>SUN</div><div>MON</div><div>TUE</div><div>WED</div><div>THU</div><div>FRI</div><div>SAT</div>
                </div>

                <div class="cal-month-matrix">
                    <?php
                    $daysInMonth = date('t', $timestamp);
                    $firstDayWeekday = date('w', strtotime($firstDayOfMonth));
                    
                    for ($blank = 0; $blank < $firstDayWeekday; $blank++) {
                        echo '<div class="cal-month-cell other-month"></div>';
                    }

                    for ($d = 1; $d <= $daysInMonth; $d++) {
                        $cellDate = date('Y-m-', $timestamp) . sprintf("%02d", $d);
                        $isTodayCell = ($cellDate === date('Y-m-d'));
                        $cellAppointments = $appointmentsByDate[$cellDate] ?? [];

                        echo '<div class="cal-month-cell ' . ($isTodayCell ? 'today-cell' : '') . '" onclick="openAptModal(\'' . $cellDate . '\', \'10:00\')">';
                        echo '<div class="d-flex justify-content-between align-items-center">';
                        echo '<span class="cal-month-date-number ' . ($isTodayCell ? 'today-badge' : '') . '">' . $d . '</span>';
                        if (!empty($cellAppointments)) {
                            echo '<span class="badge bg-primary-subtle text-primary" style="font-size: 0.65rem;">' . count($cellAppointments) . '</span>';
                        }
                        echo '</div>';

                        foreach ($cellAppointments as $apt) {
                            $monthCatColorStyle = getAptCategoryColorStyle($apt['purpose'] ?? '', $treatmentCategories, 0.22, $apt['doctor_color'] ?? '');
                            echo '<a href="javascript:void(0);" onclick="event.stopPropagation(); showAppointmentPopover(event, ' . htmlspecialchars(json_encode($apt), ENT_QUOTES, 'UTF-8') . ');" class="cal-month-event-pill" style="' . htmlspecialchars($monthCatColorStyle, ENT_QUOTES, 'UTF-8') . '" title="' . htmlspecialchars($apt['patient_name']) . '">';
                            echo date('h:i A', strtotime($apt['start_time'])) . ' ' . htmlspecialchars($apt['patient_name']);
                            echo '</a>';
                        }
                        foreach ($calendarNotesByDate[$cellDate] ?? [] as $calNote) {
                            echo renderCalendarNotePill($calNote);
                        }
                        foreach ($tasksByDate[$cellDate] ?? [] as $task) {
                            echo renderTaskPill($task);
                        }
                        echo '</div>';
                    }
                    ?>
                </div>
            </div>

        <!-- ================= VIEW 4: SCHEDULE / AGENDA VIEW ================= -->
        <?php elseif ($view === 'schedule'): ?>
            <div class="cal-schedule-view">
                <?php if (!empty($tasksByDate)): ?>
                    <div class="cal-schedule-date-header">
                        <i class="fa-solid fa-list-check text-primary"></i>
                        <span>Tasks</span>
                    </div>
                    <?php foreach ($tasksByDate as $taskDate => $dayTasks): ?>
                        <?php foreach ($dayTasks as $task): ?>
                            <div class="patient-list-item bg-white border rounded mb-2 cal-clickable-item" onclick="openTaskDetails(<?php echo htmlspecialchars(json_encode($task), ENT_QUOTES, 'UTF-8'); ?>);">
                                <div class="d-flex align-items-center gap-3">
                                    <div class="patient-avatar-box"><i class="fa-solid fa-list-check"></i></div>
                                    <div>
                                        <div class="patient-title-text"><?php echo htmlspecialchars($task['task_name']); ?></div>
                                        <div class="patient-subtitle-text">
                                            <?php echo htmlspecialchars(implode(' • ', array_filter([$task['project_name'] ?? '', $task['patient_name'] ?? '']))); ?>
                                        </div>
                                    </div>
                                </div>
                                <div class="text-muted small">
                                    <i class="fa-regular fa-calendar text-primary me-1"></i><?php echo date('d M Y', strtotime($taskDate)); ?>,
                                    <?php echo getTaskTimeLabel($task); ?>
                                </div>
                                <div class="text-muted small">
                                    <i class="fa-regular fa-user me-1 text-secondary"></i><?php echo htmlspecialchars($task['assigned_to_name'] ?: 'Unassigned'); ?>
                                </div>
                                <div>
                                    <span class="badge bg-warning-subtle text-warning-emphasis"><?php echo htmlspecialchars($task['status']); ?></span>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endforeach; ?>
                <?php endif; ?>
                <?php if (!empty($scheduleList)): ?>
                    <?php 
                    $currentGroupDate = '';
                    foreach ($scheduleList as $item): 
                        if ($currentGroupDate !== $item['appointment_date']):
                            $currentGroupDate = $item['appointment_date'];
                    ?>
                        <div class="cal-schedule-date-header">
                            <i class="fa-regular fa-calendar text-primary"></i>
                            <span><?php echo date('l, d F Y', strtotime($currentGroupDate)); ?></span>
                            <?php if ($currentGroupDate === date('Y-m-d')): ?>
                                <span class="badge bg-danger ms-2">Today</span>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                        <div class="patient-list-item bg-white border rounded mb-2 cal-clickable-item" onclick="showAppointmentPopover(event, <?php echo htmlspecialchars(json_encode($item), ENT_QUOTES, 'UTF-8'); ?>);">
                            <div class="d-flex align-items-center gap-3">
                                <div class="patient-avatar-box">
                                    <i class="fa-regular fa-user"></i>
                                </div>
                                <div>
                                    <div class="patient-title-text">
                                        <a href="<?php echo BASE_URL; ?>/patients/view?id=<?php echo intval($item['patient_id']); ?>" class="text-reset text-decoration-none cal-apt-patient-link" onclick="event.stopPropagation();"><?php echo htmlspecialchars($item['patient_name']); ?></a>
                                    </div>
                                    <div class="patient-subtitle-text"><?php echo !empty($item['patient_code']) ? htmlspecialchars($item['patient_code']) . ' • ' : ''; ?><?php echo htmlspecialchars($item['purpose'] ?? 'Consultation'); ?></div>
                                    <?php if (!empty($item['doctor_name'])): ?>
                                        <div class="small text-muted fw-semibold"><i class="fa-solid fa-user-doctor me-1"></i><?php echo htmlspecialchars($item['doctor_name']); ?></div>
                                    <?php endif; ?>
                                    <?php if (!empty($item['notes'])): ?>
                                        <div class="small fst-italic text-muted">
                                            <?php foreach (array_filter(array_map('trim', explode("\n", $item['notes']))) as $nLine): ?>
                                                <div><i class="fa-regular fa-note-sticky me-1"></i><?php echo htmlspecialchars($nLine); ?></div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="text-muted small">
                                <i class="fa-regular fa-clock text-primary me-1"></i>
                                <?php echo date('h:i A', strtotime($item['start_time'])); ?> - <?php echo date('h:i A', strtotime($item['end_time'])); ?>
                            </div>

                            <div class="text-muted small">
                                <i class="fa-solid fa-user-doctor me-1 text-secondary"></i>
                                <?php echo htmlspecialchars(trim($item['doctor_name'] ?? '') !== '' ? $item['doctor_name'] : 'Doctor'); ?>
                            </div>

                            <div>
                                <span class="badge bg-primary-subtle text-primary"><?php echo htmlspecialchars($item['status']); ?></span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="empty-state-box">
                        No scheduled appointments found for this period
                    </div>
                <?php endif; ?>
            </div>

        <!-- ================= VIEW 5: DOCTOR / OPERATORY VIEW ================= -->
        <?php elseif ($view === 'doctor'): ?>
            <div class="cal-doctor-view-header">
                <div class="cal-doctor-cell-header text-muted small fw-bold">Time</div>
                <?php foreach ($doctors as $doc): ?>
                    <div class="cal-doctor-cell-header">
                        <div class="cal-doctor-name"><i class="fa-solid fa-user-doctor me-1 text-primary"></i><?php echo htmlspecialchars($doc['name']); ?></div>
                        <div class="cal-doctor-speciality"><?php echo htmlspecialchars($doc['speciality']); ?></div>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="cal-doctor-grid-body">
                <div class="time-slot-label-col">
                    <?php foreach ($timeSlots as $slot): ?>
                        <div class="time-slot-label"><?php echo $slot; ?></div>
                    <?php endforeach; ?>
                </div>

                <?php foreach ($doctors as $doc): ?>
                    <div class="cal-doctor-column">
                        <?php foreach ($timeSlots as $slot): ?>
                            <?php $slot24 = date('H:i', strtotime($slot)); ?>
                            <div class="cal-hour-cell" onclick="openAptModal('<?php echo $selectedDate; ?>', '<?php echo $slot24; ?>', <?php echo $doc['id']; ?>)"></div>
                        <?php endforeach; ?>

                        <?php if (isset($appointmentsByDoctor[$doc['id']])): ?>
                            <?php foreach ($appointmentsByDoctor[$doc['id']] as $idx => $dApp): ?>
                                <?php 
                                $slotStyle = getCalendarSlotStyle($dApp['start_time'], $dApp['end_time']);
                                $statusClass = getAptStatusClass($dApp['status']);
                                $catColorStyle = getAptCategoryColorStyle($dApp['purpose'] ?? '', $treatmentCategories, 0.18, $dApp['doctor_color'] ?? '');
                                $combinedStyle = $slotStyle . ' ' . $catColorStyle;
                                ?>
                                <?php
                                $docNoteTooltipHtml = '';
                                if (!empty($dApp['notes'])) {
                                    $docNoteLines = array_filter(array_map('trim', explode("\n", $dApp['notes'])));
                                    $docNoteTooltipHtml = implode('<br>', array_map('htmlspecialchars', $docNoteLines));
                                }
                                ?>
                                <div class="cal-appointment-block <?php echo $statusClass; ?>" style="<?php echo htmlspecialchars($combinedStyle, ENT_QUOTES, 'UTF-8'); ?>" <?php if ($docNoteTooltipHtml !== ''): ?>data-bs-toggle="tooltip" data-bs-html="true" data-bs-placement="top" title="<?php echo htmlspecialchars($docNoteTooltipHtml, ENT_QUOTES, 'UTF-8'); ?>"<?php endif; ?> onclick="event.stopPropagation(); showAppointmentPopover(event, <?php echo htmlspecialchars(json_encode($dApp), ENT_QUOTES, 'UTF-8'); ?>);">
                                    <div class="fw-bold text-truncate">
                                        <a href="<?php echo BASE_URL; ?>/patients/view?id=<?php echo intval($dApp['patient_id']); ?>" class="text-reset text-decoration-none cal-apt-patient-link" onclick="event.stopPropagation();"><?php echo htmlspecialchars($dApp['patient_name']); ?></a>
                                    </div>
                                    <div class="small text-truncate"><?php echo date('h:i A', strtotime($dApp['start_time'])); ?> • <?php echo htmlspecialchars($dApp['purpose'] ?? 'Consultation'); ?></div>
                                    <?php if (!empty($dApp['doctor_name'])): ?>
                                        <div class="small text-truncate fw-semibold"><i class="fa-solid fa-user-doctor me-1"></i><?php echo htmlspecialchars($dApp['doctor_name']); ?></div>
                                    <?php endif; ?>
                                    <?php if (!empty($dApp['notes'])): ?>
                                        <div class="small fst-italic">
                                            <?php foreach (array_filter(array_map('trim', explode("\n", $dApp['notes']))) as $nLine): ?>
                                                <div class="text-truncate"><i class="fa-regular fa-note-sticky me-1"></i><?php echo htmlspecialchars($nLine); ?></div>
                                            <?php endforeach; ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- Right Side Panel matching screenshot -->
    <div class="calendar-sidebar-panel">
        <!-- Top Navigator with chevron -->
        <div class="cal-panel-header">
            <i class="fa-solid fa-chevron-right text-muted small"></i>
            <div class="cal-panel-title-nav">
                <a href="<?php echo BASE_URL; ?>/calendar?view=<?php echo $view; ?>&date=<?php echo date('Y-m-d', strtotime('-1 day', $timestamp)); ?>" class="text-secondary text-decoration-none">
                    <i class="fa-solid fa-chevron-left small"></i>
                </a>
                <span>Today</span>
                <a href="<?php echo BASE_URL; ?>/calendar?view=<?php echo $view; ?>&date=<?php echo date('Y-m-d', strtotime('+1 day', $timestamp)); ?>" class="text-secondary text-decoration-none">
                    <i class="fa-solid fa-chevron-right small"></i>
                </a>
            </div>
            <div></div>
        </div>

        <!-- Tabs: Appointments -->
        <div class="cal-panel-tabs">
            <span class="cal-panel-tab active">Appointments</span>
        </div>

        <!-- Status Filter Buttons Row (Dynamic counts for Today) -->
        <div class="cal-status-row">
            <span class="cal-status-btn cal-stat-all active" data-status-filter="all" title="Total Today"><?php echo $totalToday; ?></span>
            <span class="cal-status-btn cal-stat-sch" data-status-filter="sch" title="Scheduled / Confirmed">Sch<br><?php echo $scheduledCount; ?></span>
            <span class="cal-status-btn cal-stat-in" data-status-filter="in" title="In Progress">In<br><?php echo $inProgressCount; ?></span>
            <span class="cal-status-btn cal-stat-eng" data-status-filter="eng" title="Engaged">Eng<br><?php echo $engagedCount; ?></span>
            <span class="cal-status-btn cal-stat-out" data-status-filter="out" title="Out / Completed">Out<br><?php echo $outCount; ?></span>
            <span class="cal-status-btn cal-stat-canc" data-status-filter="canc" title="Cancelled">Canc<br><?php echo $cancelledCount; ?></span>
            <a href="<?php echo BASE_URL; ?>/calendar?view=<?php echo $view; ?>&date=<?php echo $selectedDate; ?>" class="text-muted text-decoration-none ms-1" title="Refresh">
                <i class="fa-solid fa-rotate-right"></i>
            </a>
        </div>

        <!-- Collapsible Filter Accordions with counts (Only show categories present in today's appointments) -->
        <div class="cal-collapse-row" onclick="toggleSidebarAccordion('categoriesCollapse')">
            <span>Treatment Categories (<?php echo count($todayCategoriesMap); ?>)</span>
            <i class="fa-solid fa-chevron-down small text-muted" id="icon_categoriesCollapse"></i>
        </div>
        <div id="categoriesCollapse" class="d-none px-3 py-2 bg-light border-bottom small">
            <?php if (!empty($todayCategoriesMap)): ?>
                <?php foreach ($todayCategoriesMap as $catName => $count): ?>
                    <div class="d-flex justify-content-between py-1 text-muted">
                        <span><?php echo htmlspecialchars($catName); ?></span>
                        <span class="badge bg-secondary-subtle text-secondary"><?php echo $count; ?></span>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="py-1 text-muted">No appointments today</div>
            <?php endif; ?>
        </div>

        <div class="cal-collapse-row" onclick="toggleSidebarAccordion('doctorsCollapse')">
            <span>Doctors (<?php echo count($todayDoctorsMap); ?>)</span>
            <i class="fa-solid fa-chevron-down small text-muted" id="icon_doctorsCollapse"></i>
        </div>
        <div id="doctorsCollapse" class="d-none px-3 py-2 bg-light border-bottom small">
            <?php if (!empty($todayDoctorsMap)): ?>
                <?php foreach ($todayDoctorsMap as $dName => $count): ?>
                    <div class="d-flex justify-content-between py-1 text-muted">
                        <span><?php echo htmlspecialchars($dName); ?></span>
                        <span class="badge bg-secondary-subtle text-secondary"><?php echo $count; ?></span>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="py-1 text-muted">No doctor appointments today</div>
            <?php endif; ?>
        </div>

        <!-- Patient Appointment Mini Cards in Right Panel (100% Dynamic for Today) -->
        <div class="mt-2">
            <?php if (!empty($todayAppointmentsList)): ?>
                <?php foreach ($todayAppointmentsList as $tApp): ?>
                    <?php 
                    $durDisplay = '30 min';
                    if (!empty($tApp['start_time']) && !empty($tApp['end_time'])) {
                        $sP = explode(':', $tApp['start_time']);
                        $eP = explode(':', $tApp['end_time']);
                        $diffM = (intval($eP[0]) * 60 + intval($eP[1])) - (intval($sP[0]) * 60 + intval($sP[1]));
                        if ($diffM > 0) $durDisplay = $diffM . ' min';
                    }
                    $statusBadgeText = 'Sch';
                    $statusBadgeClass = 'bg-primary-subtle text-primary';
                    $borderColor = '#2563eb';
                    $stLower = strtolower($tApp['status'] ?? '');
                    $statusGroup = ($stLower === 'scheduled' || $stLower === 'confirmed') ? 'sch' : 'other';
                    if ($stLower === 'in-progress' || $stLower === 'in progress') {
                        $statusGroup = 'in';
                        $statusBadgeText = 'In';
                        $statusBadgeClass = 'bg-danger-subtle text-danger';
                        $borderColor = '#ea580c';
                    } elseif ($stLower === 'engaged') {
                        $statusGroup = 'eng';
                        $statusBadgeText = 'Eng';
                        $statusBadgeClass = 'bg-warning-subtle text-warning';
                        $borderColor = '#f97316';
                    } elseif ($stLower === 'completed' || $stLower === 'out') {
                        $statusGroup = 'out';
                        $statusBadgeText = 'Out';
                        $statusBadgeClass = 'bg-success-subtle text-success';
                        $borderColor = '#16a34a';
                    } elseif ($stLower === 'cancelled') {
                        $statusGroup = 'canc';
                        $statusBadgeText = 'Canc';
                        $statusBadgeClass = 'bg-secondary-subtle text-secondary';
                        $borderColor = '#94a3b8';
                    }
                    ?>
                    <div class="apt-mini-card" data-status-group="<?php echo $statusGroup; ?>"
                         style="border-left-color: <?php echo $borderColor; ?>;"
                         onmouseenter="showAppointmentPopover(event, <?php echo htmlspecialchars(json_encode($tApp), ENT_QUOTES, 'UTF-8'); ?>)"
                         onclick="showAppointmentPopover(event, <?php echo htmlspecialchars(json_encode($tApp), ENT_QUOTES, 'UTF-8'); ?>)">
                        <div class="apt-mini-title">
                            <a href="<?php echo BASE_URL; ?>/patients/view?id=<?php echo intval($tApp['patient_id']); ?>" class="text-reset text-decoration-none cal-apt-patient-link" onclick="event.stopPropagation();"><?php echo htmlspecialchars($tApp['patient_name'] ?? 'Patient'); ?></a>
                        </div>
                        <?php if (!empty($tApp['doctor_name'])): ?>
                            <div class="small text-muted fw-semibold mb-1"><i class="fa-solid fa-user-doctor me-1"></i><?php echo htmlspecialchars($tApp['doctor_name']); ?></div>
                        <?php endif; ?>
                        <div class="apt-mini-sub">
                            <i class="fa-regular fa-clock text-danger"></i>
                            <span><?php echo date('h:i A', strtotime($tApp['start_time'])); ?> (<?php echo $durDisplay; ?>)</span>
                        </div>
                        <div class="apt-mini-actions">
                            <i class="fa-regular fa-thumbs-up" title="Check in" onclick="event.stopPropagation(); quickUpdateAptStatus(<?php echo $tApp['id']; ?>, 'In-Progress');"></i>
                            <i class="fa-solid fa-reply" title="Reschedule" onclick="event.stopPropagation(); openEditAppointmentModal(<?php echo htmlspecialchars(json_encode($tApp), ENT_QUOTES, 'UTF-8'); ?>);"></i>
                            <span class="badge <?php echo $statusBadgeClass; ?>" style="font-size: 0.65rem;"><?php echo $statusBadgeText; ?></span>
                        </div>
                    </div>
                <?php endforeach; ?>
                <div id="calStatusEmpty" class="empty-state-box text-center p-3 text-muted small d-none">
                    No appointments for this status
                </div>
            <?php else: ?>
                <div class="empty-state-box text-center p-3 text-muted small">
                    No appointments for today
                </div>
            <?php endif; ?>
        </div>
        <script>
            document.querySelectorAll('.cal-status-btn[data-status-filter]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    const filter = btn.dataset.statusFilter;
                    document.querySelectorAll('.cal-status-btn[data-status-filter]').forEach(b => b.classList.toggle('active', b === btn));
                    let visible = 0;
                    document.querySelectorAll('.apt-mini-card[data-status-group]').forEach(function (card) {
                        const show = filter === 'all' || card.dataset.statusGroup === filter;
                        card.style.display = show ? '' : 'none';
                        if (show) visible++;
                    });
                    const emptyBox = document.getElementById('calStatusEmpty');
                    if (emptyBox) emptyBox.classList.toggle('d-none', visible > 0);
                });
            });
        </script>
    </div>
</div>

<!-- ================= MODAL: ADD / UPDATE APPOINTMENT ================= -->
<style>
    .du-doctor-select { position: relative; }
    .du-doctor-toggle { cursor: pointer; min-height: 38px; display: flex; flex-wrap: wrap; gap: 4px; align-items: center; }
    .du-doctor-toggle .du-placeholder { color: #94a3b8; }
    .du-chip { background: #eef2ff; color: var(--theme-primary); border-radius: 12px; padding: 1px 8px; font-size: 0.72rem; }
    .du-doctor-menu { position: absolute; left: 0; right: 0; top: calc(100% + 2px); background: #fff; border: 1px solid #cbd5e1; border-radius: 4px; box-shadow: 0 6px 18px rgba(15, 23, 42, .12); z-index: 20; max-height: 240px; overflow-y: auto; }
    .du-doctor-menu input[type="search"] { border: 0; border-bottom: 1px solid #e2e8f0; width: 100%; padding: 6px 10px; font-size: 0.78rem; outline: none; }
    .du-doctor-option { display: flex; align-items: center; gap: 8px; padding: 6px 10px; font-size: 0.8rem; cursor: pointer; margin: 0; }
    .du-doctor-option:hover { background: #f1f5f9; }
    .cal-appointment-block.cal-task-block { left: 55%; right: 4px; z-index: 11; border-left-width: 3px; border-left-style: solid; }
    #aptTabRecurringTask .form-inputs-col > .row { margin-bottom: 18px !important; }
    #aptTabRecurringTask .form-inputs-col > .row:last-child { margin-bottom: 0 !important; }
    #aptTabRecurringTask .task-checkbox-group { margin-top: 16px; }
    .cal-task-pill { display: block; font-size: 0.68rem; padding: 2px 4px; margin-top: 2px; border-radius: 2px; border-left: 3px solid; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; text-decoration: none; text-align: left; }
    .day-view-header-col .cal-task-pill { display: inline-block; max-width: 220px; margin-left: 8px; vertical-align: middle; }
    .task-status-new { background: #fef3c7; border-left-color: #d97706 !important; color: #92400e; }
    .task-status-in-progress { background: #dbeafe; border-left-color: #2563eb !important; color: #1e3a8a; }
    .task-status-done { background: #dcfce7; border-left-color: #16a34a !important; color: #14532d; }
    .task-status-cancel { background: #f1f5f9; border-left-color: #94a3b8 !important; color: #64748b; text-decoration: line-through; }
    .cal-note-pill { background: #ede9fe; border-left-color: #7c3aed !important; color: #4c1d95; }
    .quick-add-wrap { flex-wrap: wrap; }
</style>
<div id="aptModal" class="custom-modal-backdrop d-none">
    <div class="apt-modal-dialog">
        <!-- Edit Modal Top Header (shown during Edit mode) -->
        <div id="aptEditModalHeader" class="d-none">
            <div class="d-flex align-items-center justify-content-between p-3 border-bottom">
                <div class="flex-grow-1 text-center">
                    <span class="fs-6 fw-bold" style="color: #09094e;" id="aptEditModalTitle">Update Appointment</span>
                </div>
                <button type="button" class="modal-close-icon text-danger" onclick="closeAptModal()"><i class="fa-solid fa-xmark"></i></button>
            </div>
        </div>

        <!-- Top Tab Bar: Appointment, Task, Doctor Unavailable + Red Close Cross (shown in Add/Book mode) -->
        <div class="apt-modal-top-tabs" id="aptModalTopTabs">
            <div class="apt-main-tab-group">
                <button type="button" class="apt-main-tab-btn active" id="tab_btn_apt" onclick="switchMainAptTab('appointment')">Appointment</button>
                <button type="button" class="apt-main-tab-btn <?php echo has_task_access('entry') ? '' : 'd-none'; ?>" id="tab_btn_task" onclick="switchMainAptTab('task')">Task</button>
                <?php if ($canAddUnavailability): ?>
                <button type="button" class="apt-main-tab-btn" id="tab_btn_unavail" onclick="switchMainAptTab('unavailable')">Doctor Unavailable</button>
                <?php endif; ?>
            </div>
            <button type="button" class="modal-close-icon" onclick="closeAptModal()"><i class="fa-solid fa-xmark"></i></button>
        </div>

        <!-- Appointment Sub Tabs: Single Appointment, Appointment Series, Group Appointment -->
        <div class="apt-sub-tabs-bar" id="sub_tabs_bar_apt">
            <button type="button" class="apt-sub-tab-btn active" id="subTabBtnSingle" onclick="switchAptSubTab('single')">Single Appointment</button>
            <button type="button" class="apt-sub-tab-btn" id="subTabBtnSeries" onclick="switchAptSubTab('series')">Appointment Series</button>
            <button type="button" class="apt-sub-tab-btn" id="subTabBtnGroup" onclick="switchAptSubTab('group')">Group Appointment</button>
        </div>

        <!-- Task Sub Tabs: Single Task, Recurring Tasks, Show on Calendar -->
        <div class="apt-sub-tabs-bar d-none" id="sub_tabs_bar_task">
            <button type="button" class="apt-sub-tab-btn active" id="taskSubTabSingle" onclick="switchTaskSubTab('single')">Single Task</button>
            <button type="button" class="apt-sub-tab-btn" id="taskSubTabRecurring" onclick="switchTaskSubTab('recurring')">Recurring Tasks</button>
            <button type="button" class="apt-sub-tab-btn" id="taskSubTabCalendar" onclick="switchTaskSubTab('calendar')">Show on Calendar</button>
        </div>

        <!-- Modal Form Body -->
        <div class="apt-modal-body-scroll">
            <form method="POST" action="<?php echo BASE_URL; ?>/calendar" id="quickAppointmentForm" onsubmit="return validateAppointmentForm(event)">
                <input type="hidden" name="action" id="modal_form_action" value="quick_appointment">
                <input type="hidden" name="edit_appointment_id" id="modal_edit_apt_id" value="">
                <input type="hidden" name="edit_task_id" id="modal_edit_task_id" value="">
                <input type="hidden" name="apt_mode" id="modal_apt_mode" value="single">
                <input type="hidden" name="redirect_view" value="<?php echo htmlspecialchars($view); ?>">
                <input type="hidden" name="patient_id" id="modal_patient_id" value="">
                <input type="hidden" name="series_patient_id" id="series_modal_patient_id" value="">

                <!-- ================= TAB 1: SINGLE APPOINTMENT ================= -->
                <div id="aptTabSingle">
                <!-- Where Row (Operatory) -->
                <div class="form-section-row">
                    <div class="form-label-col">Where</div>
                    <div class="form-inputs-col">
                        <div class="outline-field-wrap mb-0">
                            <span class="outline-floating-label">Operatory</span>
                            <select name="operatory" class="outline-select" data-creatable-table="operatories">
                                <?php if (!empty($allOperatories)): ?>
                                    <?php foreach ($allOperatories as $idx => $op): ?>
                                        <option value="<?php echo htmlspecialchars($op['name']); ?>" <?php echo ($idx === 0) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($op['name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <option value="Chair 1 (Operatory A)" selected>Chair 1 (Operatory A)</option>
                                    <option value="Chair 2 (Operatory B)">Chair 2 (Operatory B)</option>
                                    <option value="Consultation Room">Consultation Room</option>
                                <?php endif; ?>
                            </select>
                        </div>
                    </div>
                </div>

                <!-- Who Row (Doctor + Patient Autocomplete / + New) -->
                <div class="form-section-row">
                    <div class="form-label-col">Who</div>
                    <div class="form-inputs-col">
                        <div class="row g-2">
                            <div class="col-md-12">
                                <div class="outline-field-wrap">
                                    <span class="outline-floating-label">Doctor<span class="required-star">*</span></span>
                                    <select name="doctor_id" id="modal_doctor_select" class="outline-select" required onchange="updateAvailableTimeSlots()">
                                        <option value="">Select Doctor</option>
                                        <?php foreach ($doctors as $d): ?>
                                            <option value="<?php echo $d['id']; ?>">
                                                <?php echo htmlspecialchars($d['name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-10">
                                <div class="outline-field-wrap mb-0">
                                    <span class="outline-floating-label">Patient<span class="required-star">*</span></span>
                                    <select name="patient_id" id="modal_patient_select" class="outline-select">
                                        <option value="">Select Patient</option>
                                        <?php foreach ($allPatients as $pt): ?>
                                            <option value="<?php echo $pt['id']; ?>">
                                                <?php echo htmlspecialchars($pt['name']); ?> (<?php echo !empty($pt['patient_code']) ? htmlspecialchars($pt['patient_code']) . ' - ' : ''; ?><?php echo htmlspecialchars($pt['phone']); ?>)
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-2">
                                <a href="<?php echo BASE_URL; ?>/patients/create" target="_blank" class="btn-patient-new-inline w-100 justify-content-center">
                                    <i class="fa-solid fa-user-plus small"></i> + New
                                </a>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Purpose Row (Treatment Category + Treatment + Notes) -->
                <div class="form-section-row">
                    <div class="form-label-col">Purpose</div>
                    <div class="form-inputs-col">
                        <div class="row g-2">
                            <div class="col-md-12">
                                <div class="outline-field-wrap">
                                    <span class="outline-floating-label">Treatment Category<span class="required-star">*</span></span>
                                    <select name="treatment_cat" id="single_treatment_cat_select" class="outline-select" data-creatable-table="treatment_categories" onchange="filterSingleTreatmentsByCategory(this.value)">
                                        <option value="">Select Treatment Category</option>
                                        <?php foreach ($treatmentCategories as $tc): ?>
                                            <option value="<?php echo htmlspecialchars($tc['name']); ?>" data-id="<?php echo $tc['id']; ?>">
                                                <?php echo htmlspecialchars($tc['name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-12">
                                <div class="outline-field-wrap">
                                    <span class="outline-floating-label">Treatment</span>
                                    <select name="treatment" id="single_treatment_select" class="outline-select" data-creatable-table="treatments" onchange="onSingleTreatmentSelect(this)">
                                        <option value="">Select Treatment</option>
                                        <?php foreach ($treatmentsList as $tr): ?>
                                            <option value="<?php echo htmlspecialchars($tr['name']); ?>" 
                                                    data-category="<?php echo htmlspecialchars($tr['category']); ?>" 
                                                    data-duration="<?php echo intval($tr['duration_min'] ?? 30); ?>" 
                                                    data-cost="<?php echo htmlspecialchars($tr['cost'] ?? '0'); ?>">
                                                <?php echo htmlspecialchars($tr['name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-12">
                                <textarea name="notes" class="outline-textarea" placeholder="Notes"></textarea>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- When Row (Date + Time + Walk-In + Duration) -->
                <div class="form-section-row">
                    <div class="form-label-col">When</div>
                    <div class="form-inputs-col">
                        <div class="row g-2 align-items-center">
                            <div class="col-md-5">
                                <div class="outline-field-wrap mb-0">
                                    <span class="outline-floating-label">Date (DD MMM, YYYY)</span>
                                    <input type="date" name="appointment_date" id="modal_apt_date" class="outline-input" value="<?php echo date('Y-m-d'); ?>" min="<?php echo date('Y-m-d'); ?>" onchange="updateAvailableTimeSlots()">
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="outline-field-wrap mb-0">
                                    <span class="outline-floating-label">Time (Shift Slot)</span>
                                    <select name="start_time" id="modal_apt_time" class="outline-select">
                                        <!-- Dynamically generated according to selected doctor's shift working hours -->
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-3">
                                <button type="button" class="btn-walkin-toggle w-100" id="btn_walkin" onclick="this.classList.toggle('active')">Walk-In</button>
                            </div>
                            <div class="col-md-6 mt-2">
                                <div class="outline-field-wrap mb-0">
                                    <span class="outline-floating-label">Duration<span class="required-star">*</span></span>
                                    <select name="duration_min" id="modal_duration_select" class="outline-select" onchange="updateAvailableTimeSlots()">
                                        <option value="15">15 min</option>
                                        <option value="30" selected>30 min</option>
                                        <option value="45">45 min</option>
                                        <option value="60">60 min (1 hr)</option>
                                        <option value="90">90 min</option>
                                    </select>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Notifications Row matching screenshot dropdown -->
                <div class="form-section-row">
                    <div class="form-label-col">Notifications</div>
                    <div class="form-inputs-col">
                        <div class="notifications-toggle-header" onclick="toggleNotificationTable()">
                            <span>Patient: WA/SMS. Email on Confirmation. WA/SMS. Email on Reminder</span>
                            <i class="fa-solid fa-chevron-down small" id="notif_chevron"></i>
                        </div>

                        <!-- Dropdown Notifications Table (Exact Replica of Uploaded Image) -->
                        <div id="notif_dropdown_table" class="notification-table-wrap">
                            <table class="notif-table">
                                <thead>
                                    <tr>
                                        <th style="width: 120px;">Notification</th>
                                        <th>Type</th>
                                        <th style="width: 320px;">Day & Time</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <!-- Row 1: Doctor Confirmation -->
                                    <tr>
                                        <td>
                                            <div class="notif-checkbox-stack">
                                                <label class="notif-check-item"><input type="checkbox" name="notif_doc_conf_sms"> SMS/WA</label>
                                                <label class="notif-check-item"><input type="checkbox" name="notif_doc_conf_email"> Email</label>
                                            </div>
                                        </td>
                                        <td>
                                            <div class="notif-type-title">Appointment Confirmation to doctor</div>
                                        </td>
                                        <td></td>
                                    </tr>

                                    <!-- Row 2: Patient Confirmation -->
                                    <tr>
                                        <td>
                                            <div class="notif-checkbox-stack">
                                                <label class="notif-check-item"><input type="checkbox" name="notif_pt_conf_sms" checked> SMS/WA</label>
                                                <label class="notif-check-item"><input type="checkbox" name="notif_pt_conf_email" checked> Email</label>
                                            </div>
                                        </td>
                                        <td>
                                            <div class="notif-type-title">Appointment Confirmation to patient</div>
                                        </td>
                                        <td></td>
                                    </tr>

                                    <!-- Row 3: Doctor Reminder -->
                                    <tr>
                                        <td>
                                            <div class="notif-checkbox-stack">
                                                <label class="notif-check-item"><input type="checkbox" name="notif_doc_rem_sms"> SMS/WA</label>
                                                <label class="notif-check-item"><input type="checkbox" name="notif_doc_rem_email"> Email</label>
                                            </div>
                                        </td>
                                        <td>
                                            <div class="notif-type-title">Appointment Reminder - to doctor</div>
                                        </td>
                                        <td>
                                            <div class="notif-time-input-group">
                                                <div class="outline-field-wrap mb-0 notif-day-wrap">
                                                    <span class="outline-floating-label">Day</span>
                                                    <select name="doc_rem_day" class="outline-select notif-select-day">
                                                        <option value="Appointment Day" selected>Appointment Day</option>
                                                        <option value="Previous Day">Previous Day</option>
                                                        <option value="2 Days Before">2 Days Before</option>
                                                        <option value="3 Days Before">3 Days Before</option>
                                                        <option value="4 Days Before">4 Days Before</option>
                                                        <option value="5 Days Before">5 Days Before</option>
                                                        <option value="6 Days Before">6 Days Before</option>
                                                        <option value="7 Days Before">7 Days Before</option>
                                                    </select>
                                                </div>
                                                <div class="outline-field-wrap mb-0 notif-time-wrap">
                                                    <span class="outline-floating-label">Time H:M...</span>
                                                    <input type="time" name="doc_rem_time" class="outline-input notif-input-time" value="07:30">
                                                </div>
                                            </div>
                                        </td>
                                    </tr>

                                    <!-- Row 4: Patient Reminder -->
                                    <tr>
                                        <td>
                                            <div class="notif-checkbox-stack">
                                                <label class="notif-check-item"><input type="checkbox" name="notif_pt_rem_sms" checked> SMS/WA</label>
                                                <label class="notif-check-item"><input type="checkbox" name="notif_pt_rem_email" checked> Email</label>
                                            </div>
                                        </td>
                                        <td>
                                            <div class="notif-type-title">Appointment Reminder - to patient</div>
                                        </td>
                                        <td>
                                            <div class="notif-time-input-group">
                                                <div class="outline-field-wrap mb-0 notif-day-wrap">
                                                    <span class="outline-floating-label">Day<span class="required-star">*</span></span>
                                                    <select name="pt_rem_day" class="outline-select notif-select-day">
                                                        <option value="Appointment Day" selected>Appointment Day</option>
                                                        <option value="Previous Day">Previous Day</option>
                                                        <option value="2 Days Before">2 Days Before</option>
                                                        <option value="3 Days Before">3 Days Before</option>
                                                        <option value="4 Days Before">4 Days Before</option>
                                                        <option value="5 Days Before">5 Days Before</option>
                                                        <option value="6 Days Before">6 Days Before</option>
                                                        <option value="7 Days Before">7 Days Before</option>
                                                    </select>
                                                </div>
                                                <div class="outline-field-wrap mb-0 notif-time-wrap">
                                                    <span class="outline-floating-label">Time H:M...</span>
                                                    <input type="time" name="pt_rem_time" class="outline-input notif-input-time" value="08:01">
                                                </div>
                                            </div>
                                        </td>
                                    </tr>

                                    <!-- Row 5: Pre Treatment Instruction -->
                                    <tr>
                                        <td>
                                            <div class="notif-checkbox-stack">
                                                <label class="notif-check-item"><input type="checkbox" name="notif_pre_treat_sms"> SMS/WA</label>
                                                <label class="notif-check-item"><input type="checkbox" name="notif_pre_treat_email"> Email</label>
                                            </div>
                                        </td>
                                        <td>
                                            <div class="notif-type-title">Pre treatment instruction to patient</div>
                                        </td>
                                        <td>
                                            <div class="small fw-semibold text-secondary">SMS/WA Before 0 hours</div>
                                            <div class="small fw-semibold text-secondary">Email Before 0 hours</div>
                                            <div class="notif-warning-text">Pre-visit instructions not available for Not Specified category. You can add anytime in Settings > Treatment Category.</div>
                                        </td>
                                    </tr>

                                    <!-- Row 6: Final Reminder -->
                                    <tr>
                                        <td>
                                            <div class="notif-checkbox-stack">
                                                <label class="notif-check-item"><input type="checkbox" name="notif_final_rem_sms"> SMS/WA</label>
                                                <label class="notif-check-item"><input type="checkbox" name="notif_final_rem_email" checked> Email</label>
                                            </div>
                                        </td>
                                        <td>
                                            <div class="notif-type-title">Appointment final reminder to patient</div>
                                        </td>
                                        <td>
                                            <span class="small fw-semibold text-secondary">Before 120 minutes</span>
                                        </td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                </div><!-- End #aptTabSingle -->

                <!-- ================= TAB 2: APPOINTMENT SERIES (Matching Exact User Design) ================= -->
                <div id="aptTabSeries" class="d-none">
                    <!-- Where Row (Operatory) -->
                    <div class="form-section-row">
                        <div class="form-label-col">Where</div>
                        <div class="form-inputs-col">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Operatory</span>
                                <select name="series_operatory" class="outline-select" id="series_operatory_select" data-creatable-table="operatories">
                                    <option value="">Select Operatory</option>
                                    <?php if (!empty($allOperatories)): ?>
                                        <?php foreach ($allOperatories as $op): ?>
                                            <option value="<?php echo htmlspecialchars($op['name']); ?>">
                                                <?php echo htmlspecialchars($op['name']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <option value="Chair 1 (Operatory A)">Chair 1 (Operatory A)</option>
                                        <option value="Chair 2 (Operatory B)">Chair 2 (Operatory B)</option>
                                        <option value="Consultation Room">Consultation Room</option>
                                    <?php endif; ?>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- Who Row (Doctor* + Patient*) -->
                    <div class="form-section-row">
                        <div class="form-label-col">Who</div>
                        <div class="form-inputs-col">
                            <div class="row g-2">
                                <div class="col-md-6">
                                    <div class="outline-field-wrap mb-0">
                                        <span class="outline-floating-label">Doctor<span class="required-star">*</span></span>
                                        <select name="series_doctor_id" id="series_doctor_id" class="outline-select" onchange="updateSeriesAvailableTimeSlots()">
                                            <?php foreach ($doctors as $doc): ?>
                                                <option value="<?php echo $doc['id']; ?>">
                                                <?php echo htmlspecialchars($doc['name']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="outline-field-wrap mb-0">
                                        <span class="outline-floating-label">Patient<span class="required-star">*</span></span>
                                        <select name="series_patient_id" id="series_modal_patient_select" class="outline-select">
                                            <option value="">Select Patient</option>
                                            <?php foreach ($allPatients as $p): ?>
                                                <option value="<?php echo $p['id']; ?>">
                                                    <?php echo htmlspecialchars($p['name']); ?> (<?php echo !empty($p['patient_code']) ? htmlspecialchars($p['patient_code']) . ' - ' : ''; ?><?php echo htmlspecialchars($p['phone']); ?>)
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Purpose Row (Treatment Category* + Appointment Series*) -->
                    <div class="form-section-row">
                        <div class="form-label-col">Purpose</div>
                        <div class="form-inputs-col">
                            <div class="row g-2">
                                <div class="col-md-6">
                                    <div class="outline-field-wrap mb-0">
                                        <span class="outline-floating-label">Treatment Category<span class="required-star">*</span></span>
                                        <select name="series_treatment_cat_id" id="series_treatment_category_select" class="outline-select" data-creatable-table="treatment_categories" onchange="filterSeriesTemplatesByCategory(this.value)">
                                            <option value="0">Select Treatment Category</option>
                                            <?php foreach ($seriesTreatmentCategories as $tc): ?>
                                                <option value="<?php echo $tc['id']; ?>">
                                                    <?php echo htmlspecialchars($tc['name']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="outline-field-wrap mb-0">
                                        <span class="outline-floating-label">Appointment Series<span class="required-star">*</span></span>
                                        <select name="appointment_series_id" id="series_template_select" class="outline-select" onchange="onSeriesTemplateSelect(this.value)">
                                            <option value="">Appointment Series*</option>
                                            <?php foreach ($seriesTemplates as $st): ?>
                                                <option value="<?php echo $st['id']; ?>" 
                                                        data-cat-id="<?php echo $st['treatment_category_id']; ?>"
                                                        data-num="<?php echo $st['num_appointments']; ?>"
                                                        data-visits="<?php echo htmlspecialchars($st['visits_json'] ?? '[]'); ?>"
                                                        data-rem-when="<?php echo htmlspecialchars($st['reminder_when'] ?? 'on Prev day'); ?>"
                                                        data-rem-time="<?php echo htmlspecialchars($st['reminder_time'] ?? '09:00 AM'); ?>">
                                                    <?php echo htmlspecialchars($st['name']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- When Row (Start Date (DD MMM, YYYY) + Time (HH:MM AM/PM)) -->
                    <div class="form-section-row">
                        <div class="form-label-col">When</div>
                        <div class="form-inputs-col">
                            <div class="row g-2">
                                <div class="col-md-6">
                                    <div class="outline-field-wrap mb-0">
                                        <span class="outline-floating-label">Start Date (DD MMM, YYYY)</span>
                                        <input type="date" name="series_start_date" id="series_start_date" class="outline-input" value="<?php echo date('Y-m-d'); ?>" min="<?php echo date('Y-m-d'); ?>" onchange="updateSeriesAvailableTimeSlots(); recalculateSeriesVisitsSchedule();">
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="outline-field-wrap mb-0">
                                        <span class="outline-floating-label">Time (Shift Slot)<span class="required-star">*</span></span>
                                        <select name="series_start_time" id="series_start_time" class="outline-select" onchange="recalculateSeriesVisitsSchedule()">
                                            <!-- Dynamically populated based on doctor working hours -->
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Reminder to Patient Row (on Prev day + Time*) -->
                    <div class="form-section-row">
                        <div class="form-label-col">Reminder to Patient</div>
                        <div class="form-inputs-col">
                            <div class="row g-2">
                                <div class="col-md-6">
                                    <div class="outline-field-wrap mb-0">
                                        <select name="series_reminder_when" id="series_reminder_when" class="outline-select">
                                            <option value="on Prev day" selected>on Prev day</option>
                                            <option value="on Same day">on Same day</option>
                                            <option value="2 days before">2 days before</option>
                                            <option value="3 days before">3 days before</option>
                                            <option value="1 week before">1 week before</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="outline-field-wrap mb-0">
                                        <span class="outline-floating-label">Time<span class="required-star">*</span></span>
                                        <input type="text" name="series_reminder_time" id="series_reminder_time" class="outline-input" value="09:00 AM">
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Dynamic Series Visits Schedule Table (Shows when an Appointment Series is selected) -->
                    <div id="series_visits_schedule_wrap" class="series-visits-container d-none">
                        <div class="series-visits-title">
                            Appointments
                        </div>
                        <div class="series-visits-table-header">
                            <div class="series-col-num">#</div>
                            <div class="series-col-date">Date</div>
                            <div class="series-col-time">Time</div>
                            <div class="series-col-dur">Duration</div>
                            <div class="series-col-notes">Notes</div>
                            <div class="series-col-action"></div>
                        </div>
                        <div id="series_visits_rows_container">
                            <!-- Dynamic rows populated via JS -->
                        </div>
                    </div>
                </div><!-- End #aptTabSeries -->

                <!-- ================= TAB 3: GROUP APPOINTMENT (Matching Exact User Design) ================= -->
                <div id="aptTabGroup" class="d-none">
                    <!-- Who Row (Doctor) -->
                    <div class="form-section-row">
                        <div class="form-label-col">Who</div>
                        <div class="form-inputs-col">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <div class="outline-field-wrap mb-0">
                                        <span class="outline-floating-label">Doctor<span class="required-star">*</span></span>
                                        <select name="group_doctor_id" id="group_doctor_select" class="outline-select" onchange="updateGroupAvailableTimeSlots(); recalculateGroupTimes();">
                                            <?php foreach ($doctors as $d): ?>
                                                <option value="<?php echo $d['id']; ?>">
                                                    <?php echo htmlspecialchars($d['name']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- When Row (Start Date, Time, Time Gap, Duration) -->
                    <div class="form-section-row">
                        <div class="form-label-col">When</div>
                        <div class="form-inputs-col">
                            <div class="row g-3 mb-3">
                                <div class="col-md-6">
                                    <div class="outline-field-wrap mb-0">
                                        <span class="outline-floating-label">Start Date (DD MMM, YYYY)</span>
                                        <input type="date" name="group_start_date" id="group_start_date" class="outline-input" value="<?php echo date('Y-m-d'); ?>" min="<?php echo date('Y-m-d'); ?>" onchange="updateGroupAvailableTimeSlots(); recalculateGroupTimes();">
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="outline-field-wrap mb-0">
                                        <span class="outline-floating-label">Time (Shift Slot)<span class="required-star">*</span></span>
                                        <select name="group_start_time" id="group_start_time" class="outline-select" onchange="recalculateGroupTimes()">
                                            <!-- Dynamically populated based on doctor working hours -->
                                        </select>
                                    </div>
                                </div>
                            </div>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <div class="outline-field-wrap mb-0">
                                        <span class="outline-floating-label">Time Gap between Appointments<span class="required-star">*</span></span>
                                        <select name="group_time_gap" id="group_time_gap" class="outline-select" onchange="recalculateGroupTimes()">
                                            <option value="0">0 min</option>
                                            <option value="5" selected>5 min</option>
                                            <option value="10">10 min</option>
                                            <option value="15">15 min</option>
                                            <option value="20">20 min</option>
                                            <option value="30">30 min</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="outline-field-wrap mb-0">
                                        <span class="outline-floating-label">Duration<span class="required-star">*</span></span>
                                        <select name="group_duration" id="group_duration" class="outline-select">
                                            <option value="15">15 min</option>
                                            <option value="30" selected>30 min</option>
                                            <option value="45">45 min</option>
                                            <option value="60">60 min</option>
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Reminder to Patient Row (on Prev day + Time* + Include Appointment time Checkbox) -->
                    <div class="form-section-row">
                        <div class="form-label-col">Reminder to Patient</div>
                        <div class="form-inputs-col">
                            <div class="row g-3 mb-2">
                                <div class="col-md-6">
                                    <div class="outline-field-wrap mb-0">
                                        <select name="group_reminder_when" class="outline-select">
                                            <option value="on Prev day" selected>on Prev day</option>
                                            <option value="on Same day">on Same day</option>
                                            <option value="2 days before">2 days before</option>
                                            <option value="3 days before">3 days before</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="outline-field-wrap mb-0">
                                        <span class="outline-floating-label">Time<span class="required-star">*</span></span>
                                        <input type="text" name="group_reminder_time" class="outline-input" value="09:00 AM">
                                    </div>
                                </div>
                            </div>
                            <label class="group-apt-check-label mt-1">
                                <input type="checkbox" name="group_include_time_sms" value="1">
                                Include Appointment time in SMS/WA
                            </label>
                        </div>
                    </div>

                    <!-- Add Appointments Manually Top Button -->
                    <button type="button" class="btn-add-appointments-manual" onclick="addGroupAppointmentRow()">
                        <i class="fa-solid fa-square-plus"></i> Add Appointments Manually
                    </button>

                    <!-- Group Appointments Table Header -->
                    <div class="group-apt-table-header">
                        <div class="group-apt-col-num">#</div>
                        <div class="group-apt-col-patient">Patient Name</div>
                        <div class="group-apt-col-time">Time</div>
                        <div class="group-apt-col-notes">Notes</div>
                        <div class="group-apt-col-action"></div>
                    </div>

                    <!-- Group Appointment Rows Container -->
                    <div id="groupAptRowsContainer">
                        <!-- Initial 3 rows with Patient Dropdown -->
                        <div class="group-apt-row" id="group_row_1">
                            <div class="group-apt-col-num">1</div>
                            <div class="group-apt-col-patient">
                                <select name="group_patient_ids[]" class="outline-select group-patient-select">
                                    <option value="">Select Patient</option>
                                    <?php foreach ($allPatients as $p): ?>
                                        <option value="<?php echo $p['id']; ?>">
                                            <?php echo htmlspecialchars($p['name']); ?><?php echo !empty($p['patient_code']) ? ' (' . htmlspecialchars($p['patient_code']) . ')' : ''; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="group-apt-col-time">
                                <div class="outline-field-wrap mb-0">
                                    <input type="text" name="group_patient_times[]" class="outline-input group-time-input" value="06:00 PM">
                                </div>
                            </div>
                            <div class="group-apt-col-notes">
                                <input type="text" name="group_patient_notes[]" class="outline-input" placeholder="Notes">
                            </div>
                            <div class="group-apt-col-action">
                                <button type="button" class="group-apt-del-btn" onclick="removeGroupAppointmentRow(this)" title="Remove"><i class="fa-solid fa-circle-minus"></i></button>
                            </div>
                        </div>

                        <div class="group-apt-row" id="group_row_2">
                            <div class="group-apt-col-num">2</div>
                            <div class="group-apt-col-patient">
                                <select name="group_patient_ids[]" class="outline-select group-patient-select">
                                    <option value="">Select Patient</option>
                                    <?php foreach ($allPatients as $p): ?>
                                        <option value="<?php echo $p['id']; ?>">
                                            <?php echo htmlspecialchars($p['name']); ?><?php echo !empty($p['patient_code']) ? ' (' . htmlspecialchars($p['patient_code']) . ')' : ''; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="group-apt-col-time">
                                <div class="outline-field-wrap mb-0">
                                    <input type="text" name="group_patient_times[]" class="outline-input group-time-input" value="06:05 PM">
                                </div>
                            </div>
                            <div class="group-apt-col-notes">
                                <input type="text" name="group_patient_notes[]" class="outline-input" placeholder="Notes">
                            </div>
                            <div class="group-apt-col-action">
                                <button type="button" class="group-apt-del-btn" onclick="removeGroupAppointmentRow(this)" title="Remove"><i class="fa-solid fa-circle-minus"></i></button>
                            </div>
                        </div>

                        <div class="group-apt-row" id="group_row_3">
                            <div class="group-apt-col-num">3</div>
                            <div class="group-apt-col-patient">
                                <select name="group_patient_ids[]" class="outline-select group-patient-select">
                                    <option value="">Select Patient</option>
                                    <?php foreach ($allPatients as $p): ?>
                                        <option value="<?php echo $p['id']; ?>">
                                            <?php echo htmlspecialchars($p['name']); ?><?php echo !empty($p['patient_code']) ? ' (' . htmlspecialchars($p['patient_code']) . ')' : ''; ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="group-apt-col-time">
                                <div class="outline-field-wrap mb-0">
                                    <input type="text" name="group_patient_times[]" class="outline-input group-time-input" value="06:10 PM">
                                </div>
                            </div>
                            <div class="group-apt-col-notes">
                                <input type="text" name="group_patient_notes[]" class="outline-input" placeholder="Notes">
                            </div>
                            <div class="group-apt-col-action">
                                <button type="button" class="group-apt-del-btn" onclick="removeGroupAppointmentRow(this)" title="Remove"><i class="fa-solid fa-circle-minus"></i></button>
                            </div>
                        </div>
                    </div>

                    <datalist id="group_patient_datalist">
                        <?php foreach ($allPatients as $p): ?>
                            <option value="<?php echo htmlspecialchars($p['name']); ?> (<?php echo htmlspecialchars($p['phone']); ?>)">
                        <?php endforeach; ?>
                    </datalist>

                    <!-- Bottom Add Appointments Manually Button -->
                    <div class="text-center">
                        <button type="button" class="btn-add-manual-center" onclick="addGroupAppointmentRow()">
                            <i class="fa-solid fa-square-plus"></i> Add Appointments Manually
                        </button>
                    </div>
                </div><!-- End #aptTabGroup -->

                <!-- ================= TAB 4: TASK (SINGLE TASK - Matching User Image) ================= -->
                <div id="aptTabTask" class="d-none">
                    <input type="hidden" name="task_patient_id" id="task_modal_patient_id" value="">

                    <!-- Task Details Row (Task Name* + Project + Quick Add + Assigned To + Patient + Date + Times + Checkboxes) -->
                    <div class="form-section-row">
                        <div class="form-label-col">Task Details</div>
                        <div class="form-inputs-col">
                            <div class="row g-2 mb-2">
                                <div class="col-md-6">
                                    <div class="outline-field-wrap mb-0">
                                        <span class="outline-floating-label">Task Name<span class="required-star">*</span></span>
                                        <input type="text" name="task_name" id="task_name_input" class="outline-input" placeholder="Task Name*">
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="outline-field-wrap mb-0">
                                        <span class="outline-floating-label">Project</span>
                                        <select name="task_project_id" id="task_project_select" class="outline-select">
                                            <option value="">Select Project</option>
                                            <?php foreach ($allProjects as $proj): ?>
                                                <option value="<?php echo $proj['id']; ?>">
                                                    <?php echo htmlspecialchars($proj['name']); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                            </div>

                            <?php if (!empty($quickAddTasks)): ?>
                            <div class="quick-add-wrap">
                                <span class="quick-add-label">Quick Add:</span>
                                <?php foreach ($quickAddTasks as $qaName): ?>
                                <button type="button" class="quick-add-pill-btn" onclick="applyQuickAddTask(<?php echo htmlspecialchars(json_encode($qaName), ENT_QUOTES, 'UTF-8'); ?>)">
                                    <i class="fa-solid fa-plus small"></i> <?php echo htmlspecialchars($qaName); ?>
                                </button>
                                <?php endforeach; ?>
                            </div>
                            <?php endif; ?>

                            <!-- Assigned To + Patient Autocomplete -->
                            <div class="row g-2 mb-2">
                                <div class="col-md-6">
                                    <div class="outline-field-wrap mb-0">
                                        <span class="outline-floating-label">Assigned To</span>
                                        <select name="task_assigned_to" id="task_assigned_select" class="outline-select">
                                            <option value="">Select Assigned To</option>
                                            <?php foreach ($allUsersList as $usr): ?>
                                                <option value="<?php echo $usr['id']; ?>">
                                                    <?php echo htmlspecialchars($usr['name']); ?> (<?php echo ucfirst($usr['role']); ?>)
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="outline-field-wrap mb-0">
                                        <select name="task_patient_id" id="task_modal_patient_select" class="outline-select">
                                            <option value="">Patient</option>
                                            <?php foreach ($allPatients as $p): ?>
                                                <option value="<?php echo $p['id']; ?>">
                                                    <?php echo htmlspecialchars($p['name']); ?><?php echo !empty($p['patient_code']) ? ' (' . htmlspecialchars($p['patient_code']) . ')' : ''; ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                            </div>

                            <!-- Date + Start Time + End Time -->
                            <div class="row g-2 mt-3">
                                <div class="col-md-4">
                                    <div class="outline-field-wrap mb-0">
                                        <span class="outline-floating-label">Date (DD MMM, YYYY)</span>
                                        <input type="date" name="task_date" id="task_date" class="outline-input" value="<?php echo date('Y-m-d'); ?>" min="<?php echo date('Y-m-d'); ?>">
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="outline-field-wrap mb-0">
                                        <span class="outline-floating-label">Start Time (HH:MM AM/PM)</span>
                                        <input type="time" name="task_start_time" id="task_start_time" class="outline-input" value="<?php echo date('H:i'); ?>" onchange="syncTaskEndTime()">
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="outline-field-wrap mb-0">
                                        <span class="outline-floating-label">End Time (HH:MM AM/PM)</span>
                                        <input type="time" name="task_end_time" id="task_end_time" class="outline-input" value="<?php echo date('H:i', strtotime('+1 hour')); ?>">
                                    </div>
                                </div>
                            </div>

                            <!-- Checkboxes: All Day & Disallow appointments -->
                            <div class="task-checkbox-group">
                                <label class="task-check-label">
                                    <input type="checkbox" name="task_is_all_day" id="task_is_all_day" value="1" onchange="toggleTaskAllDay()">
                                    All Day
                                </label>
                                <label class="task-check-label">
                                    <input type="checkbox" name="task_disallow_appointments" id="task_disallow_appointments" value="1">
                                    Disallow appointments and show task to all
                                </label>
                            </div>
                        </div>
                    </div>

                    <!-- Due By Row (Due by Date + Time) -->
                    <div class="form-section-row">
                        <div class="form-label-col">Due By</div>
                        <div class="form-inputs-col">
                            <div class="row g-2">
                                <div class="col-md-6">
                                    <div class="outline-field-wrap mb-0">
                                        <input type="date" name="task_due_date" id="task_due_date" class="outline-input" placeholder="Due by (DD MMM, YYYY)" min="<?php echo date('Y-m-d'); ?>">
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="outline-field-wrap mb-0">
                                        <input type="time" name="task_due_time" id="task_due_time" class="outline-input" placeholder="Time (HH:MM AM/PM)">
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Status Row (Select Status: New, In Progress, Done, Cancel) -->
                    <div class="form-section-row">
                        <div class="form-label-col">Status</div>
                        <div class="form-inputs-col">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Status</span>
                                <select name="task_status" id="task_status_select" class="outline-select">
                                    <option value="New" selected>New</option>
                                    <option value="In Progress">In Progress</option>
                                    <option value="Done">Done</option>
                                    <option value="Cancel">Cancel</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- Notes Row -->
                    <div class="form-section-row">
                        <div class="form-label-col">Notes</div>
                        <div class="form-inputs-col">
                            <textarea name="task_notes" id="task_notes_input" class="outline-textarea" placeholder="Notes"></textarea>
                        </div>
                    </div>
                </div><!-- End #aptTabTask -->

                <!-- ================= TAB 4b: TASK > RECURRING TASKS ================= -->
                <div id="aptTabRecurringTask" class="d-none">
                    <div class="form-section-row">
                        <div class="form-label-col">Task Details</div>
                        <div class="form-inputs-col">
                            <div class="row g-2 mb-2">
                                <div class="col-md-6">
                                    <div class="outline-field-wrap mb-0">
                                        <span class="outline-floating-label">Recurring Task Name<span class="required-star">*</span></span>
                                        <input type="text" name="rtask_name" id="rtask_name_input" class="outline-input" placeholder="Recurring Task Name*" maxlength="255">
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="outline-field-wrap mb-0">
                                        <span class="outline-floating-label">Project</span>
                                        <select name="rtask_project_id" id="rtask_project_select" class="outline-select">
                                            <option value="">Select Project</option>
                                            <?php foreach ($allProjects as $proj): ?>
                                                <option value="<?php echo $proj['id']; ?>"><?php echo htmlspecialchars($proj['name']); ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                            </div>
                            <div class="row g-2 mb-2">
                                <div class="col-md-6">
                                    <div class="outline-field-wrap mb-0">
                                        <span class="outline-floating-label">Assigned To</span>
                                        <select name="rtask_assigned_to" id="rtask_assigned_select" class="outline-select">
                                            <option value="">Select Assigned To</option>
                                            <?php foreach ($allUsersList as $usr): ?>
                                                <option value="<?php echo $usr['id']; ?>"><?php echo htmlspecialchars($usr['name']); ?> (<?php echo ucfirst($usr['role']); ?>)</option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="outline-field-wrap mb-0">
                                        <select name="rtask_patient_id" id="rtask_patient_select" class="outline-select">
                                            <option value="">Patient</option>
                                            <?php foreach ($allPatients as $p): ?>
                                                <option value="<?php echo $p['id']; ?>"><?php echo htmlspecialchars($p['name']); ?><?php echo !empty($p['patient_code']) ? ' (' . htmlspecialchars($p['patient_code']) . ')' : ''; ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="form-section-row">
                        <div class="form-label-col">Recurrence</div>
                        <div class="form-inputs-col">
                            <div class="row g-2 mb-2">
                                <div class="col-md-6">
                                    <div class="outline-field-wrap mb-0">
                                        <span class="outline-floating-label">Frequency<span class="required-star">*</span></span>
                                        <select name="rtask_frequency" id="rtask_frequency" class="outline-select" onchange="toggleRecurringDayOfWeek()">
                                            <option value="Daily">Daily</option>
                                            <option value="Weekly" selected>Weekly</option>
                                            <option value="Monthly">Monthly</option>
                                        </select>
                                    </div>
                                </div>
                                <div class="col-md-6" id="rtask_day_of_week_wrap">
                                    <div class="outline-field-wrap mb-0">
                                        <span class="outline-floating-label">Day of Week<span class="required-star">*</span></span>
                                        <select name="rtask_day_of_week" id="rtask_day_of_week" class="outline-select">
                                            <?php foreach (['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'] as $dowIdx => $dowName): ?>
                                                <option value="<?php echo $dowIdx; ?>" <?php echo (int) date('w') === $dowIdx ? 'selected' : ''; ?>><?php echo $dowName; ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                </div>
                            </div>
                            <div class="row g-2 mb-2">
                                <div class="col-md-6">
                                    <div class="outline-field-wrap mb-0">
                                        <span class="outline-floating-label">Start (D MMM, YYYY)<span class="required-star">*</span></span>
                                        <input type="date" name="rtask_start_date" id="rtask_start_date" class="outline-input" value="<?php echo date('Y-m-d'); ?>" min="<?php echo date('Y-m-d'); ?>" onchange="syncRecurringStartDate()">
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="outline-field-wrap mb-0">
                                        <span class="outline-floating-label">End (D MMM, YYYY)<span class="required-star">*</span></span>
                                        <input type="date" name="rtask_end_date" id="rtask_end_date" class="outline-input" min="<?php echo date('Y-m-d'); ?>">
                                    </div>
                                </div>
                            </div>
                            <div class="row g-2">
                                <div class="col-md-6">
                                    <div class="outline-field-wrap mb-0">
                                        <span class="outline-floating-label">Start Time H:MM AM/PM</span>
                                        <input type="time" name="rtask_start_time" id="rtask_start_time" class="outline-input" value="<?php echo date('H:i'); ?>" onchange="syncRecurringEndTime()">
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="outline-field-wrap mb-0">
                                        <span class="outline-floating-label">End Time H:MM AM/PM</span>
                                        <input type="time" name="rtask_end_time" id="rtask_end_time" class="outline-input" value="<?php echo date('H:i', strtotime('+1 hour')); ?>">
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="form-section-row">
                        <div class="form-label-col">Due By</div>
                        <div class="form-inputs-col">
                            <div class="row g-2 align-items-center">
                                <div class="col-md-6">
                                    <label class="task-check-label mb-0">
                                        <input type="checkbox" name="rtask_due_same_day" id="rtask_due_same_day" value="1" onchange="toggleRecurringDueAfter()">
                                        Due date same as Task date
                                    </label>
                                </div>
                                <div class="col-md-6" id="rtask_due_after_wrap">
                                    <div class="outline-field-wrap mb-0">
                                        <input type="number" name="rtask_due_after_days" id="rtask_due_after_days" class="outline-input" placeholder="Due after days" min="0" max="365" step="1">
                                    </div>
                                </div>
                            </div>
                            <div class="task-checkbox-group">
                                <label class="task-check-label">
                                    <input type="checkbox" name="rtask_disallow_appointments" id="rtask_disallow_appointments" value="1">
                                    Disallow appointments and show task to all
                                </label>
                            </div>
                        </div>
                    </div>

                    <div class="form-section-row">
                        <div class="form-label-col">Notes</div>
                        <div class="form-inputs-col">
                            <textarea name="rtask_notes" id="rtask_notes_input" class="outline-textarea" placeholder="Notes"></textarea>
                        </div>
                    </div>
                </div><!-- End #aptTabRecurringTask -->

                <!-- ================= TAB 5: TASK > SHOW ON CALENDAR ================= -->
                <div id="aptTabCalendarNote" class="d-none">
                    <div class="form-section-row">
                        <div class="form-label-col">Details</div>
                        <div class="form-inputs-col">
                            <div class="outline-field-wrap">
                                <span class="outline-floating-label">Date (DD MMM, YYYY)</span>
                                <input type="date" name="cal_note_date" id="cal_note_date" class="outline-input" value="<?php echo date('Y-m-d'); ?>">
                            </div>
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Text to show<span class="required-star">*</span></span>
                                <input type="text" name="cal_note_title" id="cal_note_title" class="outline-input" maxlength="255">
                            </div>
                        </div>
                    </div>

                    <div class="form-section-row">
                        <div class="form-label-col">Notes</div>
                        <div class="form-inputs-col">
                            <textarea name="cal_note_notes" id="cal_note_notes" class="outline-textarea" placeholder="Notes (show on hover)"></textarea>
                        </div>
                    </div>
                </div><!-- End #aptTabCalendarNote -->

                <!-- Footer Actions matching image: DELETE (on edit) on left, CANCEL & SAVE on right -->
                <div class="d-flex align-items-center justify-content-between mt-4 pt-3 border-top">
                    <div>
                        <button type="button" class="btn-form-delete-outline d-none" id="btn_modal_delete_apt" onclick="deleteCurrentAppointment()">DELETE</button>
                    </div>
                    <div class="d-flex align-items-center gap-3">
                        <button type="button" class="btn-form-cancel" onclick="closeAptModal()">CANCEL</button>
                        <button type="submit" class="btn-form-save">SAVE</button>
                    </div>
                </div>
                <div class="mt-2 d-none" id="apt_modal_need_help">
                    <a href="javascript:void(0);" onclick="alert('Need help? Contact support or clinic manager.');" class="btn-form-need-help">Need Help?</a>
                </div>
            </form>

            <?php if ($canAddUnavailability): ?>
            <form id="aptUnavailForm" class="d-none" autocomplete="off" novalidate>
                <input type="hidden" name="form_action" value="create_unavailability">

                <div class="form-section-row">
                    <div class="form-label-col">Doctor</div>
                    <div class="form-inputs-col">
                        <div class="du-doctor-select" id="aptDuDoctorSelect">
                            <div class="outline-field-wrap mb-0">
                                <span class="outline-floating-label">Doctor<span class="required-star">*</span></span>
                                <div class="outline-input du-doctor-toggle" id="aptDuDoctorToggle" tabindex="0">
                                    <span class="du-placeholder">Select Doctor(s)</span>
                                </div>
                            </div>
                            <div class="du-doctor-menu d-none" id="aptDuDoctorMenu">
                                <input type="search" id="aptDuDoctorSearch" placeholder="Search doctor...">
                                <?php foreach ($doctors as $d): ?>
                                    <label class="du-doctor-option" data-name="<?php echo htmlspecialchars(strtolower($d['name'])); ?>">
                                        <input type="checkbox" name="doctor_ids[]" value="<?php echo $d['id']; ?>" data-label="<?php echo htmlspecialchars($d['name']); ?>">
                                        <?php echo htmlspecialchars($d['name']); ?>
                                    </label>
                                <?php endforeach; ?>
                                <?php if (empty($doctors)): ?>
                                    <div class="text-muted small p-2">No active doctors found.</div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="form-section-row">
                    <div class="form-label-col">Unavailability</div>
                    <div class="form-inputs-col">
                        <div class="row g-2">
                            <div class="col-md-6">
                                <div class="outline-field-wrap mb-0">
                                    <span class="outline-floating-label">From<span class="required-star">*</span></span>
                                    <input type="datetime-local" name="from_datetime" id="apt_du_from" class="outline-input" required>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="outline-field-wrap mb-0">
                                    <span class="outline-floating-label">To<span class="required-star">*</span></span>
                                    <input type="datetime-local" name="to_datetime" id="apt_du_to" class="outline-input" required>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="form-section-row">
                    <div class="form-label-col">Reason</div>
                    <div class="form-inputs-col">
                        <div class="outline-field-wrap mb-0">
                            <span class="outline-floating-label">Reason<span class="required-star">*</span></span>
                            <textarea name="reason" id="apt_du_reason" class="outline-textarea" placeholder="Reason" maxlength="100" required></textarea>
                        </div>
                    </div>
                </div>

                <div class="d-flex align-items-center justify-content-end gap-3 mt-4 pt-3 border-top">
                    <button type="button" class="btn-form-cancel" onclick="closeAptModal()">CANCEL</button>
                    <button type="submit" class="btn-form-save">SAVE</button>
                </div>
            </form>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Modal Control Scripts -->
<script>
const CALENDAR_URL = <?php echo json_encode(BASE_URL . '/calendar'); ?>;

// Doctor Working Hours Map passed from server
const doctorWorkingHoursMap = <?php echo json_encode($doctorWorkingHoursMap); ?>;
const doctorUnavailabilityMap = <?php echo json_encode(get_doctor_unavailability_map($conn)); ?>;

function findDoctorAbsence(docId, dateVal, startMin, endMin) {
    const list = doctorUnavailabilityMap[docId] || [];
    const slotStart = `${dateVal}T${minutesToTime(startMin)}`;
    const slotEnd = `${dateVal}T${minutesToTime(endMin)}`;
    return list.find(u => u.from < slotEnd && u.to > slotStart) || null;
}

// Day names lookup
const dayNamesLookup = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

// Helper: Convert "HH:MM" to minutes from midnight
function timeToMinutes(tStr) {
    if (!tStr) return 0;
    const parts = tStr.split(':');
    return parseInt(parts[0], 10) * 60 + parseInt(parts[1] || '0', 10);
}

// Helper: Convert minutes from midnight to "HH:MM" (24h)
function minutesToTime(m) {
    const h = Math.floor(m / 60);
    const min = m % 60;
    return String(h).padStart(2, '0') + ':' + String(min).padStart(2, '0');
}

// Helper: Format "HH:MM" to "hh:mm AM/PM"
function formatTime12h(tStr) {
    if (!tStr) return '';
    const parts = tStr.split(':');
    let h = parseInt(parts[0], 10);
    const m = parts[1] || '00';
    const ampm = h >= 12 ? 'PM' : 'AM';
    h = h % 12 || 12;
    return `${h}:${m} ${ampm}`;
}

// Dynamically generate time slot options according to doctor working hours for any select element
function populateDoctorTimeSlotSelect(selectElement, docId, dateVal, stepMin, preferredTime) {
    if (!selectElement) return;

    stepMin = stepMin || 15;
    dateVal = dateVal || '<?php echo date('Y-m-d'); ?>';
    docId = docId || 1;

    let dayOfWeek = 'Monday';
    if (dateVal) {
        const dObj = new Date(dateVal + 'T00:00:00');
        dayOfWeek = dayNamesLookup[dObj.getDay()];
    }

    const docSchedule = (doctorWorkingHoursMap && doctorWorkingHoursMap[docId]) ? doctorWorkingHoursMap[docId][dayOfWeek] : null;

    let shifts = [];
    if (docSchedule) {
        if (!docSchedule.is_working) {
            selectElement.innerHTML = `<option value="">Doctor is OFF on ${dayOfWeek}</option>`;
            return;
        }

        if (docSchedule.start_time && docSchedule.end_time) {
            shifts.push({
                start: timeToMinutes(docSchedule.start_time),
                end: timeToMinutes(docSchedule.end_time),
                label: 'Morning Shift'
            });
        }
        if (docSchedule.start_time_2 && docSchedule.end_time_2) {
            shifts.push({
                start: timeToMinutes(docSchedule.start_time_2),
                end: timeToMinutes(docSchedule.end_time_2),
                label: 'Evening Shift'
            });
        }
    } else {
        if (dayOfWeek !== 'Sunday') {
            shifts.push({ start: timeToMinutes('09:00'), end: timeToMinutes('13:00'), label: 'Morning Shift' });
            shifts.push({ start: timeToMinutes('17:00'), end: timeToMinutes('20:00'), label: 'Evening Shift' });
        } else {
            selectElement.innerHTML = `<option value="">Doctor is OFF on Sunday</option>`;
            return;
        }
    }

    const currentVal = preferredTime || selectElement.value;
    selectElement.innerHTML = '';

    let matched = false;
    let firstAvailable = null;
    let lastAbsence = null;
    shifts.forEach((shift) => {
        const optGroup = document.createElement('optgroup');
        optGroup.label = `${shift.label} (${formatTime12h(minutesToTime(shift.start))} - ${formatTime12h(minutesToTime(shift.end))})`;

        for (let m = shift.start; m < shift.end; m += stepMin) {
            const time24 = minutesToTime(m);
            const timeLabel = formatTime12h(time24);
            const opt = document.createElement('option');
            opt.value = time24;
            opt.textContent = `${timeLabel} (${time24})`;

            const absence = findDoctorAbsence(docId, dateVal, m, m + stepMin);
            if (absence) {
                opt.disabled = true;
                opt.textContent += ` - Doctor Unavailable (${absence.reason})`;
                lastAbsence = absence;
            } else {
                if (!firstAvailable) firstAvailable = opt;
                if (currentVal && (currentVal === time24 || currentVal.startsWith(time24))) {
                    opt.selected = true;
                    matched = true;
                }
            }

            optGroup.appendChild(opt);
        }

        if (optGroup.children.length > 0) {
            selectElement.appendChild(optGroup);
        }
    });

    if (!firstAvailable && lastAbsence) {
        selectElement.innerHTML = `<option value="">Doctor unavailable on this day (${lastAbsence.reason})</option>`;
        return;
    }
    if (!matched && firstAvailable) {
        firstAvailable.selected = true;
    }
}

// Dynamically generate time slot options for Single Appointment
function updateAvailableTimeSlots(preferredTime) {
    const timeSelect = document.getElementById('modal_apt_time');
    const docSelect = document.getElementById('modal_doctor_select');
    const dateInput = document.getElementById('modal_apt_date');
    const durSelect = document.getElementById('modal_duration_select');

    if (!timeSelect) return;

    const docId = docSelect ? parseInt(docSelect.value, 10) : 1;
    const dateVal = dateInput ? dateInput.value : '<?php echo date('Y-m-d'); ?>';
    const stepMin = durSelect ? (parseInt(durSelect.value, 10) || 15) : 15;

    populateDoctorTimeSlotSelect(timeSelect, docId, dateVal, stepMin, preferredTime);
}

// Dynamically generate time slot options for Appointment Series
function updateSeriesAvailableTimeSlots(preferredTime) {
    const timeSelect = document.getElementById('series_start_time');
    const docSelect = document.getElementById('series_doctor_id');
    const dateInput = document.getElementById('series_start_date');

    if (!timeSelect) return;

    const docId = docSelect ? parseInt(docSelect.value, 10) : 1;
    const dateVal = dateInput ? dateInput.value : '<?php echo date('Y-m-d'); ?>';

    populateDoctorTimeSlotSelect(timeSelect, docId, dateVal, 15, preferredTime);
}

// Dynamically generate time slot options for Group Appointment
function updateGroupAvailableTimeSlots(preferredTime) {
    const timeSelect = document.getElementById('group_start_time');
    const docSelect = document.getElementById('group_doctor_select');
    const dateInput = document.getElementById('group_start_date');

    if (!timeSelect) return;

    const docId = docSelect ? parseInt(docSelect.value, 10) : 1;
    const dateVal = dateInput ? dateInput.value : '<?php echo date('Y-m-d'); ?>';

    populateDoctorTimeSlotSelect(timeSelect, docId, dateVal, 15, preferredTime);
}
function openAptModal(dateStr, timeStr, doctorId) {
    const canBook = <?php echo has_permission('appointment', 'entry') ? 'true' : 'false'; ?>;
    if (!canBook) {
        if (typeof showToast === 'function') {
            showToast('You do not have permission to book appointments!', 'error');
        } else {
            alert('You do not have permission to book appointments!');
        }
        return false;
    }

    const todayDateStr = '<?php echo date('Y-m-d'); ?>';
    if (dateStr && dateStr < todayDateStr) {
        if (typeof showToast === 'function') {
            showToast('Appointments cannot be booked on past dates.', 'error');
        } else {
            alert('Appointments cannot be booked on past dates.');
        }
        return false;
    }

    // Reset to Add/Book mode
    const editHeader = document.getElementById('aptEditModalHeader');
    const topTabs = document.getElementById('aptModalTopTabs');
    const subTabsApt = document.getElementById('sub_tabs_bar_apt');
    const deleteBtn = document.getElementById('btn_modal_delete_apt');
    const needHelp = document.getElementById('apt_modal_need_help');
    const formAction = document.getElementById('modal_form_action');
    const editAptIdInput = document.getElementById('modal_edit_apt_id');

    if (editHeader) editHeader.classList.add('d-none');
    if (topTabs) topTabs.classList.remove('d-none');
    if (subTabsApt) subTabsApt.classList.remove('d-none');
    if (deleteBtn) deleteBtn.classList.add('d-none');
    if (needHelp) needHelp.classList.add('d-none');
    if (formAction) formAction.value = 'quick_appointment';
    if (editAptIdInput) editAptIdInput.value = '';
    const editTaskIdInput = document.getElementById('modal_edit_task_id');
    if (editTaskIdInput && editTaskIdInput.value) {
        editTaskIdInput.value = '';
        fillTaskForm({});
    }

    const modal = document.getElementById('aptModal');
    if (modal) {
        if (dateStr) {
            const singleDate = document.getElementById('modal_apt_date');
            if (singleDate) singleDate.value = dateStr;
            const seriesDate = document.getElementById('series_start_date');
            if (seriesDate) seriesDate.value = dateStr;
            const groupDate = document.getElementById('group_start_date');
            if (groupDate) groupDate.value = dateStr;
            const taskDate = document.getElementById('task_date');
            if (taskDate) taskDate.value = dateStr;
            const rtaskStart = document.getElementById('rtask_start_date');
            if (rtaskStart) {
                rtaskStart.value = dateStr;
                syncRecurringStartDate();
            }
            const calNoteDate = document.getElementById('cal_note_date');
            if (calNoteDate) calNoteDate.value = dateStr;
        }
        if (timeStr) {
            const seriesTime = document.getElementById('series_start_time');
            if (seriesTime) seriesTime.value = timeStr;
            const groupTime = document.getElementById('group_start_time');
            if (groupTime) groupTime.value = timeStr;
            const taskTime = document.getElementById('task_start_time');
            if (taskTime) {
                taskTime.value = timeStr;
                syncTaskEndTime();
            }

            // Recalculate series and group times if open
            if (typeof recalculateSeriesVisitsSchedule === 'function') {
                recalculateSeriesVisitsSchedule();
            }
            if (typeof recalculateGroupTimes === 'function') {
                recalculateGroupTimes();
            }
        }
        const docSelect = document.getElementById('modal_doctor_select');
        if (docSelect) {
            docSelect.value = doctorId ? String(doctorId) : '';
            docSelect.dispatchEvent(new Event('change', { bubbles: true }));
        }
        if (doctorId) {
            const sDocSelect = document.querySelector('select[name="series_doctor_id"]');
            if (sDocSelect) {
                sDocSelect.value = doctorId;
                sDocSelect.dispatchEvent(new Event('change', { bubbles: true }));
            }
            const gDocSelect = document.getElementById('group_doctor_select');
            if (gDocSelect) {
                gDocSelect.value = doctorId;
                gDocSelect.dispatchEvent(new Event('change', { bubbles: true }));
            }
        }

        // Dynamically update Available Time Slots for selected Doctor and Date across all tabs
        updateAvailableTimeSlots(timeStr);
        updateSeriesAvailableTimeSlots(timeStr);
        updateGroupAvailableTimeSlots(timeStr);
        if (typeof resetAptUnavailForm === 'function') {
            resetAptUnavailForm(dateStr, timeStr, doctorId);
        }
        switchMainAptTab('appointment');
        switchAptSubTab('single');
        modal.classList.remove('d-none');
    }
}

// Open Modal specifically in Update Appointment mode matching user screenshot
function openEditAppointmentModal(apt) {
    if (!apt) return;
    closeAppointmentPopover();

    const modal = document.getElementById('aptModal');
    const editHeader = document.getElementById('aptEditModalHeader');
    const topTabs = document.getElementById('aptModalTopTabs');
    const subTabsApt = document.getElementById('sub_tabs_bar_apt');
    const subTabsTask = document.getElementById('sub_tabs_bar_task');
    const deleteBtn = document.getElementById('btn_modal_delete_apt');
    const needHelp = document.getElementById('apt_modal_need_help');
    const formAction = document.getElementById('modal_form_action');
    const editAptIdInput = document.getElementById('modal_edit_apt_id');

    switchMainAptTab('appointment');
    const editTaskIdInput = document.getElementById('modal_edit_task_id');
    if (editTaskIdInput) editTaskIdInput.value = '';
    const editTitle = document.getElementById('aptEditModalTitle');
    if (editTitle) editTitle.textContent = 'Update Appointment';

    // Switch to Edit View header and remove tabs
    if (editHeader) editHeader.classList.remove('d-none');
    if (topTabs) topTabs.classList.add('d-none');
    if (subTabsApt) subTabsApt.classList.add('d-none');
    if (subTabsTask) subTabsTask.classList.add('d-none');
    if (deleteBtn) deleteBtn.classList.remove('d-none');
    if (needHelp) needHelp.classList.remove('d-none');
    if (formAction) formAction.value = 'update_appointment';
    if (editAptIdInput) editAptIdInput.value = apt.id;

    // Ensure Single tab is visible
    switchAptSubTab('single');

    // Fill Where / Operatory
    const operatorySelect = document.querySelector('select[name="operatory"]');
    if (operatorySelect) {
        if (apt.chair_no == 2) {
            for (let i = 0; i < operatorySelect.options.length; i++) {
                if (operatorySelect.options[i].text.includes('Chair 2')) {
                    operatorySelect.selectedIndex = i;
                    break;
                }
            }
        } else {
            operatorySelect.selectedIndex = 0;
        }
        operatorySelect.dispatchEvent(new Event('change', { bubbles: true }));
    }

    // Fill Doctor
    const docSelect = document.getElementById('modal_doctor_select');
    if (docSelect && apt.doctor_id) {
        docSelect.value = String(apt.doctor_id);
        docSelect.dispatchEvent(new Event('change', { bubbles: true }));
    }

    // Fill Patient
    const ptSelect = document.getElementById('modal_patient_select');
    const ptIdInput = document.getElementById('modal_patient_id');
    if (ptSelect && apt.patient_id) {
        ptSelect.value = apt.patient_id;
        ptSelect.dispatchEvent(new Event('change', { bubbles: true }));
    }
    if (ptIdInput && apt.patient_id) {
        ptIdInput.value = apt.patient_id;
    }

    // Parse purpose into Treatment Category and Treatment if possible
    let catSelect = document.getElementById('single_treatment_cat_select');
    let treatSelect = document.getElementById('single_treatment_select');
    let purpose = apt.purpose || '';
    let categoryFound = false;

    if (catSelect && purpose) {
        for (let i = 0; i < catSelect.options.length; i++) {
            let catName = catSelect.options[i].value;
            if (catName && catName !== 'Not Specified' && purpose.toLowerCase().includes(catName.toLowerCase())) {
                catSelect.selectedIndex = i;
                categoryFound = true;
                filterSingleTreatmentsByCategory(catName);
                break;
            }
        }
        if (!categoryFound) {
            catSelect.value = 'Not Specified';
            filterSingleTreatmentsByCategory('Not Specified');
        }
        catSelect.dispatchEvent(new Event('change', { bubbles: true }));
    }

    if (treatSelect && purpose) {
        for (let i = 0; i < treatSelect.options.length; i++) {
            let trText = treatSelect.options[i].text;
            if (trText && purpose.toLowerCase().includes(trText.toLowerCase())) {
                treatSelect.selectedIndex = i;
                break;
            }
        }
        treatSelect.dispatchEvent(new Event('change', { bubbles: true }));
    }

    // Notes
    const notesTextarea = document.querySelector('textarea[name="notes"]');
    if (notesTextarea) {
        notesTextarea.value = apt.notes || '';
    }

    // Date
    const aptDateInput = document.getElementById('modal_apt_date');
    if (aptDateInput && apt.appointment_date) {
        aptDateInput.value = apt.appointment_date;
    }

    // Time (Sync with Doctor Working Hours shifts and select current appointment slot)
    const aptTimeStr = apt.start_time ? apt.start_time.substring(0, 5) : '';
    updateAvailableTimeSlots(aptTimeStr);

    // Duration
    const durSelect = document.querySelector('select[name="duration_min"]');
    if (durSelect && apt.start_time && apt.end_time) {
        let sParts = apt.start_time.split(':');
        let eParts = apt.end_time.split(':');
        let diffMinutes = (parseInt(eParts[0], 10) * 60 + parseInt(eParts[1], 10)) - (parseInt(sParts[0], 10) * 60 + parseInt(sParts[1], 10));
        if (diffMinutes > 0) {
            durSelect.value = String(diffMinutes);
            durSelect.dispatchEvent(new Event('change', { bubbles: true }));
        }
    }

    if (modal) {
        modal.classList.remove('d-none');
    }
}

function deleteCurrentAppointment() {
    const editAptIdInput = document.getElementById('modal_edit_apt_id');
    const aptDateInput = document.getElementById('modal_apt_date');
    const aptId = editAptIdInput ? editAptIdInput.value : 0;
    if (!aptId) return;

    if (!confirm('Are you sure you want to delete this appointment?')) return;

    const form = document.createElement('form');
    form.method = 'POST';
    form.action = CALENDAR_URL;

    const actInput = document.createElement('input');
    actInput.type = 'hidden';
    actInput.name = 'action';
    actInput.value = 'delete_appointment';
    form.appendChild(actInput);

    const idInput = document.createElement('input');
    idInput.type = 'hidden';
    idInput.name = 'appointment_id';
    idInput.value = aptId;
    form.appendChild(idInput);

    const dateInput = document.createElement('input');
    dateInput.type = 'hidden';
    dateInput.name = 'appointment_date';
    dateInput.value = aptDateInput ? aptDateInput.value : '';
    form.appendChild(dateInput);

    document.body.appendChild(form);
    form.submit();
}

function closeAptModal() {
    const modal = document.getElementById('aptModal');
    if (modal) {
        modal.classList.add('d-none');
    }
}

(function () {
    const form = document.getElementById('aptUnavailForm');
    if (!form) return;
    const storeUrl = window.appUrl('doctor-unavailability/store.php');
    const selectWrap = document.getElementById('aptDuDoctorSelect');
    const toggle = document.getElementById('aptDuDoctorToggle');
    const menu = document.getElementById('aptDuDoctorMenu');
    const search = document.getElementById('aptDuDoctorSearch');
    const boxes = Array.from(menu.querySelectorAll('input[name="doctor_ids[]"]'));

    function renderChips() {
        const picked = boxes.filter(b => b.checked);
        toggle.innerHTML = '';
        if (!picked.length) {
            toggle.innerHTML = '<span class="du-placeholder">Select Doctor(s)</span>';
            return;
        }
        picked.forEach(b => {
            const chip = document.createElement('span');
            chip.className = 'du-chip';
            chip.textContent = b.dataset.label;
            toggle.appendChild(chip);
        });
    }

    window.resetAptUnavailForm = function (dateStr, timeStr, doctorId) {
        form.reset();
        search.value = '';
        menu.querySelectorAll('.du-doctor-option').forEach(o => o.classList.remove('d-none'));
        menu.classList.add('d-none');
        const docId = parseInt(doctorId, 10) || 0;
        boxes.forEach(b => { b.checked = docId > 0 && parseInt(b.value, 10) === docId; });
        renderChips();
        if (dateStr) {
            document.getElementById('apt_du_from').value = `${dateStr}T${(timeStr || '09:00').substring(0, 5)}`;
        }
    };

    toggle.addEventListener('click', () => {
        menu.classList.toggle('d-none');
        if (!menu.classList.contains('d-none')) search.focus();
    });
    document.addEventListener('click', e => {
        if (!selectWrap.contains(e.target)) menu.classList.add('d-none');
    });
    search.addEventListener('input', () => {
        const q = search.value.trim().toLowerCase();
        menu.querySelectorAll('.du-doctor-option').forEach(o => o.classList.toggle('d-none', q && !o.dataset.name.includes(q)));
    });
    boxes.forEach(b => b.addEventListener('change', renderChips));

    form.addEventListener('submit', function (e) {
        e.preventDefault();
        if (!boxes.some(b => b.checked)) return showToast('Please select at least one doctor!', 'error');
        const from = document.getElementById('apt_du_from').value;
        const to = document.getElementById('apt_du_to').value;
        if (!from || !to) return showToast('From and To date/time are required!', 'error');
        if (to <= from) return showToast('"To" must be after "From"!', 'error');
        if (!document.getElementById('apt_du_reason').value.trim()) return showToast('Please enter a reason!', 'error');

        const saveBtn = form.querySelector('.btn-form-save');
        saveBtn.innerText = 'SAVING...';
        saveBtn.disabled = true;
        fetch(storeUrl, {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
            body: new FormData(form)
        }).then(res => res.json()).then(data => {
            saveBtn.innerText = 'SAVE';
            saveBtn.disabled = false;
            if (data.status === 'success') {
                closeAptModal();
                showToast(data.message, 'success');
                setTimeout(() => window.location.reload(), 700);
            } else {
                showToast(data.message || 'Something went wrong!', 'error');
            }
        }).catch(() => {
            saveBtn.innerText = 'SAVE';
            saveBtn.disabled = false;
            showToast('Server error while saving!', 'error');
        });
    });
})();

// Switch between top tabs: Appointment, Task, Doctor Unavailable
function switchMainAptTab(topTab) {
    const btnApt = document.getElementById('tab_btn_apt');
    const btnTask = document.getElementById('tab_btn_task');
    const subTabsApt = document.getElementById('sub_tabs_bar_apt');
    const subTabsTask = document.getElementById('sub_tabs_bar_task');
    const tabSingle = document.getElementById('aptTabSingle');
    const tabSeries = document.getElementById('aptTabSeries');
    const tabGroup = document.getElementById('aptTabGroup');
    const tabTask = document.getElementById('aptTabTask');
    const modeInput = document.getElementById('modal_apt_mode');
    const btnUnavail = document.getElementById('tab_btn_unavail');
    const aptForm = document.getElementById('quickAppointmentForm');
    const unavailForm = document.getElementById('aptUnavailForm');

    const docSelect = document.getElementById('modal_doctor_select');
    if (docSelect) docSelect.required = topTab !== 'task';

    const showUnavail = topTab === 'unavailable' && unavailForm;
    if (btnUnavail) btnUnavail.classList.toggle('active', !!showUnavail);
    if (aptForm) aptForm.classList.toggle('d-none', !!showUnavail);
    if (unavailForm) unavailForm.classList.toggle('d-none', !showUnavail);
    if (showUnavail) {
        btnApt.classList.remove('active');
        btnTask.classList.remove('active');
        if (subTabsApt) subTabsApt.classList.add('d-none');
        if (subTabsTask) subTabsTask.classList.add('d-none');
        return;
    }

    if (topTab === 'task') {
        btnApt.classList.remove('active');
        btnTask.classList.add('active');
        if (subTabsApt) subTabsApt.classList.add('d-none');
        if (subTabsTask) subTabsTask.classList.remove('d-none');

        if (tabSingle) tabSingle.classList.add('d-none');
        if (tabSeries) tabSeries.classList.add('d-none');
        if (tabGroup) tabGroup.classList.add('d-none');
        switchTaskSubTab('single');
    } else {
        btnTask.classList.remove('active');
        btnApt.classList.add('active');
        if (subTabsTask) subTabsTask.classList.add('d-none');
        if (subTabsApt) subTabsApt.classList.remove('d-none');

        if (tabTask) tabTask.classList.add('d-none');
        document.getElementById('aptTabRecurringTask')?.classList.add('d-none');
        document.getElementById('aptTabCalendarNote')?.classList.add('d-none');
        switchAptSubTab('single');
    }
}

// Switch between Task sub-tabs: Single Task, Recurring Tasks, Show on Calendar
function switchTaskSubTab(subTab) {
    const btnSingle = document.getElementById('taskSubTabSingle');
    const btnRecurring = document.getElementById('taskSubTabRecurring');
    const btnCal = document.getElementById('taskSubTabCalendar');
    const tabTask = document.getElementById('aptTabTask');
    const tabRecurring = document.getElementById('aptTabRecurringTask');
    const tabCal = document.getElementById('aptTabCalendarNote');
    const modeInput = document.getElementById('modal_apt_mode');

    if (!['recurring', 'calendar'].includes(subTab)) subTab = 'single';
    btnSingle.classList.toggle('active', subTab === 'single');
    btnRecurring.classList.toggle('active', subTab === 'recurring');
    btnCal.classList.toggle('active', subTab === 'calendar');
    if (tabTask) tabTask.classList.toggle('d-none', subTab !== 'single');
    if (tabRecurring) tabRecurring.classList.toggle('d-none', subTab !== 'recurring');
    if (tabCal) tabCal.classList.toggle('d-none', subTab !== 'calendar');
    if (modeInput) modeInput.value = { single: 'task', recurring: 'recurring_task', calendar: 'calendar_note' }[subTab];
    if (subTab === 'calendar') document.getElementById('cal_note_title')?.focus();
    if (subTab === 'recurring') {
        toggleRecurringDayOfWeek();
        document.getElementById('rtask_name_input')?.focus();
    }
}

function toggleRecurringDayOfWeek() {
    const freq = document.getElementById('rtask_frequency');
    document.getElementById('rtask_day_of_week_wrap')?.classList.toggle('d-none', !freq || freq.value !== 'Weekly');
}

function syncRecurringStartDate() {
    const start = document.getElementById('rtask_start_date');
    const end = document.getElementById('rtask_end_date');
    const dow = document.getElementById('rtask_day_of_week');
    if (!start || !start.value) return;
    if (dow) dow.value = String(new Date(start.value + 'T00:00:00').getDay());
    if (end) {
        end.min = start.value;
        if (end.value && end.value < start.value) end.value = '';
    }
}

function syncRecurringEndTime() {
    const start = document.getElementById('rtask_start_time');
    const end = document.getElementById('rtask_end_time');
    if (!start || !end || !start.value) return;
    const [h, m] = start.value.split(':').map(Number);
    end.value = h >= 23 ? '23:59' : `${String(h + 1).padStart(2, '0')}:${String(m).padStart(2, '0')}`;
}

function toggleRecurringDueAfter() {
    const same = document.getElementById('rtask_due_same_day').checked;
    const after = document.getElementById('rtask_due_after_days');
    if (!after) return;
    after.disabled = same;
    if (same) after.value = '';
    document.getElementById('rtask_due_after_wrap')?.classList.toggle('d-none', same);
}

function deleteCalendarNote(noteId, title) {
    <?php if (!has_task_access('edit')): ?>
    return;
    <?php endif; ?>
    if (!confirm('Delete "' + title + '" from the calendar?')) return;
    const form = document.createElement('form');
    form.method = 'POST';
    form.action = '<?php echo BASE_URL; ?>/calendar';
    const fields = {
        action: 'delete_calendar_note',
        note_id: noteId,
        redirect_view: '<?php echo htmlspecialchars($view, ENT_QUOTES); ?>',
        redirect_date: '<?php echo htmlspecialchars($selectedDate, ENT_QUOTES); ?>'
    };
    Object.entries(fields).forEach(([name, value]) => {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = name;
        input.value = value;
        form.appendChild(input);
    });
    document.body.appendChild(form);
    form.submit();
}

function applyQuickAddTask(taskName) {
    const input = document.getElementById('task_name_input');
    if (input) {
        input.value = taskName;
        input.focus();
    }
}

function syncTaskEndTime() {
    const start = document.getElementById('task_start_time');
    const end = document.getElementById('task_end_time');
    if (!start || !end || !start.value) return;
    const [h, m] = start.value.split(':').map(Number);
    end.value = h >= 23 ? '23:59' : `${String(h + 1).padStart(2, '0')}:${String(m).padStart(2, '0')}`;
}

function toggleTaskAllDay() {
    const allDay = document.getElementById('task_is_all_day').checked;
    ['task_start_time', 'task_end_time'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.disabled = allDay;
    });
}

function openTaskDetails(task) {
    const fmtDate = d => d ? new Date(d + 'T00:00:00').toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' }) : '';
    const fmtTime = t => t ? new Date('1970-01-01T' + t).toLocaleTimeString('en-US', { hour: '2-digit', minute: '2-digit' }) : '';
    const set = (id, val) => {
        const row = document.getElementById(id);
        row.classList.toggle('d-none', !val);
        row.querySelector('span').textContent = val || '';
    };
    document.getElementById('taskDetailTitle').textContent = task.task_name;
    set('taskDetailWhen', fmtDate(task.task_date) + ', ' + (Number(task.is_all_day) ? 'All Day' : fmtTime(task.start_time) + ' - ' + fmtTime(task.end_time)));
    set('taskDetailProject', task.project_name);
    set('taskDetailAssigned', task.assigned_to_name);
    set('taskDetailPatient', task.patient_name);
    set('taskDetailDue', task.due_date ? fmtDate(task.due_date) + (task.due_time ? ' ' + fmtTime(task.due_time) : '') : '');
    set('taskDetailNotes', task.notes);
    document.getElementById('taskDetailDisallow').classList.toggle('d-none', !Number(task.disallow_appointments));
    document.querySelectorAll('.task-detail-id').forEach(el => el.value = task.id);
    document.getElementById('taskDetailStatus').value = task.status || 'New';
    window.currentTaskDetail = task;
    bootstrap.Modal.getOrCreateInstance(document.getElementById('taskDetailModal')).show();
}

function fillTaskForm(task) {
    const todayStr = '<?php echo date('Y-m-d'); ?>';
    const hhmm = t => t ? String(t).substring(0, 5) : '';
    const setVal = (id, val) => {
        const el = document.getElementById(id);
        if (!el) return;
        el.value = val ?? '';
        el.dispatchEvent(new Event('change', { bubbles: true }));
    };
    const taskDate = task.task_date || todayStr;
    setVal('task_name_input', task.task_name || '');
    setVal('task_project_select', task.project_id || '');
    setVal('task_assigned_select', task.assigned_to_user_id || '');
    setVal('task_modal_patient_select', task.patient_id || '');
    setVal('task_modal_patient_id', task.patient_id || '');
    const dateEl = document.getElementById('task_date');
    if (dateEl) {
        dateEl.min = taskDate < todayStr ? taskDate : todayStr;
        dateEl.dataset.originalDate = task.id ? taskDate : '';
        dateEl.value = taskDate;
    }
    const allDay = Number(task.is_all_day) === 1;
    if (!allDay && task.start_time) {
        document.getElementById('task_start_time').value = hhmm(task.start_time);
        document.getElementById('task_end_time').value = hhmm(task.end_time);
    }
    document.getElementById('task_is_all_day').checked = allDay;
    toggleTaskAllDay();
    document.getElementById('task_disallow_appointments').checked = Number(task.disallow_appointments) === 1;
    const dueEl = document.getElementById('task_due_date');
    if (dueEl) dueEl.min = task.due_date && task.due_date < todayStr ? task.due_date : todayStr;
    setVal('task_due_date', task.due_date || '');
    setVal('task_due_time', hhmm(task.due_time));
    setVal('task_status_select', task.status || 'New');
    setVal('task_notes_input', task.notes || '');
}

function openEditTaskModal() {
    const task = window.currentTaskDetail;
    if (!task) return;
    bootstrap.Modal.getOrCreateInstance(document.getElementById('taskDetailModal')).hide();

    switchMainAptTab('task');
    switchTaskSubTab('single');
    fillTaskForm(task);
    document.getElementById('modal_edit_task_id').value = task.id;
    document.getElementById('modal_edit_apt_id').value = '';
    document.getElementById('modal_form_action').value = 'quick_appointment';

    const editTitle = document.getElementById('aptEditModalTitle');
    if (editTitle) editTitle.textContent = 'Update Task';
    document.getElementById('aptEditModalHeader')?.classList.remove('d-none');
    ['aptModalTopTabs', 'sub_tabs_bar_apt', 'sub_tabs_bar_task', 'btn_modal_delete_apt', 'apt_modal_need_help'].forEach(id => document.getElementById(id)?.classList.add('d-none'));
    document.getElementById('aptModal')?.classList.remove('d-none');
}

// Switch between Single Appointment, Appointment Series, and Group Appointment sub-tabs
function switchAptSubTab(tabName) {
    const btnSingle = document.getElementById('subTabBtnSingle');
    const btnSeries = document.getElementById('subTabBtnSeries');
    const btnGroup = document.getElementById('subTabBtnGroup');
    const tabSingle = document.getElementById('aptTabSingle');
    const tabSeries = document.getElementById('aptTabSeries');
    const tabGroup = document.getElementById('aptTabGroup');
    const modeInput = document.getElementById('modal_apt_mode');

    // Remove active from buttons
    btnSingle.classList.remove('active');
    btnSeries.classList.remove('active');
    btnGroup.classList.remove('active');

    // Hide all tabs
    tabSingle.classList.add('d-none');
    tabSeries.classList.add('d-none');
    tabGroup.classList.add('d-none');

    if (tabName === 'series') {
        btnSeries.classList.add('active');
        tabSeries.classList.remove('d-none');
        if (modeInput) modeInput.value = 'series';
        updateSeriesAvailableTimeSlots();
        recalculateSeriesVisitsSchedule();
    } else if (tabName === 'group') {
        btnGroup.classList.add('active');
        tabGroup.classList.remove('d-none');
        if (modeInput) modeInput.value = 'group';
        updateGroupAvailableTimeSlots();
        recalculateGroupTimes();
    } else {
        btnSingle.classList.add('active');
        tabSingle.classList.remove('d-none');
        if (modeInput) modeInput.value = 'single';
        updateAvailableTimeSlots();
    }
}

// Filter Appointment Series templates based on selected Treatment Category
function filterSeriesTemplatesByCategory(catId) {
    const seriesSelect = document.getElementById('series_template_select');
    if (!seriesSelect) return;
    const options = seriesSelect.querySelectorAll('option');
    catId = String(catId);

    // Get value of 'Not Specified' option (often id = 1)
    const catSelect = document.getElementById('series_treatment_category_select');
    let notSpecifiedVal = '1';
    if (catSelect) {
        for (let i = 0; i < catSelect.options.length; i++) {
            if (catSelect.options[i].text.trim() === 'Not Specified') {
                notSpecifiedVal = String(catSelect.options[i].value);
                break;
            }
        }
    }

    let matchCount = 0;
    options.forEach((opt, idx) => {
        if (idx === 0) {
            opt.style.display = '';
            return;
        }
        const optCatId = String(opt.getAttribute('data-cat-id') || '0');
        // If specific category is chosen, show only matching series templates
        if (catId === '0' || catId === notSpecifiedVal) {
            // When Not Specified is chosen, show all active series
            opt.style.display = '';
            matchCount++;
        } else {
            // Filter strictly by selected category
            if (optCatId === catId) {
                opt.style.display = '';
                matchCount++;
            } else {
                opt.style.display = 'none';
            }
        }
    });

    // If currently selected series does not belong to the newly selected category, reset it
    const selectedOption = seriesSelect.options[seriesSelect.selectedIndex];
    if (selectedOption && selectedOption.style.display === 'none') {
        seriesSelect.value = '';
        onSeriesTemplateSelect('');
    }

    // Trigger change event to notify custom searchable wrapper to re-render visible options
    seriesSelect.dispatchEvent(new Event('change', { bubbles: true }));
}

// When user selects an Appointment Series template, auto-select its treatment category, reminders and render Visits Schedule table
let activeSeriesVisits = [];

function onSeriesTemplateSelect(seriesId) {
    const seriesSelect = document.getElementById('series_template_select');
    const catSelect = document.getElementById('series_treatment_category_select');
    const remWhen = document.getElementById('series_reminder_when');
    const remTime = document.getElementById('series_reminder_time');
    const tableWrap = document.getElementById('series_visits_schedule_wrap');

    if (!seriesSelect) return;
    const selectedOpt = seriesSelect.options[seriesSelect.selectedIndex];
    if (!selectedOpt || !selectedOpt.value) {
        if (tableWrap) tableWrap.classList.add('d-none');
        activeSeriesVisits = [];
        return;
    }

    const catId = selectedOpt.getAttribute('data-cat-id');
    const remWhenVal = selectedOpt.getAttribute('data-rem-when');
    const remTimeVal = selectedOpt.getAttribute('data-rem-time');
    const visitsJsonStr = selectedOpt.getAttribute('data-visits') || '[]';

    // If series template has a linked category, auto-select it in the category dropdown
    if (catSelect && catId && catId !== '0') {
        catSelect.value = catId;
    }
    if (remWhen && remWhenVal) {
        remWhen.value = remWhenVal;
    }
    if (remTime && remTimeVal) {
        remTime.value = remTimeVal;
    }

    try {
        activeSeriesVisits = typeof visitsJsonStr === 'string' ? JSON.parse(visitsJsonStr) : visitsJsonStr;
    } catch(e) {
        activeSeriesVisits = [];
    }

    if (!Array.isArray(activeSeriesVisits) || activeSeriesVisits.length === 0) {
        const numApts = parseInt(selectedOpt.getAttribute('data-num'), 10) || 3;
        activeSeriesVisits = [];
        for (let i = 0; i < numApts; i++) {
            activeSeriesVisits.push({
                gap: i === 0 ? 0 : 7,
                unit: 'Day',
                duration: '30 min',
                notes: ''
            });
        }
    }

    renderSeriesVisitsSchedule();
}

function renderSeriesVisitsSchedule() {
    const tableWrap = document.getElementById('series_visits_schedule_wrap');
    const rowsContainer = document.getElementById('series_visits_rows_container');
    const startDateInput = document.getElementById('series_start_date');
    const startTimeInput = document.getElementById('series_start_time');

    if (!tableWrap || !rowsContainer) return;

    if (!activeSeriesVisits || activeSeriesVisits.length === 0) {
        tableWrap.classList.add('d-none');
        rowsContainer.innerHTML = '';
        return;
    }

    tableWrap.classList.remove('d-none');
    rowsContainer.innerHTML = '';

    const baseDateVal = startDateInput ? startDateInput.value : '';
    const baseTimeVal = startTimeInput ? startTimeInput.value : '09:00';

    let runningDate = baseDateVal ? new Date(baseDateVal + 'T00:00:00') : new Date();

    // Parse base time for 12-hour format display
    const [bH, bM] = (baseTimeVal || '09:00').split(':').map(Number);
    let baseTimeObj = new Date();
    baseTimeObj.setHours(bH || 9, bM || 0, 0, 0);
    const displayTimeStr = formatAMPM(baseTimeObj);

    activeSeriesVisits.forEach((v, idx) => {
        const gapNum = parseInt(v.gap, 10) || 0;
        const unit = v.unit || 'Day';

        if (idx > 0) {
            if (unit === 'Week') {
                runningDate.setDate(runningDate.getDate() + (gapNum * 7));
            } else if (unit === 'Month') {
                runningDate.setMonth(runningDate.getMonth() + gapNum);
            } else {
                runningDate.setDate(runningDate.getDate() + gapNum);
            }
        }

        const scheduledDateStr = formatDateToYMD(runningDate);
        const durVal = v.duration || '30 min';

        const row = document.createElement('div');
        row.className = 'series-visit-row';
        row.innerHTML = `
            <div class="series-col-num">${idx + 1}</div>
            <div class="series-col-date">
                <div class="outline-field-wrap mb-0">
                    <input type="date" name="series_visit_dates[]" class="outline-input series-row-date" value="${scheduledDateStr}" min="<?php echo date('Y-m-d'); ?>">
                </div>
            </div>
            <div class="series-col-time">
                <div class="outline-field-wrap mb-0">
                    <input type="text" name="series_visit_times[]" class="outline-input series-row-time" value="${displayTimeStr}">
                </div>
            </div>
            <div class="series-col-dur">
                <div class="outline-field-wrap mb-0">
                    <span class="outline-floating-label">Duration<span class="required-star">*</span></span>
                    <select name="series_visit_durations[]" class="outline-select">
                        <option value="15 min" ${durVal.includes('15') ? 'selected' : ''}>15 min</option>
                        <option value="30 min" ${durVal.includes('30') || (!durVal.includes('15') && !durVal.includes('45') && !durVal.includes('60')) ? 'selected' : ''}>30 min</option>
                        <option value="45 min" ${durVal.includes('45') ? 'selected' : ''}>45 min</option>
                        <option value="60 min" ${durVal.includes('60') ? 'selected' : ''}>60 min</option>
                    </select>
                </div>
            </div>
            <div class="series-col-notes">
                <input type="text" name="series_visit_notes[]" class="outline-input" placeholder="Notes" value="${escapeHtml(v.notes || '')}">
            </div>
            <div class="series-col-action">
                <button type="button" class="group-apt-del-btn" onclick="removeSeriesVisitRow(this)" title="Remove"><i class="fa-solid fa-circle-minus"></i></button>
            </div>
        `;
        rowsContainer.appendChild(row);
    });
}

function removeSeriesVisitRow(btn) {
    const container = document.getElementById('series_visits_rows_container');
    if (!container) return;
    const rows = container.querySelectorAll('.series-visit-row');
    if (rows.length <= 1) {
        alert("At least one appointment row is required.");
        return;
    }
    const row = btn.closest('.series-visit-row');
    if (row) {
        row.remove();
        // renumber rows
        const currentRows = container.querySelectorAll('.series-visit-row');
        currentRows.forEach((r, idx) => {
            const numEl = r.querySelector('.series-col-num');
            if (numEl) numEl.textContent = idx + 1;
        });
    }
}

function recalculateSeriesVisitsSchedule() {
    if (activeSeriesVisits && activeSeriesVisits.length > 0) {
        renderSeriesVisitsSchedule();
    }
}

function formatDateToYMD(d) {
    const year = d.getFullYear();
    const month = String(d.getMonth() + 1).padStart(2, '0');
    const day = String(d.getDate()).padStart(2, '0');
    return `${year}-${month}-${day}`;
}

function escapeHtml(text) {
    const map = { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' };
    return String(text).replace(/[&<>"']/g, function(m) { return map[m]; });
}

// Filter Single Appointment Treatments based on selected Treatment Category
function filterSingleTreatmentsByCategory(catName) {
    const treatSelect = document.getElementById('single_treatment_select');
    if (!treatSelect) return;
    const options = treatSelect.querySelectorAll('option');
    catName = String(catName).trim();

    options.forEach((opt, idx) => {
        if (idx === 0) {
            opt.style.display = '';
            return;
        }
        const optCat = String(opt.getAttribute('data-category') || '').trim();
        if (catName === 'Not Specified' || catName === '' || optCat.toLowerCase() === catName.toLowerCase()) {
            opt.style.display = '';
        } else {
            opt.style.display = 'none';
        }
    });

    const selectedOption = treatSelect.options[treatSelect.selectedIndex];
    if (selectedOption && selectedOption.style.display === 'none') {
        treatSelect.value = '';
    }
}

// When a treatment is selected, sync category and duration
function onSingleTreatmentSelect(selectElem) {
    const catSelect = document.getElementById('single_treatment_cat_select');
    const selectedOpt = selectElem.options[selectElem.selectedIndex];
    if (!selectedOpt || !selectedOpt.value) return;

    const optCat = selectedOpt.getAttribute('data-category');
    if (optCat && catSelect) {
        for (let i = 0; i < catSelect.options.length; i++) {
            if (catSelect.options[i].value.toLowerCase() === optCat.toLowerCase()) {
                catSelect.selectedIndex = i;
                break;
            }
        }
    }

    // Auto set duration if duration input exists
    const durationMin = selectedOpt.getAttribute('data-duration');
    const durationInput = document.querySelector('input[name="duration_min"]');
    if (durationInput && durationMin) {
        durationInput.value = durationMin;
    }
}

function toggleNotificationTable() {
    const tableWrap = document.getElementById('notif_dropdown_table');
    const chevron = document.getElementById('notif_chevron');
    if (tableWrap) {
        tableWrap.classList.toggle('d-none');
        if (chevron) {
            chevron.classList.toggle('fa-chevron-up');
            chevron.classList.toggle('fa-chevron-down');
        }
    }
}

// Group Appointments: dynamic rows and time calculations
function recalculateGroupTimes() {
    const startTimeInput = document.getElementById('group_start_time');
    const gapSelect = document.getElementById('group_time_gap');
    const container = document.getElementById('groupAptRowsContainer');
    if (!startTimeInput || !gapSelect || !container) return;

    const startTimeVal = startTimeInput.value || '18:00';
    const gapMin = parseInt(gapSelect.value, 10) || 0;
    const rows = container.querySelectorAll('.group-apt-row');

    const [hours, minutes] = startTimeVal.split(':').map(Number);
    let currentDate = new Date();
    currentDate.setHours(hours || 18, minutes || 0, 0, 0);

    rows.forEach((row, idx) => {
        // update row number
        const numCol = row.querySelector('.group-apt-col-num');
        if (numCol) numCol.textContent = idx + 1;

        // update time
        const timeInput = row.querySelector('.group-time-input');
        if (timeInput) {
            const rowDate = new Date(currentDate.getTime() + (idx * gapMin * 60000));
            timeInput.value = formatAMPM(rowDate);
        }
    });
}

function formatAMPM(date) {
    let hours = date.getHours();
    let minutes = date.getMinutes();
    const ampm = hours >= 12 ? 'PM' : 'AM';
    hours = hours % 12;
    hours = hours ? hours : 12;
    const strHours = hours < 10 ? '0' + hours : hours;
    const strMinutes = minutes < 10 ? '0' + minutes : minutes;
    return strHours + ':' + strMinutes + ' ' + ampm;
}

// Global patients options for dynamic row additions
const groupPatientOptionsHtml = `
    <option value="">Select Patient</option>
    <?php foreach ($allPatients as $p): ?>
        <option value="<?php echo $p['id']; ?>">
            <?php echo htmlspecialchars($p['name']); ?><?php echo !empty($p['patient_code']) ? ' (' . htmlspecialchars($p['patient_code']) . ')' : ''; ?>
        </option>
    <?php endforeach; ?>
`;

function addGroupAppointmentRow() {
    const container = document.getElementById('groupAptRowsContainer');
    if (!container) return;

    const currentCount = container.querySelectorAll('.group-apt-row').length;
    const newIdx = currentCount + 1;

    const row = document.createElement('div');
    row.className = 'group-apt-row';
    row.id = 'group_row_' + newIdx;
    row.innerHTML = `
        <div class="group-apt-col-num">${newIdx}</div>
        <div class="group-apt-col-patient">
            <select name="group_patient_ids[]" class="outline-select group-patient-select">
                ${groupPatientOptionsHtml}
            </select>
        </div>
        <div class="group-apt-col-time">
            <div class="outline-field-wrap mb-0">
                <input type="text" name="group_patient_times[]" class="outline-input group-time-input" value="06:00 PM">
            </div>
        </div>
        <div class="group-apt-col-notes">
            <input type="text" name="group_patient_notes[]" class="outline-input" placeholder="Notes">
        </div>
        <div class="group-apt-col-action">
            <button type="button" class="group-apt-del-btn" onclick="removeGroupAppointmentRow(this)" title="Remove"><i class="fa-solid fa-circle-minus"></i></button>
        </div>
    `;

    container.appendChild(row);
    recalculateGroupTimes();
}

function removeGroupAppointmentRow(btn) {
    const container = document.getElementById('groupAptRowsContainer');
    if (!container) return;
    const rows = container.querySelectorAll('.group-apt-row');
    if (rows.length <= 1) {
        alert("At least one appointment row is required.");
        return;
    }
    const row = btn.closest('.group-apt-row');
    if (row) {
        row.remove();
        recalculateGroupTimes();
    }
}

// Validate Appointment Form based on active tab mode before submit
function validateAppointmentForm(e) {
    const todayStr = '<?php echo date('Y-m-d'); ?>';
    const mode = document.getElementById('modal_apt_mode') ? document.getElementById('modal_apt_mode').value : 'single';
    
    if (mode === 'single') {
        const patient = document.getElementById('modal_patient_select');
        if (!patient || !patient.value) {
            alert('Please select a Patient.');
            e.preventDefault();
            return false;
        }
        const aptDate = document.getElementById('modal_apt_date');
        if (!aptDate || !aptDate.value) {
            alert('Please select Appointment Date.');
            if (aptDate) aptDate.focus();
            e.preventDefault();
            return false;
        }
        if (aptDate.value < todayStr) {
            alert('Past dates are not allowed. Please select today or a future date.');
            aptDate.focus();
            e.preventDefault();
            return false;
        }
        const aptTime = document.getElementById('modal_apt_time');
        if (!aptTime || !aptTime.value) {
            alert('Please select Appointment Time.');
            if (aptTime) aptTime.focus();
            e.preventDefault();
            return false;
        }

        // Check if date is today and time is in the past
        const nowObj = new Date();
        const currentHours = String(nowObj.getHours()).padStart(2, '0');
        const currentMinutes = String(nowObj.getMinutes()).padStart(2, '0');
        const currentTimeStr = `${currentHours}:${currentMinutes}`;

        if (aptDate.value === todayStr && aptTime.value < currentTimeStr) {
            const timeMsg = 'Cannot book appointment in past time! Please select current or future time.';
            if (typeof showToast === 'function') {
                showToast(timeMsg, 'error');
            } else {
                alert(timeMsg);
            }
            aptTime.focus();
            e.preventDefault();
            return false;
        }

        // Check slot conflict synchronously with AJAX before form submission
        const docSelect = document.getElementById('modal_doctor_select');
        const durSelect = document.querySelector('select[name="duration_min"]');
        const operatorySelect = document.querySelector('select[name="operatory"]');
        const editIdInput = document.getElementById('modal_edit_apt_id');

        const docId = docSelect ? docSelect.value : 1;
        const durMin = durSelect ? durSelect.value : 30;
        const chairNo = (operatorySelect && operatorySelect.value.includes('Chair 2')) ? 2 : 1;
        const excludeId = editIdInput ? editIdInput.value : 0;

        const xhr = new XMLHttpRequest();
        xhr.open('POST', CALENDAR_URL, false); // synchronous check to immediately prevent submission
        xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
        const payload = `action=check_slot_conflict&date=${encodeURIComponent(aptDate.value)}&start_time=${encodeURIComponent(aptTime.value)}&duration_min=${encodeURIComponent(durMin)}&doctor_id=${encodeURIComponent(docId)}&chair_no=${encodeURIComponent(chairNo)}&exclude_id=${encodeURIComponent(excludeId)}`;
        xhr.send(payload);

        if (xhr.status === 200) {
            try {
                const res = JSON.parse(xhr.responseText);
                if (res && res.conflict) {
                    const conflictMsg = res.message || 'An appointment is already booked at this time! Cannot book 2 appointments at the same date and time.';
                    if (typeof showToast === 'function') {
                        showToast(conflictMsg, 'error');
                    } else {
                        alert(conflictMsg);
                    }
                    aptTime.focus();
                    e.preventDefault();
                    return false;
                }
            } catch(err) {
                console.error(err);
            }
        }
    } else if (mode === 'series') {
        const series = document.getElementById('series_template_select');
        const patient = document.getElementById('series_modal_patient_select');
        if (!series || !series.value) {
            alert('Please select an Appointment Series.');
            e.preventDefault();
            return false;
        }
        if (!patient || !patient.value) {
            alert('Please select a Patient.');
            e.preventDefault();
            return false;
        }
        const seriesDate = document.getElementById('series_start_date');
        if (!seriesDate || !seriesDate.value) {
            alert('Please select Series Start Date.');
            if (seriesDate) seriesDate.focus();
            e.preventDefault();
            return false;
        }
        if (seriesDate.value < todayStr) {
            alert('Past dates are not allowed. Please select today or a future date.');
            seriesDate.focus();
            e.preventDefault();
            return false;
        }
        const seriesTime = document.getElementById('series_start_time');
        if (!seriesTime || !seriesTime.value) {
            alert('Please select Series Start Time.');
            if (seriesTime) seriesTime.focus();
            e.preventDefault();
            return false;
        }

        const nowObj = new Date();
        const currentHours = String(nowObj.getHours()).padStart(2, '0');
        const currentMinutes = String(nowObj.getMinutes()).padStart(2, '0');
        const currentTimeStr = `${currentHours}:${currentMinutes}`;

        if (seriesDate.value === todayStr && seriesTime.value < currentTimeStr) {
            const timeMsg = 'Cannot start appointment series in past time! Please select current or future time.';
            if (typeof showToast === 'function') {
                showToast(timeMsg, 'error');
            } else {
                alert(timeMsg);
            }
            seriesTime.focus();
            e.preventDefault();
            return false;
        }

        // Validate individual visit dates in the schedule table
        const visitDateInputs = document.querySelectorAll('.series-row-date');
        for (let i = 0; i < visitDateInputs.length; i++) {
            if (visitDateInputs[i].value && visitDateInputs[i].value < todayStr) {
                alert('Visit #' + (i + 1) + ' has a past date (' + visitDateInputs[i].value + '). Past dates are not allowed.');
                visitDateInputs[i].focus();
                e.preventDefault();
                return false;
            }
        }
    } else if (mode === 'group') {
        const groupDate = document.getElementById('group_start_date');
        if (!groupDate || !groupDate.value) {
            alert('Please select Group Appointment Date.');
            if (groupDate) groupDate.focus();
            e.preventDefault();
            return false;
        }
        if (groupDate.value < todayStr) {
            alert('Past dates are not allowed. Please select today or a future date.');
            groupDate.focus();
            e.preventDefault();
            return false;
        }
        const selects = document.querySelectorAll('#groupAptRowsContainer .group-patient-select');
        let hasAny = false;
        selects.forEach(s => { 
            if (s.value && s.value.trim() !== '') {
                hasAny = true; 
            }
        });
        if (!hasAny) {
            alert('Please select at least one Patient for Group Appointment.');
            e.preventDefault();
            return false;
        }
    } else if (mode === 'task') {
        const taskName = document.getElementById('task_name_input');
        if (!taskName || !taskName.value.trim()) {
            alert('Please enter Task Name.');
            if (taskName) taskName.focus();
            e.preventDefault();
            return false;
        }
        const taskDate = document.getElementById('task_date');
        if (!taskDate || !taskDate.value) {
            alert('Please select Task Date.');
            if (taskDate) taskDate.focus();
            e.preventDefault();
            return false;
        }
        if (taskDate.value < todayStr && taskDate.value !== taskDate.dataset.originalDate) {
            alert('Past dates are not allowed. Please select today or a future date.');
            taskDate.focus();
            e.preventDefault();
            return false;
        }
    } else if (mode === 'recurring_task') {
        const rName = document.getElementById('rtask_name_input');
        if (!rName || !rName.value.trim()) {
            alert('Please enter Recurring Task Name.');
            if (rName) rName.focus();
            e.preventDefault();
            return false;
        }
        const rStart = document.getElementById('rtask_start_date');
        const rEnd = document.getElementById('rtask_end_date');
        if (!rStart || !rStart.value) {
            alert('Please select Start date.');
            if (rStart) rStart.focus();
            e.preventDefault();
            return false;
        }
        if (rStart.value < todayStr) {
            alert('Past dates are not allowed. Please select today or a future date.');
            rStart.focus();
            e.preventDefault();
            return false;
        }
        if (!rEnd || !rEnd.value) {
            alert('Please select End date.');
            if (rEnd) rEnd.focus();
            e.preventDefault();
            return false;
        }
        if (rEnd.value < rStart.value) {
            alert('End date must be on or after Start date.');
            rEnd.focus();
            e.preventDefault();
            return false;
        }
    } else if (mode === 'calendar_note') {
        const noteDate = document.getElementById('cal_note_date');
        if (!noteDate || !noteDate.value) {
            alert('Please select Date.');
            if (noteDate) noteDate.focus();
            e.preventDefault();
            return false;
        }
        const noteTitle = document.getElementById('cal_note_title');
        if (!noteTitle || !noteTitle.value.trim()) {
            alert('Please enter Text to show.');
            if (noteTitle) noteTitle.focus();
            e.preventDefault();
            return false;
        }
    }
    return true;
}

function toggleSidebarAccordion(id) {
    const el = document.getElementById(id);
    const icon = document.getElementById('icon_' + id);
    if (el) {
        el.classList.toggle('d-none');
        if (icon) {
            icon.classList.toggle('fa-chevron-up');
            icon.classList.toggle('fa-chevron-down');
        }
    }
}

// Auto-scroll calendar grid to morning/current time on initial load
document.addEventListener("DOMContentLoaded", function() {
    const mainArea = document.querySelector('.calendar-main-area');
    if (mainArea) {
        // Scroll to approx 08:00 AM (8 hours * 4 slots * 38px = ~1216px) or current hour
        const now = new Date();
        const currentHour = now.getHours();
        const scrollHour = Math.max(0, currentHour - 1);
        const scrollPos = scrollHour * 4 * 38;
        mainArea.scrollTop = scrollPos;
    }
});
document.addEventListener("DOMContentLoaded", function() {
    const searchInput = document.getElementById('modal_patient_search');
    if (searchInput) {
        searchInput.addEventListener('input', function() {
            const list = document.getElementById('patient_datalist');
            const options = list.querySelectorAll('option');
            let foundId = '';
            options.forEach(opt => {
                if (opt.value === searchInput.value) {
                    foundId = opt.getAttribute('data-id');
                }
            });
            document.getElementById('modal_patient_id').value = foundId;
        });
    }

    const seriesSearchInput = document.getElementById('series_modal_patient_search');
    if (seriesSearchInput) {
        seriesSearchInput.addEventListener('input', function() {
            const list = document.getElementById('series_patient_datalist');
            const options = list.querySelectorAll('option');
            let foundId = '';
            options.forEach(opt => {
                if (opt.value === seriesSearchInput.value) {
                    foundId = opt.getAttribute('data-id');
                }
            });
            document.getElementById('series_modal_patient_id').value = foundId;
        });
    }
});

// ================= APPOINTMENT QUICK POPOVER CONTROLLER =================
let currentActiveApt = null;

function showAppointmentPopover(event, apt) {
    if (!apt) return;
    event.stopPropagation();
    currentActiveApt = apt;

    let popover = document.getElementById('aptQuickPopover');
    if (!popover) {
        popover = document.createElement('div');
        popover.id = 'aptQuickPopover';
        popover.className = 'apt-quick-popover d-none';
        document.body.appendChild(popover);
    }

    // Format demographics: Gender, Age (e.g. "F, 38 yrs" or "38 yrs")
    let demoParts = [];
    if (apt.gender) {
        let gInitial = apt.gender.trim().charAt(0).toUpperCase();
        demoParts.push(gInitial);
    }
    if (apt.age) {
        demoParts.push(apt.age + ' yrs');
    }
    let demoStr = demoParts.length > 0 ? demoParts.join(', ') : 'Not Specified';

    let uidStr = apt.patient_code ? apt.patient_code : '#--';
    let phoneStr = apt.patient_phone || '';
    let phoneClean = phoneStr.replace(/[^0-9]/g, '');

    // Format Time: e.g. "2:30 pm today" or "2:30 pm 26 Nov"
    let timeStr = '';
    if (apt.start_time) {
        let parts = apt.start_time.split(':');
        let hours = parseInt(parts[0], 10);
        let minutes = parts[1] || '00';
        let ampm = hours >= 12 ? 'pm' : 'am';
        let h12 = hours % 12 || 12;
        timeStr = h12 + ':' + minutes + ' ' + ampm;
    }

    let todayDateStr = '<?php echo date('Y-m-d'); ?>';
    let userRole = '<?php echo $_SESSION['user_role'] ?? 'doctor'; ?>';
    let myDoctorId = <?php echo intval($_SESSION['doctor_id'] ?? 0); ?>;
    let myUserId = <?php echo intval($_SESSION['user_id'] ?? 0); ?>;
    let aptPermRule = <?php echo json_encode($_SESSION['user_permissions']['appointment'] ?? null); ?>;

    // Evaluate edit and delete permissions dynamically based on user rule
    function checkAptPermission(action, recordDate, docId) {
        if (userRole === 'admin' || userRole === 'owner') return true;
        if (!aptPermRule) return (userRole === 'doctor');

        let level = 'No Access';
        let days = 1;
        if (action === 'edit') {
            level = aptPermRule.allow_edit || 'No Access';
            days = parseInt(aptPermRule.edit_days || 1, 10);
        } else if (action === 'delete') {
            level = aptPermRule.allow_delete || 'No Access';
            days = parseInt(aptPermRule.delete_days || 1, 10);
        }

        if (level === 'No Access' || !level) return false;

        // Check edit_others / delete_others
        let isOwn = (docId == myDoctorId || docId == myUserId);
        if (!isOwn) {
            if (action === 'edit' && (!aptPermRule.edit_others || aptPermRule.edit_others == 0)) return false;
            if (action === 'delete' && (!aptPermRule.delete_others || aptPermRule.delete_others == 0)) return false;
        }

        if (level === 'Any Day') return true;

        if (level === 'Same Day') {
            return (recordDate === todayDateStr);
        }

        if (level === 'Same Day +') {
            if (!recordDate) return true;
            let recD = new Date(recordDate + 'T00:00:00');
            let todayD = new Date(todayDateStr + 'T00:00:00');
            let diffDays = Math.round((todayD - recD) / (1000 * 60 * 60 * 24));
            // Allowed today and future, or past up to specified days
            return (diffDays <= days);
        }

        return true;
    }

    let canEditApt = checkAptPermission('edit', apt.appointment_date, apt.doctor_id);
    let canDeleteApt = checkAptPermission('delete', apt.appointment_date, apt.doctor_id);
    let dayLabel = (apt.appointment_date === todayDateStr) ? 'today' : apt.appointment_date;
    let timeWithDay = timeStr ? (timeStr + ' ' + dayLabel) : '';

    // Calculate duration
    let durationStr = '30 mins';
    if (apt.start_time && apt.end_time) {
        let sParts = apt.start_time.split(':');
        let eParts = apt.end_time.split(':');
        let diffMinutes = (parseInt(eParts[0], 10) * 60 + parseInt(eParts[1], 10)) - (parseInt(sParts[0], 10) * 60 + parseInt(sParts[1], 10));
        if (diffMinutes > 0) {
            durationStr = diffMinutes + ' mins';
        }
    }

    let isConfirmed = (apt.status && apt.status.toLowerCase() === 'confirmed');
    let totalDue = parseFloat(apt.total_due || 0).toFixed(2);
    let doctorName = apt.doctor_name || 'Doctor';
    let treatmentCategory = apt.treatment_category || 'Consultation';
    let purposeOrNotes = apt.purpose || apt.notes || 'General Checkup';

    // WhatsApp Appointment Reminder Message
    let patientName = apt.patient_name || 'Patient';
    let aptDateDisplay = apt.appointment_date || todayDateStr;
    if (apt.appointment_date) {
        let dObj = new Date(apt.appointment_date + 'T00:00:00');
        if (!isNaN(dObj)) {
            aptDateDisplay = dObj.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
        }
    }
    let waPhone = phoneClean;
    if (waPhone.length === 10) {
        waPhone = '91' + waPhone;
    }
    let reminderText = `Dear ${patientName},\n\nThis is a friendly reminder for your upcoming appointment at *Roots dental clinic*.\n\n📅 *Date:* ${aptDateDisplay}\n⏰ *Time:* ${timeStr || apt.start_time}\n👨‍⚕️ *Doctor:* ${doctorName}\n🩺 *Treatment:* ${purposeOrNotes}\n\nPlease arrive 10 minutes prior to your scheduled time. If you need to reschedule, please let us know.\n\nWarm regards,\n*Roots dental clinic*`;
    let waReminderUrl = `https://api.whatsapp.com/send?phone=${encodeURIComponent(waPhone)}&text=${encodeURIComponent(reminderText)}`;

    // Clinic Google Maps Location Message
    let clinicAddress = "Opp. City Mall, Kalawad Road, Rajkot - 360005";
    let googleMapsLink = "https://maps.google.com/?q=" + encodeURIComponent("Root Dental Hospital, " + clinicAddress);
    let locationText = `Dear ${patientName},\n\nHere is the clinic location of *Roots dental clinic*:\n\n📍 *Address:* ${clinicAddress}\n🗺️ *Google Maps:* ${googleMapsLink}\n\nWe look forward to seeing you!\n\nWarm regards,\n*Roots dental clinic*`;
    let waLocationUrl = `https://api.whatsapp.com/send?phone=${encodeURIComponent(waPhone)}&text=${encodeURIComponent(locationText)}`;

    popover.innerHTML = `
        <div class="apt-popover-header">
            <div class="apt-popover-title-row">
                <i class="fa-regular fa-clock"></i>
                <span class="apt-popover-patient-name text-truncate">${escapeHtml(apt.patient_name || 'Patient')}</span>
            </div>
            <button type="button" class="apt-popover-close-btn" onclick="closeAppointmentPopover(event)" aria-label="Close">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <div class="apt-popover-meta">${escapeHtml(demoStr)}</div>
        <div class="apt-popover-uid">${escapeHtml(uidStr)}</div>

        <div class="apt-popover-phone-row">
            <a href="tel:${escapeHtml(phoneClean)}" class="apt-popover-phone-link">
                <i class="fa-solid fa-phone"></i>
                <span>${escapeHtml(phoneStr || 'No Phone')}</span>
            </a>
            <div class="apt-popover-phone-actions">
                <button type="button" class="apt-popover-icon-action" title="Copy Phone" onclick="copyToClipboard('${escapeJs(phoneStr)}')">
                    <i class="fa-regular fa-copy"></i>
                </button>
                ${phoneClean ? `
                <a href="${waLocationUrl}" target="_blank" class="apt-popover-icon-action pin-green" title="Send Clinic Location on WhatsApp">
                    <i class="fa-solid fa-location-dot"></i>
                </a>` : `
                <button type="button" class="apt-popover-icon-action pin-green" title="Location" onclick="alert('Clinic Location:\\nOpp. City Mall, Kalawad Road, Rajkot - 360005');">
                    <i class="fa-solid fa-location-dot"></i>
                </button>`}
                ${phoneClean ? `
                <a href="${waReminderUrl}" target="_blank" class="apt-popover-icon-action wa-green" title="Send WhatsApp Appointment Reminder">
                    <i class="fa-brands fa-whatsapp"></i>
                </a>` : ''}
            </div>
        </div>

        <div class="apt-popover-divider"></div>

        <div class="apt-popover-payment-section">
            <div class="apt-popover-pay-header">
                <div>
                    <div class="apt-popover-pay-due-label">Payment Due</div>
                    <div class="apt-popover-pay-amount">INR ${totalDue}</div>
                </div>
                <div class="apt-popover-pay-icon">
                    <i class="fa-regular fa-credit-card"></i>
                </div>
            </div>
            <a href="${apt.patient_id ? ('<?php echo BASE_URL; ?>/patients/view?id=' + encodeURIComponent(apt.patient_id) + '&open=bills') : '#'}" class="apt-popover-bill-link" ${apt.patient_id ? '' : 'onclick="event.preventDefault(); alert(\'Patient not linked to this appointment.\'); return false;"'}>Bill & Collect</a>
        </div>

        <div class="apt-popover-doctor-card">
            <div class="apt-popover-doc-name">${escapeHtml(doctorName)}</div>
            <div class="apt-popover-doc-time-row">
                <span>${escapeHtml(timeWithDay)}</span>
                <span>${escapeHtml(durationStr)}</span>
            </div>
        </div>

        <div class="apt-popover-purpose-row">
            <span title="${escapeHtml(treatmentCategory)}">${escapeHtml(treatmentCategory)}</span>
            <span title="${escapeHtml(purposeOrNotes)}">${escapeHtml(purposeOrNotes)}</span>
        </div>

        <div class="apt-popover-divider"></div>

        <ul class="apt-popover-menu-list">
            <li class="apt-popover-menu-item">
                <span>Confirmed</span>
                <label class="apt-toggle-switch">
                    <input type="checkbox" id="aptConfirmToggle" ${isConfirmed ? 'checked' : ''} onchange="toggleAppointmentConfirmed(this, ${apt.id})">
                    <span class="apt-toggle-slider"></span>
                </label>
            </li>
            ${(apt.status === 'In-Progress') ? `
            <li>
                <a href="javascript:void(0);" class="apt-popover-menu-item" onclick="quickUpdateAptStatus(${apt.id}, 'Engaged')">Engage</a>
            </li>
            <li>
                <a href="javascript:void(0);" class="apt-popover-menu-item" onclick="quickUpdateAptStatus(${apt.id}, 'Scheduled')">Undo Check-In</a>
            </li>
            <li>
                <a href="javascript:void(0);" class="apt-popover-menu-item" onclick="copyToNewAppointment(currentActiveApt);">Copy</a>
            </li>
            <li>
                <a href="javascript:void(0);" class="apt-popover-menu-item" onclick="openAptNoteModal(currentActiveApt);">Note</a>
            </li>
            ` : (apt.status === 'Engaged') ? `
            <li>
                <a href="javascript:void(0);" class="apt-popover-menu-item" onclick="quickUpdateAptStatus(${apt.id}, 'Completed')">Check-Out</a>
            </li>
            <li>
                <a href="javascript:void(0);" class="apt-popover-menu-item" onclick="quickUpdateAptStatus(${apt.id}, 'In-Progress')">Undo Engage</a>
            </li>
            <li>
                <a href="javascript:void(0);" class="apt-popover-menu-item" onclick="copyToNewAppointment(currentActiveApt);">Copy</a>
            </li>
            <li>
                <a href="javascript:void(0);" class="apt-popover-menu-item" onclick="openAptNoteModal(currentActiveApt);">Note</a>
            </li>
            ` : `
            ${canEditApt ? `
            <li>
                <a href="javascript:void(0);" class="apt-popover-menu-item" onclick="openEditAppointmentModal(currentActiveApt);">Edit</a>
            </li>` : ''}
            ${(apt.appointment_date <= todayDateStr && apt.status !== 'No-Show' && apt.status !== 'Completed' && apt.status !== 'Cancelled') ? `
            <li>
                <a href="javascript:void(0);" class="apt-popover-menu-item" onclick="quickUpdateAptStatus(${apt.id}, 'No-Show')">Missed</a>
            </li>` : ''}
            ${(apt.appointment_date === todayDateStr && apt.status !== 'In-Progress' && apt.status !== 'Engaged' && apt.status !== 'Completed' && apt.status !== 'Cancelled') ? `
            <li>
                <a href="javascript:void(0);" class="apt-popover-menu-item" onclick="quickUpdateAptStatus(${apt.id}, 'In-Progress')">Check-In</a>
            </li>` : ''}
            ${canDeleteApt ? `
            <li>
                <a href="javascript:void(0);" class="apt-popover-menu-item" onclick="quickUpdateAptStatus(${apt.id}, 'Cancelled')">Cancel Appointment</a>
            </li>` : ''}
            <li>
                <a href="javascript:void(0);" class="apt-popover-menu-item" onclick="copyToNewAppointment(currentActiveApt);">Copy</a>
            </li>
            <li>
                <a href="javascript:void(0);" class="apt-popover-menu-item" onclick="openAptNoteModal(currentActiveApt);">Note</a>
            </li>
            `}
        </ul>

        <div class="apt-popover-info-bottom">
            <button type="button" class="apt-popover-info-btn" title="Details" onclick="alert('Appointment ID: #${apt.id}\\nPatient: ${escapeJs(apt.patient_name || '')}\\nDoctor: ${escapeJs(doctorName)}');">
                <i class="fa-solid fa-circle-info"></i>
            </button>
        </div>
    `;

    popover.classList.remove('d-none');

    // Position popover intelligently relative to clicked target / click position
    let target = event.currentTarget || event.target;
    let rect = target.getBoundingClientRect();
    let popoverWidth = popover.offsetWidth || 330;
    let popoverHeight = popover.offsetHeight || 480;

    let left = rect.right + 10;
    let top = rect.top;

    // Check right viewport overflow - open to left if overflowing
    if (left + popoverWidth > window.innerWidth - 10) {
        left = rect.left - popoverWidth - 10;
    }
    // Check left viewport overflow
    if (left < 10) {
        left = Math.max(10, (window.innerWidth - popoverWidth) / 2);
    }
    // Check bottom viewport overflow
    if (top + popoverHeight > window.innerHeight - 10) {
        top = Math.max(10, window.innerHeight - popoverHeight - 10);
    }
    // Check top viewport overflow
    if (top < 10) {
        top = 10;
    }

    popover.style.left = left + 'px';
    popover.style.top = top + 'px';
}

function closeAppointmentPopover(e) {
    if (e) e.stopPropagation();
    const popover = document.getElementById('aptQuickPopover');
    if (popover) {
        popover.classList.add('d-none');
    }
    currentActiveApt = null;
}

// Toggle Confirmed status
function toggleAppointmentConfirmed(checkbox, aptId) {
    let newStatus = checkbox.checked ? 'Confirmed' : 'Scheduled';
    updateAppointmentStatusAjax(aptId, newStatus, function(res) {
        if (currentActiveApt && currentActiveApt.id == aptId) {
            currentActiveApt.status = newStatus;
        }
    });
}

// Quick status change from popover (Missed, Check-In, Cancel)
function quickUpdateAptStatus(aptId, newStatus) {
    if (newStatus === 'Cancelled') {
        if (!confirm('Are you sure you want to cancel this appointment?')) return;
    }
    updateAppointmentStatusAjax(aptId, newStatus, function(res) {
        closeAppointmentPopover();
        location.reload();
    });
}

function updateAppointmentStatusAjax(aptId, newStatus, callback) {
    let formData = new FormData();
    formData.append('action', 'update_appointment_status');
    formData.append('appointment_id', aptId);
    formData.append('new_status', newStatus);

    fetch(CALENDAR_URL, {
        method: 'POST',
        headers: {
            'X-Requested-With': 'XMLHttpRequest'
        },
        body: formData
    })
    .then(r => r.json())
    .then(data => {
        if (data && data.status === 'success') {
            if (callback) callback(data);
        } else {
            alert('Failed to update status.');
        }
    })
    .catch(err => {
        console.error(err);
        // Fallback reload
        location.reload();
    });
}

// Open Add Appointment Modal pre-filled with details from an existing appointment (Copy to New Appointment)
function copyToNewAppointment(apt) {
    if (!apt) return;
    closeAppointmentPopover();

    // 1. Open normal Add modal in single mode
    openAptModal(apt.appointment_date, (apt.start_time ? apt.start_time.substring(0, 5) : '10:00'), apt.doctor_id);

    // 2. Pre-fill Patient
    const ptSelect = document.getElementById('modal_patient_select');
    const ptIdInput = document.getElementById('modal_patient_id');
    if (ptSelect && apt.patient_id) {
        ptSelect.value = apt.patient_id;
        ptSelect.dispatchEvent(new Event('change', { bubbles: true }));
    }
    if (ptIdInput && apt.patient_id) {
        ptIdInput.value = apt.patient_id;
    }

    // 3. Pre-fill Operatory
    const operatorySelect = document.querySelector('select[name="operatory"]');
    if (operatorySelect) {
        if (apt.chair_no == 2) {
            for (let i = 0; i < operatorySelect.options.length; i++) {
                if (operatorySelect.options[i].text.includes('Chair 2')) {
                    operatorySelect.selectedIndex = i;
                    break;
                }
            }
        } else {
            operatorySelect.selectedIndex = 0;
        }
        operatorySelect.dispatchEvent(new Event('change', { bubbles: true }));
    }

    // 4. Pre-fill Doctor
    const docSelect = document.getElementById('modal_doctor_select');
    if (docSelect && apt.doctor_id) {
        docSelect.value = String(apt.doctor_id);
        docSelect.dispatchEvent(new Event('change', { bubbles: true }));
    }

    // 5. Pre-fill Treatment Category and Treatment
    let catSelect = document.getElementById('single_treatment_cat_select');
    let treatSelect = document.getElementById('single_treatment_select');
    let purpose = apt.purpose || '';
    let categoryFound = false;

    if (catSelect && purpose) {
        for (let i = 0; i < catSelect.options.length; i++) {
            let catName = catSelect.options[i].value;
            if (catName && catName !== 'Not Specified' && purpose.toLowerCase().includes(catName.toLowerCase())) {
                catSelect.selectedIndex = i;
                categoryFound = true;
                filterSingleTreatmentsByCategory(catName);
                break;
            }
        }
        if (!categoryFound) {
            catSelect.value = 'Not Specified';
            filterSingleTreatmentsByCategory('Not Specified');
        }
        catSelect.dispatchEvent(new Event('change', { bubbles: true }));
    }

    if (treatSelect && purpose) {
        for (let i = 0; i < treatSelect.options.length; i++) {
            let trText = treatSelect.options[i].text;
            if (trText && purpose.toLowerCase().includes(trText.toLowerCase())) {
                treatSelect.selectedIndex = i;
                break;
            }
        }
        treatSelect.dispatchEvent(new Event('change', { bubbles: true }));
    }

    // 6. Pre-fill Notes
    const notesTextarea = document.querySelector('textarea[name="notes"]');
    if (notesTextarea) {
        notesTextarea.value = apt.notes || '';
    }

    // 7. Pre-fill Duration
    const durSelect = document.querySelector('select[name="duration_min"]');
    if (durSelect && apt.start_time && apt.end_time) {
        let sParts = apt.start_time.split(':');
        let eParts = apt.end_time.split(':');
        let diffMinutes = (parseInt(eParts[0], 10) * 60 + parseInt(eParts[1], 10)) - (parseInt(sParts[0], 10) * 60 + parseInt(sParts[1], 10));
        if (diffMinutes > 0) {
            durSelect.value = String(diffMinutes);
            durSelect.dispatchEvent(new Event('change', { bubbles: true }));
        }
    }

    if (typeof showToast === 'function') {
        showToast('Appointment details copied into Add Appointment!', 'success');
    }
}

function copyToClipboard(text) {
    if (!text) return;
    navigator.clipboard.writeText(text).then(() => {
        alert('Copied to clipboard: ' + text);
    }).catch(() => {
        prompt('Copy phone number:', text);
    });
}

function copyAppointmentSummary() {
    if (!currentActiveApt) return;
    let text = `Appointment Summary:
Patient: ${currentActiveApt.patient_name || ''}${currentActiveApt.patient_code ? ' (' + currentActiveApt.patient_code + ')' : ''}
Doctor: ${currentActiveApt.doctor_name || ''}
Date: ${currentActiveApt.appointment_date || ''}
Time: ${currentActiveApt.start_time || ''} - ${currentActiveApt.end_time || ''}
Status: ${currentActiveApt.status || ''}
Purpose: ${currentActiveApt.purpose || ''}`;

    navigator.clipboard.writeText(text).then(() => {
        alert('Appointment summary copied to clipboard!');
    }).catch(() => {
        alert('Copied summary: \n' + text);
    });
}

// Helper to escape HTML characters
function escapeHtml(str) {
    if (!str) return '';
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

function escapeJs(str) {
    if (!str) return '';
    return String(str).replace(/'/g, "\\'").replace(/"/g, '\\"');
}

// Close popover when clicking outside
document.addEventListener('click', function(event) {
    const popover = document.getElementById('aptQuickPopover');
    if (popover && !popover.classList.contains('d-none')) {
        if (!popover.contains(event.target) && !event.target.closest('.cal-appointment-block') && !event.target.closest('.cal-month-event-pill') && !event.target.closest('.cal-clickable-item')) {
            closeAppointmentPopover();
        }
    }
});

// Auto redirect to WhatsApp with Appointment Reminder on newly saved single appointment
<?php 
$newAptId = intval($_GET['new_apt_id'] ?? 0);
if ($newAptId > 0): 
    $newAptQ = mysqli_query($conn, "SELECT a.*, p.name as patient_name, p.phone as patient_phone,
                                           TRIM(CONCAT_WS(' ', NULLIF(d.title, ''), d.first_name, NULLIF(d.middle_name, ''), d.surname)) as doctor_name
                                    FROM appointments a 
                                    LEFT JOIN patients p ON a.patient_id = p.id 
                                    LEFT JOIN doctors d ON a.doctor_id = d.id 
                                    WHERE a.id = $newAptId LIMIT 1");
    if ($newAptQ && mysqli_num_rows($newAptQ) > 0):
        $newAptRow = mysqli_fetch_assoc($newAptQ);
        $phoneRaw = preg_replace('/[^0-9]/', '', $newAptRow['patient_phone'] ?? '');
        if (!empty($phoneRaw)):
            if (strlen($phoneRaw) === 10) {
                $phoneWa = '91' . $phoneRaw;
            } else {
                $phoneWa = $phoneRaw;
            }
            $pName = !empty($newAptRow['patient_name']) ? $newAptRow['patient_name'] : 'Patient';
            $dName = !empty($newAptRow['doctor_name']) ? $newAptRow['doctor_name'] : 'Doctor';
            $aDate = date('d M Y', strtotime($newAptRow['appointment_date']));
            $aTime = date('h:i A', strtotime($newAptRow['start_time']));
            $aPurpose = !empty($newAptRow['purpose']) ? $newAptRow['purpose'] : 'Consultation';
            $cName = 'Roots dental clinic';

            $isRescheduled = isset($_GET['is_rescheduled']) && $_GET['is_rescheduled'] == '1';
            $headline = $isRescheduled ? "Your appointment at *$cName* has been updated/rescheduled." : "This is a friendly reminder for your upcoming appointment at *$cName*.";

            $reminderText = "Dear $pName,\n\n$headline\n\n📅 *Date:* $aDate\n⏰ *Time:* $aTime\n👨‍⚕️ *Doctor:* $dName\n🩺 *Treatment:* $aPurpose\n\nPlease arrive 10 minutes prior to your scheduled time. If you need any assistance, please let us know.\n\nWarm regards,\n*$cName*";
            $waUrl = "https://api.whatsapp.com/send?phone=" . urlencode($phoneWa) . "&text=" . urlencode($reminderText);
?>
document.addEventListener('DOMContentLoaded', function() {
    // Clean URL query parameters
    if (window.history && window.history.replaceState) {
        const currentUrl = new URL(window.location.href);
        currentUrl.searchParams.delete('new_apt_id');
        currentUrl.searchParams.delete('is_rescheduled');
        window.history.replaceState(null, '', currentUrl.pathname + currentUrl.search);
    }
    // Open WhatsApp reminder chat in a new tab
    window.open(<?php echo json_encode($waUrl); ?>, '_blank');
});
<?php 
        endif;
    endif;
endif; 

if (!empty($_GET['new_task'])):
?>
document.addEventListener('DOMContentLoaded', function() {
    if (window.history && window.history.replaceState) {
        const currentUrl = new URL(window.location.href);
        currentUrl.searchParams.delete('new_task');
        window.history.replaceState(null, '', currentUrl.pathname + currentUrl.search);
    }
    if (openAptModal('<?php echo date('Y-m-d'); ?>') !== false) {
        switchMainAptTab('task');
        <?php if ($_GET['new_task'] === 'recurring'): ?>
        switchTaskSubTab('recurring');
        <?php else: ?>
        document.getElementById('task_name_input')?.focus();
        <?php endif; ?>
    }
});
<?php endif; ?>
</script>

<!-- Appointment Note Modal -->
<div class="modal fade" id="taskDetailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title fw-semibold"><i class="fa-solid fa-list-check me-2"></i><span id="taskDetailTitle"></span></h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body small">
                <div id="taskDetailWhen" class="mb-2"><i class="fa-regular fa-clock me-2 text-muted"></i><span></span></div>
                <div id="taskDetailProject" class="mb-2"><i class="fa-regular fa-folder me-2 text-muted"></i>Project: <span></span></div>
                <div id="taskDetailAssigned" class="mb-2"><i class="fa-regular fa-user me-2 text-muted"></i>Assigned To: <span></span></div>
                <div id="taskDetailPatient" class="mb-2"><i class="fa-solid fa-hospital-user me-2 text-muted"></i>Patient: <span></span></div>
                <div id="taskDetailDue" class="mb-2"><i class="fa-regular fa-calendar-check me-2 text-muted"></i>Due By: <span></span></div>
                <div id="taskDetailNotes" class="mb-2" style="white-space: pre-line;"><i class="fa-regular fa-note-sticky me-2 text-muted"></i><span></span></div>
                <div id="taskDetailDisallow" class="mb-2 text-danger"><i class="fa-solid fa-ban me-2"></i>Appointments disallowed during this task</div>
                <?php if (has_task_access('edit')): ?>
                <form method="POST" action="<?php echo BASE_URL; ?>/calendar" class="d-flex align-items-center gap-2 mt-3">
                    <input type="hidden" name="action" value="update_task_status">
                    <input type="hidden" name="task_id" class="task-detail-id">
                    <input type="hidden" name="redirect_view" value="<?php echo htmlspecialchars($view); ?>">
                    <input type="hidden" name="redirect_date" value="<?php echo htmlspecialchars($selectedDate); ?>">
                    <label class="text-muted mb-0" for="taskDetailStatus">Status</label>
                    <select name="task_status" id="taskDetailStatus" class="form-select form-select-sm w-auto">
                        <option value="New">New</option>
                        <option value="In Progress">In Progress</option>
                        <option value="Done">Done</option>
                        <option value="Cancel">Cancel</option>
                    </select>
                    <button type="submit" class="btn btn-primary btn-sm">Update</button>
                </form>
                <?php endif; ?>
            </div>
            <?php if (has_task_access('edit')): ?>
            <div class="modal-footer py-2">
                <button type="button" class="btn btn-outline-primary btn-sm" onclick="openEditTaskModal()"><i class="fa-regular fa-pen-to-square me-1"></i>Edit Task</button>
                <form method="POST" action="<?php echo BASE_URL; ?>/calendar" onsubmit="return confirm('Delete this task?');">
                    <input type="hidden" name="action" value="delete_task">
                    <input type="hidden" name="task_id" class="task-detail-id">
                    <input type="hidden" name="redirect_view" value="<?php echo htmlspecialchars($view); ?>">
                    <input type="hidden" name="redirect_date" value="<?php echo htmlspecialchars($selectedDate); ?>">
                    <button type="submit" class="btn btn-outline-danger btn-sm">Delete Task</button>
                </form>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<div class="modal fade" id="aptNoteModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content">
            <div class="modal-header">
                <h6 class="modal-title fw-semibold">Appointment Note</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <form id="aptNoteForm" onsubmit="saveAptNote(event)">
                <input type="hidden" name="ajax_save_note" value="1">
                <input type="hidden" name="appointment_id" id="aptNoteId" value="">
                <div class="modal-body">
                    <label class="form-label small mb-1">Note</label>
                    <textarea name="note" id="aptNoteInput" class="form-control form-control-sm" rows="3" placeholder="Enter note..."></textarea>
                </div>
                <div class="modal-footer py-2">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-primary btn-sm">Save</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    if (typeof bootstrap !== 'undefined') {
        document.querySelectorAll('.cal-appointment-block[data-bs-toggle="tooltip"]').forEach(function(el) {
            new bootstrap.Tooltip(el);
        });
    }
});

function openAptNoteModal(apt) {
    if (!apt || !apt.id) return;
    if (typeof closeAppointmentPopover === 'function') closeAppointmentPopover();
    document.getElementById('aptNoteId').value = apt.id;
    document.getElementById('aptNoteInput').value = '';
    const modalEl = document.getElementById('aptNoteModal');
    if (modalEl && typeof bootstrap !== 'undefined') {
        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    }
}

async function saveAptNote(e) {
    e.preventDefault();
    const form = e.currentTarget;
    try {
        const res = await fetch(window.location.href, {
            method: 'POST',
            body: new FormData(form)
        });
        const data = await res.json();
        if (data.status === 'success') {
            window.location.reload();
        } else {
            alert(data.message || 'Unable to save note.');
        }
    } catch (err) {
        alert('Unable to save note.');
    }
}
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
