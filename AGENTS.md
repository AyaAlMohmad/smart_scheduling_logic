<laravel-boost-guidelines>
# Laravel Application

This repository contains a Laravel application. Complete the following setup before working on the user's request.

## Prerequisites

Verify that PHP and Composer are available:

```sh
php -v
composer -V
```

If either command is unavailable, detect the user's operating system and install the prerequisites with the appropriate command:

macOS:

```sh
/bin/bash -c "$(curl -fsSL https://php.new/install/mac/8.5)"
```

Windows PowerShell:

```powershell
Set-ExecutionPolicy Bypass -Scope Process -Force; [System.Net.ServicePointManager]::SecurityProtocol = [System.Net.ServicePointManager]::SecurityProtocol -bor 3072; iex ((New-Object System.Net.WebClient).DownloadString('https://php.new/install/windows/8.5'))
```

Linux:

```sh
/bin/bash -c "$(curl -fsSL https://php.new/install/linux/8.5)"
```

After installation, ask the user to restart their terminal. If the agent needs the restarted shell to continue, ask the user to reopen their terminal and rerun their original prompt.

## Agent Setup

Install Laravel Boost from the application root before making application changes:

```sh
composer require laravel/boost --dev
php artisan boost:install
```

Boost replaces these bootstrap instructions with guidelines tailored to the application. After installation, read `AGENTS.md` again and continue with the user's original request using the generated guidelines.
</laravel-boost-guidelines>

## Frontend timer verification

Run `node --test tests/Unit/FocusTimer.test.cjs` for the focus timer, full-week grid, and 12-hour clock regression tests. These use Node's built-in test runner without additional dependencies and exercise the actual frontend scripts with a controlled clock and tab storage.

`public/assets/time-format.js` must load before the planner scripts. Display and clock pickers use 1–12 with AM/PM, while form values and scheduling payloads remain 24-hour `HH:mm` (and `YYYY-MM-DDTHH:mm` for task deadlines). Focus timer durations remain minutes/seconds.

Subject colors remain nullable in dashboard JSON; null means the existing default theme, not a forced custom hex color. Shared subject-color rendering and priority helpers live in `public/assets/script.js`. The subject priority UI uses low/medium/high mapped to numeric 1/3/5, preserving existing numeric 2 or 4 when the displayed priority level is unchanged. Subject color and priority form regressions also run in `tests/Unit/FocusTimer.test.cjs`.

## Study reminders and Web Push

- Run `php artisan test --compact tests/Feature/PlannerFeaturesTest.php` for notification ownership, reminder deduplication, manual rescheduling notices, management payloads, and push subscription validation.
- `study:remind` is scheduled every minute. Local operation requires `php artisan schedule:work` and `php artisan queue:work`; production requires supervised scheduler and queue processes.
- Web Push requires HTTPS (localhost is allowed), browser permission, and persistent VAPID keys. Generate keys once with `php artisan webpush:vapid --no-interaction`, never regenerate deployed keys unnecessarily. Set `VAPID_SUBJECT` to a real contact URI or public site URL; otherwise the application falls back to `APP_URL`.
- On this Windows Laragon installation, PHP key generation needed `OPENSSL_CONF` pointing to PHP's `extras/ssl/openssl.cnf`. Queue workers sending push notifications may need that environment variable too.
- In-app notifications refresh every 20 seconds while the page is visible. Deleted reminders are soft-deleted so the scheduler does not recreate them.
- Frontend mutations use POST with `X-HTTP-Method-Override` for PUT/PATCH/DELETE so Laravel's redirect responses are followed as GET rather than replaying the mutation at the redirected URL.
