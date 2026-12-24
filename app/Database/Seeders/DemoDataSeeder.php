<?php

/** Creates linked, fictional Indian clinic data without external dependencies. */
final class DemoDataSeeder
{
    public function generate(array $options): array
    {
        $firstNames = ['Aarav', 'Aditi', 'Arjun', 'Ananya', 'Dev', 'Diya', 'Ishaan', 'Kavya', 'Rohan', 'Meera', 'Rahul', 'Neha', 'Vikram', 'Priya', 'Sanjay', 'Sneha'];
        $lastNames = ['Sharma', 'Patel', 'Barman', 'Singh', 'Gupta', 'Das', 'Rao', 'Nair', 'Sen', 'Iyer', 'Verma', 'Joshi'];
        $cities = ['New Delhi', 'Mumbai', 'Kolkata', 'Bengaluru', 'Chennai', 'Pune', 'Hyderabad', 'Jaipur'];
        $batch = date('YmdHis') . '-' . bin2hex(random_bytes(6));
        $today = new DateTimeImmutable('today');
        $data = ['doctors' => [], 'patients' => [], 'schedules' => [], 'appointments' => []];
        $name = static function () use ($firstNames, $lastNames): string {
            return $firstNames[array_rand($firstNames)] . ' ' . $lastNames[array_rand($lastNames)];
        };

        for ($i = 0; $i < $options['doctors']; $i++) {
            $data['doctors'][] = [
                'email' => 'seed.doctor.' . ($i + 1) . '.' . $batch . '@example.test',
                'name' => 'Dr. ' . $name(),
                'registration' => sprintf('DEMO/%s/%03d', substr($batch, -12), $i + 1),
                'phone' => '9' . random_int(100000000, 999999999),
                'fee' => random_int(3, 15) * 100,
            ];
        }
        for ($i = 0; $i < $options['patients']; $i++) {
            $data['patients'][] = [
                'email' => 'seed.patient.' . ($i + 1) . '.' . $batch . '@example.test',
                'name' => $name(),
                'address' => ($i + 1) . ' Demo Clinic Road, ' . $cities[array_rand($cities)],
                'dob' => $today->modify('-' . random_int(18, 80) . ' years')->modify('-' . random_int(0, 364) . ' days')->format('Y-m-d'),
                'phone' => '9' . random_int(100000000, 999999999),
            ];
        }
        foreach ($data['doctors'] as $doctorIndex => $doctor) {
            for ($day = 1; $day <= $options['sessions-per-doctor']; $day++) {
                $scheduleIndex = count($data['schedules']);
                $data['schedules'][] = [
                    'doctor' => $doctorIndex,
                    'title' => $day % 2 ? 'General Consultation OPD' : 'Follow-up Consultation',
                    'date' => $today->modify("+$day days")->format('Y-m-d'),
                    'time' => sprintf('%02d:00:00', 9 + $doctorIndex % 8),
                    'capacity' => max(10, $options['appointments-per-session'] + 5),
                ];
                $patients = array_keys($data['patients']);
                shuffle($patients);
                for ($token = 1; $token <= $options['appointments-per-session']; $token++) {
                    $data['appointments'][] = [
                        'patient' => $patients[$token - 1],
                        'schedule' => $scheduleIndex,
                        'token' => $token,
                        'date' => $today->format('Y-m-d'),
                        'fee' => $doctor['fee'],
                    ];
                }
            }
        }
        return $data;
    }

    public function insert(mysqli $db, array $data): void
    {
        $db->query('SELECT consultation_fee FROM doctors LIMIT 0');
        $db->query('SELECT consultation_fee FROM appointments LIMIT 0');
        $specialties = array_column($db->query('SELECT specialty_id FROM specialties ORDER BY specialty_id')->fetch_all(MYSQLI_ASSOC), 'specialty_id');
        if (!$specialties) {
            throw new RuntimeException('No specialties found. Run php bin/seed.php init first.');
        }
        $hash = password_hash('DemoPass123!', PASSWORD_BCRYPT);
        $login = $doctor = $patient = $schedule = $appointment = $payment = null;
        $db->begin_transaction();
        try {
            $login = $db->prepare('INSERT INTO web_users (email, user_type) VALUES (?, ?)');
            $doctor = $db->prepare('INSERT INTO doctors (doctor_email, doctor_name, doctor_password_hash, medical_registration_number, doctor_phone_number, specialty_id, consultation_fee) VALUES (?, ?, ?, ?, ?, ?, ?)');
            $patient = $db->prepare('INSERT INTO patients (patient_email, patient_name, patient_password_hash, patient_address, aadhaar_number, date_of_birth, patient_phone_number) VALUES (?, ?, ?, ?, NULL, ?, ?)');
            $schedule = $db->prepare('INSERT INTO schedules (doctor_id, title, schedule_date, schedule_time, maximum_patients) VALUES (?, ?, ?, ?, ?)');
            $appointment = $db->prepare('INSERT INTO appointments (patient_id, appointment_number, schedule_id, booking_date, consultation_fee) VALUES (?, ?, ?, ?, ?)');
            $payment = $db->prepare("INSERT INTO payments (appointment_id, doctor_id, payment_amount, payment_status, payment_created_at, payment_collected_at) VALUES (?, ?, ?, 'paid', ?, ?)");
            $doctorIds = $patientIds = $scheduleIds = [];
            foreach ($data['doctors'] as $index => $row) {
                $type = 'd';
                $login->bind_param('ss', $row['email'], $type);
                $login->execute();
                $specialty = (int) $specialties[$index % count($specialties)];
                $doctor->bind_param('sssssid', $row['email'], $row['name'], $hash, $row['registration'], $row['phone'], $specialty, $row['fee']);
                $doctor->execute();
                $doctorIds[$index] = (int) $db->insert_id;
            }
            foreach ($data['patients'] as $index => $row) {
                $type = 'p';
                $login->bind_param('ss', $row['email'], $type);
                $login->execute();
                $patient->bind_param('ssssss', $row['email'], $row['name'], $hash, $row['address'], $row['dob'], $row['phone']);
                $patient->execute();
                $patientIds[$index] = (int) $db->insert_id;
            }
            foreach ($data['schedules'] as $index => $row) {
                $doctorId = $doctorIds[$row['doctor']];
                $schedule->bind_param('isssi', $doctorId, $row['title'], $row['date'], $row['time'], $row['capacity']);
                $schedule->execute();
                $scheduleIds[$index] = (int) $db->insert_id;
            }
            foreach ($data['appointments'] as $row) {
                $patientId = $patientIds[$row['patient']];
                $scheduleId = $scheduleIds[$row['schedule']];
                $appointment->bind_param('iiisd', $patientId, $row['token'], $scheduleId, $row['date'], $row['fee']);
                $appointment->execute();
                $appointmentId = (int) $db->insert_id;
                $doctorId = $doctorIds[$data['schedules'][$row['schedule']]['doctor']];
                $paidAt = date('Y-m-d H:i:s');
                $fee = (string) $row['fee'];
                $payment->bind_param('iisss', $appointmentId, $doctorId, $fee, $paidAt, $paidAt);
                $payment->execute();
            }
            $db->commit();
        } catch (Throwable $e) {
            $db->rollback();
            throw $e;
        } finally {
            foreach ([$login, $doctor, $patient, $schedule, $appointment, $payment] as $statement) {
                if ($statement instanceof mysqli_stmt) {
                    $statement->close();
                }
            }
        }
    }
}
