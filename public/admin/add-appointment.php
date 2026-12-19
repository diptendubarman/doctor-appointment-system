<?php
require_once __DIR__ . '/../../app/bootstrap.php';
/**
 * Admin books an appointment for an existing patient, or registers a new
 * (e.g. walk-in) patient and books for them in one step.
 */
require_role(ROLE_ADMIN);
require_post_with_csrf();

$mode = post_str('patient_mode') === 'new' ? 'new' : 'existing';
$schedule_id = post_int('schedule_id');

$values = [
    'patient_mode' => $mode,
    'patient_id' => post_int('patient_id'),
    'schedule_id' => $schedule_id,
    'name' => post_str('name'),
    'email' => post_str('email'),
    'tele' => post_str('tele'),
    'address' => post_str('address'),
    'aadhaar' => post_str('aadhaar'),
    'dob' => post_str('dob'),
];

function fail(string $error, array $values): void
{
    flash_set('appointment_form', ['values' => $values, 'error' => $error]);
    redirect('appointment.php?action=add');
}

if ($schedule_id <= 0) {
    fail('Please choose a session.', $values);
}

$clean = null;
if ($mode === 'new') {
    [$clean, $error] = validate_new_patient([
        'name' => $values['name'],
        'email' => $values['email'],
        'tele' => $values['tele'],
        'address' => $values['address'],
        'aadhaar' => $values['aadhaar'],
        'dob' => $values['dob'],
        'password' => (string) ($_POST['password'] ?? ''),
    ], true);
    if ($error !== null) {
        fail($error, $values);
    }
} else {
    $patient = db_one('SELECT patient_id FROM patients WHERE patient_id = ?', 'i', [$values['patient_id']]);
    if ($patient === null) {
        fail('Please choose a patient.', $values);
    }
}

// Create the patient (if new) and the booking together: if the booking fails, no patient is created.
db()->begin_transaction();
try {
    $patient_id = $mode === 'new' ? insert_patient($clean) : $values['patient_id'];
    [$appointment_number, $error, $fee] = reserve_appointment($patient_id, $schedule_id);
    if ($error !== null) {
        db()->rollback();
        fail($error, $values);
    }
    db()->commit();
} catch (mysqli_sql_exception $e) {
    db()->rollback();
    if ($e->getCode() === 1062) {
        fail('Someone booked at the same moment, or this email was just registered. Please try again.', $values);
    }
    throw $e;
}

$booked = db_one(
    'SELECT patients.patient_name, patients.patient_email, schedules.title, schedules.schedule_date, schedules.schedule_time, doctors.doctor_name
     FROM patients, schedules INNER JOIN doctors ON doctors.doctor_id = schedules.doctor_id
     WHERE patients.patient_id = ? AND schedules.schedule_id = ?',
    'ii',
    [$patient_id, $schedule_id]
);
flash_set('appointment_added', $booked + [
    'appointment_number' => $appointment_number,
    'fee' => $fee,
    'new_patient' => $mode === 'new',
    'generated_password' => $clean['generated_password'] ?? null,
]);
redirect('appointment.php?action=added');
