# LN HR System

HR system for LN Worldwide Resources (51 people, 9 departments). Laravel 13, Livewire 4, PHP 8.3.

**Status: Steps 0, 1 and 2a done.** Login and demo accounts, the audit history, People (list, profile, edit, org chart, bulk edit, CSV), and Recruitment: openings with approval, candidates, interviews and scorecards, the hire decision, and the onboarding checklist. Next: the employee information form, probation and promotion rules, and exits (2b). See `docs/BUILD-PLAN.md` for the next steps. The clickable mockup of the finished system is in `docs/mockup/LN-HR-mockup.html` (open it in a browser).

## Run it

```sh
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
php artisan serve
```

Open http://127.0.0.1:8000. With `HR_DEMO=true` (the default in `.env.example`) the login page shows an account picker; every demo person has the password `password`. **Set `HR_DEMO=false` before any real use.**

## Test it

```sh
php artisan test
```

## Documents

| File | What it is |
|---|---|
| `docs/BUILD-PLAN.md` | Stack, roles, audit rule and the build steps |
| `docs/DB-SCHEMA.md` | Database tables |
| `docs/FLOW.md` | The rules and flows, in plain words |
| `docs/mockup/` | The clickable mockup |

## Where things are

| Path | What |
|---|---|
| `app/Models/Employee.php` | The person, and the who-sees-what rules (`seesAll`, `canSeeSensitive`) |
| `app/Models/AuditLog.php`, `app/Support/Audit.php` | The audit history. Write to it with `Audit::record(...)`. Entries cannot be edited or deleted |
| `database/seeders/data/employees.json` | The demo company (from the mockup) |
| `public/css/hr.css`, `public/js/hr.js` | Styles and small browser helpers (theme, sidebar, sort arrows on every table) |
| `config/hr.php` | Demo switch and the sidebar menu |
