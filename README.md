# DCMS — Dental Clinic Management System

A web application that runs the daily work of a dental clinic: online booking, scheduling, patient records, treatments, billing and stock.

## Features

**Public site and patients**
- Home page with services, dentists, opening hours and a booking request form
- Account creation, approved by the front desk before access to patient data
- Patient space: appointments, invoices, shared clinical notes and files

**Front desk**
- Review, approve or reject booking requests
- Calendar and daily schedule with check-in, no-show and cancellation
- Invoices built from unbilled treatments, partial payments, voiding

**Dentists**
- Current-patient workspace and visit panel
- Tooth chart, clinical notes, prescriptions, treatment plans
- Patient files (JPG, PNG, PDF, up to 10 MB)

**Administration**
- Users, dentists, specialties, working hours and time off
- Inventory items, stock movements and stock log
- Role-based dashboards and in-app notifications

## Roles

| Role | Main access |
|---|---|
| Admin | Users, dentists, hours, front desk, medical data, stock |
| Receptionist | Booking requests, account requests, appointments, billing, stock |
| Dentist | Own schedule, patients, medical data, stock |
| Patient | Own appointments, bills, shared notes and files |

## Tech stack

- PHP 8.4, Laravel 12, Livewire 4 (single-file components)
- Blade, Alpine.js 3, Tailwind CSS 4, Vite 7
- FullCalendar, ApexCharts, Flatpickr
- Laravel Reverb and Echo for real-time features
- SQLite by default, MySQL supported

## Installation

Requirements: PHP 8.4+, Composer, Node.js 22.

```bash
git clone https://github.com/YounesDeghima/DCMS.git
cd DCMS
composer install
npm install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
```

Add these to `.env` (they are not all in `.env.example`):

```env
APP_NAME=DCMS

# First administrator (ADMIN_PASSWORD is required by the seeder)
ADMIN_EMAIL=admin@example.com
ADMIN_PASSWORD=choose-a-strong-password

# Emails are written to the log during development
MAIL_MAILER=log

# Real time (any random values work locally)
BROADCAST_CONNECTION=reverb
REVERB_APP_ID=local
REVERB_APP_KEY=local-key
REVERB_APP_SECRET=local-secret
REVERB_HOST=localhost
REVERB_PORT=8080
REVERB_SCHEME=http
VITE_REVERB_APP_KEY="${REVERB_APP_KEY}"
VITE_REVERB_HOST="${REVERB_HOST}"
VITE_REVERB_PORT="${REVERB_PORT}"
VITE_REVERB_SCHEME="${REVERB_SCHEME}"
```

Then:

```bash
php artisan migrate --seed
php artisan storage:link
```

Run in three terminals:

```bash
php artisan serve
npm run dev
php artisan reverb:start
```

Open http://localhost:8000.

## Demo data

When `APP_ENV` is `local` or `testing`, seeding creates demo dentists, patients, services and appointments. All demo accounts use the password `password`.

| Account | Email |
|---|---|
| Receptionists | `reception1@clinic.test`, `reception2@clinic.test` |
| Dentists | `dentist1@clinic.test` to `dentist5@clinic.test` |

Never use demo data or demo passwords in production.

## Configuration

Clinic settings are in `config/clinic.php`: currency (DA), specialties, open days, how far ahead patients can book, and time-slot steps.

## Project structure

```
app/Models                    Data models
app/Services                  Billing and Schedule business rules
app/Observers                 Notification triggers
resources/views/components/post   Livewire components
resources/views/pages         Pages
routes/web.php, clinic.php    Routes and role restrictions
database/                     Migrations and seeders
```

## Known limitations

- Automated tests are still the Laravel examples only.
- `nixpacks.toml` uses PHP 8.3 while `composer.json` requires 8.4.
- Template demo pages (`/ecommerce`, `/form-elements`, charts, UI elements) are still publicly reachable.
- The code uses an `assistant` role that the `users` migration does not list.

## Authors

[YounesDeghima](https://github.com/YounesDeghima) and [Maiga-pro](https://github.com/Maiga-pro).

## Credits and license

The interface is based on [TailAdmin Laravel](https://github.com/TailAdmin/tailadmin-laravel), released under the MIT License. See `LICENSE`.
