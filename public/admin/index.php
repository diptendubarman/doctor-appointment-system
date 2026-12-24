<?php
require_once __DIR__ . '/../../app/bootstrap.php';
$account = require_role(ROLE_ADMIN);
refresh_recurring_schedules();

$today = today();
$nextweek = date('Y-m-d', strtotime('+1 week'));
// The "next 7 days" previews show the first rows only; "Show all" opens the full list.
const DASHBOARD_PREVIEW_ROWS = 20;


$doctorCount = (int) db_value('SELECT COUNT(*) FROM doctors');
$patientCount = (int) db_value('SELECT COUNT(*) FROM patients');
$newBookingCount = (int) db_value('SELECT COUNT(*) FROM appointments INNER JOIN schedules ON schedules.schedule_id = appointments.schedule_id WHERE schedules.schedule_date >= ?', 's', [$today]);
$todaySessionCount = (int) db_value('SELECT COUNT(*) FROM schedules WHERE is_active = 1 AND schedule_date = ?', 's', [$today]);


$upcomingAppointments = db_all(
    'SELECT appointments.appointment_number, schedules.title, doctors.doctor_name, patients.patient_name
     FROM schedules
     INNER JOIN appointments ON schedules.schedule_id = appointments.schedule_id
     INNER JOIN patients ON patients.patient_id = appointments.patient_id
     INNER JOIN doctors ON schedules.doctor_id = doctors.doctor_id
     WHERE schedules.schedule_date BETWEEN ? AND ?
     ORDER BY schedules.schedule_date ASC, schedules.schedule_time ASC, schedules.schedule_id, appointments.appointment_number ASC
     LIMIT ' . DASHBOARD_PREVIEW_ROWS,
    'ss',
    [$today, $nextweek]
);

$upcomingSessions = db_all(
    'SELECT schedules.title, doctors.doctor_name, schedules.schedule_date, schedules.schedule_time
     FROM schedules INNER JOIN doctors ON schedules.doctor_id = doctors.doctor_id
     WHERE schedules.is_active = 1 AND schedules.schedule_date BETWEEN ? AND ?
     ORDER BY schedules.schedule_date ASC, schedules.schedule_time ASC, schedules.schedule_id
     LIMIT ' . DASHBOARD_PREVIEW_ROWS,
    'ss',
    [$today, $nextweek]
);
page_start('Dashboard');
layout_start(ROLE_ADMIN, 'index.php', $account, 'Dashboard');
?>
<main class="dash-body dashboard-page">
    <table border="0" width="100%" style="border-spacing: 0;margin:0;padding:0;">
        <?php echo toolbar_row([], [['label' => "Today's Overview", 'href' => 'today.php', 'icon' => 'session-iceblue.svg'], ['label' => 'Add Doctor', 'href' => 'doctors.php?action=add', 'icon' => 'doctors-hover.svg'], ['label' => 'Add Session', 'href' => 'schedule.php?action=add-session', 'icon' => 'session-iceblue.svg'], ['label' => 'Book Appointment', 'href' => 'appointment.php?action=add', 'primary' => true]]); ?>
        <tr>
            <td colspan="4">
                <center>
                    <table class="filter-container stats-grid" style="border: none;" border="0">
                        <tr>
                            <td style="width: 25%;">
                                <div class="dashboard-items" style="padding:20px;margin:auto;width:95%;display: flex">
                                    <div>
                                        <div class="h1-dashboard"><?php echo $doctorCount; ?></div><br>
                                        <div class="h3-dashboard">Doctors</div>
                                    </div>
                                    <div class="btn-icon-back dashboard-icons" style="background-image: url('../img/icons/doctors-hover.svg');"></div>
                                </div>
                            </td>
                            <td style="width: 25%;">
                                <div class="dashboard-items" style="padding:20px;margin:auto;width:95%;display: flex;">
                                    <div>
                                        <div class="h1-dashboard"><?php echo $patientCount; ?></div><br>
                                        <div class="h3-dashboard">Patients</div>
                                    </div>
                                    <div class="btn-icon-back dashboard-icons" style="background-image: url('../img/icons/patients-hover.svg');"></div>
                                </div>
                            </td>
                            <td style="width: 25%;">
                                <div class="dashboard-items" style="padding:20px;margin:auto;width:95%;display: flex;">
                                    <div>
                                        <div class="h1-dashboard"><?php echo $newBookingCount; ?></div><br>
                                        <div class="h3-dashboard">New Bookings</div>
                                    </div>
                                    <div class="btn-icon-back dashboard-icons" style="margin-left: 0px;background-image: url('../img/icons/book-hover.svg');"></div>
                                </div>
                            </td>
                            <td style="width: 25%;">
                                <div class="dashboard-items" style="padding:20px;margin:auto;width:95%;display: flex;padding-top:26px;padding-bottom:26px;">
                                    <div>
                                        <div class="h1-dashboard"><?php echo $todaySessionCount; ?></div><br>
                                        <div class="h3-dashboard" style="font-size: 15px">Today's Sessions</div>
                                    </div>
                                    <div class="btn-icon-back dashboard-icons" style="background-image: url('../img/icons/session-iceblue.svg');"></div>
                                </div>
                            </td>
                        </tr>
                    </table>
                </center>
            </td>
        </tr>
        <tr>
            <td colspan="4">
                <div class="dash-columns dashbord-tables">
                    <div class="dash-column">
                        <header class="dashboard-section-header">
                            <h2>Upcoming Appointments until Next <?php echo h(date('l', strtotime('+1 week'))); ?></h2>
                            <p>Quick access to appointments in the next 7 days.<br>
                                More details are available in the Appointments section.</p>
                        </header>
                        <div class="abc scroll dashboard-preview">
                            <table width="100%" class="sub-table scrolldown data-table" border="0">
                                <thead>
                                    <tr>
                                        <th class="table-headin" style="font-size: 12px;">Token / Booking</th>
                                        <th class="table-headin">Patient Name</th>
                                        <th class="table-headin">Doctor</th>
                                        <th class="table-headin">Session</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (!$upcomingAppointments): ?>
                                        <?php echo empty_row(4, 'No appointments in the next 7 days.', 'appointment.php', 'Show all Appointments'); ?>
                                        <?php else: foreach ($upcomingAppointments as $row): ?>
                                            <tr>
                                                <td style="text-align:center;font-size:15px;font-weight:500; color: var(--btnnicetext);padding:20px;"><?php echo h(appointment_token_label($row['appointment_number'])); ?></td>
                                                <td style="font-weight:600;"> &nbsp;<?php echo hs($row['patient_name'], 25); ?></td>
                                                <td style="font-weight:600;"> &nbsp;<?php echo hs($row['doctor_name'], 25); ?></td>
                                                <td><?php echo hs($row['title'], 15); ?></td>
                                            </tr>
                                    <?php endforeach;
                                    endif; ?>
                                </tbody>
                            </table>
                        </div>
                        <a href="appointment.php" class="btn-primary btn dashboard-section-action">Show all Appointments</a>
                    </div>
                    <div class="dash-column">
                        <header class="dashboard-section-header">
                            <h2>Upcoming Sessions until Next <?php echo h(date('l', strtotime('+1 week'))); ?></h2>
                            <p>Quick access to sessions scheduled in the next 7 days.<br>
                                Add, remove and manage sessions in the Schedule section.</p>
                        </header>
                        <div class="abc scroll dashboard-preview">
                            <table width="100%" class="sub-table scrolldown data-table" border="0">
                                <thead>
                                    <tr>
                                        <th class="table-headin">Session Title</th>
                                        <th class="table-headin">Doctor</th>
                                        <th class="table-headin">Scheduled Date &amp; Time</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (!$upcomingSessions): ?>
                                        <?php echo empty_row(3, 'No sessions in the next 7 days.', 'schedule.php', 'Show all Sessions'); ?>
                                        <?php else: foreach ($upcomingSessions as $row): ?>
                                            <tr>
                                                <td style="padding:20px;"> &nbsp;<?php echo hs($row['title'], 30); ?></td>
                                                <td><?php echo hs($row['doctor_name'], 20); ?></td>
                                                <td style="text-align:center;"><?php echo h(fmt_date($row['schedule_date']) . ' ' . fmt_time($row['schedule_time'])); ?></td>
                                            </tr>
                                    <?php endforeach;
                                    endif; ?>
                                </tbody>
                            </table>
                        </div>
                        <a href="schedule.php" class="btn-primary btn dashboard-section-action">Show all Sessions</a>
                    </div>
                </div>
            </td>
        </tr>
    </table>
</main>
<?php
layout_end();
page_end();
