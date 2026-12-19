<?php

/** Seed required initial data or linked demo data. */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../app/Config/config.php';
require_once APPPATH . 'Database/Seeders/InitSeeder.php';
require_once APPPATH . 'Database/Seeders/DemoDataSeeder.php';

function seed_usage(): string
{
    return "Usage:\n"
        . "  php bin/seed.php init\n"
        . "  php bin/seed.php demo [options]\n\n"
        . "init: specialties plus one admin, doctor and patient (password 123)\n"
        . "demo: linked fictional doctors, patients, sessions and appointments\n\n"
        . "Demo options:\n"
        . "  --doctors=N                   Doctors to create (default 10, max 100)\n"
        . "  --patients=N                  Patients to create (default 50, max 1000)\n"
        . "  --sessions-per-doctor=N       Upcoming sessions per doctor (default 3, max 30)\n"
        . "  --appointments-per-session=N Bookings per session (default 5, max 50; 0 allowed)\n"
        . "  --help                        Show this help\n\n"
        . "Run php bin/migrate.php up first. Uses the app's database settings.\n";
}

function demo_options(array $args): array
{
    $options = ['doctors' => 10, 'patients' => 50, 'sessions-per-doctor' => 3, 'appointments-per-session' => 5];
    $limits = ['doctors' => 100, 'patients' => 1000, 'sessions-per-doctor' => 30, 'appointments-per-session' => 50];
    foreach ($args as $arg) {
        if (!preg_match('/^--([a-z-]+)=(0|[1-9][0-9]*)$/', $arg, $match) || !isset($options[$match[1]])) {
            throw new InvalidArgumentException("Unknown or invalid option: $arg. Use --help.");
        }
        $key = $match[1];
        $value = (int) $match[2];
        $min = $key === 'appointments-per-session' ? 0 : 1;
        if ($value < $min || $value > $limits[$key]) {
            throw new InvalidArgumentException("--$key must be between $min and {$limits[$key]}.");
        }
        $options[$key] = $value;
    }
    if ($options['appointments-per-session'] > $options['patients']) {
        throw new InvalidArgumentException('Appointments per session cannot exceed the number of patients.');
    }
    return $options;
}

try {
    $args = array_slice($argv, 1);
    $command = $args[0] ?? 'demo';
    if (in_array($command, ['--help', '-h'], true)) {
        echo seed_usage();
        exit(0);
    }
    if (!in_array($command, ['init', 'demo'], true)) {
        throw new InvalidArgumentException("Unknown seeder: $command. Use --help.");
    }

    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    $db = new mysqli(DB_HOST, DB_USER, DB_PASSWORD, DB_NAME, DB_PORT);
    $db->set_charset('utf8mb4');

    if ($command === 'init') {
        if (count($args) !== 1) {
            throw new InvalidArgumentException('The init seeder takes no options.');
        }
        (new InitSeeder())->insert($db);
        echo "Seeded specialties and one admin, doctor and patient account.\n";
        echo "Password for initial accounts: 123\n";
    } else {
        $options = demo_options(array_slice($args, 1));
        $seeder = new DemoDataSeeder();
        $data = $seeder->generate($options);
        $seeder->insert($db, $data);
        printf("Created %d doctors, %d patients, %d schedules and %d appointments.\n",
            count($data['doctors']), count($data['patients']), count($data['schedules']), count($data['appointments']));
        echo "Doctor login: {$data['doctors'][0]['email']}\n";
        echo "Patient login: {$data['patients'][0]['email']}\n";
        echo "Password for all demo accounts: DemoPass123!\n";
    }
    $db->close();
} catch (Throwable $e) {
    fwrite(STDERR, 'Seeding failed: ' . $e->getMessage() . "\n");
    exit(1);
}
