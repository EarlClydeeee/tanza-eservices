# Implementation plan

Companion to [PLAN.md](PLAN.md). PLAN.md says what to build. This file says how, in what order, and what code alone cannot finish.

Status: steps 1 to 7 are built and tested on branch `mvp`. The right column of section 1 is still open.

## 1. What can be built now

| PLAN.md phase | Built in this repo | Needs people outside the repo |
|---|---|---|
| 0 Confirm | Nothing | All of it |
| 1 Foundation | App, database, templates, log in, roles, automatic tests, backup command | Staging server |
| 2 Requests | All of it, with email and SMS written to the log | SMS and email provider accounts |
| 3 Payments | Bills, fake gateway, verified webhook, amilyar CSV import, reconciliation report | Real gateway account, real tax data, Treasury sign-off |
| 4 Security and testing | Access tests, keyboard and accessibility checks, restore script | Outside security test, real devices, staff training |
| 5 Pilot | Switch that removes the prototype notice and sample data | Pilot itself |

Fees, requirements, and processing times stay marked as sample content until Phase 0 is signed off.

## 2. Technical choices

| Part | Choice |
|---|---|
| Framework | Laravel 13, Livewire 4, Blade |
| Database | PostgreSQL in Docker for development, tests, and CI. No SQLite, so JSON and locking behave as in production |
| Location | Laravel at the repo root. Prototype files move to `prototype/` unchanged |
| CSS | `src.css` reused through Vite. No Tailwind |
| Icons and fonts | The same Lucide icons and fonts, served by the app |
| Livewire use | Application form, staff queue, and service search. Other pages are plain Blade, which is lighter on slow data |
| Files | Private disk: local in development, S3-compatible in production |
| Payments, SMS, malware scan | One interface each, with a fake driver now. A real provider becomes one new class |
| Tests | Pest for logic, Playwright for the main browser flows |

## 3. Rules the code must enforce

1. **Status changes go through one class.** It checks the allowed moves in PLAN.md section 6, locks the row, and writes history, audit log, and notification together.
2. **Office limits live in policies and queries.** Staff from another office get a 404, including on document links.
3. **Only a verified webhook marks a bill paid.** The handler checks signature, amount, and currency, and ignores repeats. The return page only reads status.
4. **Reference numbers are random**, such as `TZ-7K3M-9QXR`, without look-alike characters. Public tracking is rate limited and shows status only.
5. **Money is stored as integer centavos.**
6. **Submitted requests keep a copy** of the form, fee, and requirements, so later admin edits do not change old requests.
7. **Documents** are checked by real content type and size, stored under random names, and opened through short-lived links after a policy check. Each staff view is logged.
8. **Staff accounts** are created by an administrator and require two-step log in. Public registration can only create residents.

## 4. Gaps in PLAN.md, with proposed answers

| Gap | Proposed answer |
|---|---|
| Civil registry fee ignores number of copies. The prototype charges a flat ₱150, but its sample bill for 2 copies is ₱300 | Each service has a fee type: free, fixed, per copy, or assessed by staff |
| Business permit fees are usually assessed per business | Staff enter the amount when approving |
| Bill lookup is public, so anyone could type a tax number and see an owner's details | Show amount, period, and due date only. Never show a name or address. Rate limited |
| No status for a bill that is never paid | Keep it in For payment, send reminders, and let staff decline with a note |
| Staff cannot decline a report, although the prototype allows it | Allow decline with a note, for spam and duplicates |
| Unverified residents | They can apply, but staff cannot release a document until the account is verified, as in the prototype |
| Who verifies residents | Tanza ID Office staff and administrators |
| Report location | Barangay and landmark required. GPS pin optional |
| Over-the-counter payment has no gateway confirmation | Treasury records it with an official receipt number. It is audited separately |

## 5. Build order

Each step ends with passing tests and its own commit on branch `mvp`.

### Step 1: Foundation
- Move the prototype, install Laravel, add Docker Compose and GitHub Actions
- Migrations for all tables in PLAN.md section 5, plus stored webhook events
- Load 41 barangays, 28 offices, and 39 services from `prototype/data.js`. Five accept requests; 34 are information pages

**Check:** a fresh database loads with exact counts, and CI passes.

### Step 2: Design and public pages
- Layouts, header, footer, form fields, status chips, timeline, and tables as Blade components
- Home, services, Citizen's Charter, news, tracking, contact, help, privacy, terms, and 404

**Check:** pages match the prototype at phone and desktop widths.

### Step 3: Accounts
- Registration, email or mobile code, log in, password reset, profile, and recorded privacy consent
- Staff log in with two-step codes, five roles, office policies, and log in limits

**Check:** tests cover every role against every protected route.

### Step 4: Requests
- Form built from service settings, private upload, review, and submit
- Resident dashboard, returned request fixes, notifications, and tracking
- Staff queue, decisions, history, and resident verification

**Check:** a free request goes from submit to completed in a browser test. Every status move not allowed is rejected in tests.

### Step 5: Payments
- Bills, checkout, fake gateway, webhook, failed and repeated payments, and payment record
- Amilyar CSV import and lookup
- Treasury list, counter payments, and daily reconciliation export

**Check:** forged, duplicate, and wrong-amount webhooks never mark a bill paid. The report matches a seeded day of payments.

### Step 6: Administration
- Staff accounts, service settings, announcements, and audit log viewer

**Check:** changing a fee affects new requests only.

### Step 7: Hardening
- Security headers, file scan hook, retention command, and backup and restore scripts
- Accessibility checks, keyboard pass, and page weight check
- Setup guide and a short staff guide

**Check:** a backup restores into an empty database, and all five launch services pass from start to finish in the browser.

## 6. Needed on this machine

- Start Docker Desktop. It is installed but not running.
- Enable `pdo_pgsql`, `pgsql`, `gd`, `intl`, and `sodium` in `C:\php-8.4.10\php.ini`. The files are present but turned off.

## 7. Not included

Everything under "Later" in PLAN.md, including appointments, maps, open data, Tanza ID QR check, and Filipino. Links to those prototype screens are left out.
