# 🦷 DCMS: Dental Clinic Management System

![PHP](https://img.shields.io/badge/PHP-8.4-777BB4?logo=php&logoColor=white)
![Laravel](https://img.shields.io/badge/Laravel-12-FF2D20?logo=laravel&logoColor=white)
![Livewire](https://img.shields.io/badge/Livewire-4-FB70A9?logo=livewire&logoColor=white)
![Tailwind CSS](https://img.shields.io/badge/Tailwind_CSS-4-06B6D4?logo=tailwindcss&logoColor=white)

A web application that runs the daily work of a dental clinic, from online booking to patient records, billing and stock.

[Features](#features) · [Quick start](#quick-start) · [Running the app](#running-the-app) · [Demo accounts](#demo-accounts) · [Configuration](#configuration)

## Features

**Public site and patients**
- Home page with services, dentists, opening hours and a booking request form
- Sign-up with front desk approval before access to patient data
- Patient space with appointments, invoices, shared clinical notes and files

**Front desk**
- Approve or reject booking and account requests
- Calendar and daily schedule with check-in, no-show and cancellation
- Invoices built from unbilled treatments, with partial payments and voiding

**Dentists**
- Current-patient workspace and visit panel
- Tooth chart, clinical notes, prescriptions and treatment plans
- Patient files (JPG, PNG, PDF, up to 10 MB)

**Administration**
- Users, dentists, specialties, working hours and time off
- Inventory items, stock movements and stock log
- Role-based dashboards, in-app notifications and online presence

## Roles

| Role | Main access |
|---|---|
| Admin | Users, dentists, working hours, front desk, medical data, stock |
| Receptionist | Booking and account requests, appointments, billing, stock |
| Dentist | Own schedule, patients, medical data, stock |
| Patient | Own appointments, bills, shared notes and files |

## Tech stack

| Layer | Tools |
|---|---|
| Backend | PHP 8.4, Laravel 12, Livewire 4 |
| Frontend | Blade, Alpine.js 3, Tailwind CSS 4, Vite 7 |
| UI libraries | FullCalendar, ApexCharts, Flatpickr |
| Real time | Laravel Reverb and Echo |
| Database | SQLite or MySQL |

## Quick start

### Requirements

- PHP 8.4+
- Composer
- Node.js 22
- MySQL (through XAMPP or Laragon), or SQLite

### 1. Install

```bash
git clone https://github.com/YounesDeghima/DCMS.git
cd DCMS
composer install
npm install
cp .env.example .env
php artisan key:generate
```

On Windows Command Prompt, use `copy` instead of `cp`.

### 2. Configure `.env`

Edit these values, adding any that are missing:

```env
APP_NAME=DCMS
APP_URL=http://127.0.0.1:8000

# Database: create an empty database named DCMS first
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=DCMS
DB_USERNAME=root
DB_PASSWORD=

# First administrator account
ADMIN_EMAIL=admin@example.com
ADMIN_PASSWORD=choose-a-strong-password

# Emails are written to the log during development
MAIL_MAILER=log

# Real time (any values work locally)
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

**Prefer SQLite?** Keep `DB_CONNECTION=sqlite`, remove the other `DB_` lines and create an empty `database/database.sqlite` file.

**Want real emails?** Set `MAIL_MAILER=smtp` with your provider's host, port and credentials. Gmail requires an app password.

> ⚠️ Never commit your `.env` file.

### 3. Set up the database

```bash
php artisan migrate --seed
php artisan storage:link
```

## Running the app

Start your database server, then run each command in its own terminal:

```bash
php artisan serve          # web server
npm run dev                # Vite (assets)
php artisan reverb:start   # real-time server
```

Open <http://127.0.0.1:8000>.

### One-click start (Windows)

With XAMPP or Laragon installed, run:

```bat
.\serve.bat
```

It starts Apache, MySQL and the three commands above. Press **Enter** to stop everything. If your stack is not in `C:\xampp` or `C:\laragon`, edit the paths at the top of the script.

## Demo accounts

When `APP_ENV` is `local` or `testing`, seeding also creates demo dentists, patients, services and appointments.

| Account | Email | Password |
|---|---|---|
| Admin | your `ADMIN_EMAIL` | your `ADMIN_PASSWORD` |
| Receptionists | `reception1@clinic.test`, `reception2@clinic.test` | `password` |
| Dentists | `dentist1@clinic.test` to `dentist5@clinic.test` | `password` |

Never use demo data or demo passwords in production.

## Configuration

Clinic settings live in `config/clinic.php`: name, address, phone, currency (DA), specialties, open days, booking window and time-slot length.

## Project structure

```
app/Models                        Data models
app/Services                      Billing and scheduling rules
app/Observers                     Notification triggers
resources/views/components/post   Livewire components
resources/views/pages             Pages
routes/web.php, clinic.php        Routes and role restrictions
database/                         Migrations and seeders
```

## Known limitations

- Automated tests are still the Laravel examples.
- `nixpacks.toml` uses PHP 8.3 while `composer.json` requires 8.4.
- Template demo pages (`/ecommerce`, `/form-elements`, charts, UI elements) are publicly reachable.
- The code refers to an `assistant` role that the `users` table does not define.

## Authors

[YounesDeghima](https://github.com/YounesDeghima) and [Maiga-pro](https://github.com/Maiga-pro)

## Credits and license

The interface is based on [TailAdmin Laravel](https://github.com/TailAdmin/tailadmin-laravel), released under the MIT License. See [`LICENSE`](LICENSE).
