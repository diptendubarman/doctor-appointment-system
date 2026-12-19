<?php

/** Used by database_test.php, against its disposable migrated database. */
function check_consultation_workflow(): array
{
    $admin = load_account(ROLE_ADMIN, 'admin@appointto.com');
    $doctor = load_account(ROLE_DOCTOR, 'doctor@appointto.com');
    $foreignEmail = db_value('SELECT doctor_email FROM doctors WHERE doctor_id = 2');
    $foreignDoctor = load_account(ROLE_DOCTOR, $foreignEmail);
    $savedGet = $_GET;
    $_GET = [];

    $addSession = function (int $doctorId, string $date, string $title): int {
        db_exec('INSERT INTO schedules (doctor_id, title, schedule_date, schedule_time, maximum_patients) VALUES (?, ?, ?, ?, ?)', 'isssi', [$doctorId, $title, $date, '09:00:00', 10]);
        return (int) db()->insert_id;
    };
    $addBooking = function (int $sessionId, int $patientId, int $number): int {
        db_exec('INSERT INTO appointments (patient_id, appointment_number, schedule_id, booking_date, consultation_fee) VALUES (?, ?, ?, ?, ?)', 'iiiss', [$patientId, $number, $sessionId, today(), '500.00']);
        return (int) db()->insert_id;
    };
    $ownSession = $addSession(1, today(), 'Today consultation test');
    $foreignSession = $addSession(2, today(), 'Other doctor consultation test');
    $addSession(1, today(), 'Today empty session test');
    $pastSession = $addSession(1, date('Y-m-d', strtotime('-1 day')), 'Past consultation test');
    $scheduled = $addBooking($ownSession, 1, 1);
    $completed = $addBooking($ownSession, 2, 2);
    $foreign = $addBooking($foreignSession, 3, 1);
    $past = $addBooking($pastSession, 1, 1);
    check_database((int) db_value('SELECT COUNT(*) FROM payments WHERE appointment_id = ?', 'i', [$scheduled]) === 0, 'Payment is created at completion, not when scheduled');

    check_database(complete_consultation(ROLE_DOCTOR, $doctor, 0) !== null, 'Invalid appointment rejected');
    check_database(complete_consultation(ROLE_DOCTOR, $doctor, $foreign) !== null, 'Doctor cannot complete another doctor\'s booking');
    check_database(db_value('SELECT consultation_status FROM appointments WHERE appointment_id = ?', 'i', [$foreign]) === 'scheduled', 'Foreign booking remains unchanged');
    check_database(complete_consultation(ROLE_DOCTOR, $doctor, 1) !== null, 'Future booking cannot be completed');
    try {
        complete_consultation(ROLE_PATIENT, ['id' => 1, 'email' => 'patient@appointto.com'], $completed);
        throw new LogicException('Patient must not complete consultations');
    } catch (RuntimeException $error) {
        check_database(strpos($error->getMessage(), 'Only doctors') !== false, 'Patient completion denied');
    }
    check_database(complete_consultation(ROLE_DOCTOR, $doctor, $completed) === null, 'Doctor completes own appointment');
    $before = db_one('SELECT appointments.*, payments.payment_id, payments.payment_amount, payments.payment_status, payments.payment_created_at, payments.payment_collected_at FROM appointments LEFT JOIN payments ON payments.appointment_id = appointments.appointment_id WHERE appointments.appointment_id = ?', 'i', [$completed]);
    check_database($before['consultation_status'] === 'completed', 'Completed status saved');
    check_database(substr($before['consultation_completed_at'], 0, 10) === today(), 'Completion timestamp uses app date');
    check_database(!array_key_exists('consultation_completed_by_email', $before), 'Completion email field removed');
    check_database($before['payment_status'] === 'pending', 'Completing a paid consultation leaves collection pending');
    check_database($before['payment_amount'] === '500.00' && $before['payment_created_at'] === $before['consultation_completed_at'], 'Linked payment captures fee and completion time');
    check_database((int) db_value('SELECT doctor_id FROM payments WHERE appointment_id = ?', 'i', [$completed]) === 1, 'Payment automatically stores treating doctor');
    check_database(complete_consultation(ROLE_ADMIN, $admin, $completed) === null, 'Repeated completion is safe');
    $after = db_one('SELECT appointments.*, payments.payment_id, payments.payment_amount, payments.payment_status, payments.payment_created_at, payments.payment_collected_at FROM appointments LEFT JOIN payments ON payments.appointment_id = appointments.appointment_id WHERE appointments.appointment_id = ?', 'i', [$completed]);
    check_database($before === $after, 'Repeated request preserves original time, fee and payment status');
    check_database((int) db_value('SELECT COUNT(*) FROM payments WHERE appointment_id = ?', 'i', [$completed]) === 1, 'Repeated completion creates only one payment');
    foreach ([$completed => 1062, 2147483647 => 1452] as $appointmentId => $expectedError) {
        $actualError = 0;
        try {
            db_exec('INSERT INTO payments (appointment_id, doctor_id, payment_amount, payment_created_at) VALUES (?, ?, ?, ?)', 'iiss', [$appointmentId, 1, '500.00', date('Y-m-d H:i:s')]);
        } catch (mysqli_sql_exception $error) {
            $actualError = $error->getCode();
        }
        check_database($actualError === $expectedError, 'Database rejects duplicate or unlinked payment records');
    }
    $invalidDoctorError = 0;
    try {
        db_exec('INSERT INTO payments (appointment_id, doctor_id, payment_amount, payment_created_at) VALUES (?, ?, ?, ?)', 'iiss', [$scheduled, 2147483647, '500.00', date('Y-m-d H:i:s')]);
    } catch (mysqli_sql_exception $error) {
        $invalidDoctorError = $error->getCode();
    }
    check_database($invalidDoctorError === 1452, 'Payment doctor must exist');
    check_database(complete_consultation(ROLE_DOCTOR, $doctor, $past) === null, 'Missed completion can be recorded for a past session');

    $data = today_consultation_data(ROLE_DOCTOR, $doctor);
    check_database((int) $data['summary']['sessions'] === 2, 'Today includes owned empty sessions, excludes past/future sessions');
    check_database((int) $data['summary']['appointments'] === 2 && (int) $data['summary']['completed'] === 1 && (int) $data['summary']['scheduled'] === 1, 'Doctor counters match appointment states');
    $_GET = ['doctor_id' => '2'];
    check_database(today_consultation_data(ROLE_DOCTOR, $doctor)['summary'] === $data['summary'], 'Posted/query doctor filter cannot broaden doctor scope');
    $_GET = ['schedule_id' => (string) $foreignSession];
    check_database(today_consultation_data(ROLE_DOCTOR, $doctor)['pager']['total'] === 0, 'Foreign session queue remains inaccessible');
    $_GET = ['status' => 'completed'];
    check_database(today_consultation_data(ROLE_DOCTOR, $doctor)['pager']['total'] === 1, 'Completed queue filter');
    $_GET = [];
    check_database((int) today_consultation_data(ROLE_ADMIN, $admin)['summary']['appointments'] === 3, 'Admin sees all today bookings');
    check_database(complete_consultation(ROLE_ADMIN, $admin, $foreign) === null, 'Admin completes another doctor\'s appointment');
    check_database(appointment_payment_due($foreign), 'Admin completion requires payment collection');
    check_database((int) db_value('SELECT doctor_id FROM payments WHERE appointment_id = ?', 'i', [$foreign]) === 2, 'Admin completion stores the treating doctor, not the admin');
    $_GET = ['doctor_id' => '2'];
    check_database(today_consultation_data(ROLE_ADMIN, $admin)['summary'] === today_consultation_data(ROLE_DOCTOR, $foreignDoctor)['summary'], 'Admin doctor filter matches scoped view');
    $_GET = [];

    check_database(collect_appointment_payment(ROLE_DOCTOR, $completed) !== null, 'Doctor cannot collect payment');
    check_database(collect_appointment_payment(ROLE_PATIENT, $completed) !== null, 'Patient cannot collect payment');
    check_database(collect_appointment_payment(ROLE_ADMIN, $scheduled) !== null, 'Scheduled consultation cannot be charged');
    check_database(collect_appointment_payment(ROLE_ADMIN, 0) !== null, 'Missing booking payment rejected');
    check_database(collect_appointment_payment(ROLE_ADMIN, $completed) === null, 'Admin records payment after consultation');
    $paid = db_one('SELECT appointments.*, payments.payment_id, payments.payment_amount, payments.payment_status, payments.payment_created_at, payments.payment_collected_at FROM appointments LEFT JOIN payments ON payments.appointment_id = appointments.appointment_id WHERE appointments.appointment_id = ?', 'i', [$completed]);
    check_database($paid['payment_status'] === 'paid' && substr($paid['payment_collected_at'], 0, 10) === today(), 'Paid status and collection time recorded');
    check_database(!appointment_payment_due($completed), 'Paid consultation is no longer pending');
    check_database(collect_appointment_payment(ROLE_ADMIN, $completed) === null, 'Repeated payment confirmation is safe');
    check_database($paid === db_one('SELECT appointments.*, payments.payment_id, payments.payment_amount, payments.payment_status, payments.payment_created_at, payments.payment_collected_at FROM appointments LEFT JOIN payments ON payments.appointment_id = appointments.appointment_id WHERE appointments.appointment_id = ?', 'i', [$completed]), 'Repeated payment preserves original receipt timestamp');
    $free = $addBooking($pastSession, 2, 2);
    db_exec('UPDATE appointments SET consultation_fee = 0 WHERE appointment_id = ?', 'i', [$free]);
    check_database(complete_consultation(ROLE_DOCTOR, $doctor, $free) === null, 'Free consultation can complete');
    check_database(db_value('SELECT payment_status FROM payments WHERE appointment_id = ?', 'i', [$free]) === 'not_required', 'Free consultation needs no payment');
    check_database(!appointment_payment_due($free) && collect_appointment_payment(ROLE_ADMIN, $free) !== null, 'Free consultation never enters collection queue');

    // Fresh appointments are used by the HTTP tests for actual POST endpoints.
    $httpOwn = $addBooking($ownSession, 3, 3);
    $httpForeign = $addBooking($foreignSession, 4, 2);
    for ($i = 0; $i < 11; $i++) {
        $addSession(1, today(), 'Pagination session ' . $i);
    }
    $_GET = ['sessions_page' => '2'];
    $data = today_consultation_data(ROLE_DOCTOR, $doctor);
    check_database($data['sessionsPage'] === 2 && count($data['sessions']) === 3, 'Sessions are independently paginated');
    $_GET = $savedGet;
    echo "Consultation scope, transitions, timestamps, retries, filters and pagination checks passed.\n";
    return compact('httpOwn', 'httpForeign', 'completed', 'foreignSession');
}
