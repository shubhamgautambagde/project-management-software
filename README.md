# 018 — Project Management Software (FlowBoard PM)

Core PHP 8.3 + MySQL 8, no framework, no Composer, vanilla CSS/JS. Kanban project
management for agencies and distributed teams.

## Features (implemented & working)
- **Auth & roles** — register/login/logout, password reset tokens, session hardening
  (HttpOnly/SameSite, regeneration, login rate-limit), CSRF on every state change.
  Workspace roles: owner/admin/manager/member/viewer. Project roles: manager/member/viewer.
  System admin area (users, audit log, integration status).
- **Workspaces** — multi-workspace per user, member management by email, workspace
  settings (name/currency/timezone), workspace switcher.
- **Projects & boards** — CRUD, archive statuses, workspace vs **private** visibility
  (private = project members + owner/admin only), progress bars, search/filter/pagination.
- **Kanban** — To Do / In Progress / Review / Done columns, HTML5 drag-and-drop
  (JSON endpoint with optimistic-lock version check, so concurrent moves conflict
  safely with HTTP 409) plus a keyboard-accessible Move control on every card.
- **Tasks/subtasks** — status/priority/assignee/due date/estimate/milestone/parent,
  global list with search + status/priority/assignee/overdue filters, sort, pagination,
  CSV export. Done tasks reopen via In Progress (done→todo is rejected).
- **Dependencies** — same-project only, **circular dependencies rejected**, blocked-by
  warnings, overdue-dependency report.
- **Milestones** — CRUD, mark done/reopen, per-milestone progress.
- **Comments & attachments** — comments notify the assignee in-app; attachments go to
  local private storage (`storage/private/`, random names, 5 MB cap, extension allow-list),
  downloads are authorization-checked.
- **Time entries** — log minutes per task; totals per task, project and member.
- **Dashboard & reports** — project/task/overdue metrics from real data, my tasks,
  overdue list, project progress, workload (open/overdue/estimated), time by member.
- **Notifications** — in-app only (assignment, status change, comments, overdue via cron).
- **Public pages** — landing, sample pricing, FAQ, privacy/terms placeholders for owner review.
- **Account** — profile, password change, JSON data export.
- **Cron** — `scripts/cron.php` (CLI) creates deduped daily overdue notifications.

## Sample pricing (INR)
Starter **₹0/month** · Team **₹999/month** · Business **₹2,499/month**.
These are sample prices for demonstration. Plan limits are not enforced and
there is no checkout — connect a payment provider and set real prices before
selling subscriptions.

## Static demo
`demo/index.html` is a self-contained static product demo for GitHub Pages.
The full PHP/MySQL application does not run on GitHub Pages; it needs your
own PHP hosting (see Production install below).

## Not connected (honestly labeled in the UI)
- **Email/SMS notifications: NOT connected.** No mail is sent or faked. Password-reset
  links are shown only in demo mode; in production connect a mail provider first.
- **Payments: NOT connected.** Pricing on the site is **sample pricing**; there is no checkout.
- **Calendar sync / external file storage: NOT connected.** Attachments use local private storage.
- Demo/sample data is fictional and labeled as such.

## Quick demo (SQLite fallback, labeled)
```bash
php -S localhost:8080 -t public
# open http://localhost:8080
```
With no `config.php`, the app runs in demo mode on SQLite (`storage/demo.sqlite`,
auto-created with sample data) and shows a demo banner.
Sample demo accounts (fictional, demo only):
- `admin@demo.local` / `DemoAdmin123!` (system admin + workspace owner)
- `manager@demo.local` / `DemoManager123!`
- `member@demo.local` / `DemoMember123!`

Delete `storage/demo.sqlite` to reset the demo.

## Production install (MySQL + cPanel/shared hosting)
1. In cPanel: select PHP 8.3, enable extensions `pdo_mysql`, `mbstring`, `fileinfo`.
2. Create a MySQL database + user (least privileges: SELECT/INSERT/UPDATE/DELETE/CREATE/ALTER/INDEX on that DB).
3. Upload the app **outside** `public_html` if possible; set the domain document root to the app's `public/` folder.
   If you cannot change the docroot, upload so `public/` contents are in `public_html` and keep
   `app/`, `config.php`, `storage/` above `public_html`, adjusting the `require` path in `index.php`/`install.php`.
4. Import `database/schema.sql` via phpMyAdmin (MySQL 8, InnoDB, utf8mb4).
5. Copy `config.example.php` to `config.php` in the app root (never inside `public/`),
   set `driver => 'mysql'`, `demo => false`, and your DB credentials. Never commit `config.php`.
6. Make `storage/private/` writable by PHP (755/775 as your host requires).
7. Visit `/install.php` once to create the first admin + workspace, then **delete `public/install.php`**.
   (Alternatively just register — the first user gets their own workspace; promote to admin in DB if needed.)
8. Enable HTTPS in cPanel (AutoSSL). Secure cookies turn on automatically under HTTPS.
9. Optional cron (cPanel → Cron Jobs, daily):
   `php /home/USER/app/scripts/cron.php`

## Tests
```bash
php tests/run.php        # domain rules, cycle detection, IDOR/private boards, time sums, notifications, optimistic locking
find . -name '*.php' -exec php -l {} \;
php -S localhost:8080 -t public   # HTTP smoke: /, login, dashboard, board
```
Tests use a throwaway SQLite file and never touch demo/production data.

## Structure
```
public/index.php      front controller + all pages/routes (?r=...)
public/install.php    one-time installer (delete after use)
public/assets/        app.css, app.js (drag & drop)
app/lib.php           config, PDO, schema (SQLite demo), auth, permissions, domain rules, demo seed
database/schema.sql   MySQL 8 schema
config.example.php    copy to config.php
scripts/cron.php      daily overdue notifications (CLI)
tests/run.php         test suite
storage/private/      uploaded attachments (not web-accessible)
```

## Security notes
PDO prepared statements everywhere; output escaping; CSRF tokens; workspace/project
membership checks on every record (IDOR-safe, private boards restricted); upload
allow-list + size cap + random names; audit log for key actions; password hashing via
`password_hash`. Get an independent security review before handling sensitive data.

## Known limitations / roadmap
- No email/SMS, payments, calendar sync or cloud storage until the owner connects providers.
- Board columns are the four fixed statuses (custom columns are a future step).
- No real-time collaboration; concurrent edits use optimistic locking + refresh.
- Pricing/limits are samples; plan enforcement is not implemented.
