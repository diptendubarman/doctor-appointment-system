<?php

/**
 * Database migrations.
 *
 *   php bin/migrate.php status        List applied and pending migrations
 *   php bin/migrate.php up            Apply all pending migrations, oldest first
 *   php bin/migrate.php new <name>    Create app/Database/Migrations/<timestamp>_<name>.sql
 *
 * The schema lives in app/Database/Migrations/, starting with the fresh initial PHP migration.
 * Every change goes in a new file there, and is recorded in schema_migrations once applied.
 * See app/Database/Migrations/README.md.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../app/Config/config.php';

const MIGRATIONS_DIR = APPPATH . 'Database/Migrations';
const MIGRATIONS_TABLE = 'schema_migrations';
const MIGRATION_FILE = '/^(\d{14})_([a-z0-9_]+)\.(sql|php)$/';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

exit(main(array_slice($argv, 1)));

function main(array $args): int
{
    $command = $args[0] ?? 'status';
    try {
        switch ($command) {
            case 'status':
                return cmd_status(connect());
            case 'up':
                return cmd_up(connect());
            case 'new':
                return cmd_new($args[1] ?? '');
            case 'help':
            case '--help':
            case '-h':
                echo usage();
                return 0;
        }
        fwrite(STDERR, "Unknown command: $command\n\n" . usage());
        return 2;
    } catch (Throwable $e) {
        fwrite(STDERR, 'Error: ' . $e->getMessage() . "\n");
        return 1;
    }
}

function usage(): string
{
    return "Usage:\n"
        . "  php bin/migrate.php status        List applied and pending migrations\n"
        . "  php bin/migrate.php up            Apply all pending migrations\n"
        . "  php bin/migrate.php new <name>    Create a new migration file\n";
}

/* ------------------------------------------------------------------ */
/* Commands                                                            */
/* ------------------------------------------------------------------ */

function cmd_status(mysqli $db): int
{
    $applied = applied_migrations($db);
    $files = migration_files();

    if (!$files && !$applied) {
        echo "No migrations yet. Create one with: php bin/migrate.php new <name>\n";
        return 0;
    }

    $pending = 0;
    foreach ($files as $version => $path) {
        if (isset($applied[$version])) {
            $changed = $applied[$version]['checksum'] !== checksum($path);
            printf("  [applied %s]  %s%s\n", $applied[$version]['applied_at'], basename($path), $changed ? '   ! changed since it was applied' : '');
        } else {
            $pending++;
            printf("  [pending]                       %s\n", basename($path));
        }
    }
    foreach (array_diff_key($applied, $files) as $version => $row) {
        printf("  [applied %s]  %s   ! file is missing\n", $row['applied_at'], $row['name']);
    }

    echo $pending ? "\n$pending pending. Run: php bin/migrate.php up\n" : "\nDatabase is up to date.\n";
    return 0;
}

function cmd_up(mysqli $db): int
{
    // One runner at a time (e.g. two containers starting together).
    if ((int) $db->query("SELECT GET_LOCK('appointto_migrations', 30)")->fetch_row()[0] !== 1) {
        throw new RuntimeException('Another migration run is in progress.');
    }

    try {
        $applied = applied_migrations($db);
        $pending = array_diff_key(migration_files(), $applied);

        foreach (array_intersect_key(migration_files(), $applied) as $version => $path) {
            if ($applied[$version]['checksum'] !== checksum($path)) {
                fwrite(STDERR, 'Warning: ' . basename($path) . " was changed after it was applied. Changes to an applied migration are not run; add a new migration instead.\n");
            }
        }

        if (!$pending) {
            echo "Database is up to date.\n";
            return 0;
        }

        foreach ($pending as $version => $path) {
            $name = basename($path);
            echo "Applying $name ... ";
            $start = microtime(true);
            try {
                run_migration($db, $path);
            } catch (Throwable $e) {
                echo "FAILED\n";
                throw new RuntimeException(
                    "$name: " . $e->getMessage() . "\n"
                        . 'Nothing after this migration was applied. MySQL cannot roll back table changes (CREATE/ALTER/DROP), '
                        . 'so statements before the failing one may already be in effect: check the database, fix the file, and run again.'
                );
            }
            $ms = (int) round((microtime(true) - $start) * 1000);

            // applied_at in the app's time (IST), not the database server's.
            $stmt = $db->prepare('INSERT INTO ' . MIGRATIONS_TABLE . ' (version, name, checksum, applied_at, execution_milliseconds) VALUES (?, ?, ?, ?, ?)');
            $checksum = checksum($path);
            $appliedAt = date('Y-m-d H:i:s');
            $stmt->bind_param('ssssi', $version, $name, $checksum, $appliedAt, $ms);
            $stmt->execute();
            echo "done ({$ms} ms)\n";
        }

        echo count($pending) . " migration(s) applied.\n";
        return 0;
    } finally {
        $db->query("DO RELEASE_LOCK('appointto_migrations')");
    }
}

function cmd_new(string $name): int
{
    $name = trim(preg_replace('/[^a-z0-9]+/', '_', strtolower($name)), '_');
    if ($name === '') {
        fwrite(STDERR, "Give the migration a name, e.g.: php bin/migrate.php new add_patient_notes\n");
        return 2;
    }

    $path = MIGRATIONS_DIR . '/' . date('YmdHis') . '_' . $name . '.sql';
    if (file_exists($path)) {
        fwrite(STDERR, 'Already exists: ' . basename($path) . "\n");
        return 1;
    }

    file_put_contents($path, "-- " . str_replace('_', ' ', ucfirst($name)) . "\n"
        . "-- Write the SQL for this change below. Statements end with ;\n"
        . "-- An applied migration is never run again: to change it later, add a new migration.\n\n");
    echo 'Created app/Database/Migrations/' . basename($path) . "\n";
    return 0;
}

/* ------------------------------------------------------------------ */
/* Helpers                                                             */
/* ------------------------------------------------------------------ */

/** Connects with the app's settings, waiting up to ~30 s for the database to start. */
function connect(): mysqli
{
    for ($attempt = 1;; $attempt++) {
        try {
            $db = new mysqli(DB_HOST, DB_USER, DB_PASSWORD, DB_NAME, DB_PORT);
            $db->set_charset('utf8mb4');
            ensure_table($db);
            return $db;
        } catch (mysqli_sql_exception $e) {
            if ($attempt >= 15) {
                throw new RuntimeException('Could not connect to the database: ' . $e->getMessage());
            }
            sleep(2);
        }
    }
}

function ensure_table(mysqli $db): void
{
    $db->query('CREATE TABLE IF NOT EXISTS ' . MIGRATIONS_TABLE . ' (
        version CHAR(14) NOT NULL,
        name VARCHAR(255) NOT NULL,
        checksum CHAR(64) NOT NULL,
        applied_at DATETIME NOT NULL COMMENT \'App time (IST), set by bin/migrate.php\',
        execution_milliseconds INT NOT NULL DEFAULT 0,
        PRIMARY KEY (version)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    // Upgrade the runner's own metadata before recording another migration.
    if ($db->query("SHOW COLUMNS FROM " . MIGRATIONS_TABLE . " LIKE 'execution_ms'")->num_rows > 0) {
        $db->query('ALTER TABLE ' . MIGRATIONS_TABLE . ' CHANGE COLUMN execution_ms execution_milliseconds INT NOT NULL DEFAULT 0');
    }
}

/** version => row, for every migration recorded as applied. */
function applied_migrations(mysqli $db): array
{
    $rows = [];
    foreach ($db->query('SELECT version, name, checksum, applied_at FROM ' . MIGRATIONS_TABLE . ' ORDER BY version')->fetch_all(MYSQLI_ASSOC) as $row) {
        $rows[$row['version']] = $row;
    }
    return $rows;
}

/** version => path, for every migration file, oldest first. */
function migration_files(): array
{
    $files = [];
    foreach (scandir(MIGRATIONS_DIR) ?: [] as $file) {
        if (!preg_match(MIGRATION_FILE, $file, $m)) {
            if (preg_match('/\.(sql|php)$/', $file)) {
                fwrite(STDERR, "Warning: skipping $file (expected a name like 20261218120000_add_patient_notes.sql)\n");
            }
            continue;
        }
        if (isset($files[$m[1]])) {
            throw new RuntimeException("Two migrations share the version {$m[1]}: " . basename($files[$m[1]]) . " and $file");
        }
        $files[$m[1]] = MIGRATIONS_DIR . '/' . $file;
    }
    ksort($files, SORT_STRING);
    return $files;
}

/** SHA-256 of the file, ignoring Windows/Unix line-ending differences. */
function checksum(string $path): string
{
    return hash('sha256', str_replace("\r\n", "\n", (string) file_get_contents($path)));
}

function run_migration(mysqli $db, string $path): void
{
    if (substr($path, -4) === '.php') {
        // A .php migration returns function (mysqli $db): void
        $migration = require $path;
        if (!is_callable($migration)) {
            throw new RuntimeException('A .php migration must return a function (mysqli $db): void');
        }
        $migration($db);
        return;
    }

    $sql = trim((string) file_get_contents($path));
    if ($sql === '' || preg_match('/^\s*(--[^\n]*\s*)*$/', $sql)) {
        return; // only comments
    }
    if (preg_match('/^\s*DELIMITER\b/mi', $sql)) {
        throw new RuntimeException('DELIMITER is a mysql-client command and does not work here; put triggers/procedures in a .php migration.');
    }

    $db->multi_query($sql);
    do {
        if ($result = $db->store_result()) {
            $result->free();
        }
    } while ($db->more_results() && $db->next_result()); // throws on the failing statement
}
