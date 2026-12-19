<?php

/** Create the complete current AppointTo database schema. */
return function (mysqli $db): void {
    $sql = <<<'SQL'
CREATE TABLE IF NOT EXISTS `web_users` (
  `email` varchar(255) NOT NULL,
  `user_type` char(1) NOT NULL,
  PRIMARY KEY (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `admins` (
  `administrator_email` varchar(255) NOT NULL,
  `administrator_password_hash` varchar(255) NOT NULL,
  PRIMARY KEY (`administrator_email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `specialties` (
  `specialty_id` int(11) NOT NULL,
  `specialty_name` varchar(100) NOT NULL,
  PRIMARY KEY (`specialty_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `doctors` (
  `doctor_id` int(11) NOT NULL AUTO_INCREMENT,
  `doctor_email` varchar(255) NOT NULL,
  `doctor_name` varchar(255) NOT NULL,
  `doctor_password_hash` varchar(255) NOT NULL,
  `medical_registration_number` varchar(30) DEFAULT NULL COMMENT 'Medical council registration number (NMC / State Medical Council)',
  `doctor_phone_number` varchar(15) DEFAULT NULL COMMENT '10-digit Indian mobile number',
  `specialty_id` int(11) DEFAULT NULL,
  `consultation_fee` decimal(10,2) NOT NULL COMMENT 'Consultation fee in INR, paid at the clinic',
  CONSTRAINT `chk_doctor_fee` CHECK (`consultation_fee` BETWEEN 0 AND 100000),
  PRIMARY KEY (`doctor_id`),
  UNIQUE KEY `doctor_email` (`doctor_email`),
  KEY `specialty_id` (`specialty_id`),
  CONSTRAINT `fk_doctor_specialty` FOREIGN KEY (`specialty_id`) REFERENCES `specialties` (`specialty_id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `patients` (
  `patient_id` int(11) NOT NULL AUTO_INCREMENT,
  `patient_email` varchar(255) NOT NULL,
  `patient_name` varchar(255) NOT NULL,
  `patient_password_hash` varchar(255) NOT NULL,
  `patient_address` varchar(255) DEFAULT NULL,
  `aadhaar_number` varchar(15) DEFAULT NULL COMMENT 'Aadhaar number (optional, 12 digits)',
  `date_of_birth` date DEFAULT NULL,
  `patient_phone_number` varchar(15) DEFAULT NULL COMMENT '10-digit Indian mobile number',
  PRIMARY KEY (`patient_id`),
  UNIQUE KEY `patient_email` (`patient_email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `schedules` (
  `schedule_id` int(11) NOT NULL AUTO_INCREMENT,
  `doctor_id` int(11) NOT NULL,
  `title` varchar(255) NOT NULL,
  `schedule_date` date NOT NULL,
  `schedule_time` time NOT NULL,
  `maximum_patients` int(11) NOT NULL,
  PRIMARY KEY (`schedule_id`),
  KEY `doctor_id` (`doctor_id`),
  KEY `schedule_date` (`schedule_date`),
  CONSTRAINT `fk_schedule_doctor` FOREIGN KEY (`doctor_id`) REFERENCES `doctors` (`doctor_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `appointments` (
  `appointment_id` int(11) NOT NULL AUTO_INCREMENT,
  `patient_id` int(11) NOT NULL,
  `appointment_number` int(11) NOT NULL,
  `schedule_id` int(11) NOT NULL,
  `booking_date` date NOT NULL,
  `consultation_fee` decimal(10,2) NOT NULL COMMENT 'Consultation fee in INR at the time of booking',
  `consultation_status` varchar(20) NOT NULL DEFAULT 'scheduled',
  `consultation_completed_at` datetime DEFAULT NULL COMMENT 'App time (IST), set when the consultation is completed',
  CONSTRAINT `chk_appointment_consultation_status` CHECK (`consultation_status` IN ('scheduled', 'completed')),
  CONSTRAINT `chk_appointment_completion_time` CHECK (
    (`consultation_status` = 'scheduled' AND `consultation_completed_at` IS NULL)
    OR (`consultation_status` = 'completed' AND `consultation_completed_at` IS NOT NULL)
  ),
  KEY `schedule_consultation_status` (`schedule_id`, `consultation_status`),
  CONSTRAINT `chk_appointment_fee` CHECK (`consultation_fee` >= 0),
  PRIMARY KEY (`appointment_id`),
  UNIQUE KEY `session_number` (`schedule_id`, `appointment_number`),
  UNIQUE KEY `session_patient` (`schedule_id`, `patient_id`),
  KEY `patient_id` (`patient_id`),
  CONSTRAINT `fk_appointment_patient` FOREIGN KEY (`patient_id`) REFERENCES `patients` (`patient_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_appointment_schedule` FOREIGN KEY (`schedule_id`) REFERENCES `schedules` (`schedule_id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `payments` (
  `payment_id` int(11) NOT NULL AUTO_INCREMENT,
  `appointment_id` int(11) NOT NULL,
  `doctor_id` int(11) NOT NULL,
  `payment_amount` decimal(10,2) NOT NULL,
  `payment_status` varchar(20) NOT NULL DEFAULT 'pending',
  `payment_created_at` datetime NOT NULL COMMENT 'App time (IST), created on consultation completion',
  `payment_collected_at` datetime DEFAULT NULL COMMENT 'App time (IST), when receipt was confirmed',
  PRIMARY KEY (`payment_id`),
  UNIQUE KEY `payment_appointment` (`appointment_id`),
  KEY `payment_status_appointment` (`payment_status`, `appointment_id`),
  KEY `payment_doctor_status` (`doctor_id`, `payment_status`),
  CONSTRAINT `fk_payment_appointment` FOREIGN KEY (`appointment_id`) REFERENCES `appointments` (`appointment_id`) ON DELETE CASCADE,
  CONSTRAINT `fk_payment_doctor` FOREIGN KEY (`doctor_id`) REFERENCES `doctors` (`doctor_id`) ON DELETE CASCADE,
  CONSTRAINT `chk_payment_amount` CHECK (`payment_amount` >= 0),
  CONSTRAINT `chk_payment_status` CHECK (
    (`payment_status` = 'pending' AND `payment_collected_at` IS NULL AND `payment_amount` > 0)
    OR (`payment_status` = 'paid' AND `payment_collected_at` IS NOT NULL AND `payment_amount` > 0)
    OR (`payment_status` = 'not_required' AND `payment_amount` = 0 AND `payment_collected_at` IS NULL)
  )
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
SQL;

    $db->multi_query($sql);
    do {
        if ($result = $db->store_result()) {
            $result->free();
        }
    } while ($db->more_results() && $db->next_result());
};
