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
