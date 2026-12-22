# LN Worldwide Resources — HR system: flow and rules (as built in the mockup)

Plain words, for you to check before we build the real app. Anything marked **(confirm)** is a choice I made or an open question.

## 0. Who is who

| Role | Who | In short |
|---|---|---|
| **CEO** | Top of the company | Sees everything. Approves what the GM would approve. Own leave is recorded automatically. |
| **GM** | General Manager | Sees everything except the CEO's salary and pay line. Approves openings and pay runs. Can make hire decisions. |
| **HR** | HR team | Runs the process: recruitment records, onboarding, attendance corrections, payroll, claims checking and payment. Sees everyone. |
| **Head of Dept** | One per department | Sees and decides for their own department only: leave, interviews, probation, claims. |
| **Staff / Interns** | Everyone else | Sees their own records only. |

Partners and clients are external and have no login.

**Every action is written to the Audit history** (who, what, when, which person). It cannot be edited or deleted.

---

## 1. Recruitment → hire → new employee

1. **Opening.** A Head of Dept (or HR) raises an opening. The **GM or CEO approves** it before anyone can be added.
2. **Add candidate** (HR, or the Head of that department) on a **full page** (the same page is used to edit a candidate). Only screening details: name, email, phone, IC number, source, expected salary, notice period, resume. The IC number stops duplicates and tells people with the same name apart.
3. **Book interview.** Pick date, time, interviewers, meeting link or place. The interview time turns orange when close and red within 1 hour. Each interviewer sees it in their Approvals inbox and gives a scorecard.
4. **Result.** After round 1 the manager records: reject, or go on. A **second interview is optional**.
5. **Hire decision.** After the interviews, **HR, the Head of that department, the GM or the CEO** can make the hire decision: choose **Probation** or **Intern (3 or 6 months)**, start date, salary. No extra approval step. A Head can only hire for their own department.
6. **Hire.** Saving the decision creates the employee record (IC carried over) and an onboarding checklist straight away. The system **goes straight to the Onboarding page** with the new hire's card on top and a 3-step guide: (1) send the blank form (download it or write the email, then **Mark as sent**), (2) when the signed form comes back, **Fill in** the form, (3) finish the rest of the checklist. Hired or rejected candidates leave the active list.
7. There is **no "Add employee" button**. Every person comes through Candidate → Hire → Employee, so the audit trail always shows who made the hire decision.

## 2. Onboarding

**E-mail addresses:** every employee has a **work e-mail** (the company address, created when the laptop and accounts are set up) and a **personal e-mail**. A candidate's e-mail is treated as their personal e-mail: on hire it becomes the personal e-mail, the work e-mail stays empty ("Not assigned yet") until HR enters it in the employee form, and the welcome e-mail with the blank form goes to the personal address. The work e-mail is visible to everyone who can see the person; the personal e-mail only to HR, the GM and the CEO.

Checklist created automatically for each new joiner (HR ticks tasks; each tick is logged):
Contract signed → ID & documents collected → **Employee information form sent** → **Employee information form signed** → Laptop & accounts → Orientation → Introduced to team.

**Employee information form** (HR keys it in from the signed paper form and uploads the scan). It follows a standard job-application layout, adapted for Malaysia (IC number instead of SSN, work status in Malaysia, RM pay, SPM/STPM and university, armed forces or police service optional):
- **I. Personal information:** address, **work e-mail and personal e-mail**, phone, nationality, IC number, **date of birth** (pre-filled from the IC; birthday leave, the birthday gift and the age-60 payroll rules use it), marital status, spouse working, children, date available, employment desired (full-time, part-time, contract), position applied for, desired pay.
- **II. Employment eligibility:** work status in Malaysia (citizen, permanent resident, work permit with number and expiry), worked for the company before (with dates), ever convicted of a criminal offence (with explanation).
- **III. Education:** highest qualification, then secondary school, college or university, and other training (name, place, from, to, graduated, certificate or degree).
- **IV. Previous employment:** up to three employers (name, job title, e-mail, phone, address, starting and ending pay, from, to, responsibilities, reason for leaving).
- **V. References:** up to three professional references (name, relationship, company, title, e-mail, phone). No family members.
- **VI. Armed forces or police service (optional):** branch, rank, dates, type of discharge, explanation.
- **VII. Emergency contact**, **VIII. Statutory numbers**, **IX. Bank account** (EPF and tax number, or "not yet registered"; SOCSO is the IC number; bank and account), **IX. the signed scan.**
- **It is a full page, not a popup.** "Edit details" on a person (profile, People list, drawer) and "Fill in" on the onboarding card open the same page, which also holds team, IC number and monthly salary. The GM can edit the CEO's contact details and team only (salary, IC and the rest stay restricted).
- Only the address, emergency contact, bank, EPF/tax entries, date of birth and the scan are required; the other sections can be left blank. Everything shows on the person's profile (Application details, Education, Previous employment, References). Only HR can fill it in; HR, GM and CEO can see it.
- **Online form (new hires fill in and sign it themselves):** HR presses **Send Form Link** on the onboarding card. The new hire gets a **private link by e-mail to their personal e-mail** (valid 14 days, only a hash of it is stored, no account needed). They fill in sections I to VIII, can **save a draft** and come back, then **sign by typing their full name and ticking** that it is true (HR keeps the name, time and IP). **HR checks first:** the form shows as "Submitted — Review"; HR corrects anything, then **Accept** (the answers go into the record, the copy is dropped, and the form tasks are ticked) or **Return to employee** with a note (a new link is sent; what they typed is kept). A new link cancels the old one. Paper still works: "Mark As Sent (Paper)" and "Fill In For Them".
- **Blank form:** HR downloads it from **Documents → Templates** (or the "Blank form" button on the onboarding card), sends it with the offer letter, and the new hire returns it signed by the start date.

**When every task is ticked, onboarding completes by itself:** the card shows Completed, the audit history records it, and a summary tells HR what happens next (the person is in the people list and org chart, the probation/internship decision reminder arrives 30 days before the end, and they are in the next pay run prorated from the start date). HR can still edit the form afterwards.

## 3. Probation, internship, promotion

- **Probation:** decision needed when the period ends. The Head (or HR/GM/CEO) can **confirm**, **extend**, or record **not passed**. The decision comes to the Approvals inbox 30 days before the end.
- **Intern (3 or 6 months):** at the end, either **convert to probation** or **end the internship** (starts the exit flow).
- **Promotion probation** (3 months, e.g. moving up a level): if it fails, the person **stays at the previous level**.
- **Head of Dept → GM** is allowed. The person joins the **Executive** team under the CEO and gets GM access straight away (during promotion probation). Their direct reports move up to the Head's old manager. **If the promotion is not passed**, the department, manager and team are put back. There can then be more than one GM. The department has no Head until you appoint one, so its leave and claims go to the GM.
- Default probation length is **3 months (confirmed)**. The Head of Department can extend it or end it early (confirm or not pass) at any time. Which promotions need probation is not fixed yet. There is **no Senior 3**: the levels end at Senior 2 on the org chart (confirmed).

## 4. Leave

- Types: **Annual, Sick, Unpaid, Other, Birthday**. Weekends and public holidays are not counted. Half-day (morning or afternoon) = 0.5 day.
- **Approval:** the employee's direct manager, the Head of their department, the CEO or HR (never your own). The GM approves as the direct manager only (for example a Head's leave). Approved leave appears on the **leave calendar** (bars per person, pending shown faded).
- **CEO leave** is recorded automatically; the **GM and HR get a notice** to acknowledge.
- **Public holidays** are managed by HR, GM and CEO. The **Leave table has a bulk editor** too: managers tick requests to approve or reject together, HR ticks sick leave to verify MCs or mark them not acceptable, and employees tick their own pending requests to cancel them. Leave requests skip them.
- **Birthday leave:** every employee (including probation and interns) gets **1 paid day in their birthday month**, use it or lose it. The Birthday option **appears only during the birthday month**, it is always a single day (the date is pre-set to the birthday, no From/To), and it cannot be booked ahead. Half-day allowed (0.5 + 0.5). Approved like normal leave. Birthdays come from the IC number.
- Unpaid leave is the only leave that reduces pay.

## 5. Attendance

- One record for **every working day**. Check-in and check-out are recorded.
- **Flexible hours:** arrive any time **08:00–10:00**, then work **8 hours**. Arrive at 08:00 and you can leave at 16:00; arrive at 10:00 and you can leave at 18:00. **Late** = after 10:00. Arriving before 08:00 counts from 08:00 (confirm).
- **A full day is 8 hours** (check-out minus check-in, no lunch taken off). On a half-day leave the requirement is 4 hours. The Today card tells each person the earliest time they can leave.
- **Short day:** stays Present but is flagged "Short by Xh Ym". Checking out early asks for confirmation.
- **HR decides** each short day: **leave open**, **accept as a full day**, or **deduct from pay** (a reason is required). Deducted time = shortfall ÷ 8 hours of one day's pay.
- **Only HR can correct** a wrong clock-in/out (reason required).
- Staff see their own month; Heads see their department; HR, GM, CEO see everyone. Month view, team summary (present, late, absent, short, leave, hours) and CSV export.

## 6. Birthday gift

- **RM100 per employee, in their birthday month**, given **outside payroll** (not on the payslip).
- HR sees a **Birthdays** tab (Leave page): who has a birthday, leave used/booked/expired, gift status. HR marks the gift **given** (date and note) or undoes it. Unmarked past gifts show **Overdue**. GM and CEO can view.

## 7. Claims

- Types: **Travel & transport, Meals & entertainment, Dental & optical, Office & other**. **Receipt required.** Dental & optical follows the medical benefit rules in section 7b.
- Route: **employee submits → direct manager approves → HR checks (amount and receipt) → HR pays by bank transfer** and records the payment reference. Paid separately, **not on the payslip**.
- Exceptions: a Head's claim goes to the **GM**, the GM's to the **CEO**, the **CEO's goes straight to HR**, an **HR person's own claim needs only the manager's approval (no separate HR check), then HR pays it as usual**. Nobody approves their own claim.
- Anyone checking can **reject with a reason** (the employee sees it). The employee can **withdraw** while pending.
- Seen by: the owner, the approving manager, HR, GM, CEO.

## 7b. Medical benefits (Benefits page, under Pay)

- **Panel clinics:** **confirmed employees only**, for self only. **RM700 per year** for basic consultation and basic medication at HealthMetrics panel clinics. The company **pays the clinic directly**: the employee just shows the HealthMetrics App. Without the app, the clinic charges the employee and there is **no reimbursement**. Any excess over RM700 is borne by the employee.
- **How the system tracks it:** HR records each panel visit from the clinic statement (date, clinic, type, bill). The employee sees "RM x left of RM700", what the company paid and what they pay. A further check-up or test needs the **panel's official letter** (uploaded when HR records it). Pregnancy-related, annual check-up, special prescriptions, vitamins, supplements, vaccinations and tests are recorded as **Not covered** (the employee pays). HR can void a record with a reason.
- **Dental and optical:** **confirmed employees only**, for self only, **RM500 per year**, **pay and claim**. It is a claim type in Claims. The claim must be submitted **within 60 days of the receipt date** (the system refuses a later one). The company pays up to the balance; the excess is borne by the employee. The **original receipt** must reach HR: HR confirms it when checking the claim.
- **Prorated:** for someone who did not join before 1 January, both yearly limits are prorated by joining date. HR (only) can change the limits and the 60-day window.
- **Medical certificates:** **sick leave needs an MC upload**, with a tick that it is from a **panel clinic** and **bears the employee's name**. HR marks it **Verified** or **Not acceptable**. A non-panel MC is not acceptable: the sick leave then becomes **unpaid leave** (and payroll deducts it). HR can verify MCs from the leave list or the Approvals inbox.
- **Abuse:** tampering with, producing or buying a fake MC, or abusing the benefits, leads to a final warning or termination and a recommendation to file a police report (stated in the Policy tab; handled by HR, not by the system). The company may verify MCs and bills with the clinics.

## 8. Payroll (Malaysia)

- **Monthly pay run.** One day of pay = **monthly salary ÷ 26**. Joiners and leavers are paid by calendar days.
- **Flow:** **HR prepares** (Draft) → **submits** → **GM or CEO approves** (or sends back) → **HR marks Paid** → **locked**.
- **Deductions from employee:** EPF 11%, SOCSO, EIS, PCB (monthly tax — a simplified estimate that HR can overwrite). Employer pays EPF 13% (12% above RM5,000), SOCSO, EIS. Age 60+ follows the different EPF/SOCSO rules. **Interns pay EPF and SOCSO too** (EIS can be switched off). **(confirm)** All rates are demo values; an accountant must check them against the official EPF, PERKESO and LHDN tables.
- **Pay changes** from unpaid leave, absent days and short hours that HR chose to deduct. HR can add allowance, bonus or other deductions before submitting.
- **Flags:** HR sees "Details missing" for anyone without bank or statutory details.
- **Exports (HR):** bank file and statutory summary. **Bank details are needed to pay:** anyone without a bank and account number is flagged "Details missing" in the run, the bank file **leaves them out and says who**, and **Mark as paid is blocked** until their details are in the employee form. Submitting for approval only warns (details can still be collected before paying).
- **Payslips:** formal A4 PDF with employee details, earnings and deductions, net pay in words, employer contributions and year to date. **Staff see only their own, after the run is Paid.** HR sees everyone's. **The GM cannot see the CEO's line or payslip** and the totals leave it out.
- Settings (rates, ceilings, intern rules) are editable by **HR**; the GM can view.

## 9. Leaving the company

- HR or the Head starts an **exit** (resignation or end of internship) with a **last working day** and an exit checklist.
- After the last working day the person **automatically drops off the org chart**, and **their direct reports move to the leaver's manager**.
- HR keeps getting a reminder in Approvals until the exit checklist is completed.

## 9b. Documents and templates

- **Who can upload:** **only HR**, from the Documents page, from a person's document view, or from the **Documents tab on their profile**. Everyone else (including the GM and CEO) can only view. Files cannot be deleted or replaced, only added.
- **Documents page:** **one row per person** (documents count, types, expiry warning, last added). Click a row (or the eye icon) to see **all of that person's documents** in one view. HR can upload for that person from there. Staff see only their own row; Heads see their department.
- **Templates tab:** blank company forms and letters (Employee information form, Offer letter, Employee NDA, and any you add). **Only HR** can add or replace a template (new version number, recorded in the audit history). HR, the GM, the CEO and Heads of Department can download.

- **Bulk editor on the Approvals table:** tick rows (or the select-all box) and **Approve** or **Reject** them together. Works for leave requests, claims (manager and HR-check stages), MCs, job openings and read-notices. A reason is required to reject. Pay-outs, offers, probation decisions, interviews and pay runs are always decided one by one. Dental & optical claims at the HR check are also one by one (the original receipt is confirmed). Every decision is recorded in the audit history under one bulk reference.

## 10. Where things appear

- **Approvals inbox** (one list for each person): leave, claims, probation decisions, interview scorecards, openings and offers, pay runs, notices — each row has an eye icon to view, and approve/reject icons with hover words.
- **Dashboard, org chart (cards), people list** with search and filters, **bulk editor**, command search (Ctrl K), light and dark theme.

---

## Still open (need your answer)

1. Which promotions need a probation period?
2. **Default probation length** (3 months?).
3. A **Reviews / performance** module (planned for version 2).
4. **Overtime and loans** are not covered. Do you want them?
5. The **link to the PM system** (people, departments, positions, holidays and leave are kept compatible) will be built only when you ask.
6. For the real app: online form for candidates to fill and sign themselves, e-sign, and the official LHDN tax calculation.

## Form checks and wording (latest)

**Wording:** every heading, tab, button, tooltip, table header, field label and filter option is written in Title Case (e.g. "Approvals Inbox"). Sentences and status badges are left as normal text.

**Checks on the Add/Edit Candidate and Employee Information pages** (the message appears under the field when you leave it; Save is blocked until fixed):
- Name: letters only (spaces, - ' . allowed), no numbers.
- IC number: 12 digits with a real birth date (e.g. 900101-14-5566). Dashes are added automatically. Foreigners: choose **ID type = Passport** (6–12 letters and numbers, saved in capitals) and fill in Nationality. A passport has no birth date, so HR types the date of birth on the employee information form (needed for birthday leave and gift). Statutory numbers (EPF / SOCSO / tax) for foreign staff are not modelled yet.
- Phone: Malaysian mobile (01x) or landline (03–09); +60 is accepted. Saved as 012-3456789. Phone is optional for candidates.
- E-mail: must look like name@company.com; saved in lower case. A candidate's e-mail cannot repeat another candidate's.
- Money (expected salary, previous pay): numbers only, up to 2 decimals; the box will not accept e, + or -.
- Bank account / EPF number: digits only (6–20).
- Notice period is now a list to pick from.
