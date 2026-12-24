<?php

/**
 * Global search: the search box in every page's top bar.
 *
 * Results depend on who is logged in, and only include what that role can open:
 *   admin   - doctors, patients, sessions and appointments
 *   doctor  - their own sessions, their own patients and their own appointments
 *   patient - doctors, specialties, upcoming sessions and their own bookings
 *
 * Every link is relative to the role's folder (admin/, doctor/ or patient/).
 */

const SEARCH_MAX_LENGTH = 80;

/** Placeholder text for the search box. */
function search_placeholder(string $role): string
{
    switch ($role) {
        case ROLE_ADMIN:
            return 'Search doctors, patients, sessions…';
        case ROLE_DOCTOR:
            return 'Search my patients, sessions, appointments…';
        default:
            return 'Search doctors, specialties, sessions…';
    }
}

/** Pages and quick actions each role can jump to: [label, url, keywords]. */
function search_shortcuts(string $role): array
{
    $items = [];
    foreach (menu_items($role) as [$file,, $label]) {
        $items[] = [$label, $file, ''];
    }
    switch ($role) {
        case ROLE_ADMIN:
            $items[] = ['Add New Doctor', 'doctors.php?action=add', 'create register'];
            $items[] = ['Add New Session', 'schedule.php?action=add-session', 'create schedule opd'];
            $items[] = ['Book an Appointment', 'appointment.php?action=add', 'add new patient booking walk-in'];
            break;
        case ROLE_DOCTOR:
            $items[] = ['Edit My Account', 'settings.php?action=edit', 'profile password settings'];
            break;
        case ROLE_PATIENT:
            $items[] = ['Book a Session', 'schedule.php', 'appointment new booking'];
            $items[] = ['Edit My Account', 'settings.php?action=edit', 'profile password settings'];
            break;
    }
    return $items;
}

/**
 * Search everything the role may see.
 * Returns groups: [['label' => 'Doctors', 'items' => [['title', 'sub', 'url'], ...]], ...]
 */
function search_all(string $role, array $account, string $q, int $limit = 5): array
{
    $q = mb_substr(trim($q), 0, SEARCH_MAX_LENGTH);
    if ($q === '') {
        return [];
    }

    refresh_recurring_schedules();
    $like = '%' . like_escape($q) . '%';
    $date = parse_date($q) ?? '';
    $groups = [];

    // Pages and quick actions first, so "appoint" jumps straight to the right page.
    $shortcuts = [];
    foreach (search_shortcuts($role) as [$label, $url, $keywords]) {
        if (mb_stripos($label . ' ' . $keywords, $q) !== false) {
            $shortcuts[] = ['title' => $label, 'sub' => 'Go to page', 'url' => $url];
        }
    }
    $groups[] = ['label' => 'Pages', 'items' => array_slice($shortcuts, 0, $limit)];

    switch ($role) {
        case ROLE_ADMIN:
            $groups[] = ['label' => 'Doctors', 'items' => search_doctors($like, $limit, 'doctors.php?action=view&id=')];
            $groups[] = ['label' => 'Patients', 'items' => array_map(
                fn($r) => [
                    'title' => $r['patient_name'],
                    'sub' => trim($r['patient_email'] . ' · ' . fmt_mobile($r['patient_phone_number']), ' ·'),
                    'url' => 'patient.php?action=view&id=' . (int) $r['patient_id'],
                ],
                db_all(
                    'SELECT patient_id, patient_name, patient_email, patient_phone_number FROM patients
                     WHERE patient_name LIKE ? OR patient_email LIKE ? OR patient_phone_number LIKE ?
                     ORDER BY patient_name LIMIT ' . $limit,
                    'sss',
                    [$like, $like, $like]
                )
            )];
            $groups[] = ['label' => 'Sessions', 'items' => array_map(
                fn($r) => [
                    'title' => $r['title'],
                    'sub' => $r['doctor_name'] . ' · ' . fmt_date($r['schedule_date']) . ' ' . fmt_time($r['schedule_time']),
                    'url' => 'schedule.php?action=view&id=' . (int) $r['schedule_id'],
                ],
                db_all(
                    'SELECT schedules.schedule_id, schedules.title, schedules.schedule_date, schedules.schedule_time, doctors.doctor_name
                     FROM schedules INNER JOIN doctors ON doctors.doctor_id = schedules.doctor_id
                     WHERE schedules.title LIKE ? OR doctors.doctor_name LIKE ? OR schedules.schedule_date = ?
                     ORDER BY schedules.schedule_date DESC LIMIT ' . $limit,
                    'sss',
                    [$like, $like, $date]
                )
            )];
            $groups[] = ['label' => 'Appointments', 'items' => search_appointments(
                'patients.patient_name LIKE ? OR doctors.doctor_name LIKE ? OR schedules.schedule_date = ?',
                'sss',
                [$like, $like, $date],
                $limit,
                fn($r) => 'appointment.php?schedule_date=' . $r['schedule_date'] . '&doctor_id=' . (int) $r['doctor_id']
            )];
            break;

        case ROLE_DOCTOR:
            $doctor_id = (int) $account['id'];
            $groups[] = ['label' => 'My Sessions', 'items' => array_map(
                fn($r) => [
                    'title' => $r['title'],
                    'sub' => fmt_date($r['schedule_date']) . ' ' . fmt_time($r['schedule_time']),
                    'url' => 'schedule.php?action=view&id=' . (int) $r['schedule_id'],
                ],
                db_all(
                    'SELECT schedule_id, title, schedule_date, schedule_time FROM schedules
                     WHERE doctor_id = ? AND (title LIKE ? OR schedule_date = ?)
                     ORDER BY schedule_date DESC LIMIT ' . $limit,
                    'iss',
                    [$doctor_id, $like, $date]
                )
            )];
            $groups[] = ['label' => 'My Patients', 'items' => array_map(
                fn($r) => [
                    'title' => $r['patient_name'],
                    'sub' => trim($r['patient_email'] . ' · ' . fmt_mobile($r['patient_phone_number']), ' ·'),
                    'url' => 'patient.php?action=view&id=' . (int) $r['patient_id'],
                ],
                db_all(
                    'SELECT DISTINCT patients.patient_id, patients.patient_name, patients.patient_email, patients.patient_phone_number
                     FROM patients
                     INNER JOIN appointments ON appointments.patient_id = patients.patient_id
                     INNER JOIN schedules ON schedules.schedule_id = appointments.schedule_id
                     WHERE schedules.doctor_id = ? AND (patients.patient_name LIKE ? OR patients.patient_email LIKE ? OR patients.patient_phone_number LIKE ?)
                     ORDER BY patients.patient_name LIMIT ' . $limit,
                    'isss',
                    [$doctor_id, $like, $like, $like]
                )
            )];
            $groups[] = ['label' => 'My Appointments', 'items' => search_appointments(
                'schedules.doctor_id = ? AND (patients.patient_name LIKE ? OR schedules.title LIKE ? OR schedules.schedule_date = ?)',
                'isss',
                [$doctor_id, $like, $like, $date],
                $limit,
                fn($r) => 'appointment.php?schedule_date=' . $r['schedule_date']
            )];
            break;

        case ROLE_PATIENT:
            $patient_id = (int) $account['id'];
            $groups[] = ['label' => 'Doctors', 'items' => search_doctors($like, $limit, 'doctors.php?action=view&id=')];
            $groups[] = ['label' => 'Specialties', 'items' => array_map(
                fn($r) => [
                    'title' => $r['specialty_name'],
                    'sub' => (int) $r['doctors'] . ' doctor' . ((int) $r['doctors'] === 1 ? '' : 's'),
                    'url' => 'doctors.php?specialty=' . (int) $r['specialty_id'],
                ],
                db_all(
                    'SELECT specialties.specialty_id, specialties.specialty_name, COUNT(doctors.doctor_id) AS doctors
                     FROM specialties INNER JOIN doctors ON doctors.specialty_id = specialties.specialty_id
                     WHERE specialties.specialty_name LIKE ?
                     GROUP BY specialties.specialty_id, specialties.specialty_name
                     ORDER BY specialties.specialty_name LIMIT ' . $limit,
                    's',
                    [$like]
                )
            )];
            $groups[] = ['label' => 'Upcoming Sessions', 'items' => array_map(
                fn($r) => [
                    'title' => $r['title'],
                    'sub' => $r['doctor_name'] . ' · ' . fmt_date($r['schedule_date']) . ' ' . fmt_time($r['schedule_time'])
                        . ' · ' . max(0, (int) $r['maximum_patients'] - (int) $r['booked']) . ' slots left',
                    'url' => 'booking.php?id=' . (int) $r['schedule_id'],
                ],
                db_all(
                    'SELECT schedules.schedule_id, schedules.title, schedules.schedule_date, schedules.schedule_time, schedules.maximum_patients,
                            doctors.doctor_name,
                            (SELECT COUNT(*) FROM appointments WHERE appointments.schedule_id = schedules.schedule_id) AS booked
                     FROM schedules
                     INNER JOIN doctors ON doctors.doctor_id = schedules.doctor_id
                     LEFT JOIN specialties ON specialties.specialty_id = doctors.specialty_id
                     WHERE schedules.is_active = 1 AND schedules.schedule_date >= ?
                       AND (schedules.title LIKE ? OR doctors.doctor_name LIKE ? OR specialties.specialty_name LIKE ? OR schedules.schedule_date = ?)
                     ORDER BY schedules.schedule_date, schedules.schedule_time LIMIT ' . $limit,
                    'sssss',
                    [today(), $like, $like, $like, $date]
                )
            )];
            $groups[] = ['label' => 'My Bookings', 'items' => search_appointments(
                'appointments.patient_id = ? AND (schedules.title LIKE ? OR doctors.doctor_name LIKE ? OR schedules.schedule_date = ?)',
                'isss',
                [$patient_id, $like, $like, $date],
                $limit,
                fn($r) => 'appointment.php?schedule_date=' . $r['schedule_date'],
                true
            )];
            break;
    }

    return array_values(array_filter($groups, fn($g) => $g['items']));
}

function search_doctors(string $like, int $limit, string $urlPrefix): array
{
    return array_map(
        fn($r) => [
            'title' => $r['doctor_name'],
            'sub' => trim(($r['specialty_name'] ?? '') . ' · ' . $r['doctor_email'], ' ·'),
            'url' => $urlPrefix . (int) $r['doctor_id'],
        ],
        db_all(
            'SELECT doctors.doctor_id, doctors.doctor_name, doctors.doctor_email, specialties.specialty_name
             FROM doctors LEFT JOIN specialties ON specialties.specialty_id = doctors.specialty_id
             WHERE doctors.doctor_name LIKE ? OR doctors.doctor_email LIKE ? OR specialties.specialty_name LIKE ?
             ORDER BY doctors.doctor_name LIMIT ' . $limit,
            'sss',
            [$like, $like, $like]
        )
    );
}

/** Appointments matching $where (which may use patient, doctor and schedule). */
function search_appointments(string $where, string $types, array $params, int $limit, callable $url, bool $ownBookings = false): array
{
    return array_map(
        fn($r) => [
            // A patient's own bookings are named after the session, not after themselves.
            'title' => ($ownBookings ? $r['title'] : $r['patient_name']) . ' · ' . appointment_token_label($r['appointment_number']),
            'sub' => ($ownBookings ? '' : $r['title'] . ' · ') . $r['doctor_name'] . ' · ' . fmt_date($r['schedule_date']) . ' ' . fmt_time($r['schedule_time']),
            'url' => $url($r),
        ],
        db_all(
            'SELECT appointments.appointment_number, patients.patient_name, schedules.title, schedules.schedule_date, schedules.schedule_time,
                    doctors.doctor_id, doctors.doctor_name
             FROM appointments
             INNER JOIN patients ON patients.patient_id = appointments.patient_id
             INNER JOIN schedules ON schedules.schedule_id = appointments.schedule_id
             INNER JOIN doctors ON doctors.doctor_id = schedules.doctor_id
             WHERE ' . $where . '
             ORDER BY schedules.schedule_date DESC, appointments.appointment_number LIMIT ' . $limit,
            $types,
            $params
        )
    );
}

/** The full results page (admin/search.php, doctor/search.php, patient/search.php). */
function search_page(string $role): void
{
    $account = require_role($role);
    $q = mb_substr(get_str('q'), 0, SEARCH_MAX_LENGTH);
    $groups = search_all($role, $account, $q, 25);
    $total = array_sum(array_map(fn($g) => count($g['items']), $groups));

    page_start('Search');
    layout_start($role, 'search.php', $account, 'Search', $q);
    echo '<main class="dash-body">
    <table border="0" width="100%" style="border-spacing: 0;margin:0;padding:0;">
        <tr>
            <td colspan="4">
                <p class="heading-main12" style="font-size:18px;color:rgb(49, 49, 49)">'
        . ($q === '' ? 'Type in the search box above to search.' : h($total . ' result' . ($total === 1 ? '' : 's') . ' for "' . $q . '"'))
        . '</p>
                <div class="search-results">';
    foreach ($groups as $group) {
        echo '<section class="search-group"><h2>' . h($group['label']) . '</h2><ul>';
        foreach ($group['items'] as $item) {
            echo '<li><a href="' . h($item['url']) . '"><span class="sr-title">' . h($item['title']) . '</span>'
                . '<span class="sr-sub">' . h($item['sub']) . '</span></a></li>';
        }
        echo '</ul></section>';
    }
    if ($q !== '' && !$groups) {
        echo '<div class="search-empty"><img src="../img/notfound.svg" alt=""><p>Nothing matched "' . h($q) . '". Try a name, email, specialty or a date like 25-12-2026.</p></div>';
    }
    echo '</div>
            </td>
        </tr>
    </table>
</main>';
    layout_end();
    page_end();
}
