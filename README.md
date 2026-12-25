# Employee Management System: REST API

A REST API for running a small company's people operations: employees and departments, roles and permissions, leave (balances, requests, approvals), holidays and daily attendance. Built with **Laravel 12** (PHP 8.2), Sanctum token authentication, MySQL and the database queue. There is no front end; the API is meant for a separate web app, and it ships with interactive documentation you can run requests from.

Repository: https://github.com/Gopal1997/employee-management

---

## Contents

1. [Features](#features)
2. [Quick start](#quick-start)
3. [Demo logins](#demo-logins)
4. [API documentation](#api-documentation)
5. [Roles and permissions](#roles-and-permissions)
6. [API endpoints](#api-endpoints)
7. [Business rules](#business-rules)
8. [Architecture](#architecture)
9. [Events, listeners, jobs and queues](#events-listeners-jobs-and-queues)
10. [Database](#database)
11. [Testing](#testing)
12. [Security](#security)
13. [Configuration](#configuration)
14. [Assignment checklist](#assignment-checklist)

---

## Features

- **Authentication:** login with email and password returns a Sanctum Bearer token (expires after 24 hours). The API also has logout, the current user's profile, and a password change that logs out every other device.
- **Role-based access control:** four roles (Admin, HR, Manager, Employee). Each endpoint needs a **permission**; the Admin decides which role has which permission through the API, without a code change. Policies then decide *whose* records a user may touch (for example, a Manager sees only their own team).
- **Departments:** CRUD (soft delete). A department that still has employees cannot be deleted.
- **Employees:** CRUD with search, filters, sorting and pagination. Creating an employee creates their login in the same transaction and emails them a welcome message. Salary is visible only to Admin, HR and the employee themself.
- **Import and export:** CSV import and export of employees run as **background jobs**. Progress, row-level errors and the export file are available through the API, and the requester gets an email when the job finishes.
- **Holidays and leave types:** company holidays, leave types (paid or unpaid, days per year), and a working-day counter that skips weekends and holidays.
- **Leave:** yearly leave balances, applying for leave (only working days are counted), approval by the employee's manager or HR, rejection with a note, and cancellation. Emails go out at each step.
- **Attendance:** check-in and check-out (late after 09:30, half day under 4 hours), HR corrections with a note, a monthly summary, and a scheduled job that marks absent or on-leave employees each evening.
- **Consistent JSON:** every response has the same shape (`success`, `message`, `data` / `errors`), with correct HTTP status codes.

---

## Quick start

**Requirements:** PHP 8.2+, Composer, MySQL 8 (or MariaDB). Node is not needed.

```bash
git clone https://github.com/Gopal1997/employee-management.git
cd employee-management

composer install
cp .env.example .env
php artisan key:generate
```

Create an empty database called `employee_management` and set the `DB_*` values in `.env` if yours differ from the defaults (`root`, no password). Then:

```bash
php artisan migrate --seed      # tables + demo data
php artisan serve               # http://localhost:8000
```

Open **http://localhost:8000/** for the API documentation.

Two background processes make the "background" features work. Run each in its own terminal:

```bash
php artisan queue:work          # emails, CSV import/export, end-of-day attendance
php artisan schedule:work       # nightly attendance job, yearly leave allocation
```

Without `queue:work`, imports and exports stay in `pending` and no emails are sent. Restart the worker after changing `.env`, because it keeps the old settings in memory.

**Email.** Out of the box, emails are written to `storage/logs/laravel.log` (`MAIL_MAILER=log`), so no mail server is needed. To see them as real emails, send them to a free [Mailtrap](https://mailtrap.io) sandbox inbox. It catches every message and delivers none, so the demo `@example.com` addresses are fine:

1. Create a Mailtrap account and open **Sandboxes → your inbox → Integration → SMTP**.
2. In `.env`, set `MAIL_MAILER=smtp`, and copy the username and password into `MAIL_USERNAME` and `MAIL_PASSWORD`. The host (`sandbox.smtp.mailtrap.io`) and port (`2525`) are already filled in.
3. Run `php artisan config:clear` and restart `php artisan queue:work`.

Any SMTP service (Gmail, Brevo, Amazon SES) works the same way with its own host, port and login. The code doesn't change, because every email goes through Laravel's `Mail` facade.

**Useful commands**

| Command | What it does |
|---|---|
| `php artisan test` | Runs the whole test suite (in-memory SQLite, no setup needed) |
| `php artisan leave:allocate --year=2027` | Gives every employee their yearly leave days; safe to run again |
| `php artisan attendance:mark-absent --date=2026-12-28` | Closes a working day: no check-in means absent, or on leave |
| `php artisan scramble:export` | Writes the OpenAPI spec to `docs/openapi.json` |

---

## Demo logins

Created by the seeders (never in production). All use the password **`password`**.

| Email | Role | Notes |
|---|---|---|
| admin@example.com | Admin | Every permission; manages roles and permissions |
| hr@example.com | HR | Manages employees, holidays, attendance and leave |
| manager@example.com | Manager | Leads a team; approves their team's leave |
| employee@example.com | Employee | Reports to the manager; has one pending leave request to approve |

The seeders also create 6 departments, 16 more employees, 4 leave types (Casual 12, Sick 8, Annual 15, Unpaid), this and next year's fixed holidays, leave balances, a few leave requests and 10 working days of attendance. A sample import file is at `database/samples/employees-import-sample.csv` (4 valid rows and 2 rows with errors, to show the error report).

---

## API documentation

The documentation is generated from the code by [Scramble](https://scramble.dedoc.co) (OpenAPI 3.1), so it always matches the routes, validation rules and responses.

- **Interactive docs:** http://localhost:8000/ (also `/docs/api`). It is open in the `local` environment only.
- **Spec file:** [`docs/openapi.json`](docs/openapi.json). Import it into Postman or Insomnia.

To call a protected endpoint in the docs:
1. Call `POST /v1/auth/login` with a demo email and password.
2. Copy `data.token` from the response.
3. Paste it as the Bearer token in the endpoint's auth section, then click **Send**.

Each endpoint states the permission it needs and which roles have that permission by default.

**Response format**

```jsonc
// success
{ "success": true, "message": "Employee created successfully.", "data": { ... } }

// list (paginated)
{ "success": true, "message": "...", "data": [ ... ], "links": { ... }, "meta": { "current_page": 1, "total": 20, ... } }

// error
{ "success": false, "message": "The given data was invalid.", "errors": { "email": ["The email has already been taken."] } }
```

| Status | When |
|---|---|
| 200 / 201 / 202 | OK / created / accepted for background processing (import, export) |
| 401 | No token, an invalid token or an expired token |
| 403 | Logged in but not allowed (missing permission, out of scope, inactive account) |
| 404 | Record not found (the model name is never shown) |
| 409 | Business conflict: overlapping leave, already checked in, department not empty, request not pending |
| 422 | Validation error, with `errors` per field |
| 429 | Too many requests |

---

## Roles and permissions

Access is checked in two steps:

1. **Route middleware (`permission:`):** does the user's role have the permission for this endpoint? Admin always passes. The Admin can change which role holds which permission at any time (`PUT /v1/roles/{role}/permissions`), and the change applies on the next request.
2. **Policies:** may the user act on *this* record? The scope rules are fixed in code:
   - Admin and HR see everyone.
   - A Manager sees themself and their direct reports (employees whose `manager_id` is them).
   - An Employee sees only themself.

Default permissions:

| Area | Admin | HR | Manager | Employee |
|---|:-:|:-:|:-:|:-:|
| View departments, holidays, leave types | ✅ | ✅ | ✅ | ✅ |
| Manage departments, leave types | ✅ | ❌ | ❌ | ❌ |
| Manage holidays | ✅ | ✅ | ❌ | ❌ |
| List employees | ✅ all | ✅ all | own team | ❌ (own record only) |
| Create / update employees | ✅ | ✅ (Employee/Manager records only) | ❌ | ❌ |
| Delete employees, export CSV | ✅ | ❌ | ❌ | ❌ |
| Import CSV, view own transfers | ✅ | ✅ | ❌ | ❌ |
| Leave balances and requests | ✅ all | ✅ all | own + team | own |
| Apply for / cancel own leave | ✅ | ✅ | ✅ | ✅ |
| Approve / reject leave | ✅ | ✅ | own team only | ❌ |
| Check in / out, view attendance | ✅ all | ✅ all | own + team | own |
| Correct attendance | ✅ | ✅ (not Admin/HR records) | ❌ | ❌ |
| Manage roles and permissions | ✅ only | ❌ | ❌ | ❌ |

These rules hold for every role, whatever its permissions:
- Nobody approves their own leave or corrects their own attendance.
- Nobody changes their own role, status or active flag.
- Only an Admin can create, edit or assign Admin and HR accounts.
- Role and permission management is fixed to the Admin role (`role:admin` middleware), so nobody can grant themselves rights.

**For the web app:** after login, call `GET /v1/auth/permissions` to learn which menus and buttons to show, or `POST /v1/auth/check` with a list of permission keys. The API enforces the same checks, so hiding a button is never the only protection.

---

## API endpoints

All endpoints are under `/api/v1`. Every endpoint except login needs `Authorization: Bearer <token>`.

**Auth**

| Method | Endpoint | Description |
|---|---|---|
| POST | `/auth/login` | Email + password → token (5 attempts/min) |
| POST | `/auth/logout` | Revoke the current token |
| GET | `/auth/me` | Own login, role, permissions and employee profile |
| PUT | `/auth/password` | Change own password; other devices are logged out |
| GET | `/auth/permissions` | Own permission keys (for the web app) |
| POST | `/auth/check` | Check up to 50 permission keys at once |

**Roles & permissions** (Admin only)

| Method | Endpoint | Description |
|---|---|---|
| GET, POST | `/permissions` | List / create a custom permission |
| GET, PUT/PATCH, DELETE | `/permissions/{id}` | Show / update / delete (system permissions can't be renamed or deleted) |
| GET | `/roles`, `/roles/{slug}` | Roles with their permissions |
| PUT | `/roles/{slug}/permissions` | Set a role's permissions |

**Departments and employees**

| Method | Endpoint | Description |
|---|---|---|
| GET, POST | `/departments` | List (search, sort, paginate) / create |
| GET, PUT/PATCH, DELETE | `/departments/{id}` | Show / update / delete (409 while it has employees) |
| GET, POST | `/employees` | List (search, department, status, manager, sort, paginate) / create |
| GET, PUT/PATCH, DELETE | `/employees/{id}` | Show / update / soft delete |
| POST | `/employees/{id}/restore` | Bring back a deleted employee (409 if not deleted) |
| GET | `/employees/import/template` | Empty CSV with the right headers |
| POST | `/employees/import` | Upload a CSV (max 2 MB) → 202, imported in the background |
| POST | `/employees/export` | Start a CSV export → 202 |
| GET | `/data-transfers`, `/data-transfers/{id}` | Import/export status, counters and row errors |
| GET | `/data-transfers/{id}/download` | Download a finished export |

**Holidays and leave types**

| Method | Endpoint | Description |
|---|---|---|
| GET, POST | `/holidays` | List (by year/month) / create |
| GET | `/holidays/working-days` | Working days between two dates |
| GET, PUT/PATCH, DELETE | `/holidays/{id}` | Show / update / delete |
| GET, POST | `/leave-types` | List / create |
| GET, PUT/PATCH, DELETE | `/leave-types/{id}` | Show / update / delete (409 when already used) |

**Leave**

| Method | Endpoint | Description |
|---|---|---|
| GET | `/leave-balances` | Allocated, used, pending, remaining and available days per type |
| GET, POST | `/leave-requests` | List (status, type, employee, dates) / apply |
| GET | `/leave-requests/{id}` | Show |
| PATCH | `/leave-requests/{id}/approve` | Approve (optional note); deducts the balance |
| PATCH | `/leave-requests/{id}/reject` | Reject (note required) |
| PATCH | `/leave-requests/{id}/cancel` | Cancel own pending request |

**Attendance**

| Method | Endpoint | Description |
|---|---|---|
| POST | `/attendance/check-in` | Check in now |
| POST | `/attendance/check-out` | Check out now; worked minutes and status are calculated |
| GET | `/attendance` | List (employee, status, date range) |
| GET | `/attendance/summary?month=2026-12` | Monthly counts and hours |
| PUT | `/attendance/{id}` | Correct a record (note required) |

---

## Business rules

**Employees**
- The employee code (`EMP-0001`) is generated from the id.
- Without a password, a temporary one is generated and emailed.
- A manager must have the Manager role, can't be the employee themself, and reporting lines can't loop.
- Status defaults to active and can't be set to null. An employee created or updated as terminated has no working login.
- Terminating or deactivating an employee logs them out everywhere.
- Giving a manager any other role removes them as manager of their team, so they stop seeing its records.
- Deleting an employee is a soft delete: the login is deactivated and their team no longer reports to them. Their leave and attendance history stays readable.
- Restoring a deleted employee (`POST /employees/{id}/restore`, same permission as delete) brings back the profile and the login with the old password, unless they are terminated. A manager or department deleted in the meantime is cleared, and missing leave balances for the year are added. Their former team is not reassigned.
- A deleted employee's email stays taken. Trying to reuse it returns a 422 that names the restore endpoint.

**Import:**
- Every row is validated with the same rules as `POST /employees` and created through the same service, so imported employees get the same login and welcome email.
- Bad rows are skipped and reported with their spreadsheet row number. They never stop the rest of the file.
- Limit: 1000 rows. Imported users always get the Employee role.

**Export:** CSV with a UTF-8 BOM (opens cleanly in Excel). Cells that start with `=`, `+`, `-` or `@` are escaped against formula injection.

**Leave**
- Only working days count: Saturday, Sunday and company holidays are free.
- The start date can't be in the past, and a request can't span two calendar years.
- A request can't overlap the employee's own pending or approved leave (409).
- An unpaid leave type always has 0 days per year, whatever is sent.
- Paid leave needs enough *available* days. Available = allocated − used − days already requested and pending. Unpaid leave needs no balance.
- Approval re-checks the balance with the row locked, so two approvals at the same moment can't overspend it. The days are then counted as used.
- Only pending requests can be approved, rejected or cancelled (409 otherwise).
- Balances are created automatically for a new employee, and for everyone each 1 January.

**Attendance**
- Times use the office timezone (`COMPANY_TIMEZONE`, default Asia/Kolkata).
- A check-in after 09:30 is late. Fewer than 4 worked hours is a half day.
- One check-in and one check-out per day. No check-in on a day of approved leave.
- HR corrections need a note and record who made them. The status is recalculated from the corrected times.
- At 23:55 on each working day, everyone expected at work without a record is marked `absent`, or `on_leave` when they have approved leave.

---

## Architecture

Each request goes through thin layers, each with one job:

```
Route + middleware (auth:sanctum, active, permission:…)
  → FormRequest   validation (+ simple authorization)
  → Controller    thin: calls one service method, returns a Resource
  → Policy        record-level access (Gate::authorize)
  → Service       business rules, transactions, events
  → Repository    interface → Eloquent implementation (all queries live here)
  → Model         relations, casts
  → API Resource  response shape (hides internal fields, e.g. salary for others)
```

| Pattern / principle | Where |
|---|---|
| MVC | Models, controllers; JSON Resources are the view layer |
| Repository pattern | `app/Repositories/Contracts` (interfaces) + `Eloquent` implementations, bound in `RepositoryServiceProvider` |
| Service layer | `app/Services/*`: e.g. `LeaveRequestService` holds every leave rule |
| Dependency inversion (SOLID **D**) | Services depend on repository interfaces, injected by the container; unit tests mock them |
| Single responsibility (SOLID **S**) | One class per job: `WorkingDayCalculator`, `AttendanceRules`, `EmployeeCodeGenerator`, `Csv`, `EmployeeScope` |
| Open/closed (SOLID **O**) | New permissions are a new enum case + seeder run; no middleware or policy changes |
| Observer | Events and listeners (welcome email, leave emails, balance allocation) |
| Policy / Gate | `app/Policies/*` |
| Enums | `RoleType`, `PermissionType`, `LeaveStatus`, `AttendanceStatus`, `EmployeeStatus`, … |
| Central error handling | `App\Exceptions\ApiExceptionRenderer`: every exception becomes the standard JSON error |

```
app/
  Console/Commands/   leave:allocate, attendance:mark-absent
  Enums/              roles, permissions, statuses
  Events/ Listeners/  domain events and their reactions
  Exceptions/         BusinessException (carries its HTTP status), ApiExceptionRenderer
  Http/Controllers/Api/V1/   one controller per resource
  Http/Middleware/    permission, role, active user, security headers
  Http/Requests/      validation per action
  Http/Resources/     response shapes
  Jobs/               ImportEmployeesJob, ExportEmployeesJob, MarkAbsentEmployeesJob
  Mail/               mailables (views in resources/views/mail)
  Models/             Eloquent models
  Policies/           record-level authorization
  Repositories/       Contracts/ + Eloquent/
  Services/           business logic
  Support/            small single-purpose helpers
config/company.php    working week, office hours, timezone
```

---

## Events, listeners, jobs and queues

The queue driver is `database` (jobs table). Failed jobs are kept in `failed_jobs`.

| Trigger | Event | Listener / job | Queued |
|---|---|---|---|
| Employee created (API or import) | `EmployeeCreated` | `SendWelcomeEmail` (encrypted payload: it holds the temporary password) | yes |
| Employee created | `EmployeeCreated` | `AllocateInitialLeaveBalances` | no (same request) |
| Leave applied | `LeaveRequestSubmitted` | `NotifyApproversOfLeaveRequest` (manager, or HR when there is none) | yes, 3 tries |
| Leave approved / rejected | `LeaveRequestReviewed` | `NotifyEmployeeOfLeaveDecision` | yes, 3 tries |
| `POST /employees/import` | | `ImportEmployeesJob` | yes |
| `POST /employees/export` | | `ExportEmployeesJob` | yes |
| Import / export finished | `DataTransferFinished` | `NotifyDataTransferResult` | yes |
| Schedule, daily 23:55 (office time) | | `MarkAbsentEmployeesJob` | yes |
| Schedule, 1 January | | `leave:allocate` | no |

Events are dispatched only after the database transaction commits (`ShouldDispatchAfterCommit`), so a listener never sees data that was rolled back.

---

## Database

15 migrations, with foreign keys, unique constraints and indexes.

| Table | Purpose | Key relationships |
|---|---|---|
| `users` | Logins | belongs to `roles` |
| `roles`, `permissions`, `permission_role` | RBAC | role ↔ permission many-to-many |
| `departments` | Departments (soft delete) | has many employees |
| `employees` | Employee profiles (soft delete) | belongs to user, department, manager (self-reference) |
| `data_transfers` | Import/export jobs and their results | belongs to user |
| `holidays` | Company holidays (unique date) | |
| `leave_types` | Leave types (unique code) | |
| `leave_balances` | Days per employee, type and year (unique together) | belongs to employee, leave type |
| `leave_requests` | Leave applications and their review | belongs to employee, leave type, reviewer (user) |
| `attendances` | One row per employee per day (unique together) | belongs to employee, corrector (user) |
| `personal_access_tokens`, `jobs`, `failed_jobs`, `cache`, `sessions` | Framework tables | |

---

## Testing

```bash
php artisan test
```

**293 tests, 1395 assertions.** They run on an in-memory SQLite database, so no setup is needed. Every test starts from the seeded roles and default permissions, like a fresh install.

- **Feature tests** (`tests/Feature`) call the real HTTP endpoints. They check:
  - status codes, the JSON shape and the database state;
  - 401/403 for every role, team scope and own-record rules;
  - validation and conflict errors;
  - queued jobs, emails and scheduled commands (`Queue::fake`, `Mail::fake`, `travelTo` for dates and office time).
- **Unit tests** (`tests/Unit`) cover pure logic with mocked repositories: the working-day calculator, attendance rules, leave review rules, middleware, the employee policy, CSV escaping, and the auth and department services.

Test names read as specifications, for example `test_a_manager_cannot_review_another_team` and `test_paid_leave_needs_enough_balance_counting_pending_days`.

Code style: `vendor/bin/pint --test` (Laravel Pint).

---

## Security

- **Login:** Sanctum tokens expire after 24 hours. Login is limited to 5 tries per minute per email and IP. A deactivated account is blocked on its next request (`active` middleware).
- **Passwords:** stored hashed, never returned. Users can change their password, which logs out their other devices.
- **Access control:** every protected route has route-level permission middleware *and* policies at record level, plus team scoping in every list query.
- **Rate limit:** 60 requests per minute per user on the whole API.
- **Input:** all input is validated with FormRequests; no mass assignment of request data; no raw SQL that uses user input; the sort column is checked against an allowed list.
- **Files:** uploads are CSV/TXT only, at most 2 MB, stored on a private disk under generated names. Exports are downloadable only through the authorized endpoint.
- **Responses:** errors never include stack traces (extra detail only when `APP_DEBUG=true`). Every response sets `X-Content-Type-Options`, `X-Frame-Options` and `Referrer-Policy` headers, plus HSTS over HTTPS.
- **CORS:** only the origins in `CORS_ALLOWED_ORIGINS`.
- **Dependencies:** `composer audit` and `npm audit` report no known vulnerabilities.

---

## Configuration

Besides the usual Laravel settings, `.env.example` has:

| Variable | Default | Meaning |
|---|---|---|
| `SANCTUM_EXPIRATION` | `1440` | Token lifetime in minutes |
| `CORS_ALLOWED_ORIGINS` | `http://localhost:3000,http://localhost:5173` | Web app origins allowed to call the API |
| `COMPANY_WEEKEND_DAYS` | `6,7` | Weekly days off (ISO: 6 = Saturday, 7 = Sunday) |
| `COMPANY_OFFICE_START` | `09:30` | Check-ins after this time are late |
| `COMPANY_HALF_DAY_HOURS` | `4` | Fewer worked hours than this is a half day |
| `COMPANY_TIMEZONE` | `Asia/Kolkata` | Office clock for attendance, "today" and the schedule (the app itself stores UTC) |
| `QUEUE_CONNECTION` | `database` | Queue driver |
| `MAIL_MAILER` | `log` | `log` writes emails to `storage/logs/laravel.log`; `smtp` sends them (see Email under Quick start) |
| `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD` | Mailtrap sandbox host and port, empty login | SMTP server details, used when `MAIL_MAILER=smtp` |

**After deploying a new version:** run `php artisan migrate` and `php artisan db:seed --class=PermissionSeeder`. The seeder adds new permissions with their default roles and leaves the Admin's earlier changes alone.

---

## Assignment checklist

| Requirement | Implementation |
|---|---|
| Authentication & authorization | Sanctum tokens; permission middleware + policies |
| Role-based access via middleware | `permission:` (`EnsureUserHasPermission`), `role:` (`EnsureUserHasRole`), `active` |
| MVC | Models, thin controllers, API Resources |
| CRUD | Departments, employees, holidays, leave types, permissions; leave and attendance workflows |
| Tables & relationships | 15 migrations; one-to-many, many-to-many, self-referencing, soft deletes |
| REST APIs | Versioned under `/api/v1`, proper verbs and status codes, paginated lists |
| Validation & exception handling | FormRequests; `ApiExceptionRenderer` and `BusinessException` |
| Design patterns & SOLID | Repository, service layer, observer (events), policies, enums, DI via interfaces |
| Events, listeners, jobs, queues | 4 events, 5 listeners, 3 jobs, database queue, scheduler |
| Unit & feature tests | 293 tests (`tests/Unit`, `tests/Feature`) |
| Git history | One commit per module |
| README, migrations, seeders | This file, `database/migrations`, `database/seeders` (demo data in non-production only) |
