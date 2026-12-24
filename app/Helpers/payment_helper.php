<?php

/** Payments are recorded only after an admin confirms money was received. */
/** Called while the appointment row is locked inside a transaction. */
function create_consultation_payment(int $appointmentId): void
{
    db_exec("INSERT INTO payments (appointment_id, doctor_id, payment_amount, payment_status, payment_created_at)
        SELECT appointments.appointment_id, schedules.doctor_id, appointments.consultation_fee,
            CASE WHEN appointments.consultation_fee = 0 THEN 'not_required' ELSE 'pending' END, appointments.consultation_completed_at
        FROM appointments INNER JOIN schedules ON schedules.schedule_id = appointments.schedule_id
        WHERE appointments.appointment_id = ? AND appointments.consultation_status = 'completed'
        ON DUPLICATE KEY UPDATE appointment_id = VALUES(appointment_id)", 'i', [$appointmentId]);
}

/** Record the full consultation fee before a visit and assign its session token. */
function record_advance_payment(string $role, int $appointmentId): ?string
{
    if ($role !== ROLE_ADMIN) {
        return 'Only an administrator can confirm an advance payment.';
    }
    if ($appointmentId <= 0) {
        return 'Please choose a valid appointment.';
    }

    db()->begin_transaction();
    try {
        // Lock the appointment first, matching consultation completion. Then lock
        // the session to serialize token allocation with other advance payments.
        $row = db_one('SELECT appointment_id, schedule_id, appointment_number, consultation_status, consultation_fee
            FROM appointments WHERE appointment_id = ? FOR UPDATE', 'i', [$appointmentId]);
        if ($row === null) {
            db()->rollback();
            return 'This appointment could not be found.';
        }
        $session = db_one('SELECT schedule_date, doctor_id FROM schedules WHERE schedule_id = ? FOR UPDATE', 'i', [(int) $row['schedule_id']]);
        if ($session === null) {
            db()->rollback();
            return 'This session could not be found.';
        }
        if ($row['consultation_status'] !== 'scheduled' || $session['schedule_date'] < today()) {
            db()->rollback();
            return 'Advance payment can only be recorded for an upcoming appointment.';
        }
        if ((float) $row['consultation_fee'] <= 0) {
            db()->rollback();
            return 'No advance payment is required for this appointment.';
        }

        $payment = db_one('SELECT payment_id, payment_status, payment_amount FROM payments WHERE appointment_id = ? FOR UPDATE', 'i', [$appointmentId]);
        if ($payment !== null && $payment['payment_status'] === 'paid'
            && (float) $payment['payment_amount'] < (float) $row['consultation_fee']) {
            db()->rollback();
            return 'The recorded payment is below the full consultation fee, so no token was issued.';
        }
        $number = $row['appointment_number'] === null
            ? (int) db_value('SELECT COALESCE(MAX(appointment_number), 0) + 1 FROM appointments WHERE schedule_id = ?', 'i', [(int) $row['schedule_id']])
            : (int) $row['appointment_number'];
        $now = date('Y-m-d H:i:s');

        if ($payment === null) {
            db_exec("INSERT INTO payments (appointment_id, doctor_id, payment_amount, payment_status, payment_created_at, payment_collected_at)
                VALUES (?, ?, ?, 'paid', ?, ?)", 'iisss', [$appointmentId, (int) $session['doctor_id'], (string) $row['consultation_fee'], $now, $now]);
        } elseif ($payment['payment_status'] !== 'paid') {
            db_exec("UPDATE payments SET doctor_id = ?, payment_amount = ?, payment_status = 'paid', payment_created_at = ?, payment_collected_at = ?
                WHERE payment_id = ?", 'isssi', [(int) $session['doctor_id'], (string) $row['consultation_fee'], $now, $now, (int) $payment['payment_id']]);
        }

        if ($row['appointment_number'] === null) {
            db_exec('UPDATE appointments SET appointment_number = ? WHERE appointment_id = ?', 'ii', [$number, $appointmentId]);
        }
        db()->commit();
        return null;
    } catch (Throwable $error) {
        db()->rollback();
        throw $error;
    }
}

function appointment_payment_due(int $appointmentId): bool
{
    return (bool) db_value("SELECT COUNT(*) FROM payments INNER JOIN appointments ON appointments.appointment_id = payments.appointment_id
        WHERE payments.appointment_id = ? AND appointments.consultation_status = 'completed' AND payments.payment_status = 'pending' AND payments.payment_amount > 0", 'i', [$appointmentId]);
}

function payment_status_badge(array $row): string
{
    if ((float) $row['consultation_fee'] === 0.0) {
        return '<span class="consultation-status is-completed">No payment required</span>';
    }
    if ($row['payment_status'] === 'paid') {
        return '<span class="consultation-status is-completed">Paid</span>';
    }
    return '<span class="consultation-status is-scheduled">'
        . ($row['consultation_status'] === 'completed' ? 'Payment pending' : 'Due after consultation') . '</span>';
}

function payment_collection_link(array $row): string
{
    if ($row['consultation_status'] !== 'completed' || $row['payment_status'] !== 'pending' || (float) $row['consultation_fee'] <= 0) {
        return '';
    }
    $query = array_filter($_GET, fn($value, $key) => is_string($value) && in_array($key, ['doctor_id', 'schedule_id', 'status', 'page', 'sessions_page', 'schedule_date'], true), ARRAY_FILTER_USE_BOTH);
    $query['action'] = 'collect';
    $query['id'] = (int) $row['appointment_id'];
    return '<a class="btn btn-primary-soft button-icon btn-collect" href="?' . h(http_build_query($query)) . '">Collect ' . h(fmt_fee($row['payment_amount'] ?? $row['consultation_fee'])) . '</a>';
}

/** Admin action for a future general appointment whose advance is unpaid. */
function advance_payment_link(array $row): string
{
    if ($row['consultation_status'] !== 'scheduled' || $row['appointment_number'] !== null
        || ($row['payment_status'] ?? 'pending') === 'paid' || (float) $row['consultation_fee'] <= 0
        || (isset($row['schedule_date']) && $row['schedule_date'] < today())) {
        return '';
    }
    return '<a href="?action=advance&amp;id=' . (int) $row['appointment_id'] . '" class="btn btn-primary-soft button-icon">Record advance</a>';
}

/** Prompt an administrator to confirm the full advance was received. */
function admin_advance_payment_prompt(string $closeHref): string
{
    if (get_str('action') !== 'advance') {
        return '';
    }
    $appointmentId = get_int('id');
    $row = db_one("SELECT appointments.*, COALESCE(payments.payment_status, 'pending') AS payment_status,
            patients.patient_name, schedules.title, schedules.schedule_date, schedules.schedule_time, doctors.doctor_name
        FROM appointments
        LEFT JOIN payments ON payments.appointment_id = appointments.appointment_id
        INNER JOIN patients ON patients.patient_id = appointments.patient_id
        INNER JOIN schedules ON schedules.schedule_id = appointments.schedule_id
        INNER JOIN doctors ON doctors.doctor_id = schedules.doctor_id
        WHERE appointments.appointment_id = ?", 'i', [$appointmentId]);
    if ($row === null || $row['consultation_status'] !== 'scheduled' || $row['appointment_number'] !== null
        || $row['payment_status'] === 'paid' || (float) $row['consultation_fee'] <= 0
        || $row['schedule_date'] < today()) {
        return popup_message('Advance payment unavailable', 'This appointment cannot receive an advance token.', $closeHref);
    }

    return popup_form_open($closeHref, 'Confirm advance payment', 'record-advance.php', null, 'md', 'Issue token after payment')
        . '<input type="hidden" name="appointment_id" value="' . (int) $row['appointment_id'] . '">'
        . '<dl class="detail-list">'
        . detail_row('Patient', h($row['patient_name']))
        . detail_row('Doctor', h($row['doctor_name']))
        . detail_row('Session', h($row['title']))
        . detail_row('Session date', h(fmt_date($row['schedule_date']) . ' at ' . fmt_time($row['schedule_time'])))
        . detail_row('Advance amount', '<strong>' . h(fmt_fee($row['consultation_fee'])) . '</strong>')
        . '</dl><p>Confirm only after the full consultation fee has been received. The next available token will then be assigned.</p>'
        . '<label class="payment-receipt-confirmation"><input type="checkbox" name="payment_received" value="1" required> I have received ' . h(fmt_fee($row['consultation_fee'])) . '</label>'
        . popup_form_close($closeHref, 'Confirm payment and issue token');
}

/** No amount is accepted from the browser; the booking's fee is authoritative. */
function collect_appointment_payment(string $role, int $appointmentId): ?string
{
    if ($role !== ROLE_ADMIN) {
        return 'Only an administrator can confirm payment collection.';
    }
    db()->begin_transaction();
    try {
        $row = db_one('SELECT consultation_status, consultation_fee FROM appointments WHERE appointment_id = ? FOR UPDATE', 'i', [$appointmentId]);
        if ($row === null) {
            db()->rollback();
            return 'This appointment could not be found.';
        }
        if ($row['consultation_status'] !== 'completed') {
            db()->rollback();
            return 'Complete the consultation before collecting payment.';
        }
        if ((float) $row['consultation_fee'] <= 0) {
            db()->rollback();
            return 'No payment is required for this consultation.';
        }
        create_consultation_payment($appointmentId);
        $payment = db_one('SELECT payment_id, payment_status FROM payments WHERE appointment_id = ? FOR UPDATE', 'i', [$appointmentId]);
        if ($payment['payment_status'] !== 'paid') {
            db_exec("UPDATE payments SET payment_status = 'paid', payment_collected_at = ? WHERE payment_id = ?", 'si', [date('Y-m-d H:i:s'), (int) $payment['payment_id']]);
        }
        db()->commit();
        return null;
    } catch (Throwable $error) {
        db()->rollback();
        throw $error;
    }
}

function pending_payment_notice(): string
{
    $count = (int) db_value("SELECT COUNT(*) FROM payments INNER JOIN appointments ON appointments.appointment_id = payments.appointment_id
        WHERE appointments.consultation_status = 'completed' AND payments.payment_status = 'pending' AND payments.payment_amount > 0");
    if ($count === 0) return '';
    return '<div class="consultation-notice payment-pending-notice" role="status">'
        . $count . ' completed consultation' . ($count === 1 ? ' is' : 's are') . ' awaiting payment. '
        . '<a href="payments.php">Collect pending payments</a></div>';
}

/** Show a receipt-confirmation prompt, never automatically mark a booking paid. */
function admin_payment_prompt(string $closeHref, bool $automatic = false): string
{
    $appointmentId = get_str('action') === 'collect' ? get_int('id') : 0;
    if ($appointmentId === 0 && $automatic && get_str('action') === '') {
        $appointmentId = (int) db_value("SELECT appointments.appointment_id FROM payments INNER JOIN appointments ON appointments.appointment_id = payments.appointment_id
            WHERE appointments.consultation_status = 'completed' AND payments.payment_status = 'pending' AND payments.payment_amount > 0
            ORDER BY appointments.consultation_completed_at DESC, appointments.appointment_id DESC LIMIT 1");
        if ($appointmentId === (int) ($_SESSION['payment_prompt_seen_id'] ?? 0)) return '';
    }
    if ($appointmentId === 0) return '';
    $row = db_one("SELECT appointments.*, COALESCE(payments.payment_status, 'pending') AS payment_status, payments.payment_amount, patients.patient_name, schedules.title, doctors.doctor_name
        FROM appointments INNER JOIN patients ON patients.patient_id = appointments.patient_id
        LEFT JOIN payments ON payments.appointment_id = appointments.appointment_id
        INNER JOIN schedules ON schedules.schedule_id = appointments.schedule_id
        INNER JOIN doctors ON doctors.doctor_id = schedules.doctor_id WHERE appointments.appointment_id = ?", 'i', [$appointmentId]);
    if ($row === null || $row['consultation_status'] !== 'completed') {
        return popup_message('Payment unavailable', 'This consultation has not been completed or no longer exists.', $closeHref);
    }
    if ($row['payment_status'] === 'paid' || (float) $row['consultation_fee'] <= 0) {
        return popup_message('Payment status', (float) $row['consultation_fee'] <= 0 ? 'No payment is required for this consultation.' : 'Payment has already been collected.', $closeHref);
    }
    $_SESSION['payment_prompt_seen_id'] = $appointmentId;
    return popup_form_open($closeHref, 'Collect consultation payment', 'collect-payment.php', null, 'md', 'Consultation completed')
        . '<input type="hidden" name="appointment_id" value="' . $appointmentId . '">'
        . '<input type="hidden" name="return_to" value="' . h($closeHref) . '">'
        . '<dl class="detail-list">'
        . detail_row('Patient', h($row['patient_name']))
        . detail_row('Doctor', h($row['doctor_name']))
        . detail_row('Session', h($row['title']))
        . detail_row('Amount to collect', '<strong>' . h(fmt_fee($row['payment_amount'])) . '</strong>')
        . '</dl><p>Collect the payment from the patient, then confirm it below. Choose Later to leave the payment pending.</p>'
        . '<label class="payment-receipt-confirmation"><input type="checkbox" name="payment_received" value="1" required> I have received ' . h(fmt_fee($row['payment_amount'])) . '</label>'
        . str_replace('>Cancel</a>', '>Later</a>', popup_form_close($closeHref, 'Confirm payment received'));
}
