# AppointTo database migrations

The database has one fresh initial migration:

```text
20261219000000_create_initial_database.php
```

It creates the complete current schema for `web_users`, `admins`, `specialties`, `doctors`, `patients`, `schedules`, `appointments` and `payments`.

Run:

```bash
php bin/migrate.php up
php bin/migrate.php status
php bin/migrate.php new add_patient_notes
```

The migration runner records applied files in `schema_migrations`. Future changes must be added as new migration files; do not edit an applied migration.

Seed required data after migration:

```bash
php bin/seed.php init
```
