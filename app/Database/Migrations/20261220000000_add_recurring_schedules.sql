CREATE TABLE schedule_series (
    series_id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
    doctor_id INT NOT NULL,
    title VARCHAR(255) NOT NULL,
    start_date DATE NOT NULL,
    schedule_time TIME NOT NULL,
    maximum_patients INT NOT NULL,
    frequency ENUM('daily', 'weekly') NOT NULL,
    weekdays TINYINT UNSIGNED NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    generated_through DATE NOT NULL,
    KEY series_generation (is_active, generated_through, start_date),
    CONSTRAINT fk_series_doctor FOREIGN KEY (doctor_id) REFERENCES doctors (doctor_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE schedules
    ADD COLUMN series_id INT NULL,
    ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1,
    ADD UNIQUE KEY series_occurrence (series_id, schedule_date),
    ADD CONSTRAINT fk_schedule_series FOREIGN KEY (series_id) REFERENCES schedule_series (series_id) ON DELETE SET NULL;
