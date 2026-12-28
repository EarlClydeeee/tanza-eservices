# Tanza e-Services: MVP plan

Updated: 2026-12-28
Status: draft. The clickable prototype is done. There is no backend yet.

## 1. Goal

Let Tanza residents apply for municipal services, pay fees, and track requests online. Let municipal staff review those requests in one place.

The MVP is done when a resident can finish one real request from start to claim, and staff can process it without paper or a separate spreadsheet.

## 2. Scope

### Launch with five services

The prototype lists 39 services. Launching all of them at once would need every office ready on the same day. These five cover each type of flow the system must support:

| Service | Flow it proves |
|---|---|
| Tanza ID application | Resident verification |
| Civil registry services | Apply, approve, pay, claim |
| Business permit | Several documents, returned applications |
| Pay real property tax (amilyar) | Bill lookup and payment |
| File a report | Report with photo and location, no fee |

The other 34 stay as information pages with requirements and office details. Turn each one on when its office is ready.

### In the MVP

- Resident registration, log in, password reset, and mobile or email verification
- Application forms with document upload
- Request tracking by reference number
- Online payment and payment record
- Email and SMS notifications
- Staff console: queue, approve, return, decline, release
- Admin: staff accounts, service settings, announcements
- Audit log of every staff action

### Later

- The remaining services, added office by office
- Appointment booking (prototype screens exist)
- Zoning map, open data, and infrastructure project pages
- QR check of the Tanza ID
- Filipino version
- Native mobile app. The website already works on phones.

## 3. Proposed tech stack

This is a recommendation, not a decision. Change it if the team knows another stack better.

| Part | Choice | Why |
|---|---|---|
| Backend | Laravel (PHP) | Log in, queues, validation, and file storage are built in |
| Frontend | Blade and Livewire, reusing the prototype CSS | One codebase for a small team |
| Database | PostgreSQL | Reliable, and stores different form fields per service as JSON |
| Files | Private S3-compatible storage | Uploaded IDs must never have public links |
| Payments | A Philippine payment gateway | To be chosen with the Treasurer's Office |
| Messages | SMS gateway and email service | To be chosen |
| Hosting | Separate staging and production servers | To be chosen with the municipality |

## 4. User roles

| Role | Can do |
|---|---|
| Visitor | Read service pages, track a request (status only), look up a bill |
| Resident | Apply, upload, pay, see own requests |
| Office staff | Process requests for their own office only |
| Treasury staff | View and reconcile payments |
| Administrator | Manage staff, services, and announcements |

The prototype has one staff role that sees everything. The real system must limit staff to their own office.

## 5. Main data tables

| Table | Holds |
|---|---|
| `users` | Log in details, role, office |
| `residents` | Name, birth date, address, barangay, verification status |
| `barangays` | The 41 barangays |
| `offices` | Office name and contact details |
| `services` | Name, office, fee, processing time, requirements, form fields, online or offline |
| `requests` | Reference number, service, resident, answers, current status |
| `request_history` | Status, note, staff member, and time of each change |
| `documents` | File location, type, owner, linked request |
| `bills` | Amount, due date, linked request or tax account |
| `payments` | Gateway reference, method, amount, status |
| `notifications` | Message, channel, sent and read times |
| `announcements` | Title, topic, message, publish date |
| `audit_logs` | Who did what, and when |

## 6. Request statuses

| Status | Set by | Next |
|---|---|---|
| Submitted | Resident | In review |
| In review | Staff | For payment, Ready for pickup, Returned, Declined |
| Returned | Staff, note required | Submitted |
| For payment | Staff | Ready for pickup |
| Ready for pickup | Payment gateway, or staff if free | Completed |
| Completed | Staff | None |
| Declined | Staff, note required | None |

Reports go from Submitted to In review to Completed.

Mark a bill as paid only after the server verifies the gateway's confirmation. Never rely on the resident's browser returning to the site.

## 7. Build phases

### Phase 0: Confirm with the municipality

- [ ] Written approval and a project owner
- [ ] One contact person for each of the five offices
- [ ] Real requirements, fees, and processing times
- [ ] Permission to use the official seal and a domain
- [ ] How tax bills are stored today, and whether the system can read them

**Done when** the five services have signed-off content.

### Phase 1: Foundation

- [ ] Repository, staging server, automatic tests, and backups
- [ ] Database tables, with barangays, offices, and services loaded
- [ ] Prototype design moved into reusable templates
- [ ] Resident and staff log in, with roles

**Done when** a resident can register and staff can log in on staging.

### Phase 2: Requests

- [ ] Forms built from each service's settings
- [ ] Private document upload with file type and size checks
- [ ] Staff queue and decisions
- [ ] Tracking, history, and notifications

**Done when** a free request works from start to finish on staging.

### Phase 3: Payments

- [ ] Gateway connected in test mode
- [ ] Bills, payment confirmation, and failed payment handling
- [ ] Amilyar bill lookup
- [ ] Daily reconciliation report for Treasury

**Done when** Treasury matches a full day of test payments with no difference.

### Phase 4: Security and testing

- [ ] Security test by someone outside the build team
- [ ] Backup restored successfully
- [ ] Tested on low-cost Android phones and slow mobile data
- [ ] Tested by keyboard and screen reader
- [ ] Staff trained, with a short guide per office

**Done when** no serious issue is open and each office has processed test requests on its own.

### Phase 5: Pilot and launch

- [ ] Pilot with one or two barangays
- [ ] Fix what residents and staff report
- [ ] Remove the prototype notice and all sample data
- [ ] Open to all 41 barangays

**Done when** the pilot targets in section 10 are met.

Set dates after Phase 0. Team size and access to tax records will affect them the most.

## 8. Security and legal

Have the Municipal Legal Office and Data Protection Officer confirm these.

- **Data Privacy Act of 2012 (RA 10173):** privacy notice, consent, a privacy impact assessment, retention periods, and a breach response plan.
- **Ease of Doing Business Act (RA 11032):** sets maximum processing times of 3, 7, or 20 working days depending on complexity. Two sample services in the prototype show 30 days, so check them.
- **Official receipts:** ask the Treasurer's Office what makes an online receipt valid. The prototype receipt is not valid.
- **Access:** two-step log in for staff, and limits on repeated log in attempts.
- **Files:** encrypted storage, malware scanning, and links that expire.
- **Public tracking:** reference numbers must be hard to guess. The prototype's are in sequence, like TZ-10482.
- **Card details:** entered only on the gateway's page and never stored here.

## 9. Risks

| Risk | What to do |
|---|---|
| Tax records are not digital or cannot be connected | Start with a daily file import, or launch amilyar later |
| Offices keep using paper alongside the system | Name one owner per office and train before the pilot |
| Requirements change late | Keep fees and requirements editable by the administrator |
| Residents have no email or smartphone | Keep walk-in service and add an assisted desk |
| A listed service is not offered by Tanza | Confirm in Phase 0 and remove it if not |

## 10. Pilot targets

These are starting proposals. Agree on them with the municipality.

- At least 80% of started applications are submitted
- At least 90% of requests are processed within the published time
- Fewer than 20% of applications are returned for fixes
- Every online payment matches Treasury records

## 11. Decisions needed

| Decision | Who decides |
|---|---|
| Is this an official municipal project or a proposal? | Municipality and project owner |
| Are these the right five launch services? | Municipality |
| Laravel, or another stack? | Development team |
| Which payment gateway, and who pays its fee? | Treasurer's Office |
| Where will the system and data be hosted? | Municipality and Data Protection Officer |
| Who maintains it after launch? | Municipality |

## 12. Next steps

1. Answer the first three decisions above.
2. Show the prototype to the municipality and collect corrections.
3. Get the real requirements for the five launch services.
4. Start Phase 1.
