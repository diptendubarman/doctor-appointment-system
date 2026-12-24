<?php
require_once __DIR__ . '/../../app/bootstrap.php';
$account = require_role(ROLE_PATIENT);
refresh_recurring_schedules();
$patient_id = $account['id'];

$today = today();

$doctorCount = (int) db_value('SELECT COUNT(*) FROM doctors');
$upcomingSessionCount = (int) db_value('SELECT COUNT(*) FROM schedules WHERE is_active = 1 AND schedule_date >= ?', 's', [$today]);
$myBookingCount = (int) db_value(
    'SELECT COUNT(*) FROM appointments INNER JOIN schedules ON schedules.schedule_id = appointments.schedule_id WHERE appointments.patient_id = ? AND schedules.schedule_date >= ?',
    'is',
    [$patient_id, $today]
);
$todaySessionCount = (int) db_value('SELECT COUNT(*) FROM schedules WHERE is_active = 1 AND schedule_date = ?', 's', [$today]);

$doctorList = db_all('SELECT doctor_name FROM doctors ORDER BY doctor_name');

$upcomingBookings = db_all(
    'SELECT appointments.appointment_number, schedules.title, doctors.doctor_name, schedules.schedule_date, schedules.schedule_time
     FROM schedules
     INNER JOIN appointments ON schedules.schedule_id = appointments.schedule_id
     INNER JOIN doctors ON schedules.doctor_id = doctors.doctor_id
     WHERE appointments.patient_id = ? AND schedules.schedule_date >= ?
     ORDER BY schedules.schedule_date ASC, schedules.schedule_time ASC',
    'is',
    [$patient_id, $today]
);
page_start('Home');
layout_start(ROLE_PATIENT, 'index.php', $account, 'Home');
?>
<main class="dash-body dashboard-page">
    <table border="0" width="100%" style="border-spacing: 0;margin:0;padding:0;">
        <?php echo toolbar_row([], [['label' => 'Find a Doctor', 'href' => 'doctors.php', 'icon' => 'doctors-hover.svg'], ['label' => 'Book a Session', 'href' => 'schedule.php', 'primary' => true]]); ?>
        <tr>
            <td colspan="4">
                <center>
                    <table class="filter-container doctor-header patient-header" style="border: none;width:95%" border="0">
                        <tr>
                            <td>
                                <h3>Welcome!</h3>
                                <h1><?php echo h($account['name']); ?>.</h1>
                                <p>Not sure which doctor to see? No problem, jump to the
                                    <a href="doctors.php" class="non-style-link"><b>"All Doctors"</b></a> section or the
                                    <a href="schedule.php" class="non-style-link"><b>"Sessions"</b></a> section.<br>
                                    Track your past and upcoming appointments.<br>Also find out when your doctor's session starts.<br><br>
                                </p>
                                <h3>Book a Doctor Here</h3>
                                <form action="schedule.php" method="get" style="display: flex">
                                    <input type="search" name="search" class="input-text" placeholder="Search for a doctor and we will find the available sessions" list="doctors" style="width:45%;">&nbsp;&nbsp;
                                    <datalist id="doctors">
                                        <?php foreach ($doctorList as $doc): ?>
                                            <option value="<?php echo h($doc['doctor_name']); ?>"></option>
                                        <?php endforeach; ?>
                                    </datalist>
                                    <input type="submit" value="Search" class="login-btn btn-primary btn" style="padding-left: 25px;padding-right: 25px;padding-top: 10px;padding-bottom: 10px;">
                                </form>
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
                                                    <div class="h1-dashboard"><?php echo $upcomingSessionCount; ?></div><br>
                                                    <div class="h3-dashboard">Open Sessions</div>
                                                </div>
                                                <div class="btn-icon-back dashboard-icons" style="background-image: url('../img/icons/session-iceblue.svg');"></div>
                                            </div>
                                        </td>
                                    </tr>
                                    <tr>
                                        <td style="width: 25%;">
                                            <div class="dashboard-items" style="padding:20px;margin:auto;width:95%;display: flex;">
                                                <div>
                                                    <div class="h1-dashboard"><?php echo $myBookingCount; ?></div><br>
                                                    <div class="h3-dashboard">My Bookings</div>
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
                            <h2 class="dashboard-list-title">Your Upcoming Bookings</h2>
                            <center>
                                <div class="abc scroll" style="height: 250px;padding: 0;margin: 0;">
                                    <table width="85%" class="sub-table scrolldown data-table" border="0">
                                        <thead>
                                            <tr>
                                                <th class="table-headin">Appointment No.</th>
                                                <th class="table-headin">Session Title</th>
                                                <th class="table-headin">Doctor</th>
                                                <th class="table-headin">Scheduled Date &amp; Time</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php if (!$upcomingBookings): ?>
                                                <?php echo empty_row(4, 'Nothing to show here!', 'schedule.php', 'Book a Doctor'); ?>
                                                <?php else: foreach ($upcomingBookings as $row): ?>
                                                    <tr>
                                                        <td style="padding:30px;font-size:18px;font-weight:700;"> &nbsp;<?php echo h(appointment_token_label($row['appointment_number'])); ?></td>
                                                        <td style="padding:20px;"> &nbsp;<?php echo hs($row['title'], 30); ?></td>
                                                        <td><?php echo hs($row['doctor_name'], 20); ?></td>
                                                        <td style="text-align:center;"><?php echo h(fmt_date($row['schedule_date']) . ' ' . fmt_time($row['schedule_time'])); ?></td>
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
