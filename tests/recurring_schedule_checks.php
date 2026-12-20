<?php

function check_recurring_schedules(): void
{
    $start = new DateTimeImmutable('tomorrow');
    $daily = create_recurring_schedule(1, 'Daily consultation', $start->format('Y-m-d'), '10:00:00', 1, 'daily', 0);
    $weeklyDays = schedule_weekday_mask(['1', '4']);
    check_database($weeklyDays === 9 && schedule_weekday_mask(['8']) === 0, 'Weekly day selection is validated');
    $weekly = create_recurring_schedule(1, 'Weekly consultation', $start->format('Y-m-d'), '11:30:00', 3, 'weekly', $weeklyDays);

    $dailySessions = db_all('SELECT * FROM schedules WHERE series_id = ? ORDER BY schedule_date', 'i', [$daily]);
    check_database(count($dailySessions) === RECURRING_BOOKING_DAYS - 1 && $dailySessions[0]['schedule_date'] === $start->format('Y-m-d'), 'Daily sessions cover the booking window');
    $weeklySessions = db_all('SELECT * FROM schedules WHERE series_id = ? ORDER BY schedule_date', 'i', [$weekly]);
    $expectedDates = [];
    for ($date = $start; $date->format('Y-m-d') <= schedule_booking_horizon(today()); $date = $date->modify('+1 day')) {
        if (in_array($date->format('N'), ['1', '4'], true)) {
            $expectedDates[] = $date->format('Y-m-d');
        }
    }
    check_database(array_column($weeklySessions, 'schedule_date') === $expectedDates, 'Weekly sessions run on both selected weekdays only');
    check_database($weeklySessions[0]['schedule_time'] === '11:30:00', 'Occurrences use the configured time');

    $first = (int) $dailySessions[0]['schedule_id'];
    $second = (int) $dailySessions[1]['schedule_id'];
    $third = (int) $dailySessions[2]['schedule_id'];
    check_database(book_session(1, $first)[0] === 1 && book_session(1, $second)[0] === 1, 'Capacity and appointment numbers are per occurrence');
    db_exec('UPDATE schedules SET is_active = 0 WHERE schedule_id = ?', 'i', [$third]);
    refresh_recurring_schedules();
    check_database(book_session(2, $third)[1] === 'This session is closed to new bookings.', 'An inactive occurrence cannot be booked');
    check_database((int) db_value('SELECT COUNT(*) FROM schedules WHERE series_id = ?', 'i', [$daily]) === count($dailySessions), 'Refreshing is idempotent');

    deactivate_schedule_series($daily);
    refresh_recurring_schedules();
    check_database((int) db_value('SELECT COUNT(*) FROM schedules WHERE series_id = ? AND is_active = 1', 'i', [$daily]) === 0, 'Deactivation closes the series to new bookings');
    check_database((int) db_value('SELECT COUNT(*) FROM appointments WHERE schedule_id IN (?, ?)', 'ii', [$first, $second]) === 2, 'Deactivation preserves existing appointments');
    check_database(!str_contains(open_session_options(), 'Daily consultation'), 'Admin booking excludes inactive occurrences');
    check_database(!str_contains(json_encode(search_all(ROLE_PATIENT, ['id' => 2], 'Daily consultation')), 'Daily consultation'), 'Patient search excludes inactive occurrences');
}
