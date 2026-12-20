<?php

/**
 * Creating and editing doctor and patient accounts, shared by the admin,
 * doctor and patient areas.
 */

/** Read the doctor form fields from $_POST. */
function doctor_input(): array
{
    return [
        'name' => post_str('name'),
        'email' => post_str('email'),
        'regno' => post_str('regno'),
        'tele' => post_str('tele'),
        'spec' => post_int('spec'),
        'fee' => post_str('fee'),
        'password' => (string) ($_POST['password'] ?? ''),
        'cpassword' => (string) ($_POST['cpassword'] ?? ''),
    ];
}

/**
 * Create a doctor ($doctor_id null) or update one. Returns an error message, or null on success.
 */
function save_doctor(?int $doctor_id, array $in): ?string
{
    $isNew = $doctor_id === null;
    $current = null;
    if (!$isNew) {
        $current = db_one('SELECT doctor_email FROM doctors WHERE doctor_id = ?', 'i', [$doctor_id]);
        if ($current === null) {
            return 'This doctor no longer exists.';
        }
    }

    $regno = normalize_registration_no($in['regno']);
    $mobile = normalize_mobile($in['tele']);
    $fee = normalize_fee($in['fee']);
    $changePassword = $isNew || $in['password'] !== '' || $in['cpassword'] !== '';

    if ($in['name'] === '' || mb_strlen($in['name']) > 255) {
        return 'Please enter the doctor\'s name.';
    }
    if (!filter_var($in['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($in['email']) > 255) {
        return 'Please enter a valid email address.';
    }
    if ($regno === null) {
        return 'Please enter a valid medical registration number (letters, digits, "/" or "-").';
    }
    if ($mobile === null) {
        return 'Please enter a valid 10-digit Indian mobile number.';
    }
    if (!db_value('SELECT COUNT(*) FROM specialties WHERE specialty_id = ?', 'i', [$in['spec']])) {
        return 'Please choose a specialty.';
    }
    if ($fee === null) {
        return 'Please enter a consultation fee from ₹0 to ' . fmt_inr(MAX_CONSULTATION_FEE_INR) . ' (0 means free).';
    }
    if ($changePassword && ($error = password_error($in['password'], $in['cpassword'])) !== null) {
        return $error;
    }
    if (email_taken($in['email'], $current['doctor_email'] ?? null)) {
        return 'An account already exists for this email address.';
    }

    db()->begin_transaction();
    try {
        if ($isNew) {
            db_exec(
                'INSERT INTO doctors (doctor_email, doctor_name, doctor_password_hash, medical_registration_number, doctor_phone_number, specialty_id, consultation_fee) VALUES (?, ?, ?, ?, ?, ?, ?)',
                'sssssis',
                [$in['email'], $in['name'], hash_password($in['password']), $regno, $mobile, $in['spec'], $fee]
            );
            db_exec('INSERT INTO web_users (email, user_type) VALUES (?, ?)', 'ss', [$in['email'], ROLE_DOCTOR]);
        } else {
            db_exec(
                'UPDATE doctors SET doctor_email = ?, doctor_name = ?, medical_registration_number = ?, doctor_phone_number = ?, specialty_id = ?, consultation_fee = ? WHERE doctor_id = ?',
                'ssssisi',
                [$in['email'], $in['name'], $regno, $mobile, $in['spec'], $fee, $doctor_id]
            );
            if ($changePassword) {
                db_exec('UPDATE doctors SET doctor_password_hash = ? WHERE doctor_id = ?', 'si', [hash_password($in['password']), $doctor_id]);
            }
            db_exec('UPDATE web_users SET email = ? WHERE email = ?', 'ss', [$in['email'], $current['doctor_email']]);
        }
        db()->commit();
    } catch (Throwable $e) {
        db()->rollback();
        throw $e;
    }

    // Keep the doctor logged in if they changed their own email.
    if (!$isNew && ($_SESSION['user'] ?? '') === $current['doctor_email']) {
        $_SESSION['user'] = $in['email'];
    }
    return null;
}

/**
 * Add/edit doctor popup. $v holds name, email, regno, tele, spec, fee.
 */
function doctor_form_popup(string $heading, string $action, array $v, ?string $error, string $closeHref, bool $isEdit, string $submitLabel): string
{
    $passwordHint = $isEdit ? 'Leave blank to keep the current password.' : 'At least ' . PASSWORD_MIN_LENGTH . ' characters.';
    $required = $isEdit ? '' : ' required';

    return popup_form_open($closeHref, $heading, $action, $error) . '
                <div class="form-grid">
                    ' . form_row('Name', '<input type="text" id="name" name="name" class="input-text" placeholder="Doctor Name (e.g. Dr. Priya Sharma)" value="' . h($v['name'] ?? '') . '" maxlength="255" required>', 'name') . '
                    ' . form_row('Email', '<input type="email" id="email" name="email" class="input-text" placeholder="Email Address" value="' . h($v['email'] ?? '') . '" maxlength="255" required>', 'email', true) . '
                    ' . form_row('Mobile Number', '<input type="tel" id="tele" name="tele" class="input-text" placeholder="e.g. +91 98765 43210" value="' . h($v['tele'] ?? '') . '" pattern="' . h(MOBILE_PATTERN) . '" title="' . h(MOBILE_HINT) . '" required>', 'tele', true) . '
                    ' . form_row('Medical Registration No.', '<input type="text" id="regno" name="regno" class="input-text" placeholder="NMC / State Medical Council No. (e.g. DMC/R/12345)" value="' . h($v['regno'] ?? '') . '" maxlength="30" required>', 'regno', true) . '
                    ' . form_row('Specialty', '<select id="spec" name="spec" class="box" required><option value="" disabled' . (empty($v['spec']) ? ' selected' : '') . ' hidden>Choose a specialty</option>' . specialty_options(isset($v['spec']) ? (int) $v['spec'] : null) . '</select>', 'spec', true) . '
                    ' . form_row('Consultation Fee (₹)', '<input type="text" id="fee" name="fee" class="input-text" inputmode="decimal" placeholder="e.g. 500" value="' . h($v['fee'] ?? (string) DEFAULT_CONSULTATION_FEE_INR) . '" pattern="₹?\s*[0-9][0-9,]*(\.[0-9]{1,2})?" title="Amount in rupees, e.g. 500 or 750.50 (0 means free)" maxlength="12" required>', 'fee', false, 'Paid by the patient at the clinic. Changes apply to new bookings only.') . '
                    ' . form_row('Password', '<input type="password" id="password" name="password" class="input-text" placeholder="Set a Password" minlength="' . PASSWORD_MIN_LENGTH . '" autocomplete="new-password"' . $required . '>', 'password', true, $passwordHint) . '
                    ' . form_row('Confirm Password', '<input type="password" id="cpassword" name="cpassword" class="input-text" placeholder="Confirm Password" minlength="' . PASSWORD_MIN_LENGTH . '" autocomplete="new-password"' . $required . '>', 'cpassword', true) . '
                </div>' . popup_form_close($closeHref, $submitLabel);
}

/** Doctor row -> form values. */
function doctor_form_values(array $doctor): array
{
    return [
        'name' => $doctor['doctor_name'],
        'email' => $doctor['doctor_email'],
        'regno' => $doctor['medical_registration_number'],
        'tele' => $doctor['doctor_phone_number'],
        'spec' => (int) $doctor['specialty_id'],
        'fee' => rtrim(rtrim($doctor['consultation_fee'], '0'), '.'), // 500.00 -> 500, 750.50 -> 750.5
    ];
}

/** "View details" popup for a doctor. */
function doctor_details_popup(int $doctor_id, string $closeHref): string
{
    $doctor = db_one(
        'SELECT doctors.*, specialties.specialty_name FROM doctors LEFT JOIN specialties ON specialties.specialty_id = doctors.specialty_id WHERE doctors.doctor_id = ?',
        'i',
        [$doctor_id]
    );
    if ($doctor === null) {
        return popup_message('Not found', 'This doctor could not be found.', $closeHref);
    }
    return popup_open($closeHref, 'View Details', 'md') . '
                <dl class="detail-list">
                    ' . detail_row('Name', h($doctor['doctor_name'])) . '
                    ' . detail_row('Email', h($doctor['doctor_email'])) . '
                    ' . detail_row('Medical Registration No.', h($doctor['medical_registration_number'])) . '
                    ' . detail_row('Mobile Number', h(fmt_mobile($doctor['doctor_phone_number']))) . '
                    ' . detail_row('Specialty', h($doctor['specialty_name'] ?? 'Not set')) . '
                    ' . detail_row('Consultation Fee', h(fmt_fee($doctor['consultation_fee']))) . '
                </dl>' . popup_close('<a href="' . h($closeHref) . '" class="btn btn-primary">OK</a>');
}

/* ------------------------------------------------------------------ */
/* Patients                                                            */
/* ------------------------------------------------------------------ */

/**
 * Validate the details for a new patient account.
 * $in keys: name, email, tele, address, aadhaar, dob, password, cpassword (cpassword optional).
 * Returns [clean values, null] or [null, error message].
 * When $allowGeneratedPassword is true and no password is given, a random one is generated
 * and returned in $clean['generated_password'].
 */
function validate_new_patient(array $in, bool $allowGeneratedPassword = false): array
{
    $name = trim($in['name'] ?? '');
    $email = trim($in['email'] ?? '');
    $address = trim($in['address'] ?? '');
    $mobile = normalize_mobile($in['tele'] ?? '');
    $aadhaar = normalize_aadhaar($in['aadhaar'] ?? '');
    $dob = parse_date($in['dob'] ?? '');
    $password = (string) ($in['password'] ?? '');
    $confirm = array_key_exists('cpassword', $in) ? (string) $in['cpassword'] : $password;

    if ($name === '' || mb_strlen($name) > 255) {
        return [null, 'Please enter the patient\'s name.'];
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 255) {
        return [null, 'Please enter a valid email address.'];
    }
    if ($mobile === null) {
        return [null, 'Please enter a valid 10-digit Indian mobile number.'];
    }
    if ($address === '' || mb_strlen($address) > 255) {
        return [null, 'Please enter the address.'];
    }
    if ($aadhaar === null) {
        return [null, 'Please enter a valid 12-digit Aadhaar number, or leave it blank.'];
    }
    if ($dob === null || $dob > today() || $dob < '1900-01-01') {
        return [null, 'Please enter a valid date of birth.'];
    }

    $generated = null;
    if ($password === '' && $confirm === '' && $allowGeneratedPassword) {
        // Readable temporary password, without look-alike characters (0/O, 1/l/I).
        $chars = 'abcdefghjkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $generated = '';
        for ($i = 0; $i < 10; $i++) {
            $generated .= $chars[random_int(0, strlen($chars) - 1)];
        }
        $password = $confirm = $generated;
    }
    if (($error = password_error($password, $confirm)) !== null) {
        return [null, $error];
    }
    if (email_taken($email)) {
        return [null, 'An account already exists for this email address.'];
    }

    return [[
        'name' => $name,
        'email' => $email,
        'address' => $address,
        'mobile' => $mobile,
        'aadhaar' => $aadhaar !== '' ? $aadhaar : null,
        'dob' => $dob,
        'password' => $password,
        'generated_password' => $generated,
    ], null];
}

/**
 * Insert a validated patient (from validate_new_patient) and their login.
 * Does not start a transaction: call it inside one. Returns the new patient id.
 */
function insert_patient(array $clean): int
{
    db_exec(
        'INSERT INTO patients (patient_email, patient_name, patient_password_hash, patient_address, aadhaar_number, date_of_birth, patient_phone_number) VALUES (?, ?, ?, ?, ?, ?, ?)',
        'sssssss',
        [$clean['email'], $clean['name'], hash_password($clean['password']), $clean['address'], $clean['aadhaar'], $clean['dob'], $clean['mobile']]
    );
    $patient_id = (int) db()->insert_id;
    db_exec('INSERT INTO web_users (email, user_type) VALUES (?, ?)', 'ss', [$clean['email'], ROLE_PATIENT]);
    return $patient_id;
}

/* ------------------------------------------------------------------ */
/* Booking                                                             */
/* ------------------------------------------------------------------ */

/**
 * Reserve the next appointment number in a session for a patient.
 * Must be called inside a transaction: the session row is locked so two bookings
 * at the same moment cannot get the same number or exceed the session's limit.
 * The doctor's current fee is recorded on the booking.
 * Returns [appointment number, null, fee] or [null, error message, null].
 */
function reserve_appointment(int $patient_id, int $schedule_id): array
{
    $session = db_one('SELECT schedule_date, maximum_patients, doctor_id, is_active FROM schedules WHERE schedule_id = ? FOR UPDATE', 'i', [$schedule_id]);
    if ($session === null) {
        return [null, 'This session could not be found.', null];
    }
    if ($session['schedule_date'] < today()) {
        return [null, 'This session has already taken place.', null];
    }
    if (!$session['is_active']) {
        return [null, 'This session is closed to new bookings.', null];
    }
    if (db_value('SELECT COUNT(*) FROM appointments WHERE schedule_id = ? AND patient_id = ?', 'ii', [$schedule_id, $patient_id])) {
        return [null, 'This patient has already booked this session.', null];
    }
    $booked = (int) db_value('SELECT COUNT(*) FROM appointments WHERE schedule_id = ?', 'i', [$schedule_id]);
    if ($booked >= (int) $session['maximum_patients']) {
        return [null, 'Sorry, this session is fully booked.', null];
    }
    $appointment_number = (int) db_value('SELECT COALESCE(MAX(appointment_number), 0) + 1 FROM appointments WHERE schedule_id = ?', 'i', [$schedule_id]);
    $fee = (string) db_value('SELECT consultation_fee FROM doctors WHERE doctor_id = ?', 'i', [(int) $session['doctor_id']]);
    db_exec(
        'INSERT INTO appointments (patient_id, appointment_number, schedule_id, booking_date, consultation_fee) VALUES (?, ?, ?, ?, ?)',
        'iiiss',
        [$patient_id, $appointment_number, $schedule_id, today(), $fee]
    );
    return [$appointment_number, null, $fee];
}

/** Book a session for an existing patient in its own transaction. */
function book_session(int $patient_id, int $schedule_id): array
{
    db()->begin_transaction();
    try {
        [$appointment_number, $error, $fee] = reserve_appointment($patient_id, $schedule_id);
        if ($error !== null) {
            db()->rollback();
            return [null, $error, null];
        }
        db()->commit();
        return [$appointment_number, null, $fee];
    } catch (mysqli_sql_exception $e) {
        db()->rollback();
        if ($e->getCode() === 1062) { // duplicate key: someone took the number at the same moment
            return [null, 'Someone booked at the same moment. Please try again.', null];
        }
        throw $e;
    }
}

/** <option> list of upcoming sessions that still have free slots. */
function open_session_options(?int $selected = null): string
{
    refresh_recurring_schedules();
    $rows = db_all(
        'SELECT schedules.schedule_id, schedules.title, schedules.schedule_date, schedules.schedule_time, schedules.maximum_patients, doctors.doctor_name,
                (SELECT COUNT(*) FROM appointments WHERE appointments.schedule_id = schedules.schedule_id) AS booked
         FROM schedules INNER JOIN doctors ON doctors.doctor_id = schedules.doctor_id
         WHERE schedules.is_active = 1 AND schedules.schedule_date >= ?
         ORDER BY schedules.schedule_date, schedules.schedule_time',
        's',
        [today()]
    );
    $html = '';
    foreach ($rows as $row) {
        $left = (int) $row['maximum_patients'] - (int) $row['booked'];
        if ($left <= 0) {
            continue;
        }
        $id = (int) $row['schedule_id'];
        $label = $row['title'] . ' – ' . $row['doctor_name'] . ' – ' . fmt_date($row['schedule_date']) . ' ' . fmt_time($row['schedule_time']) . ' (' . $left . ' left)';
        $html .= '<option value="' . $id . '"' . ($selected === $id ? ' selected' : '') . '>' . h($label) . '</option>';
    }
    return $html;
}

/** How a patient is shown in the patient picker: "Name (email)", which is unique. */
function patient_label(array $row): string
{
    return $row['patient_name'] . ' (' . $row['patient_email'] . ')';
}

/**
 * Type-ahead patient field: the admin types a name, email or mobile number and
 * picks a match (from admin/patient-lookup.php); the chosen id goes in "patient_id".
 * Replaces a <select> of every patient, which grows with the patient table.
 * Needs patient_picker_script() after the popup.
 */
function patient_picker(?int $selected = null): string
{
    $row = $selected ? db_one('SELECT patient_id, patient_name, patient_email FROM patients WHERE patient_id = ?', 'i', [$selected]) : null;
    $label = $row ? patient_label($row) : '';

    return '<input type="search" id="patient_id-search" class="input-text" list="patient_id-list" autocomplete="off" required
                placeholder="Type a name, email or mobile number" value="' . h($label) . '">
            <datalist id="patient_id-list">' . ($row ? '<option value="' . h($label) . '"></option>' : '') . '</datalist>
            <input type="hidden" id="patient_id" name="patient_id" value="' . ($row ? (int) $row['patient_id'] : '') . '">';
}

/** Script for patient_picker(); put it after the popup (scripts inside a popup do not run). */
function patient_picker_script(): string
{
    return '
        (function () {
            var input = document.getElementById("patient_id-search");
            var list = document.getElementById("patient_id-list");
            var patient_id = document.getElementById("patient_id");
            var ids = {};
            if (patient_id.value) ids[input.value] = patient_id.value;
            var timer, lastQuery = "";

            function pick() {
                patient_id.value = ids[input.value] || "";
                input.setCustomValidity(patient_id.value || !input.value ? "" : "Choose a patient from the suggestions.");
            }

            input.addEventListener("input", function () {
                pick();
                var q = input.value.trim();
                clearTimeout(timer);
                if (q.length < 2 || q === lastQuery || patient_id.value) return;
                timer = setTimeout(function () {
                    lastQuery = q;
                    fetch("patient-lookup.php?q=" + encodeURIComponent(q), { credentials: "same-origin" })
                        .then(function (r) { return r.ok ? r.json() : { patients: [] }; })
                        .then(function (data) {
                            if (input.value.trim() !== q) return;
                            list.textContent = "";
                            (data.patients || []).forEach(function (p) {
                                ids[p.label] = String(p.patient_id);
                                var option = document.createElement("option");
                                option.value = p.label;
                                list.appendChild(option);
                            });
                            pick();
                        })
                        .catch(function () {});
                }, 200);
            });
            input.addEventListener("change", pick);
        })();
';
}

function patient_input(): array
{
    return [
        'name' => post_str('name'),
        'email' => post_str('email'),
        'aadhaar' => post_str('aadhaar'),
        'tele' => post_str('tele'),
        'address' => post_str('address'),
        'password' => (string) ($_POST['password'] ?? ''),
        'cpassword' => (string) ($_POST['cpassword'] ?? ''),
    ];
}

/** Update a patient's own profile. Returns an error message, or null on success. */
function save_patient(int $patient_id, array $in): ?string
{
    $current = db_one('SELECT patient_email FROM patients WHERE patient_id = ?', 'i', [$patient_id]);
    if ($current === null) {
        return 'This account no longer exists.';
    }

    $aadhaar = normalize_aadhaar($in['aadhaar']);
    $mobile = normalize_mobile($in['tele']);
    $changePassword = $in['password'] !== '' || $in['cpassword'] !== '';

    if ($in['name'] === '' || mb_strlen($in['name']) > 255) {
        return 'Please enter your name.';
    }
    if (!filter_var($in['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($in['email']) > 255) {
        return 'Please enter a valid email address.';
    }
    if ($aadhaar === null) {
        return 'Please enter a valid 12-digit Aadhaar number, or leave it blank.';
    }
    if ($mobile === null) {
        return 'Please enter a valid 10-digit Indian mobile number.';
    }
    if ($in['address'] === '' || mb_strlen($in['address']) > 255) {
        return 'Please enter your address.';
    }
    if ($changePassword && ($error = password_error($in['password'], $in['cpassword'])) !== null) {
        return $error;
    }
    if (email_taken($in['email'], $current['patient_email'])) {
        return 'An account already exists for this email address.';
    }

    db()->begin_transaction();
    try {
        db_exec(
            'UPDATE patients SET patient_email = ?, patient_name = ?, aadhaar_number = ?, patient_phone_number = ?, patient_address = ? WHERE patient_id = ?',
            'sssssi',
            [$in['email'], $in['name'], $aadhaar !== '' ? $aadhaar : null, $mobile, $in['address'], $patient_id]
        );
        if ($changePassword) {
            db_exec('UPDATE patients SET patient_password_hash = ? WHERE patient_id = ?', 'si', [hash_password($in['password']), $patient_id]);
        }
        db_exec('UPDATE web_users SET email = ? WHERE email = ?', 'ss', [$in['email'], $current['patient_email']]);
        db()->commit();
    } catch (Throwable $e) {
        db()->rollback();
        throw $e;
    }

    if (($_SESSION['user'] ?? '') === $current['patient_email']) {
        $_SESSION['user'] = $in['email'];
    }
    return null;
}

/** "View details" popup for a patient. Aadhaar is masked. */
function patient_details_popup(int $patient_id, string $closeHref): string
{
    $patient = db_one('SELECT * FROM patients WHERE patient_id = ?', 'i', [$patient_id]);
    if ($patient === null) {
        return popup_message('Not found', 'This patient could not be found.', $closeHref);
    }
    return popup_open($closeHref, 'View Details', 'md') . '
                <dl class="detail-list">
                    ' . detail_row('Patient ID', 'P-' . (int) $patient['patient_id']) . '
                    ' . detail_row('Name', h($patient['patient_name'])) . '
                    ' . detail_row('Email', h($patient['patient_email'])) . '
                    ' . detail_row('Aadhaar Number', h(mask_aadhaar($patient['aadhaar_number']))) . '
                    ' . detail_row('Mobile Number', h(fmt_mobile($patient['patient_phone_number']))) . '
                    ' . detail_row('Address', h($patient['patient_address'])) . '
                    ' . detail_row('Date of Birth', h(fmt_date($patient['date_of_birth']))) . '
                </dl>' . popup_close('<a href="' . h($closeHref) . '" class="btn btn-primary">OK</a>');
}

/* ------------------------------------------------------------------ */
/* Sessions                                                            */
/* ------------------------------------------------------------------ */

/** "View session" popup listing the patients booked in it. */
function session_details_popup(int $schedule_id, string $closeHref, ?int $onlyDoctor = null): string
{
    $session = db_one(
        'SELECT schedules.*, doctors.doctor_name FROM schedules INNER JOIN doctors ON schedules.doctor_id = doctors.doctor_id WHERE schedules.schedule_id = ?',
        'i',
        [$schedule_id]
    );
    if ($session === null || ($onlyDoctor !== null && (int) $session['doctor_id'] !== $onlyDoctor)) {
        return popup_message('Not found', 'This session could not be found.', $closeHref);
    }
    $patients = db_all(
        'SELECT appointments.appointment_number, appointments.consultation_status, patients.patient_id, patients.patient_name, patients.patient_phone_number
         FROM appointments INNER JOIN patients ON patients.patient_id = appointments.patient_id
         WHERE appointments.schedule_id = ? ORDER BY appointments.appointment_number',
        'i',
        [$schedule_id]
    );

    $rows = '';
    if (!$patients) {
        $rows = '<tr><td colspan="5" class="popup-table-empty">No patients have booked this session yet.</td></tr>';
    }
    foreach ($patients as $p) {
        $rows .= '<tr>
            <td>P-' . (int) $p['patient_id'] . '</td>
            <td style="font-weight:600;">' . hs($p['patient_name'], 25) . '</td>
            <td class="appo-num">' . (int) $p['appointment_number'] . '</td>
            <td>' . h(fmt_mobile($p['patient_phone_number'])) . '</td>
            <td>' . consultation_status_badge($p['consultation_status']) . '</td>
        </tr>';
    }

    return popup_open($closeHref, 'Session Details', 'lg') . '
                <dl class="detail-list detail-list-2">
                    ' . detail_row('Session Title', h($session['title'])) . '
                    ' . detail_row('Doctor', h($session['doctor_name'])) . '
                    ' . detail_row('Scheduled Date', h(fmt_date($session['schedule_date']))) . '
                    ' . detail_row('Scheduled Time', h(fmt_time($session['schedule_time']))) . '
                    ' . detail_row('Schedule Status', $session['is_active'] ? 'Active' : 'Inactive') . '
                </dl>
                <h3 class="popup-section-title">Registered patients <span>' . count($patients) . ' / ' . (int) $session['maximum_patients'] . '</span></h3>
                <table class="sub-table data-table popup-table" border="0">
                    <thead>
                        <tr>
                            <th class="table-headin">Patient ID</th>
                            <th class="table-headin">Patient Name</th>
                            <th class="table-headin">Appointment No.</th>
                            <th class="table-headin">Mobile Number</th>
                            <th class="table-headin">Status</th>
                        </tr>
                    </thead>
                    <tbody>' . $rows . '</tbody>
                </table>' . popup_close('<a href="' . h($closeHref) . '" class="btn btn-primary">OK</a>');
}
