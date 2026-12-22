<div align="center">

# 📋 FlowBoard PM

### Plan projects. Assign tasks. Ship on time.

**Kanban project management for agencies and distributed teams** — workspaces, boards, tasks, dependencies, milestones, time tracking, and workload reports in a clean core-PHP app you can host yourself.

[![PHP 8.3](https://img.shields.io/badge/PHP-8.3-777BB4?logo=php&logoColor=white)](https://www.php.net/)
[![MySQL 8](https://img.shields.io/badge/MySQL-8-4479A1?logo=mysql&logoColor=white)](https://www.mysql.com/)
[![No framework](https://img.shields.io/badge/Framework-None-success)](#-tech-stack)
[![Live Demo](https://img.shields.io/badge/Live%20Demo-Try%20it%20now-brightgreen)](https://shubhamgautambagde.github.io/project-management-software/demo/)

</div>

---

## 🚀 Live Demo

### 👉 [**Try the FlowBoard PM live demo**](https://shubhamgautambagde.github.io/project-management-software/demo/)

A **working interactive demo — try the tools in your browser**: move cards on the Kanban board, add and edit tasks, search and filter, and explore milestones and reports with sample data. No sign-up and no install needed.

> The demo is a self-contained static page (`demo/index.html`) for GitHub Pages. The full PHP/MySQL application does not run on GitHub Pages — it needs your own PHP hosting (see [Installation](#-installation)).

---

## ✨ Features

### 🏢 Workspaces & access
- **Auth & roles** — register / login / logout, password-reset tokens, and session hardening (HttpOnly/SameSite cookies, session regeneration, login rate-limiting), with CSRF protection on every state change.
- **Workspace roles** — owner / admin / manager / member / viewer; **project roles** — manager / member / viewer.
- **Multi-workspace** per user, with member management by email, workspace settings (name, currency, timezone), and a workspace switcher.
- **System admin area** — users, audit log, and integration status.
- **Account tools** — profile, password change, and JSON data export.

### 📌 Projects & Kanban
- **Projects** — create, edit, and archive, with workspace vs. **private** visibility (private = project members + owner/admin only), progress bars, search, filtering, and pagination.
- **Kanban board** — To Do / In Progress / Review / Done columns with HTML5 drag-and-drop.
- **Safe concurrent moves** — drag-and-drop uses a JSON endpoint with an optimistic-lock version check, so simultaneous moves conflict safely with HTTP 409 instead of silently overwriting each other.
- **Keyboard-accessible** Move control on every card, as an alternative to dragging.

### ✅ Tasks, dependencies & milestones
- **Tasks & subtasks** — status, priority, assignee, due date, estimate, milestone, and parent task.
- **Global task list** — search plus status / priority / assignee / overdue filters, sorting, pagination, and CSV export. Done tasks reopen via In Progress (done → to-do is rejected).
- **Dependencies** — same-project only, **circular dependencies are rejected**, with blocked-by warnings and an overdue-dependency report.
- **Milestones** — create, edit, mark done / reopen, with per-milestone progress.

### 💬 Collaboration, time & reports
- **Comments & attachments** — comments notify the assignee in-app; attachments are stored in local private storage (`storage/private/`, random file names, 5 MB cap, extension allow-list) with authorization-checked downloads.
- **Time entries** — log minutes per task, with totals per task, project, and member.
- **Dashboard & reports** — project / task / overdue metrics from real data, my tasks, overdue list, project progress, workload (open / overdue / estimated), and time by member.
- **In-app notifications** — assignment, status change, comments, and overdue items (via cron).
- **Public pages** — landing page, sample pricing, FAQ, and privacy/terms placeholders for owner review.
- **Cron job** — `scripts/cron.php` (CLI) creates deduplicated daily overdue notifications.

---

## 🛠 Tech Stack

| Layer | Technology |
|---|---|
| Backend | Core PHP 8.3 — no framework, no Composer |
| Database | MySQL 8 (InnoDB, utf8mb4) in production; labeled SQLite fallback for the local demo |
| Frontend | Vanilla CSS and JavaScript (HTML5 drag-and-drop) |
| Hosting | Any PHP hosting — cPanel / shared hosting works |
| Demo | Static HTML page on GitHub Pages (`demo/index.html`) |

---

## 💰 Pricing

| Plan | Price | Sample inclusions |
|---|---|---|
| **Starter** | **₹0/month** | Up to 5 members and 3 projects (sample limits), Kanban board & tasks, in-app notifications |
| **Team** | **₹999/month** | Unlimited projects (sample), dependencies & milestones, time tracking & workload reports, private projects & attachments |
| **Business** | **₹2,499/month** | Everything in Team (sample), priority support (sample), multiple workspaces, admin area & audit log |

> ⚠️ These are **sample prices for demonstration**. Plan limits are not enforced and there is no checkout — connect a payment provider and set your real prices before selling subscriptions.

---

## 📦 Installation

### Quick local demo (SQLite fallback, labeled)

```bash
php -S localhost:8080 -t public
# open http://localhost:8080
```

With no `config.php`, the app runs in demo mode on SQLite (`storage/demo.sqlite`, auto-created with sample data) and shows a demo banner.

Sample demo accounts (fictional, demo only):

| Role | Email | Password |
|---|---|---|
| System admin + workspace owner | `admin@demo.local` | `DemoAdmin123!` |
| Manager | `manager@demo.local` | `DemoManager123!` |
| Member | `member@demo.local` | `DemoMember123!` |

Delete `storage/demo.sqlite` to reset the demo.

### Production install (MySQL + cPanel / shared hosting)

1. In cPanel, select **PHP 8.3** and enable the extensions `pdo_mysql`, `mbstring`, and `fileinfo`.
2. Create a MySQL database and user with least privileges (SELECT / INSERT / UPDATE / DELETE / CREATE / ALTER / INDEX on that database only).
3. Upload the app **outside** `public_html` if possible, and set the domain document root to the app's `public/` folder. If you cannot change the document root, upload so the `public/` contents are in `public_html` and keep `app/`, `config.php`, and `storage/` above `public_html`, adjusting the `require` path in `index.php` / `install.php`.
4. Import `database/schema.sql` via phpMyAdmin (MySQL 8, InnoDB, utf8mb4).
5. Copy `config.example.php` to `config.php` in the app root (never inside `public/`), set `driver => 'mysql'`, `demo => false`, and your database credentials. **Never commit `config.php`.**
6. Make `storage/private/` writable by PHP (755/775, as your host requires).
7. Visit `/install.php` once to create the first admin and workspace, then **delete `public/install.php`**. (Alternatively, just register — the first user gets their own workspace; promote to admin in the database if needed.)
8. Enable HTTPS in cPanel (AutoSSL). Secure cookies turn on automatically under HTTPS.
9. Optional daily cron (cPanel → Cron Jobs):
   ```bash
   php /home/USER/app/scripts/cron.php
   ```

### Tests

```bash
php tests/run.php        # domain rules, cycle detection, IDOR/private boards, time sums, notifications, optimistic locking
find . -name '*.php' -exec php -l {} \;
php -S localhost:8080 -t public   # HTTP smoke test: /, login, dashboard, board
```

Tests use a throwaway SQLite file and never touch demo or production data.

---

## 🧪 Demo vs. Full App — Honest Limits

Nothing here is faked; the UI labels these limits plainly.

| Area | Browser demo | Full app |
|---|---|---|
| Data | Sample data in your browser only | Real data in your MySQL database |
| Attachments | File name/size noted only — **not uploaded or stored** | Stored in private local storage with authorization-checked downloads |
| Notifications | In-app only; **email/SMS not connected** | In-app only until you connect a mail/SMS provider — no mail is sent or faked |
| Payments | No checkout; sample pricing only | **Payments not connected** — connect a provider before selling |
| Calendar / cloud storage | Not connected | **Not connected** — attachments use local private storage |

- **Password-reset links** are shown only in demo mode; in production, connect a mail provider first.
- Demo/sample data is fictional and labeled as such.

---

## 📁 Project Structure

```text
project-management-software/
├── public/
│   ├── index.php          # Front controller + all pages/routes (?r=...)
│   ├── install.php        # One-time installer (delete after use)
│   └── assets/            # app.css, app.js (drag & drop)
├── app/
│   └── lib.php            # Config, PDO, schema (SQLite demo), auth, permissions, domain rules, demo seed
├── database/
│   └── schema.sql         # MySQL 8 schema
├── demo/
│   └── index.html         # Static interactive demo for GitHub Pages
├── scripts/
│   └── cron.php           # Daily overdue notifications (CLI)
├── tests/
│   └── run.php            # Test suite
├── storage/private/       # Uploaded attachments (not web-accessible)
└── config.example.php     # Copy to config.php
```

---

## 🔐 Security Notes

- PDO **prepared statements** everywhere; output escaping throughout.
- **CSRF tokens** on every state-changing request.
- Workspace/project **membership checks on every record** (IDOR-safe; private boards restricted).
- Upload **allow-list + size cap + random file names**; downloads are authorization-checked.
- **Audit log** for key actions; passwords hashed with `password_hash`.
- Session hardening: HttpOnly/SameSite cookies, regeneration, and login rate-limiting.

> Get an independent security review before handling sensitive data.

---

## 🗺 Roadmap & Owner Setup Checklist

**Before selling or going live, the owner should:**

- [ ] Connect an email (and, if needed, SMS) provider for notifications and password resets.
- [ ] Connect a payment provider, set real prices, and implement plan-limit enforcement if you sell subscriptions.
- [ ] Review and replace the privacy/terms placeholders.
- [ ] Delete `public/install.php` after setup and enable HTTPS.

**Known limitations / future steps:**

- No email/SMS, payments, calendar sync, or cloud storage until the owner connects providers.
- Board columns are the four fixed statuses (custom columns are a future step).
- No real-time collaboration; concurrent edits use optimistic locking plus refresh.
- Pricing and limits are samples; plan enforcement is not implemented.

---

<div align="center">

**FlowBoard PM** — built by **Shubham Bagde** · [github.com/shubhamgautambagde](https://github.com/shubhamgautambagde)

Core PHP 8.3 + MySQL 8 · Vanilla CSS/JS · No framework, no Composer

</div>
