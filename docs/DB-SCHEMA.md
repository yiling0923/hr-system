# LN HR System: database tables (draft)

Taken from the data the mockup uses (people, candidates, jobs, interviews, leave, claims, holidays, documents, audit, pay runs, onboarding, attendance). For the owner to review. Changes after this go through Laravel migrations.

**Conventions**
- Primary keys are big integers, plus a readable code where people see one (`LN-011`, `CAN-004`, `LV-007`, `CLM-003`).
- **Money is stored as whole sen** (RM 3,500.00 = 350000), column names end in `_sen`.
- Status columns are strings; the allowed values are checked in PHP and listed below.
- `created_at` and `updated_at` exist on every table except `audit_logs` (append-only, `created_at` only).
- Personal data (IC or passport, bank account, tax and EPF numbers) is encrypted at rest.
- Arrow `→` means a foreign key.

## 1. People and structure

| Table | Main columns | Notes |
|---|---|---|
| `users` | id, employee_id → employees (unique), email, password, two_factor fields | Login only. One per employee. |
| `departments` | id, code, name, head_employee_id → employees (nullable) | The 9 departments, including Executive. |
| `teams` | id, department_id → departments, name | e.g. Team 1, Team 2, Full Stack. |
| `employees` | id, code (`LN-001`), name, department_id, team_id (nullable), level, status, manager_id → employees, is_hr (bool), work_email (nullable), personal_email, phone, id_type (`ic` / `passport`), id_number (encrypted, unique), nationality, date_of_birth, salary_sen, joined_on, last_working_day, probation_months, period_start, period_end, intern_months, prev_status, form_done (bool) | `level`: CEO, GM, Head of Dept, Senior 2, Senior 1, Junior 2, Junior 1, Intern. `status`: Active, Intern, Probation, Promotion probation, Exiting, Exited. |
| `employee_details` | employee_id (unique) → employees, address, marital_status, spouse_works, children, epf_no, epf_pending, tax_no, tax_pending, socso_no, bank, bank_account, emergency_name, emergency_relation, emergency_phone, work_status, eligibility fields, desired_pay_sen, available_on | The Employee Information Form sections I, II, VII, VIII. Kept apart so access can be limited to HR, GM and CEO. |
| `employee_education` | id, employee_id, kind (highest, secondary, college, other), school, place, from_year, to_year, graduated, qualification | Form section III. |
| `employee_previous_jobs` | id, employee_id, sort (1 to 3), employer, title, email, phone, address, start_pay_sen, end_pay_sen, from_on, to_on, duties, reason_left | Form section IV. |
| `employee_references` | id, employee_id, sort (1 to 3), name, relationship, company, title, email, phone | Form section V. |
| `employee_history` | id, employee_id, kind (hire, confirm, extend, promote, demote, transfer, exit), from_value, to_value, effective_on, decided_by → employees, note | Drives the profile timeline and promotion rollback. |
| `probation_extensions` | id, employee_id, extended_on, from_on, to_on, months, decided_by | |

## 2. Recruitment and onboarding

| Table | Main columns | Notes |
|---|---|---|
| `job_openings` | id, code (`JOB-001`), title, department_id, level, headcount, manager_id, status, requested_by, decided_by, decided_at, decision_note | `status`: Pending approval, Open, Filled, Closed. Candidates can only be added to Open ones. |
| `candidates` | id, code (`CAN-004`), job_opening_id, name, email (unique), phone, id_type, id_number (encrypted, unique), nationality, source, expected_salary_sen, notice_period, resume_path, stage, applied_on, reject_reason | `stage`: Applied, Interview 1, Interview 2, Hire decision, Hired, Rejected. |
| `interviews` | id, code, candidate_id, round (1 or 2), starts_at, mode, link, place, result (Passed, Rejected), result_by, result_at, booked_by | |
| `interview_interviewers` | interview_id, employee_id | Who must attend and score. |
| `interview_scorecards` | id, interview_id, employee_id, score, recommendation, comment | |
| `hire_decisions` | id, candidate_id (unique), kind (Probation, Intern), intern_months, start_on, salary_sen, team, decided_by → employees, employee_id → employees | The hire decision. Saving it creates the employee. There is no separate offer stage and no extra approval. |
| `onboardings` | id, employee_id, status (Open, Completed), completed_at | Created by the hire. |
| `onboarding_tasks` | id, onboarding_id, sort, title, done_at, done_by | Seven tasks, including the form sent and signed. |
| `exits` | id, employee_id, kind (Resignation, End of internship, Other), last_working_day, status, started_by | |
| `exit_tasks` | id, exit_id, sort, title, done_at, done_by | |

## 3. Time

| Table | Main columns | Notes |
|---|---|---|
| `public_holidays` | id, date (unique), name | Managed by HR, GM, CEO. |
| `leave_requests` | id, code (`LV-007`), employee_id, type, from_on, to_on, days (decimal), half (AM, PM, null), reason, status, decided_by, decided_at, auto_recorded (bool), acknowledged_by, mc_path, mc_panel_clinic (bool), mc_bears_name (bool), mc_status (Pending check, Verified, Not acceptable) | `type`: Annual, Sick, Unpaid, Other, Birthday. `status`: Pending, Approved, Rejected, Cancelled. |
| `birthday_gifts` | id, employee_id, year, given_on, given_by, note | One per person per year; RM100, outside payroll. |
| `settings` | key, value | HR-editable values (benefit limits, claim window; payroll rates in 4b). Changes are audited. |
| `claims` | id, code, employee_id, type, amount_sen, receipt_on, description, receipt_path, status, manager_by/at, checked_by/at, approved_sen, original_received, paid_by/at, payment_ref, reject fields | Pending Manager → Pending HR Check → Awaiting Payment → Paid (or Rejected, Withdrawn). Receipts on the private disk. |
| `panel_visits` | id, employee_id, visit_on, clinic, kind, bill_sen, company_pays_sen, employee_pays_sen, letter_path, voided, void_reason | Recorded by HR from the clinic statement; the yearly panel limit is tracked from these. |
| `pay_runs` | id, month (unique), status (Draft, Pending Approval, Approved, Paid), prepared_by, submitted_at, approved_by/at, sent_back_note, paid_by/at, payment_note | One run a month. Locked once Paid. |
| `pay_lines` | id, pay_run_id, employee_id, salary, days paid, basic, unpaid/absent/short amounts, allowance, bonus, other deduction, gross, EPF/SOCSO/EIS (employee and employer), PCB, net | All whole sen. One line per person per run; the figures are a snapshot. |
| `form_submissions` | id, employee_id, token_hash, expires_at, status (Sent, Draft, Submitted, Returned, Accepted, Cancelled), payload (encrypted), signed_name, signed_at, signed_ip, return_note, sent_by, reviewed_by | A new hire's own information form. Only a hash of the link token is kept; the payload is dropped once HR accepts. |
| `documents` | id, employee_id, type, title, path, file_name, size, expires_on, uploaded_by | Added by HR only; never replaced or deleted. Private disk. |
| `document_templates` / `template_versions` | slug, name, description / version, path, file_name, note, uploaded_by | Blank forms and letters. A new version keeps the old ones. |
| `users.notifications_seen_at` | timestamp | What the notification bell has already shown. |
| `attendance_records` | id, employee_id, work_date, check_in, check_out (HH:MM), late, decision (open/accepted/deducted), deduct_minutes, decision_reason, decided_by/at, corrected_by, correction_reason | One per person per day (unique). Only HR corrects times or decides short days; every change is audited. Payroll will read deductions in Step 4. |
| `attendance_records` | id, employee_id, work_date, status, check_in, check_out, worked_minutes, required_minutes, corrected_by, correction_reason | One row per working day. Unique on employee and date. |
| `attendance_decisions` | id, attendance_record_id, decision (Open, Accepted as full day, Deducted), deduct_minutes, reason, decided_by | HR decision on a short day. |

## 4. Claims and benefits

| Table | Main columns | Notes |
|---|---|---|
| `claims` | id, code (`CLM-003`), employee_id, type, expense_on, amount_sen, description, receipt_path, status, original_receipt_received (bool), paid_on, payment_ref, reject_reason | `type`: Travel & transport, Meals & entertainment, Dental & optical, Office & other. `status`: Pending approval, Pending HR check, Approved, Paid, Rejected, Withdrawn. |
| `claim_history` | id, claim_id, action, actor_id, note, created_at | Every step of the claim. |
| `panel_visits` | id, employee_id, visited_on, clinic, kind, bill_sen, company_paid_sen, employee_paid_sen, letter_path, recorded_by | Recorded by HR from the clinic statement. |
| `benefit_settings` | id, key, value | Yearly limits (RM700, RM500), the 60-day window. HR only. |

## 5. Payroll

| Table | Main columns | Notes |
|---|---|---|
| `pay_runs` | id, code, month (unique), status, prepared_by, approved_by, approved_at, paid_on | `status`: Draft, Pending approval, Approved, Paid. Paid is locked. |
| `pay_run_lines` | id, pay_run_id, employee_id, days_worked, days_in_month, salary_sen, basic_sen, unpaid_days, absent_days, short_hours_deduct_sen, allowance_sen, bonus_sen, other_sen, other_description, gross_sen, epf_employee_sen, epf_employer_sen, socso_employee_sen, socso_employer_sen, eis_employee_sen, eis_employer_sen, pcb_estimate_sen, pcb_sen, total_deduction_sen, net_sen, note | A frozen copy of the numbers at the time of the run. Payslips are made from it. |
| `pay_run_history` | id, pay_run_id, action, actor_id, note, created_at | |
| `payroll_settings` | id, key, value, changed_by | EPF, SOCSO, EIS rates and ceilings, intern rules. Every change is audited. |

## 6. Documents and system

| Table | Main columns | Notes |
|---|---|---|
| `documents` | id, employee_id, type, file_path, expires_on, added_by | Added by HR only. Never replaced or deleted. |
| `document_templates` | id, name, version, file_path, uploaded_by | Employee information form, offer letter, NDA. A new upload makes a new version. |
| `audit_logs` | id, created_at, actor_id, actor_role, action, target_type, target_id, employee_id (the person it is about), detail, old_values (JSON), new_values (JSON) | **Append-only.** No update or delete in the app, and the database user has no UPDATE or DELETE permission on it. |
| `notifications` | id, user_id, kind, title, link, read_at | The bell and the Approvals inbox are built from current records; this table is for notices (CEO leave, acknowledgements). |

## 7. Access in one line

Every table above is read and written only through Laravel Policies (see `BUILD-PLAN.md`, section 3). Sensitive columns (salary, id number, bank, tax and statutory numbers) are shown only to HR, GM, CEO and the person themselves. The GM never sees the CEO's salary or pay line.


## 8. Added in Step 2b

| Table | Main columns | Notes |
|---|---|---|
| `employee_details` | one row per employee: address, marital status, spouse works, children, available on, employment desired, work status and permit, worked before, convicted, highest qualification, armed forces fields, emergency contact, EPF no, tax no, bank, bank account, signed form path | Form sections I, II, III, VI, VII, VIII, IX. EPF, tax and bank account are encrypted. |
| `employee_education` | employee_id, kind (secondary, college, other), school, location, from, to, graduated, certificate | Form section III. |
| `employee_previous_jobs` | employee_id, sort, employer, title, e-mail, phone, address, start and end pay (sen), from, to, duties, reason left | Form section IV. |
| `employee_references` | employee_id, sort, name, relationship, company, title, e-mail, phone | Form section V. |
| `probation_extensions` | employee_id, from_on, to_on, months, reason, decided_by | |
| `exits`, `exit_tasks` | exit: employee_id (unique), reason, last_working_day, status (Open, Completed, Cancelled), started_by. Tasks: title, done_at, done_by | Six tasks per exit. |
| `employees` (new columns) | prev_level, promotion_snapshot (JSON), prev_status | Let a failed promotion or a cancelled exit be put back exactly. |
