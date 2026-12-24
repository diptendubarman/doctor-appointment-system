# AppointTo - Doctor Appointment System

AppointTo is a PHP, MySQL/MariaDB, HTML and CSS application for online doctor appointments in India. It supports administrator, doctor and patient roles.

## Features

- Administrators add doctors, specialties, sessions and manage appointments.
- Doctors view their patients, sessions and consultations.
- Patients create accounts, search doctors and book sessions.
- New bookings are general appointments by default. The clinic issues a numbered token after an administrator confirms the full consultation fee was paid in advance.
- Indian mobile numbers, Aadhaar validation, IST dates and INR consultation fees.
- Consultation completion and admin payment collection.
- CSRF protection, prepared statements and role-based access.

## Project name and repository

- Project: **AppointTo**
- Repository: [`doctor-appointment-system`](https://github.com/diptendubarman/doctor-appointment-system)

## Quick start

### Docker

```bash
git clone https://github.com/diptendubarman/doctor-appointment-system.git
cd doctor-appointment-system
docker compose up -d --build
```

The app container applies pending migrations and runs the init seeder automatically. Open http://localhost:8080.

### XAMPP / WAMP

1. Create a database named `appointto`.
2. Copy `.env.example` to `.env` and set database values.
3. Run:

```bash
php bin/migrate.php up
php bin/seed.php init
```

4. Open the project through Apache or point the virtual host document root at `public/`.

Requirements: PHP 7.4+ (PHP 8.x recommended), `mysqli`, MySQL 5.7+ or MariaDB 10.3+.

## Initial accounts

The init seeder creates specialties and one account for each role:

| Role | Email | Password |
| --- | --- | --- |
| Administrator | `admin@appointto.com` | `123` |
| Doctor | `doctor@appointto.com` | `123` |
| Patient | `patient@appointto.com` | `123` |

Change these passwords before production use.

## Database and seeders

The initial schema and follow-up database changes are stored in `app/Database/Migrations/`. The advance-token change is in:

```text
20261220000000_general_appointments_and_advance_tokens.sql
```

There are two PHP seeders:

```text
app/Database/Seeders/InitSeeder.php
app/Database/Seeders/DemoDataSeeder.php
```

Commands:

```bash
php bin/migrate.php up
php bin/seed.php init
php bin/seed.php demo
php bin/seed.php demo --doctors=5 --patients=20 --sessions-per-doctor=7 --appointments-per-session=4
```

`init` is idempotent and seeds 46 specialties plus one admin, doctor and patient. `demo` inserts linked fictional doctors, patients, sessions and appointments; all demo account passwords are `DemoPass123!`.

## Tests

```bash
php tests/fake_data_seeder_test.php
php tests/database_test.php
```

`database_test.php` requires a MySQL/MariaDB development server with database creation privileges. It creates and removes a random test database.

## Screenshots

All updated screenshots are included below.

| | | |
| --- | --- | --- |
| ![Screenshot 1](screenshots/Screenshot%20(1).png) | ![Screenshot 2](screenshots/Screenshot%20(2).png) | ![Screenshot 3](screenshots/Screenshot%20(3).png) |
| ![Screenshot 4](screenshots/Screenshot%20(4).png) | ![Screenshot 5](screenshots/Screenshot%20(5).png) | ![Screenshot 6](screenshots/Screenshot%20(6).png) |
| ![Screenshot 7](screenshots/Screenshot%20(7).png) | ![Screenshot 8](screenshots/Screenshot%20(8).png) | ![Screenshot 9](screenshots/Screenshot%20(9).png) |
| ![Screenshot 10](screenshots/Screenshot%20(10).png) | ![Screenshot 11](screenshots/Screenshot%20(11).png) | ![Screenshot 12](screenshots/Screenshot%20(12).png) |
| ![Screenshot 13](screenshots/Screenshot%20(13).png) | ![Screenshot 14](screenshots/Screenshot%20(14).png) | ![Screenshot 15](screenshots/Screenshot%20(15).png) |
| ![Screenshot 16](screenshots/Screenshot%20(16).png) | ![Screenshot 17](screenshots/Screenshot%20(17).png) | ![Screenshot 18](screenshots/Screenshot%20(18).png) |
| ![Screenshot 19](screenshots/Screenshot%20(19).png) | ![Screenshot 20](screenshots/Screenshot%20(20).png) | ![Screenshot 21](screenshots/Screenshot%20(21).png) |
| ![Screenshot 22](screenshots/Screenshot%20(22).png) | ![Screenshot 23](screenshots/Screenshot%20(23).png) | ![Screenshot 24](screenshots/Screenshot%20(24).png) |
| ![Screenshot 25](screenshots/Screenshot%20(25).png) | ![Screenshot 26](screenshots/Screenshot%20(26).png) | ![Screenshot 27](screenshots/Screenshot%20(27).png) |
| ![Screenshot 28](screenshots/Screenshot%20(28).png) | ![Screenshot 29](screenshots/Screenshot%20(29).png) | ![Screenshot 30](screenshots/Screenshot%20(30).png) |
| ![Screenshot 31](screenshots/Screenshot%20(31).png) | ![Screenshot 32](screenshots/Screenshot%20(32).png) | ![Screenshot 33](screenshots/Screenshot%20(33).png) |
| ![Screenshot 34](screenshots/Screenshot%20(34).png) | ![Screenshot 35](screenshots/Screenshot%20(35).png) | ![Screenshot 36](screenshots/Screenshot%20(36).png) |
| ![Screenshot 37](screenshots/Screenshot%20(37).png) | ![Screenshot 38](screenshots/Screenshot%20(38).png) | ![Screenshot 39](screenshots/Screenshot%20(39).png) |
| ![Screenshot 40](screenshots/Screenshot%20(40).png) | ![Screenshot 41](screenshots/Screenshot%20(41).png) | ![Screenshot 42](screenshots/Screenshot%20(42).png) |

## Project structure

| Path | Purpose |
| --- | --- |
| `public/` | Web root |
| `app/` | Configuration, helpers, views and database code |
| `app/Database/Migrations/` | Database schema migrations |
| `app/Database/Seeders/` | Init and demo PHP seeders |
| `bin/migrate.php` | Migration runner |
| `bin/seed.php` | Seeder CLI |
| `deploy/` | Production server configurations |
| `docker-compose.yml` | Docker services |

## Author

**Diptendu Barman** - https://github.com/diptendubarman
