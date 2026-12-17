# LN HR System

HR system for LN Worldwide Resources (51 people, 9 departments). Laravel 13, Livewire 4, PHP 8.3.

**Status: Steps 0, 1 and 2 done.** Login and demo accounts, the audit history, People (list, profile, edit, org chart, bulk edit, CSV), Recruitment (openings, candidates, interviews, hire decision), Onboarding and Exit checklists, the employee information form, and Probation, intern and promotion rules (including Head to GM). Next: Step 3, leave and attendance. See `docs/BUILD-PLAN.md` for the next steps. The clickable mockup of the finished system is in `docs/mockup/LN-HR-mockup.html` (open it in a browser).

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

## First-time setup notes

- Run `php artisan db:seed --class=TemplateSeeder` once to add the three starting templates (Employee Information Form, Offer Letter, Employee NDA). It is safe to run again.
- New people get a login when HR presses **Invite To Sign In** on their profile (they need a work e-mail first). They receive a link to choose their own password; HR never sees it. Set `MAIL_*` in `.env` for real e-mail (the default only writes the message to `storage/logs`).
- Turn `HR_DEMO` off before real use.
