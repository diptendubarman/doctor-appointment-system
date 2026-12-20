# AppointTo database migrations

- `20261219000000_create_initial_database.php` creates the base schema.
- `20261220000000_add_recurring_schedules.sql` adds daily and weekly series and session deactivation. Existing sessions keep their bookings and start as active one-time sessions.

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
