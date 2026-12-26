<?php
// C:\xampp\htdocs\roots_hospital\modules\appointments\edit.php
$pageTitle = "Update Appointment";
require_once __DIR__ . '/../../includes/header.php';

$id = intval($_GET['id'] ?? 0);
$res = mysqli_query($conn, "SELECT a.*, p.name as patient_name, p.patient_code FROM appointments a LEFT JOIN patients p ON a.patient_id = p.id WHERE a.id = $id LIMIT 1");
if (!$res || mysqli_num_rows($res) === 0) {
    set_flash('danger', "Appointment record not found.");
    header("Location: " . BASE_URL . "/calendar");
    exit();
}
$app = mysqli_fetch_assoc($res);
$error = '';

// Fetch doctors from doctors table
$doctorsList = get_active_doctors($conn);

// Fetch Doctor Working Hours mapped by user ID and doctor ID
$doctorWorkingHoursMap = [];
$whSql = "SELECT dwh.*, d.id as doc_table_id, u.id as user_id 
          FROM doctor_working_hours dwh 
          JOIN doctors d ON dwh.doctor_id = d.id 
          LEFT JOIN users u ON (u.email COLLATE utf8mb4_unicode_ci = d.email_personal COLLATE utf8mb4_unicode_ci OR u.id = d.user_id)";
$whRes = mysqli_query($conn, $whSql);
if ($whRes) {
    while ($whRow = mysqli_fetch_assoc($whRes)) {
        $uId = intval($whRow['user_id'] ?? 0);
        $docTableId = intval($whRow['doc_table_id'] ?? 0);
        $day = $whRow['day_of_week'];
        $itemData = [
            'is_working' => intval($whRow['is_working']),
            'start_time' => substr($whRow['start_time'], 0, 5),
            'end_time' => substr($whRow['end_time'], 0, 5),
            'session_2_enabled' => intval($whRow['session_2_enabled']),
            'start_time_2' => substr($whRow['start_time_2'], 0, 5),
            'end_time_2' => substr($whRow['end_time_2'], 0, 5),
        ];
        if (!isset($doctorWorkingHoursMap[$uId])) $doctorWorkingHoursMap[$uId] = [];
        $doctorWorkingHoursMap[$uId][$day] = $itemData;
        if (!isset($doctorWorkingHoursMap[$docTableId])) $doctorWorkingHoursMap[$docTableId] = [];
        $doctorWorkingHoursMap[$docTableId][$day] = $itemData;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $doctor_id = intval($_POST['doctor_id'] ?? 1);
    $appointment_date = clean_input($conn, $_POST['appointment_date'] ?? date('Y-m-d'));
    $start_time = clean_input($conn, $_POST['start_time'] ?? '10:00');
    $end_time = clean_input($conn, $_POST['end_time'] ?? '10:30');
    $purpose = clean_input($conn, $_POST['purpose'] ?? '');
    $status = clean_input($conn, $_POST['status'] ?? 'Scheduled');
    $chair_no = intval($_POST['chair_no'] ?? 1);
    $notes = clean_input($conn, $_POST['notes'] ?? '');

    $unavail = in_array($status, ['Cancelled', 'No-Show'], true) ? null : find_doctor_unavailability($conn, $doctor_id, $appointment_date, $start_time, $end_time);

    $sql = "UPDATE appointments SET 
            doctor_id = $doctor_id, 
            appointment_date = '$appointment_date', 
            start_time = '$start_time', 
            end_time = '$end_time', 
            purpose = '$purpose', 
            status = '$status', 
            chair_no = $chair_no, 
            notes = '$notes' 
            WHERE id = $id";

    if ($unavail) {
        $error = doctor_unavailability_message($conn, $doctor_id, $unavail);
    } elseif (mysqli_query($conn, $sql)) {
        set_flash('success', "Appointment updated successfully!");
        header("Location: " . BASE_URL . "/calendar?date=" . $appointment_date . "&new_apt_id=" . $id . "&is_rescheduled=1");
        exit();
    } else {
        $error = "Database Error: " . mysqli_error($conn);
    }
}
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h4 class="fw-bold mb-1 text-dark">Update Appointment Slot</h4>
        <p class="text-muted small mb-0">Managing visit for <?php echo htmlspecialchars($app['patient_name']); ?><?php echo !empty($app['patient_code']) ? ' (' . htmlspecialchars($app['patient_code']) . ')' : ''; ?></p>
    </div>
    <a href="<?php echo BASE_URL; ?>/calendar?date=<?php echo $app['appointment_date']; ?>" class="btn btn-outline-secondary">
        <i class="fa-solid fa-arrow-left me-1"></i> Back to Schedule
    </a>
</div>

<?php if (!empty($error)): ?>
    <div class="alert alert-danger py-2 small mb-4">
        <i class="fa-solid fa-circle-exclamation me-2"></i> <?php echo $error; ?>
    </div>
<?php endif; ?>

<div class="row justify-content-center">
    <div class="col-lg-8">
        <div class="content-card p-4">
            <form method="POST" action="">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold text-muted">Patient Name</label>
                        <input type="text" class="form-control bg-light" value="<?php echo htmlspecialchars($app['patient_name'] . (!empty($app['patient_code']) ? ' (' . $app['patient_code'] . ')' : '')); ?>" readonly>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label small fw-semibold text-muted">Doctor</label>
                        <select name="doctor_id" id="edit_doctor_id" class="form-select" onchange="updateEditTimeSlots()">
                            <?php foreach ($doctorsList as $doc): ?>
                                <option value="<?php echo $doc['id']; ?>" <?php echo ($app['doctor_id'] == $doc['id']) ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($doc['name']); ?> (<?php echo htmlspecialchars($doc['speciality'] ?: 'Dentist'); ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label small fw-semibold text-muted">Dental Chair #</label>
                        <select name="chair_no" class="form-select">
                            <option value="1" <?php echo ($app['chair_no'] == 1) ? 'selected' : ''; ?>>Chair #1</option>
                            <option value="2" <?php echo ($app['chair_no'] == 2) ? 'selected' : ''; ?>>Chair #2</option>
                            <option value="3" <?php echo ($app['chair_no'] == 3) ? 'selected' : ''; ?>>Chair #3</option>
                        </select>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label small fw-semibold text-muted">Appointment Date</label>
                        <input type="date" name="appointment_date" id="edit_appointment_date" class="form-control" value="<?php echo htmlspecialchars($app['appointment_date']); ?>" required onchange="updateEditTimeSlots()">
                    </div>

                    <div class="col-md-4">
                        <label class="form-label small fw-semibold text-muted">Current Status</label>
                        <select name="status" class="form-select fw-semibold">
                            <option value="Scheduled" <?php echo ($app['status'] == 'Scheduled') ? 'selected' : ''; ?>>Scheduled</option>
                            <option value="Confirmed" <?php echo ($app['status'] == 'Confirmed') ? 'selected' : ''; ?>>Confirmed</option>
                            <option value="In-Progress" <?php echo ($app['status'] == 'In-Progress') ? 'selected' : ''; ?>>In-Progress</option>
                            <option value="Completed" <?php echo ($app['status'] == 'Completed') ? 'selected' : ''; ?>>Completed</option>
                            <option value="Cancelled" <?php echo ($app['status'] == 'Cancelled') ? 'selected' : ''; ?>>Cancelled</option>
                            <option value="No-Show" <?php echo ($app['status'] == 'No-Show') ? 'selected' : ''; ?>>No-Show</option>
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label small fw-semibold text-muted">Start Time (Shift Slot)</label>
                        <select name="start_time" id="edit_start_time" class="form-select" required>
                            <!-- Dynamically populated based on doctor working hours -->
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label small fw-semibold text-muted">End Time</label>
                        <input type="time" name="end_time" class="form-control" value="<?php echo htmlspecialchars($app['end_time']); ?>">
                    </div>

                    <div class="col-md-12">
                        <label class="form-label small fw-semibold text-muted">Purpose / Clinical Complaint</label>
                        <input type="text" name="purpose" class="form-control" value="<?php echo htmlspecialchars($app['purpose']); ?>">
                    </div>

                    <div class="col-md-12">
                        <label class="form-label small fw-semibold text-muted">Doctor Notes / Observation</label>
                        <textarea name="notes" class="form-control" rows="3"><?php echo htmlspecialchars($app['notes'] ?? ''); ?></textarea>
                    </div>

                    <div class="col-12 mt-4 d-flex gap-2">
                        <button type="submit" class="btn btn-primary px-4 py-2 fw-semibold">
                            <i class="fa-solid fa-save me-1"></i> Save Changes
                        </button>
                        <a href="<?php echo BASE_URL; ?>/patients/view?id=<?php echo $app['patient_id']; ?>" class="btn btn-outline-info">
                            <i class="fa-solid fa-folder-open me-1"></i> View Patient EMR
                        </a>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
const doctorWorkingHoursMap = <?php echo json_encode($doctorWorkingHoursMap); ?>;
const doctorUnavailabilityMap = <?php echo json_encode(get_doctor_unavailability_map($conn)); ?>;
const originalApt = {
    doctorId: <?php echo intval($app['doctor_id']); ?>,
    date: '<?php echo htmlspecialchars($app['appointment_date']); ?>',
    time: '<?php echo substr($app['start_time'], 0, 5); ?>'
};

function findDoctorAbsence(docId, dateVal, startMin, endMin) {
    const list = doctorUnavailabilityMap[docId] || [];
    const slotStart = `${dateVal}T${minutesToTime(startMin)}`;
    const slotEnd = `${dateVal}T${minutesToTime(endMin)}`;
    return list.find(u => u.from < slotEnd && u.to > slotStart) || null;
}

const dayNamesLookup = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

function timeToMinutes(tStr) {
    if (!tStr) return 0;
    const parts = tStr.split(':');
    return parseInt(parts[0], 10) * 60 + parseInt(parts[1] || '0', 10);
}

function minutesToTime(m) {
    const h = Math.floor(m / 60);
    const min = m % 60;
    return String(h).padStart(2, '0') + ':' + String(min).padStart(2, '0');
}

function formatTime12h(tStr) {
    if (!tStr) return '';
    const parts = tStr.split(':');
    let h = parseInt(parts[0], 10);
    const m = parts[1] || '00';
    const ampm = h >= 12 ? 'PM' : 'AM';
    h = h % 12 || 12;
    return `${h}:${m} ${ampm}`;
}

function updateEditTimeSlots(preferredTime) {
    const timeSelect = document.getElementById('edit_start_time');
    const docSelect = document.getElementById('edit_doctor_id');
    const dateInput = document.getElementById('edit_appointment_date');
    if (!timeSelect) return;

    const docId = docSelect ? parseInt(docSelect.value, 10) : 1;
    const dateVal = dateInput ? dateInput.value : '<?php echo date('Y-m-d'); ?>';

    let dayOfWeek = 'Monday';
    if (dateVal) {
        const dObj = new Date(dateVal + 'T00:00:00');
        dayOfWeek = dayNamesLookup[dObj.getDay()];
    }

    const docSchedule = (doctorWorkingHoursMap && doctorWorkingHoursMap[docId]) ? doctorWorkingHoursMap[docId][dayOfWeek] : null;

    let shifts = [];
    if (docSchedule) {
        if (!docSchedule.is_working) {
            timeSelect.innerHTML = `<option value="">Doctor is OFF on ${dayOfWeek}</option>`;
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
            timeSelect.innerHTML = `<option value="">Doctor is OFF on Sunday</option>`;
            return;
        }
    }

    const currentVal = preferredTime || timeSelect.value || '<?php echo substr($app['start_time'], 0, 5); ?>';
    timeSelect.innerHTML = '';

    const isOriginalSlot = (time24) => docId === originalApt.doctorId && dateVal === originalApt.date && time24 === originalApt.time;

    let matched = false;
    let firstAvailable = null;
    let lastAbsence = null;
    shifts.forEach((shift) => {
        const optGroup = document.createElement('optgroup');
        optGroup.label = `${shift.label} (${formatTime12h(minutesToTime(shift.start))} - ${formatTime12h(minutesToTime(shift.end))})`;

        for (let m = shift.start; m < shift.end; m += 15) {
            const time24 = minutesToTime(m);
            const timeLabel = formatTime12h(time24);
            const opt = document.createElement('option');
            opt.value = time24;
            opt.textContent = `${timeLabel} (${time24})`;

            const absence = findDoctorAbsence(docId, dateVal, m, m + 15);
            if (absence) {
                opt.textContent += ` - Doctor Unavailable (${absence.reason})`;
                lastAbsence = absence;
            }
            if (absence && !isOriginalSlot(time24)) {
                opt.disabled = true;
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
            timeSelect.appendChild(optGroup);
        }
    });

    if (!firstAvailable && lastAbsence) {
        timeSelect.innerHTML = `<option value="">Doctor unavailable on this day (${lastAbsence.reason})</option>`;
        return;
    }
    if (!matched && firstAvailable) {
        firstAvailable.selected = true;
    }
}

document.addEventListener('DOMContentLoaded', function() {
    updateEditTimeSlots('<?php echo substr($app['start_time'], 0, 5); ?>');
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
