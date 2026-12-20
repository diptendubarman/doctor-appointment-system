<?php
require_once __DIR__ . '/../../app/bootstrap.php';
$account = require_role(ROLE_DOCTOR);
refresh_recurring_schedules();
$doctor_id = $account['id'];

$today = today();
$nextweek = date('Y-m-d', strtotime('+1 week'));

$doctorCount = (int) db_value('SELECT COUNT(*) FROM doctors');
$myPatientCount = (int) db_value(
    'SELECT COUNT(DISTINCT appointments.patient_id) FROM appointments INNER JOIN schedules ON schedules.schedule_id = appointments.schedule_id WHERE schedules.doctor_id = ?',
    'i',
    [$doctor_id]
);
$newBookingCount = (int) db_value(
    'SELECT COUNT(*) FROM appointments INNER JOIN schedules ON schedules.schedule_id = appointments.schedule_id WHERE schedules.doctor_id = ? AND schedules.schedule_date >= ?',
    'is',
    [$doctor_id, $today]
);
$todaySessionCount = (int) db_value('SELECT COUNT(*) FROM schedules WHERE doctor_id = ? AND is_active = 1 AND schedule_date = ?', 'is', [$doctor_id, $today]);

$upcomingSessions = db_all(
    'SELECT title, schedule_date, schedule_time FROM schedules
     WHERE doctor_id = ? AND is_active = 1 AND schedule_date BETWEEN ? AND ?
     ORDER BY schedule_date ASC, schedule_time ASC',
    'iss',
    [$doctor_id, $today, $nextweek]
);
page_start('Dashboard');
layout_start(ROLE_DOCTOR, 'index.php', $account, 'Dashboard');
?>
<main class="dash-body dashboard-page">
    <table border="0" width="100%" style="border-spacing: 0;margin:0;padding:0;">
        <?php echo toolbar_row([], [['label' => "Today's Overview", 'href' => 'today.php', 'icon' => 'session-iceblue.svg'], ['label' => 'My Sessions', 'href' => 'schedule.php', 'icon' => 'session-iceblue.svg'], ['label' => 'My Appointments', 'href' => 'appointment.php', 'icon' => 'book-hover.svg']]); ?>
        <tr>
            <td colspan="4">
                <center>
                    <table class="filter-container doctor-header" style="border: none;width:95%" border="0">
                        <tr>
                            <td>
                                <h3>Welcome!</h3>
                                <h1><?php echo h($account['name']); ?>.</h1>
                                <p>Thank you for joining us. We are always working to give you a complete service.<br>
                                    You can view your daily schedule and your patients' appointments from here.<br><br>
                                </p>
                                <a href="appointment.php" class="non-style-link"><button class="btn-primary btn" style="width:30%">View My Appointments</button></a>
                                <br><br>
                            </td>
                        </tr>
                    </table>
                </center>
            </td>
        </tr>
        <tr>
            <td colspan="4">
                <table border="0" width="100%" class="stack-mobile">
                    <tr>
                        <td width="50%">
                            <center>
                                <table class="filter-container stats-grid" style="border: none;" border="0">
                                    <tr>
                                        <td style="width: 25%;">
                                            <div class="dashboard-items" style="padding:20px;margin:auto;width:95%;display: flex">
                                                <div>
                                                    <div class="h1-dashboard"><?php echo $doctorCount; ?></div><br>
                                                    <div class="h3-dashboard">All Doctors</div>
                                                </div>
                                                <div class="btn-icon-back dashboard-icons" style="background-image: url('../img/icons/doctors-hover.svg');"></div>
                                            </div>
                                        </td>
                                        <td style="width: 25%;">
                                            <div class="dashboard-items" style="padding:20px;margin:auto;width:95%;display: flex;">
                                                <div>
                                                    <div class="h1-dashboard"><?php echo $myPatientCount; ?></div><br>
                                                    <div class="h3-dashboard">My Patients</div>
                                                </div>
                                                <div class="btn-icon-back dashboard-icons" style="background-image: url('../img/icons/patients-hover.svg');"></div>
                                            </div>
                                        </td>
                                    </tr>
                                    <tr>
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
                                            <div class="dashboard-items" style="padding:20px;margin:auto;width:95%;display: flex;padding-top:21px;padding-bottom:21px;">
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
                        <td>
                            <h2 class="dashboard-list-title">Your Upcoming Sessions until Next Week</h2>
                            <center>
                                <div class="abc scroll" style="height: 250px;padding: 0;margin: 0;">
                                    <table width="85%" class="sub-table scrolldown data-table" border="0">
                                        <thead>
                                            <tr>
                                                <th class="table-headin">Session Title</th>
                                                <th class="table-headin">Scheduled Date</th>
                                                <th class="table-headin">Time</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if (!$upcomingSessions): ?>
                                                <?php echo empty_row(3, 'No sessions in the next 7 days.', 'schedule.php', 'Show all Sessions'); ?>
                                                <?php else: foreach ($upcomingSessions as $row): ?>
                                                    <tr>
                                                        <td style="padding:20px;"> &nbsp;<?php echo hs($row['title'], 30); ?></td>
                                                        <td style="padding:20px;font-size:13px;"><?php echo h(fmt_date($row['schedule_date'])); ?></td>
                                                        <td style="text-align:center;"><?php echo h(fmt_time($row['schedule_time'])); ?></td>
                                                    </tr>
                                            <?php endforeach;
                                            endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </center>
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</main>
<?php
layout_end();
page_end();
