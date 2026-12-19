<?php

/** Seeds the required specialties and one account for every application role. */
final class InitSeeder
{
    private const SPECIALTIES = [
        1 => 'General Medicine',
        2 => 'Anaesthesiology',
        3 => 'Ayurveda',
        4 => 'Cardiology',
        5 => 'Cardiothoracic and Vascular Surgery',
        6 => 'Clinical Haematology',
        7 => 'Community Medicine',
        8 => 'Dentistry',
        9 => 'Dermatology, Venereology and Leprosy',
        10 => 'Diabetology',
        11 => 'Emergency Medicine',
        12 => 'Endocrinology',
        13 => 'ENT (Otorhinolaryngology)',
        14 => 'Family Medicine',
        15 => 'Gastroenterology',
        16 => 'General Surgery',
        17 => 'Geriatric Medicine',
        18 => 'Homoeopathy',
        19 => 'Infectious Diseases',
        20 => 'Medical Oncology',
        21 => 'Neonatology',
        22 => 'Nephrology',
        23 => 'Neurology',
        24 => 'Neurosurgery',
        25 => 'Nuclear Medicine',
        26 => 'Obstetrics and Gynaecology',
        27 => 'Ophthalmology',
        28 => 'Orthopaedics',
        29 => 'Paediatric Surgery',
        30 => 'Paediatrics',
        31 => 'Pathology',
        32 => 'Physical Medicine and Rehabilitation',
        33 => 'Physiotherapy',
        34 => 'Plastic and Reconstructive Surgery',
        35 => 'Psychiatry',
        36 => 'Pulmonary Medicine',
        37 => 'Radiation Oncology',
        38 => 'Radiodiagnosis',
        39 => 'Rheumatology',
        40 => 'Siddha',
        41 => 'Sports Medicine',
        42 => 'Surgical Gastroenterology',
        43 => 'Surgical Oncology',
        44 => 'Unani',
        45 => 'Urology',
        46 => 'Yoga and Naturopathy',
    ];

    public function insert(mysqli $db): void
    {
        $hash = password_hash('123', PASSWORD_BCRYPT);
        $db->begin_transaction();
        try {
            $specialty = $db->prepare('INSERT INTO specialties (specialty_id, specialty_name) VALUES (?, ?) ON DUPLICATE KEY UPDATE specialty_name = VALUES(specialty_name)');
            foreach (self::SPECIALTIES as $id => $name) {
                $specialty->bind_param('is', $id, $name);
                $specialty->execute();
            }
            $specialty->close();

            $login = $db->prepare('INSERT IGNORE INTO web_users (email, user_type) VALUES (?, ?)');
            $admin = $db->prepare('INSERT IGNORE INTO admins (administrator_email, administrator_password_hash) VALUES (?, ?)');
            $doctor = $db->prepare('INSERT IGNORE INTO doctors (doctor_email, doctor_name, doctor_password_hash, medical_registration_number, doctor_phone_number, specialty_id, consultation_fee) VALUES (?, ?, ?, ?, ?, ?, ?)');
            $patient = $db->prepare('INSERT IGNORE INTO patients (patient_email, patient_name, patient_password_hash, patient_address, aadhaar_number, date_of_birth, patient_phone_number) VALUES (?, ?, ?, ?, NULL, ?, ?)');
            $doctorExists = $db->prepare('SELECT 1 FROM doctors WHERE doctor_email = ?');
            $patientExists = $db->prepare('SELECT 1 FROM patients WHERE patient_email = ?');

            $type = 'a';
            $email = 'admin@appointto.com';
            $login->bind_param('ss', $email, $type);
            $login->execute();
            $admin->bind_param('ss', $email, $hash);
            $admin->execute();

            $type = 'd';
            $email = 'doctor@appointto.com';
            $login->bind_param('ss', $email, $type);
            $login->execute();
            $name = 'Dr. Test Doctor';
            $registration = 'DMC/R/00000';
            $phone = '9800000000';
            $specialtyId = 1;
            $fee = 500.00;
            $doctorExists->bind_param('s', $email);
            $doctorExists->execute();
            $doctorExists->store_result();
            if ($doctorExists->num_rows === 0) {
                $doctor->bind_param('sssssid', $email, $name, $hash, $registration, $phone, $specialtyId, $fee);
                $doctor->execute();
            }

            $type = 'p';
            $email = 'patient@appointto.com';
            $login->bind_param('ss', $email, $type);
            $login->execute();
            $name = 'Test Patient';
            $address = 'Connaught Place, New Delhi, Delhi 110001';
            $dob = '2000-01-01';
            $phone = '9100000000';
            $patientExists->bind_param('s', $email);
            $patientExists->execute();
            $patientExists->store_result();
            if ($patientExists->num_rows === 0) {
                $patient->bind_param('ssssss', $email, $name, $hash, $address, $dob, $phone);
                $patient->execute();
            }

            foreach ([$login, $admin, $doctor, $patient, $doctorExists, $patientExists] as $statement) {
                $statement->close();
            }
            $db->commit();
        } catch (Throwable $e) {
            $db->rollback();
            throw $e;
        }
    }
}
