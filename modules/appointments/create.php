<?php
// C:\xampp\htdocs\roots_hospital\modules\appointments\create.php
$pageTitle = "Book Appointment";
require_once __DIR__ . '/../../includes/header.php';

$preset_patient_id = intval($_GET['patient_id'] ?? 0);
$error = '';

// Fetch all active patients
$patientsRes = mysqli_query($conn, "SELECT id, name, phone, patient_code FROM patients ORDER BY name ASC");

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
    $patient_id = intval($_POST['patient_id'] ?? 0);
    $doctor_id = intval($_POST['doctor_id'] ?? 1);
    $appointment_date = clean_input($conn, $_POST['appointment_date'] ?? date('Y-m-d'));
    $start_time = clean_input($conn, $_POST['start_time'] ?? '10:00');
    $end_time = clean_input($conn, $_POST['end_time'] ?? '10:30');
    $purpose = clean_input($conn, $_POST['purpose'] ?? 'General Dental Checkup');
    $status = clean_input($conn, $_POST['status'] ?? 'Scheduled');
    $chair_no = intval($_POST['chair_no'] ?? 1);
    $notes = clean_input($conn, $_POST['notes'] ?? '');

    if ($patient_id <= 0 || empty($appointment_date) || empty($start_time)) {
        $error = "Please select a patient, date and start time!";
    } elseif ($unavail = find_doctor_unavailability($conn, $doctor_id, $appointment_date, $start_time, $end_time)) {
        $error = doctor_unavailability_message($conn, $doctor_id, $unavail);
    } else {
        $sql = "INSERT INTO appointments (patient_id, doctor_id, appointment_date, start_time, end_time, purpose, status, chair_no, notes) 
                VALUES ($patient_id, $doctor_id, '$appointment_date', '$start_time', '$end_time', '$purpose', '$status', $chair_no, '$notes')";

        if (mysqli_query($conn, $sql)) {
            $newAptId = mysqli_insert_id($conn);
            set_flash('success', "Appointment scheduled successfully for " . date('d M Y', strtotime($appointment_date)) . "!");
            header("Location: " . BASE_URL . "/calendar?date=" . $appointment_date . "&new_apt_id=" . $newAptId);
            exit();
        } else {
            $error = "Database Error: " . mysqli_error($conn);
        }
    }
}
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h4 class="fw-bold mb-1 text-dark">Book Clinic Appointment</h4>
        <p class="text-muted small mb-0">Assign doctor, timing slot, dental chair and purpose of visit.</p>
    </div>
    <a href="<?php echo BASE_URL; ?>/calendar" class="btn btn-outline-secondary">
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
                    <div class="col-md-12">
                        <label class="form-label small fw-semibold text-muted">Select Patient <span class="text-danger">*</span></label>
                        <select name="patient_id" class="form-select" required>
                            <option value="">-- Choose Patient from EMR Directory --</option>
                            <?php if ($patientsRes): ?>
                                <?php while ($pat = mysqli_fetch_assoc($patientsRes)): ?>
                                    <option value="<?php echo $pat['id']; ?>" <?php echo ($preset_patient_id == $pat['id']) ? 'selected' : ''; ?>>
                                        <?php echo htmlspecialchars($pat['name']); ?><?php echo !empty($pat['patient_code']) ? ' (' . htmlspecialchars($pat['patient_code']) . ')' : ''; ?> - <?php echo htmlspecialchars($pat['phone']); ?>
                                    </option>
                                <?php endwhile; ?>
                            <?php endif; ?>
                        </select>
                        <div class="form-text small">New patient? <a href="<?php echo BASE_URL; ?>/patients/create">Register Patient first</a></div>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label small fw-semibold text-muted">Consulting Doctor</label>
                        <select name="doctor_id" id="create_doctor_id" class="form-select" onchange="updateCreateTimeSlots()">
                            <?php foreach ($doctorsList as $doc): ?>
                                <option value="<?php echo $doc['id']; ?>">
                                    <?php echo htmlspecialchars($doc['name']); ?> (<?php echo htmlspecialchars($doc['speciality'] ?: 'Dentist'); ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label small fw-semibold text-muted">Dental Chair #</label>
                        <select name="chair_no" class="form-select">
                            <option value="1">Dental Chair #1 (Main Operatory)</option>
                            <option value="2">Dental Chair #2 (Surgical / Implant)</option>
                            <option value="3">Dental Chair #3 (Scaling / Ortho)</option>
                        </select>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label small fw-semibold text-muted">Appointment Date <span class="text-danger">*</span></label>
                        <input type="date" name="appointment_date" id="create_appointment_date" class="form-control" value="<?php echo date('Y-m-d'); ?>" min="<?php echo date('Y-m-d'); ?>" required onchange="updateCreateTimeSlots()">
                    </div>

                    <div class="col-md-4">
                        <label class="form-label small fw-semibold text-muted">Start Time (Shift Slot) <span class="text-danger">*</span></label>
                        <select name="start_time" id="create_start_time" class="form-select" required>
                            <!-- Dynamically populated based on doctor working hours -->
                        </select>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label small fw-semibold text-muted">Estimated End Time</label>
                        <input type="time" name="end_time" class="form-control" value="10:30">
                    </div>

                    <div class="col-md-8">
                        <label class="form-label small fw-semibold text-muted">Chief Complaint / Purpose of Visit</label>
                        <input type="text" name="purpose" class="form-control" placeholder="e.g. Tooth Ache, Root Canal Sitting, Scaling, Crown fixing" value="General Dental Consultation">
                    </div>

                    <div class="col-md-4">
                        <label class="form-label small fw-semibold text-muted">Initial Status</label>
                        <select name="status" class="form-select">
                            <option value="Scheduled">Scheduled</option>
                            <option value="Confirmed">Confirmed</option>
                            <option value="In-Progress">In-Progress</option>
                        </select>
                    </div>

                    <div class="col-md-12">
                        <label class="form-label small fw-semibold text-muted">Clinical Notes & Remarks</label>
                        <textarea name="notes" class="form-control" rows="3" placeholder="Any special instructions, patient requests or dental assistant notes..."></textarea>
                    </div>

                    <div class="col-12 mt-4">
                        <button type="submit" class="btn btn-primary px-4 py-2 fw-semibold">
                            <i class="fa-solid fa-calendar-check me-1"></i> Confirm Appointment
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
const doctorWorkingHoursMap = <?php echo json_encode($doctorWorkingHoursMap); ?>;
const doctorUnavailabilityMap = <?php echo json_encode(get_doctor_unavailability_map($conn)); ?>;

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

function updateCreateTimeSlots(preferredTime) {
    const timeSelect = document.getElementById('create_start_time');
    const docSelect = document.getElementById('create_doctor_id');
    const dateInput = document.getElementById('create_appointment_date');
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

    const currentVal = preferredTime || timeSelect.value;
    timeSelect.innerHTML = '';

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
    updateCreateTimeSlots('10:00');
});
</script>

<?php require_once __DIR__ . '/../../includes/footer.php'; ?>
