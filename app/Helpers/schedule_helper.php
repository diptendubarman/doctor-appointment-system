<?php

const SCHEDULE_WEEKDAYS = [1 => 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
const RECURRING_BOOKING_DAYS = 30;

function schedule_weekday_mask(array $days): int
{
    $mask = 0;
    foreach ($days as $day) {
        if (!is_string($day) || !preg_match('/^[1-7]$/D', $day)) {
            return 0;
        }
        $mask |= 1 << ((int) $day - 1);
    }
    return $mask;
}

function recurring_schedule_label(string $frequency, int $weekdays): string
{
    if ($frequency === 'daily') {
        return 'Daily';
    }
    $days = [];
    foreach (SCHEDULE_WEEKDAYS as $number => $name) {
        if ($weekdays & (1 << ($number - 1))) {
            $days[] = $name;
        }
    }
    return implode(', ', $days);
}

function schedule_booking_horizon(string $date): string
{
    return (new DateTimeImmutable($date))->modify('+' . (RECURRING_BOOKING_DAYS - 1) . ' days')->format('Y-m-d');
}

function create_recurring_schedule(int $doctorId, string $title, string $date, string $time, int $capacity, string $frequency, int $weekdays): int
{
    $now = new DateTimeImmutable();
    $first = new DateTimeImmutable($date . ' ' . $time);
    if ($first < $now) {
        $first = $first->modify('+1 day');
    }
    $generatedThrough = $first->modify('-1 day')->format('Y-m-d');
    db()->begin_transaction();
    try {
        db_exec('INSERT INTO schedule_series (doctor_id, title, start_date, schedule_time, maximum_patients, frequency, weekdays, generated_through)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            'isssisis', [$doctorId, $title, $date, $time, $capacity, $frequency, $weekdays, $generatedThrough]);
        $seriesId = (int) db()->insert_id;
        $series = db_one('SELECT * FROM schedule_series WHERE series_id = ?', 'i', [$seriesId]);
        $today = $now->format('Y-m-d');
        generate_schedule_occurrences($series, $today, schedule_booking_horizon($today));
        db()->commit();
        return $seriesId;
    } catch (Throwable $error) {
        db()->rollback();
        throw $error;
    }
}

/** The series row must already be locked by the caller's transaction. */
function generate_schedule_occurrences(array $series, string $today, string $horizon): void
{
    $nextDate = (new DateTimeImmutable($series['generated_through']))->modify('+1 day')->format('Y-m-d');
    $first = max($today, $nextDate, $series['start_date']);
    if (!$series['is_active'] || $first > $horizon) {
        return;
    }

    $rows = [];
    $params = [];
    for ($date = new DateTimeImmutable($first); $date->format('Y-m-d') <= $horizon; $date = $date->modify('+1 day')) {
        $weekday = 1 << ((int) $date->format('N') - 1);
        if ($series['frequency'] === 'daily' || ((int) $series['weekdays'] & $weekday)) {
            $rows[] = '(?, ?, ?, ?, ?, ?)';
            array_push($params, $series['series_id'], $series['doctor_id'], $series['title'], $date->format('Y-m-d'), $series['schedule_time'], $series['maximum_patients']);
        }
    }
    if ($rows) {
        db_exec('INSERT INTO schedules (series_id, doctor_id, title, schedule_date, schedule_time, maximum_patients) VALUES ' . implode(', ', $rows),
            str_repeat('iisssi', count($rows)), $params);
    }
    db_exec('UPDATE schedule_series SET generated_through = ? WHERE series_id = ?', 'si', [$horizon, $series['series_id']]);
}

/** Extend the rolling window when a page needs current sessions. */
function refresh_recurring_schedules(): void
{
    $today = today();
    $horizon = schedule_booking_horizon($today);
    $pending = db_all('SELECT series_id FROM schedule_series WHERE is_active = 1 AND start_date <= ? AND generated_through < ?', 'ss', [$horizon, $horizon]);
    foreach ($pending as $row) {
        db()->begin_transaction();
        try {
            $series = db_one('SELECT * FROM schedule_series WHERE series_id = ? FOR UPDATE', 'i', [$row['series_id']]);
            if ($series !== null) {
                generate_schedule_occurrences($series, $today, $horizon);
            }
            db()->commit();
        } catch (Throwable $error) {
            db()->rollback();
            throw $error;
        }
    }
}

function deactivate_schedule_series(int $seriesId): void
{
    db()->begin_transaction();
    try {
        db_exec('UPDATE schedule_series SET is_active = 0 WHERE series_id = ?', 'i', [$seriesId]);
        db_exec('UPDATE schedules SET is_active = 0 WHERE series_id = ? AND schedule_date >= ?', 'is', [$seriesId, today()]);
        db()->commit();
    } catch (Throwable $error) {
        db()->rollback();
        throw $error;
    }
}
