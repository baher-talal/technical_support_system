# Technical Support Management System (Help Desk)

A Laravel 12 / PHP 8.2 help-desk for an organisation's IT department. Employees open **tickets** (a device fault, or a request for supplies); the IT General Manager approves and assigns a technician; the technician fixes the issue and issues supplies; the requester rates the result. The system also keeps the company's **device inventory** and the **Computer ERP System** inventory, the organisational structure (**sectors → departments → users**), reports, an activity log and automatic backups.

The interface is Arabic (RTL) with light/dark mode.

---

## Contents
1. [Features](#1-features)
2. [Requirements](#2-requirements)
3. [Installation](#3-installation)
4. [Configuration](#4-configuration)
5. [Roles and permissions](#5-roles-and-permissions)
6. [How tickets work](#6-how-tickets-work)
7. [Modules guide](#7-modules-guide)
8. [Excel import / export](#8-excel-import--export)
9. [Artisan commands](#9-artisan-commands)
10. [Backups and the scheduler](#10-backups-and-the-scheduler)
11. [Offline / internal network use](#11-offline--internal-network-use)
12. [Security notes](#12-security-notes)
13. [Upgrading an existing database](#13-upgrading-an-existing-database-data-is-kept)
14. [Project structure and database](#14-project-structure-and-database)
15. [Troubleshooting](#15-troubleshooting)

---

## 1. Features

**Tickets**
- Two kinds: *fault / device repair* and *supplies request* (printer, keyboard, mouse, printer ink, other).
- Approval flow, assignment to a technician, re-assignment, comments, re-opening, solution rating (1–5), WhatsApp sharing, deletion (by permission).
- Priority-based target resolution time (SLA) with an **Overdue** indicator.
- A ticket can be created on behalf of another user, and linked to one of the department's devices.
- Complete tracking log for every step; in-app notifications with a sound, refreshed every 15 seconds.

**Devices**
- Two inventories with the same form: **Company devices** and **Computer ERP System**.
- Fields: department, device name, employee, serial, IP, **Subnet Mask**, **Default Gateway**, MAC, CPU, RAM, storage, OS, **Username**, **Password** (stored encrypted), notes. Building / floor / room come from the department.
- Table or card view, search, filters, Excel import and export.
- **Maintenance history** per company device: all its tickets, repair and supplies counts, average resolution time, 12-month failure chart, issued supplies, and a **"frequent failures"** flag to help decide on replacement. The list can be sorted by most failures.
- **QR labels**: print labels for devices; scanning one opens a new ticket already linked to that device.

**People and structure**
- Users, roles, per-user permission overrides, enable/disable accounts (deleting a user only disables them, to keep ticket history).
- **One account in several departments** (primary + additional departments, one unique email).
- Users page search and filters: name, email, phone, department, sector, role, status.
- Sectors (with a sector head who sees all tickets of the sector's departments) and departments (building / floor / room).
- Excel export/import for **users, departments and sectors**.

**Management**
- Dashboard (metrics and charts) and reports (by sector, by department, by type, technician performance, SLA).
- Activity log (who did what and when), kept for one year.
- Daily automatic database backup plus manual backup, download and delete from the UI.
- "My account" page for password and phone.

---

## 2. Requirements

| Item | Requirement |
|---|---|
| PHP | 8.2 or newer |
| Database | MySQL / MariaDB (recommended; XAMPP works) |
| Composer | 2.x |
| PHP extensions | `mbstring`, `openssl`, `pdo_mysql`, `fileinfo`, `xml`, `dom`, `simplexml`, `zip`, `gd` (the last two are needed by Excel) |
| Web server | Apache (XAMPP) or `php artisan serve` for testing |
| Internet | Only for installing packages and, optionally, downloading front-end assets once (see [section 11](#11-offline--internal-network-use)) |

On XAMPP enable the extensions in `php.ini` (remove the `;` before `extension=zip` and `extension=gd`) and restart Apache.

---

## 3. Installation

```bash
# 1) dependencies
composer install
composer require phpoffice/phpspreadsheet     # Excel import/export (see note below)

# 2) environment
copy .env.example .env          # Windows  (use cp on Linux/macOS)
php artisan key:generate

# 3) edit .env: database settings, APP_URL, HELPDESK_PUBLIC_URL (see section 4)

# 4) database
php artisan migrate
php artisan db:seed             # first time only: permissions, roles, sample departments, admin account

# 5) run
php artisan serve
```

> **Note — Excel library.** All Excel features (export of tickets/devices/users/departments/sectors and every import) depend on `phpoffice/phpspreadsheet`. It is declared in `composer.json`, but if your `composer.lock` is older run `composer require phpoffice/phpspreadsheet` (or `composer update phpoffice/phpspreadsheet`). Without it Excel pages fail with *Class "PhpOffice\PhpSpreadsheet\…" not found*.

**Default account (change it immediately):** `admin@admin.com` / `admin`.

**Folders that must exist and be writable** (they are part of the project): `storage/framework/views`, `storage/framework/cache/data`, `storage/framework/sessions`, `storage/logs`, `bootstrap/cache`.

**Using Apache/XAMPP:** point the virtual host (or the URL) to the project's `public` folder.

**Time zone:** `config/app.php` uses `UTC`. For Egypt set `'timezone' => 'Africa/Cairo'` so that times and SLA calculations match local time.

---

## 4. Configuration

### `.env`
| Key | Meaning |
|---|---|
| `APP_KEY` | Generated by `key:generate`. **Never change it afterwards** — device passwords are encrypted with it. Keep it together with your backups. |
| `APP_DEBUG` | `false` on a live server. |
| `APP_URL` | The site address. |
| `DB_*` | Database connection (use `mysql`, not the default `sqlite`). |
| `HELPDESK_PUBLIC_URL` | The address employees use, e.g. `http://192.168.1.10`. It is written inside QR labels. If empty, the address of the page used to print the labels is used (a warning shows if that is `localhost`). |

### `config/helpdesk.php`
| Key | Meaning |
|---|---|
| `sla_hours` | Target resolution hours per priority (urgent 4, high 8, normal 24, low 72). |
| `device_alert` | `repairs` (default 3) fault tickets within `days` (default 180) flag a device as **frequent failures**. |
| `backup_keep` | Number of backups kept (default 14). |
| `public_url` | Reads `HELPDESK_PUBLIC_URL`. |
| `country_code` | Country code for WhatsApp numbers (Egypt `20`). |
| `buildings` | Building list (A, B, C). |
| `statuses`, `categories`, `items`, `priorities` | Labels used across the interface. |
| `permissions`, `roles` | The permission catalogue and default roles (applied by the seeder). |
| `audit_actions`, `audit_subjects` | Labels shown in the activity log. |

---

## 5. Roles and permissions

Roles are editable from **Permissions**; any individual user can also get custom permissions on top of the role.

| Permission | Meaning |
|---|---|
| `users.manage` | Manage users, departments, sectors (including their Excel import/export) |
| `roles.manage` | Manage roles and permissions |
| `tickets.create` | Create tickets |
| `tickets.approve` | Approve / reject tickets and assign technicians |
| `tickets.view_department` | See tickets of own departments |
| `tickets.view_all` | See all tickets |
| `tickets.create_for_others` | Create a ticket for any user in any department |
| `tickets.delete` | Delete tickets |
| `devices.view / manage / export / import` | Company devices |
| `system_devices.view / manage / export / import` | Computer ERP System |
| `reports.view` | Reports |
| `dashboard.view` | Dashboard |
| `audit.view` | Activity log (admin only by default) |
| `backup.manage` | Backups (admin only by default) |

Default roles: **System administrator** (everything), **IT General Manager** (approves tickets, manages devices, reports), **Head of sector**, **General manager**, **Department manager**, **Employee**, **Follower** (read-only monitoring), **Technician**.

A user sees a ticket if: they created it or it is theirs, they are the assigned technician, it belongs to one of their departments (with `tickets.view_department`), it belongs to a department of a sector they head, or they have `tickets.view_all`.

---

## 6. How tickets work

```
Employee creates ticket ─► IT General Manager approves (assigns a technician) or rejects
                                   │
                                   ▼
        Technician starts work ─► issues supplies (optional) ─► resolves with a note
                                   │
                                   ▼
              Requester rates (1–5) or re-opens the ticket
```

| Status | Meaning |
|---|---|
| Pending approval | Waiting for the IT General Manager |
| Rejected | Declined with a note |
| Assigned | Waiting for the technician to start |
| In progress | Being repaired |
| Resolved | Closed; can be rated or re-opened |

- **Who can be assigned:** active members of the approver's department, except administrators and the IT General Manager role.
- **Re-opening** (requester or an approver) returns the ticket to *assigned* (or *pending approval* if it has no technician) and clears the rating.
- **Department of the ticket:** your department; if you belong to several departments you pick one; users with `tickets.create_for_others` pick any department and any member as the requester.
- **Notifications:** approvers, the sector head, the requester and the technician are notified at each step.

---

## 7. Modules guide

### Tickets
List with filters (status, type, priority, department, sector, dates, mine, assigned to me, overdue, search), Excel export, ticket page with log, comments, supplies issued and actions according to your permissions.

### Company devices / Computer ERP System
- **Add / edit:** department, name, employee (only users who belong to that department), network data, **Username / Password**, notes.
- **Password:** stored encrypted; it never appears in the page source or the list. Users with the *manage* permission press **Show** in the device window (visible for 30 seconds); **every view is written to the activity log**. Leave the field empty when editing to keep the stored password, or tick *Delete stored password*. Passwords are never exported.
- **Maintenance history (company devices):** open the device window → *Maintenance history*, or from any ticket linked to the device.
- **QR labels:** *Print labels* from the company devices page; set `HELPDESK_PUBLIC_URL` first. Scanning requires login; after login the ticket form opens with the device selected.

### Users
- Search by name / email / phone / department name; filter by department, sector, role, status.
- **Primary department** + **Additional departments** on the same account. A multi-department user sees tickets of all their departments, chooses the department when creating a ticket and can be the employee of devices in any of them.
- Custom permissions per user; disable instead of delete.

### Departments and sectors
- Departments: name, sector, building (A/B/C), floor, room. A department with users or devices cannot be deleted.
- Sectors: a head (sees all tickets of the sector) and the departments that belong to it.

### Dashboard and reports
Dashboard: totals, last 14 days (new vs resolved), tickets by status, latest tickets. Reports: by sector, by department, by type, technician performance and SLA, with Excel export of tickets.

### Activity log and backups
- Activity log: filter by user, action, subject type, dates and a text search on the subject; entries older than one year are removed weekly.
- Backups: create, download, delete; the newest 14 are kept.

---

## 8. Excel import / export

General rules: formats `.xlsx` / `.xls` / `.csv`, up to 5 MB and 5000 rows per file, 10 imports per minute. Columns are recognised by their **header text** (download the template from the import window). An **empty cell keeps the existing value**. Invalid rows are skipped and the first 15 reasons are shown. Write phone numbers as text so the leading zero is kept. The whole import runs in one transaction and a summary is added to the activity log.

### Devices (`Company devices` and `Computer ERP System`)
Columns: `الإدارة` (department, required), `اسم الجهاز` (required), `بريد الموظف`, `اسم الموظف`, `السيريال`, `IP Address`, `Subnet Mask`, `Default Gateway`, `MAC Address`, `المعالج`, `الذاكرة`, `التخزين`, `نظام التشغيل`, `Username`, `Password`, `ملاحظات`.
Existing devices are matched by **serial** (or by name + department when no serial). The employee e-mail must belong to the device's department. Username and Password are accepted on import but **never exported**.

### Departments
Columns: `الإدارة` (name, required), `القطاع` (existing sector), `المبنى` (A/B/C), `الدور`, `رقم الغرفة`. Matched by name. A **new** department needs building, floor and room.

### Sectors
Columns: `القطاع` (name, required), `بريد رئيس القطاع` (active user), `الإدارات` (existing department names separated by comma). Matched by name. When `الإدارات` is filled, exactly those departments belong to the sector (moved from their current sector); empty keeps them.

### Users
Columns: `الاسم`, `البريد` (required, the match key), `الهاتف`, `الدور` (role name), `الإدارة الرئيسية`, `إدارات إضافية` (comma separated), `الحالة` (نشط / معطل), `كلمة المرور`.
Existing users are updated; new users need name, role and a password of at least 8 characters. Only a system administrator can touch administrator accounts; you cannot disable your own account. The export filters follow the users page filters; **passwords are never exported**.

---

## 9. Artisan commands

| Command | Purpose |
|---|---|
| `php artisan migrate` | Create/upgrade tables (only adds; see section 13) |
| `php artisan db:seed` | Permissions, roles, sample departments, admin account (safe to re-run; keeps your customisations) |
| `php artisan backup:db` | Create a SQL backup now |
| `php artisan schedule:run` | Run due scheduled tasks (call it every minute) |
| `php artisan assets:install` | Download Bootstrap, icons and the Cairo font to `public/vendor` for offline use |
| `php artisan devices:extract-credentials` | Preview copying `Username: … Password: …` written in device notes to the new fields |
| `php artisan devices:extract-credentials --apply` | Do it (only for devices whose fields are empty; notes stay) |
| `php artisan devices:extract-credentials --apply --strip-notes` | Do it and remove those lines from the notes |
| `php artisan optimize:clear` | Clear caches (after changing `.env` or config) |

---

## 10. Backups and the scheduler

- **Manual:** the *Backup* page or `php artisan backup:db`. Files are stored in `storage/app/private/backups` (newest 14). A backup is a full SQL dump of every table, with `DROP TABLE` + `CREATE TABLE` + data. Device passwords inside it are encrypted (keep `APP_KEY`).
- **Automatic (daily 02:00):** requires the scheduler to run every minute. On Windows create a **Task Scheduler** task that runs `php artisan schedule:run` from the project folder every minute (for testing use `php artisan schedule:work`). On Linux add `* * * * * cd /path && php artisan schedule:run >> /dev/null 2>&1` to cron.
- **Restore:** import the `.sql` in phpMyAdmin, or `gunzip < backup.sql.gz | mysql -u USER -p DBNAME`. After restoring an older backup run `php artisan migrate` to apply newer migrations.
- The activity log keeps one year (weekly clean-up by the same scheduler).

---

## 11. Offline / internal network use

The pages load Bootstrap, Bootstrap Icons and the Cairo font. Until they exist locally they are loaded from public CDNs, so **on a network without internet run this once on a machine that has internet** and deploy the generated `public/vendor` folder:

```bash
php artisan assets:install
```

The QR code generator is bundled in the project (`public/vendor/qr`) and needs no internet.

---

## 12. Security notes

- Change the default `admin@admin.com` / `admin` account first.
- `APP_DEBUG=false` and a dedicated database user (not `root`) on a live server.
- Device passwords: encrypted with `APP_KEY`, not shown in lists, revealed only on request to users with *manage* permission and logged. If `APP_KEY` is lost or changed they can no longer be decrypted (the page shows an empty value instead of failing).
- Login, import and password-reveal routes are rate limited. Disabling a user logs them out immediately.
- The activity log records logins (including failures), changes, imports, backups and password views.
- Keep the SQL backup files out of any publicly reachable folder; they contain all data and password hashes.

---

## 13. Upgrading an existing database (data is kept)

1. `php artisan backup:db` (a full SQL backup; the project also ships a `backup-*.sql` in its root).
2. `composer install` (and `composer require phpoffice/phpspreadsheet` if Excel classes are missing).
3. `php artisan migrate`. The migrations only **add**: four columns on `devices` (`subnet_mask`, `default_gateway`, `username`, `password`), the `department_user` table (filled from each user's current department) and performance indexes. Nothing is deleted or rewritten.
4. Optional: `php artisan devices:extract-credentials` (preview) then `--apply`.
5. Restoring the shipped SQL on a new database: import it, then run `php artisan migrate`.

---

## 14. Project structure and database

```
app/
  Console/Commands/     BackupDatabase, InstallAssets, ExtractDeviceCredentials
  Http/Controllers/     Ticket, Device, Admin, AdminSheet (Excel), Dashboard, Report, Audit, Backup, Employee, Profile, Auth, Notification
  Http/Middleware/      CheckPermission, EnsureActive
  Http/Requests/        Form Requests for the ticket actions
  Models/               User, Role, Permission, Department, Sector, Device, Ticket, TicketLog, TicketSupply, AppNotification, AuditLog
  Policies/             TicketPolicy (view / work / reopen / rate)
  Services/             TicketWorkflow, TicketExporter, DeviceMaintenance
  Support/              Audit, XlsxExport, SheetImport
config/helpdesk.php     Settings, permissions and default roles
database/migrations/    Schema (additive migrations)
database/seeders/       Permissions, roles, sample data, admin
resources/views/        Blade views (layouts, tickets, devices, admin, partials)
routes/web.php          Routes   |   routes/console.php   Scheduled tasks
public/vendor/          Local front-end assets (qr + assets:install output)
```

Tables: `users`, `roles`, `permissions`, `permission_role`, `permission_user` (per-user overrides), `departments`, `department_user`, `sectors`, `devices`, `tickets`, `ticket_logs`, `ticket_supplies`, `app_notifications`, `audit_logs`, `migrations`, `password_reset_tokens` (plus session/cache tables if configured).

Request flow for tickets: `TicketController` (HTTP only) → Form Requests (validation + authorisation) → `TicketPolicy` → `TicketWorkflow` (state change, log, notifications).

---

## 15. Troubleshooting

| Problem | Fix |
|---|---|
| *Please provide a valid cache path* | A `storage/framework/views` (or `cache/data`, `sessions`) folder is missing. Create them, then `php artisan optimize:clear`. |
| *Class "PhpOffice\PhpSpreadsheet\…" not found* | `composer require phpoffice/phpspreadsheet`, and enable the `zip` and `gd` extensions in `php.ini`. |
| *Could not read the file* when importing | Use the downloaded template; save as `.xlsx` or `.csv`; keep the header row. |
| QR labels point to `localhost` | Set `HELPDESK_PUBLIC_URL` in `.env` (e.g. `http://192.168.1.10`), then `php artisan config:clear`. |
| Pages look unstyled with no internet | Run `php artisan assets:install` once on a machine with internet and deploy `public/vendor`. |
| Device password shows an empty value | `APP_KEY` differs from the one used when it was saved; restore the original key or re-enter the passwords. |
| Times are 2–3 hours off | Set the time zone in `config/app.php` to `Africa/Cairo`. |
| Automatic backup does not run | The scheduler task (`php artisan schedule:run` every minute) is not configured. |
| 419 / session expired | Clear browser cookies, make sure `storage/framework/sessions` is writable. |
