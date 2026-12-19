<?php

// Database-free checks: php tests/fake_data_seeder_test.php
require_once __DIR__ . '/../app/Config/config.php';
require_once APPPATH . 'Database/Seeders/DemoDataSeeder.php';

function check_seed(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$seeder = new DemoDataSeeder();
foreach ([0, 1, 5, 50] as $bookings) {
    $options = ['doctors' => 3, 'patients' => 50, 'sessions-per-doctor' => 4, 'appointments-per-session' => $bookings];
    $data = $seeder->generate($options);
    check_seed(count($data['doctors']) === 3 && count($data['patients']) === 50, 'Account counts');
    check_seed(count($data['schedules']) === 12 && count($data['appointments']) === 12 * $bookings, 'Session and booking counts');
    $emails = array_merge(array_column($data['doctors'], 'email'), array_column($data['patients'], 'email'));
    check_seed(count(array_unique($emails)) === count($emails), 'Unique login emails');
    $again = $seeder->generate($options);
    check_seed(!array_intersect($emails, array_column($again['doctors'], 'email')), 'Fresh batch emails');
    foreach ($data['patients'] as $patient) {
        check_seed($patient['dob'] < date('Y-m-d'), 'Patient birth date');
        check_seed((bool) preg_match('/^[6-9][0-9]{9}$/', $patient['phone']), 'Mobile format');
    }
    foreach ($data['schedules'] as $session) {
        check_seed(isset($data['doctors'][$session['doctor']]), 'Session doctor reference');
        check_seed($session['date'] > date('Y-m-d'), 'Upcoming session');
    }
    $patients = $tokens = [];
    foreach ($data['appointments'] as $appointment) {
        $session = $data['schedules'][$appointment['schedule']];
        $doctor = $data['doctors'][$session['doctor']];
        $patientKey = $appointment['schedule'] . ':' . $appointment['patient'];
        $tokenKey = $appointment['schedule'] . ':' . $appointment['token'];
        check_seed(isset($data['patients'][$appointment['patient']]), 'Booking patient reference');
        check_seed(!isset($patients[$patientKey]) && !isset($tokens[$tokenKey]), 'Unique patient and token within session');
        check_seed($appointment['token'] >= 1 && $appointment['token'] <= $session['capacity'], 'Capacity respected');
        check_seed($appointment['date'] <= $session['date'], 'Booking precedes session');
        check_seed($appointment['fee'] === $doctor['fee'], 'Booking fee snapshot');
        $patients[$patientKey] = $tokens[$tokenKey] = true;
    }
}
echo "Fake data relationship checks passed.\n";
