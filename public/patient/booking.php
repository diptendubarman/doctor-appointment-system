<?php
require_once __DIR__ . '/../../app/bootstrap.php';
$account = require_role(ROLE_PATIENT);

$schedule_id = get_int('id');
$session = db_one(
    'SELECT schedules.*, doctors.doctor_name, doctors.doctor_email, doctors.consultation_fee, specialties.specialty_name,
            (SELECT COUNT(*) FROM appointments WHERE appointments.schedule_id = schedules.schedule_id) AS booked,
            (SELECT COALESCE(MAX(appointment_number), 0) + 1 FROM appointments WHERE appointments.schedule_id = schedules.schedule_id) AS nextnum
     FROM schedules
     INNER JOIN doctors ON schedules.doctor_id = doctors.doctor_id
     LEFT JOIN specialties ON specialties.specialty_id = doctors.specialty_id
     WHERE schedules.schedule_id = ?',
    'i',
    [$schedule_id]
);

$existing = $session === null ? null : db_one(
    'SELECT appointment_number FROM appointments WHERE schedule_id = ? AND patient_id = ?',
    'ii',
    [$schedule_id, $account['id']]
);

$problem = null;
if ($session === null) {
    $problem = 'This session could not be found.';
} elseif ($session['schedule_date'] < today()) {
    $problem = 'This session has already taken place.';
} elseif ($existing !== null) {
    $problem = 'You have already booked this session. Your appointment number is ' . (int) $existing['appointment_number'] . '.';
} elseif (!$session['is_active']) {
    $problem = 'This session is closed to new bookings.';
} elseif ((int) $session['booked'] >= (int) $session['maximum_patients']) {
    $problem = 'Sorry, this session is fully booked. Please choose another session.';
}

$error = flash_get('booking_error');
page_start('Booking');
layout_start(ROLE_PATIENT, 'schedule.php', $account, 'Review Booking');
?>
<main class="dash-body">
    <table border="0" width="100%" style="border-spacing: 0;margin:0;padding:0;">
        <?php echo toolbar_row([], [['label' => 'All Sessions', 'href' => 'schedule.php', 'icon' => 'back-iceblue.svg']]); ?>
        <tr>
            <td colspan="4">
                <center>
                    <div class="abc scroll">
                        <?php if ($problem !== null): ?>
                            <table width="100%" class="sub-table scrolldown card-grid" border="0" style="padding: 50px;border:none">
                                <?php echo empty_row(1, $problem, $existing !== null ? 'appointment.php' : 'schedule.php', $existing !== null ? 'View My Bookings' : 'Show all Sessions'); ?>
                            </table>
                        <?php else: ?>
                            <form action="booking-complete.php" method="post" class="booking-review">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="schedule_id" value="<?php echo (int) $session['schedule_id']; ?>">
                                <?php if ($error): ?>
                                    <div class="booking-error"><?php echo form_error($error); ?></div>
                                <?php endif; ?>
                                <section class="dashboard-items search-items booking-card">
                                    <h2 class="h1-search booking-card-title">Session Details</h2>
                                    <dl class="detail-list detail-list-2">
                                        <?php echo detail_row('Doctor Name', h($session['doctor_name'])); ?>
                                        <?php echo detail_row('Specialty', h($session['specialty_name'] ?? 'Not set')); ?>
                                        <?php echo detail_row('Doctor Email', h($session['doctor_email'])); ?>
                                        <?php echo detail_row('Session Title', h($session['title'])); ?>
                                        <?php echo detail_row('Session Date', h(fmt_date($session['schedule_date']))); ?>
                                        <?php echo detail_row('Session Starts', h(fmt_time($session['schedule_time']))); ?>
                                    </dl>
                                    <div class="booking-fee">
                                        <span>Consultation Fee</span>
                                        <strong><?php echo h(fmt_fee($session['consultation_fee'])); ?></strong>
                                        <?php if ((float) $session['consultation_fee'] > 0): ?><small>Pay at the clinic</small><?php endif; ?>
                                    </div>
                                </section>
                                <aside class="dashboard-items search-items booking-card booking-side">
                                    <h2 class="h1-search booking-card-title">Your Appointment Number</h2>
                                    <div class="dashboard-icons booking-number"><?php echo (int) $session['nextnum']; ?></div>
                                    <p class="booking-note">Final number is confirmed when you book.</p>
                                    <input type="submit" class="login-btn btn-primary btn btn-book" value="Book Now">
                                </aside>
                            </form>
                        <?php endif; ?>
                    </div>
                </center>
            </td>
        </tr>
    </table>
</main>
<?php
layout_end();
page_end();
