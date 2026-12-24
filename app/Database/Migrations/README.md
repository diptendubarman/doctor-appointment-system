# AppointTo database migrations

The initial migration creates the fresh schema, and later migrations update existing installations:

```text
20261219000000_create_initial_database.php
20261220000000_general_appointments_and_advance_tokens.sql
```

It creates the schema for `web_users`, `admins`, `specialties`, `doctors`, `patients`, `schedules`, `appointments` and `payments`. The later migration allows general appointments without a token number.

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
