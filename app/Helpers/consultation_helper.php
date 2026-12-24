<?php

/** Consultation progress shared by the doctor and administrator areas. */
function consultation_status_badge(string $status): string
{
    $completed = $status === 'completed';
    return '<span class="consultation-status ' . ($completed ? 'is-completed' : 'is-scheduled') . '">'
        . ($completed ? 'Completed' : 'Scheduled') . '</span>';
}

/** A scope always comes from the authenticated account, never a posted doctor id. */
function consultation_doctor_scope(string $role, array $account): ?int
{
    if ($role === ROLE_ADMIN) {
        return null;
    }
    if ($role === ROLE_DOCTOR && (int) ($account['id'] ?? 0) > 0) {
        return (int) $account['id'];
    }
    throw new RuntimeException('Only doctors and administrators can manage consultations.');
}

/**
 * Complete a consultation once, preserving its original completion metadata.
 * A locking read serializes concurrent updates and checks ownership before writing.
 * Returns an error message, or null on success (including an already completed row).
 */
function complete_consultation(string $role, array $account, int $appointmentId): ?string
{
    $doctorId = consultation_doctor_scope($role, $account);
    if ($appointmentId <= 0) {
        return 'Please choose a valid appointment.';
    }
    db()->begin_transaction();
    try {
        $sql = 'SELECT appointments.consultation_status, schedules.schedule_date
                FROM appointments INNER JOIN schedules ON schedules.schedule_id = appointments.schedule_id
                WHERE appointments.appointment_id = ?';
        $types = 'i';
        $params = [$appointmentId];
        if ($doctorId !== null) {
            $sql .= ' AND schedules.doctor_id = ?';
            $types .= 'i';
            $params[] = $doctorId;
        }
        $row = db_one($sql . ' FOR UPDATE', $types, $params);
        if ($row === null) {
            db()->rollback();
            return 'This appointment could not be found or is not assigned to you.';
        }
        if ($row['schedule_date'] > today()) {
            db()->rollback();
            return 'A future appointment cannot be marked completed.';
        }
        if ($row['consultation_status'] !== 'completed') {
            db_exec(
                "UPDATE appointments SET consultation_status = 'completed', consultation_completed_at = ? WHERE appointment_id = ?",
                'si',
                [date('Y-m-d H:i:s'), $appointmentId]
            );
        }
        create_consultation_payment($appointmentId);
        db()->commit();
        return null;
    } catch (Throwable $e) {
        db()->rollback();
        throw $e;
    }
}

/** POST handler used by both role-specific endpoints. */
function handle_consultation_completion(string $role): void
{
    $account = require_role($role);
    require_post_with_csrf();
    $error = complete_consultation($role, $account, post_int('appointment_id'));
    flash_set('consultation_notice', [
        'error' => $error !== null,
        'message' => $error ?? 'Consultation marked completed.',
    ]);
    // Only a local, fixed destination is accepted. Rebuild filters from validated values.
    $destination = post_str('return_to') === 'appointments' ? 'appointment.php' : 'today.php';
    $filters = [];
    foreach (['doctor_id', 'schedule_id', 'page', 'sessions_page'] as $key) {
        if (($value = post_int($key)) > 0) {
            $filters[$key] = $value;
        }
    }
    if (in_array(post_str('status'), ['scheduled', 'completed'], true)) {
        $filters['status'] = post_str('status');
    }
    if (($date = parse_date(post_str('schedule_date'))) !== null) {
        $filters['schedule_date'] = $date;
    }
    if ($role === ROLE_ADMIN && $error === null && appointment_payment_due(post_int('appointment_id'))) {
        $filters['action'] = 'collect';
        $filters['id'] = post_int('appointment_id');
    }
    redirect($destination . ($filters ? '?' . http_build_query($filters) : ''));
}

function consultation_notice(): string
{
    $notice = flash_get('consultation_notice');
    if ($notice === null) {
        return '';
    }
    return '<div class="consultation-notice' . ($notice['error'] ? ' is-error' : '') . '" role="'
        . ($notice['error'] ? 'alert' : 'status') . '">' . h($notice['message']) . '</div>';
}

/** Reusable status/action cell; completed bookings cannot be cancelled. */
function consultation_actions(array $row, string $returnTo = 'appointments'): string
{
    if ($row['consultation_status'] === 'completed') {
        return '<span class="consultation-completed-time">Completed ' . h(fmt_date($row['consultation_completed_at']))
            . '<br>' . h(fmt_time(substr($row['consultation_completed_at'], 11))) . '</span>'
            . (($_SESSION['user_type'] ?? '') === ROLE_ADMIN ? payment_collection_link($row) : '');
    }
    if ($row['schedule_date'] > today()) {
        return '';
    }
    $fields = ['appointment_id' => (int) $row['appointment_id'], 'return_to' => $returnTo];
    foreach (['doctor_id', 'schedule_id', 'page', 'sessions_page'] as $key) {
        $fields[$key] = get_int($key);
    }
    $fields['status'] = get_str('status');
    $fields['schedule_date'] = get_str('schedule_date');
    $html = '<form method="post" action="complete-appointment.php" class="consultation-complete-form">' . csrf_field();
    foreach ($fields as $name => $value) {
        $html .= '<input type="hidden" name="' . h($name) . '" value="' . h($value) . '">';
    }
    return $html . '<button type="submit" class="btn btn-primary-soft button-icon btn-complete">Mark completed</button></form>';
}

/** Today's sessions with counts, plus a paginated appointment queue. */
function today_consultation_data(string $role, array $account): array
{
    refresh_recurring_schedules();
    $doctorId = consultation_doctor_scope($role, $account);
    if ($doctorId === null) {
        $doctorId = get_int('doctor_id') ?: null;
    }
    $scope = 'schedules.schedule_date = ?';
    $types = 's';
    $params = [today()];
    if ($doctorId !== null) {
        $scope .= ' AND schedules.doctor_id = ?';
        $types .= 'i';
        $params[] = $doctorId;
    }
    $sessionScope = $scope . ' AND (schedules.is_active = 1 OR EXISTS (SELECT 1 FROM appointments AS booked WHERE booked.schedule_id = schedules.schedule_id))';
    $summary = db_one(
        "SELECT COUNT(DISTINCT schedules.schedule_id) AS sessions, COUNT(appointments.appointment_id) AS appointments,
                COALESCE(SUM(appointments.consultation_status = 'scheduled'), 0) AS scheduled,
                COALESCE(SUM(appointments.consultation_status = 'completed'), 0) AS completed
         FROM schedules LEFT JOIN appointments ON appointments.schedule_id = schedules.schedule_id WHERE $sessionScope",
        $types, $params
    );
    $sessionCount = (int) db_value("SELECT COUNT(*) FROM schedules WHERE $sessionScope", $types, $params);
    $sessionsPage = max(1, min(get_int('sessions_page') ?: 1, max(1, (int) ceil($sessionCount / 10))));
    $sessions = db_all(
        "SELECT schedules.schedule_id, schedules.title, schedules.schedule_time, schedules.maximum_patients, schedules.is_active, doctors.doctor_name,
                COUNT(appointments.appointment_id) AS booked,
                COALESCE(SUM(appointments.consultation_status = 'completed'), 0) AS completed
         FROM schedules INNER JOIN doctors ON doctors.doctor_id = schedules.doctor_id
         LEFT JOIN appointments ON appointments.schedule_id = schedules.schedule_id
         WHERE $sessionScope
         GROUP BY schedules.schedule_id, schedules.title, schedules.schedule_time, schedules.maximum_patients, schedules.is_active, doctors.doctor_name
         ORDER BY schedules.schedule_time, schedules.schedule_id LIMIT 10 OFFSET " . (($sessionsPage - 1) * 10),
        $types, $params
    );
    $queueScope = $scope;
    $queueTypes = $types;
    $queueParams = $params;
    $scheduleId = get_int('schedule_id');
    if ($scheduleId > 0) {
        $queueScope .= ' AND schedules.schedule_id = ?';
        $queueTypes .= 'i';
        $queueParams[] = $scheduleId;
    }
    $status = get_str('status');
    if (in_array($status, ['scheduled', 'completed'], true)) {
        $queueScope .= ' AND appointments.consultation_status = ?';
        $queueTypes .= 's';
        $queueParams[] = $status;
    }
    $from = " FROM appointments INNER JOIN schedules ON schedules.schedule_id = appointments.schedule_id
              LEFT JOIN payments ON payments.appointment_id = appointments.appointment_id
              INNER JOIN patients ON patients.patient_id = appointments.patient_id
              INNER JOIN doctors ON doctors.doctor_id = schedules.doctor_id WHERE $queueScope";
    $pager = paginate((int) db_value('SELECT COUNT(*)' . $from, $queueTypes, $queueParams), 20);
    $appointments = db_all(
        "SELECT appointments.*, COALESCE(payments.payment_status, 'pending') AS payment_status,
                payments.payment_amount, payments.payment_collected_at,
                schedules.title, schedules.schedule_date, schedules.schedule_time, doctors.doctor_name, patients.patient_name"
        . $from . ' ORDER BY schedules.schedule_time, schedules.schedule_id, (appointments.appointment_number IS NULL), appointments.appointment_number' . sql_limit($pager),
        $queueTypes, $queueParams
    );
    return compact('doctorId', 'summary', 'sessions', 'sessionCount', 'sessionsPage', 'scheduleId', 'status', 'pager', 'appointments');
}
