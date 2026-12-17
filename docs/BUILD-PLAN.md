# LN HR System: build plan

For the owner to review before any code is written. Plain words. Items marked **(confirm)** are my suggestions.

## 1. What we are building

The real version of the clickable mockup (`docs/mockup/LN-HR-mockup.html`) for LN Worldwide Resources: 51 people, 9 departments. The rules and flows are in `docs/FLOW.md`. The database tables are in `docs/DB-SCHEMA.md`.

Not in version 1: the link to the PM system (built only when asked), performance reviews, overtime and loans.

## 2. Stack (same as the PM system so the two can be linked later)

| Part | Choice |
|---|---|
| Language and framework | PHP 8.3, Laravel (same major version as the PM project) |
| Screens | Blade and Livewire (Flux if needed later), written in the mockup's compact style (plain CSS copied from the mockup, sized like the PM system at about 80%, no front-end build step) |
| Login | Laravel's built-in session login with e-mail and password (Step 0). Fortify is added later for two-factor, as in the PM system |
| Database | SQLite for development, MySQL for the server **(confirm that the PM server uses MySQL)** |
| Files | Local storage for development, a private disk for the server (resumes, MCs, receipts, payslips, documents) |
| PDF | One PDF library for payslips and forms (the mockup uses a hand-made writer; the real app should use a library) |
| Tests | PHPUnit feature tests for every rule in `FLOW.md`, plus browser checks for the main screens |

## 3. Roles and who sees what

Roles come from a person's position, not from a separate setting, so a promotion changes access straight away.

| Role | Rule |
|---|---|
| CEO | Sees everything |
| GM | Sees everything except the CEO's salary and pay line |
| HR | Sees everyone, runs recruitment records, onboarding, attendance corrections, payroll, claims checking, documents |
| Head of Dept | Sees and decides for their own department only |
| Staff, Intern | Own records only |

Every rule is written once, as a Laravel Policy, and used by both the screens and the tests. No screen decides access by itself.

## 4. The audit history (built first, used by everything)

One table, **append-only**: rows are only ever inserted. The application has no code path that edits or deletes a row, and the database user used by the app has no UPDATE or DELETE permission on this table (MySQL). Each row records who did it, what, to whom, when, and the old and new values.

## 5. Build steps

I send you a working version after each step. You check it and tell me what to change before I start the next.

| Step | Contents | Done when |
|---|---|---|
| **0. Foundation** | Laravel project, Fortify login, demo accounts for every position, sidebar and top bar in the mockup style, audit history, permission policies, CI that runs the tests | You can log in as each position and see the right menu; the audit page works |
| **1. People** | Departments, positions, People list with search, filters and sort arrows, profile page, org chart, bulk editor, CSV export, work and personal e-mail, IC or passport | The People pages match the mockup |
| **2. Recruitment and onboarding** | Openings and approval, candidates (full page form with the format checks), interviews and scorecards, hire decision, onboarding checklist, employee information form, probation, intern and promotion rules, exits | A candidate can be hired and onboarded end to end |
| **3. Time** | Leave (types, half days, calendar, bulk approve, MC check), public holidays, birthday leave and gift, attendance with check-in on login and flexible hours | Leave and attendance rules pass their tests. **Done (3a leave, 3b attendance).** |
| **4. Money** | **4a Claims and medical benefits (done). 4b payroll (done):** payroll with EPF, SOCSO, EIS, PCB estimate, payslip PDFs, bank file | A full pay run can be prepared, approved and paid, and the payslips download |
| **5. Finish** | Approvals inbox, documents and templates, dashboard, notifications, light and dark theme | The mockup and the real app match page by page. **Done:** approvals inbox with bulk decisions, notification bell, dashboard, documents and templates (with the blank form), login invites and password reset, light and dark theme. |

## 6. Deliberate choices

- **No "Add employee" button.** Every person arrives through Candidate, then Hire, then Employee, so the audit trail always shows who decided.
- **Money is stored as whole sen** (integers), never as floating point numbers.
- **Dates:** Malaysian public holidays and weekends are skipped for leave and payroll; a day of pay is salary divided by 26.
- **Payroll rates are settings**, editable by HR, and every change is logged. The demo rates must be checked by an accountant against the official EPF, PERKESO and LHDN tables before any real use.
- **Passports:** supported for candidates and employees; statutory numbers for foreign staff need a decision before payroll goes live **(confirm)**.

## 7. Open questions

1. Which promotions need a probation period? (There is no Senior 3.)
2. ~~Default probation length~~ Settled: 3 months; the Head of Department can extend or end early.
3. The "staff fill in their own form online and sign" feature (after Step 2). Needs four answers: private e-mail link or account, type-and-tick or draw signature, HR check first, draft saving.
4. The PM server database (MySQL?) and where the HR system will be hosted.
