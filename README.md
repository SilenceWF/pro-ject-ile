# pro-ject-ile

**Project, task and process management for companies that run on an intranet.**
Projects with teams and departments, tasks with subtasks, a Kanban board, a Gantt chart, a calendar,
notifications and a morning summary, plus an append-only, hash-chained audit trail that serves as
ISO/IEC 27001 evidence. Each company runs it with its own logo, colours, departments and people
through a **company pack**.

[Ελληνικά](README.el.md)

## Features

- **Projects:** key and numbering (`WEB-12`), owner, start/due dates, status, next action with a date, members-only or company-wide visibility, archive.
- **Members by person or by department:** add a whole department and every member of it can see the project and work on its tasks. Roles: lead, editor, viewer.
- **Tasks:** subtasks, checklist, assignee and/or department, priority, start and due dates, estimate, dependencies, comments with `@mentions`, files (kept on the server, served only after a permission check).
- **Five views:** list with filters, Kanban board with drag and drop and custom columns, Gantt with dependency arrows (drag to reschedule), month calendar, and project history.
- **Time tracking:** a timer on every task (one running per person, shown in the header), time added by hand (`1:30`, `1.5`, `90m`) and a weekly timesheet; time against the estimate per task, department and project, with Excel exports. Each person's hours are visible only to them, the project leads and admins; everyone else sees totals. Entries lock after a set number of days, and admin corrections are audited.
- **Wiki:** a wiki in every project and company spaces (e.g. "Quality procedures") with their own readers and editors. A visual editor (headings, lists, checklists, tables, images, links), a page tree, every save kept as a version with side-by-side comparison and restore, search without accents or capitals, `[[Page]]` and task-code (`GRA-5`) links with backlinks, files, comments with @mentions and PDF. Pages are stored as structured documents and rendered with an allow-list, so no HTML or script from a page ever runs.
- **My work:** everything assigned to me or my departments, grouped as overdue, today, next 7 days, later.
- **Notifications:** in the app and by email (Microsoft 365 Graph or SMTP): assignment, done, blocked, mentions. A **morning summary** for project leads on working days.
- **Light and dark theme**, with colours per theme set by the company pack. Greek and English.
- **Admin:** overview of open and late work per project and per department, users and roles, departments with a team mailbox, settings, system check, audit log with integrity check.
- **Process engine:** request processes built in the app with a **visual builder** (drag-and-drop form steps and fields, conditional questions, who sees which field, stages, departments and default tasks, live preview, draft → publish with versions) or defined in the company pack: a multi-step form with conditional questions, numbering (`NPD-2026-001`), stages with references and a **flow** (skipped stages, parallel stages, gates, routes by decision, drawn as a draggable diagram), coordinators who form a team of departments (default tasks created once), decisions, questions to the requester answered in the app, and a design-record PDF. Each department sees **only its own tasks and the fields meant for it**.
- **Microsoft 365:** sign-in, mail through Graph, and a nightly directory sync (new people wait for approval; leavers are deactivated, with a safety brake). Excel/CSV user import.
- **Exports:** Excel (project tasks, overview, requests) and PDF (project card, design record).
- **Security:** Microsoft Entra ID sign-in, server-side permission checks, append-only audit log (database triggers), no external CDNs.

**Coming next:** a Microsoft Teams tab.

## Quick start (local, about 2 minutes)

Requirements: PHP 8.3+ with `intl`, `zip`, `xml`, `gd`, `mbstring`, `fileinfo`, `pdo_sqlite` (or `pdo_mysql`); Composer; Node 20+. **Admin → Settings → System check** lists anything missing.

```bash
git clone https://github.com/SilenceWF/pro-ject-ile.git && cd pro-ject-ile
```

```bash
composer install && npm install && npm run build
```

```bash
cp .env.example .env && php artisan key:generate && touch database/database.sqlite && php artisan migrate
```

```bash
php artisan pack:install packs/demo && php artisan demo:seed
```

```bash
php artisan serve
```

Open http://localhost:8000 and sign in with a demo account (password `password`):

| Role | Email |
| --- | --- |
| Administrator | `admin@helios-foods.example` |
| Project manager | `manager@helios-foods.example` |
| Member (Quality) | `quality@helios-foods.example` |
| Auditor (read-only) | `auditor@helios-foods.example` |

The demo company and every person in it are fictional.

## Run with Docker (app + scheduler + MySQL + Nginx)

```bash
cp .env.example .env
```

Edit `.env`: set `APP_URL`, `DB_PASSWORD`, `DB_ROOT_PASSWORD`, and set `APP_KEY` to the output of `docker run --rm php:8.3-cli php -r "echo 'base64:'.base64_encode(random_bytes(32));"`. Then:

```bash
docker compose up -d --build
```

```bash
docker compose exec app php artisan pack:install packs/demo
```

The app is on port `8080` (change `HTTP_PORT`). Put your own pack in `packs/` (mounted read-only) or upload it as a `.zip` in **Admin → Settings**.

## Hosting on Windows (Laragon) with HTTPS

Step by step, including an internal-CA certificate, the Apache vhost, firewall and scheduler: [docs/HOSTING_WINDOWS.md](docs/HOSTING_WINDOWS.md).

## Set it up for your company

1. Copy `packs/_skeleton` to `packs/<your-company>` and fill it in. [docs/PACK_GUIDE.md](docs/PACK_GUIDE.md) explains every file.
2. Check it: `php artisan pack:install packs/<your-company> --validate-only`.
3. Install it: `php artisan pack:install packs/<your-company>` (or upload the zipped folder on the first-run screen).
4. Adjust people and departments in **Admin → Users / Departments**.

Keep your pack in a **private** place: `packs/*` is git-ignored here, apart from the skeleton and the demo.

## Roles

| Role | Can |
| --- | --- |
| Member | Work on the projects they (or their departments) belong to; update tasks assigned to them. |
| Project manager | Also create projects. |
| Auditor | Read every project, the overview and the audit log. Change nothing. |
| Administrator | Everything, including users, departments and settings. |

Inside a project, members are **lead** (settings and members), **editor** (tasks) or **viewer** (read and comment).

## Microsoft Entra ID sign-in

1. In the Entra admin centre: **App registrations → New registration**.
2. Redirect URI (*Web*): `https://<your-host>/auth/microsoft/callback`.
3. **Certificates & secrets** → new client secret.
4. Put the values in `.env`:

```dotenv
MICROSOFT_CLIENT_ID=<Application (client) ID>
MICROSOFT_CLIENT_SECRET=<secret value>
MICROSOFT_TENANT_ID=<Directory (tenant) ID>
```

People sign in only if their email is on the roster (matched by Microsoft ID, then email). Once SSO works, set `ENABLE_LOCAL_AUTH=false`.

## Email through Microsoft 365 (Graph)

1. IT lets the app send from **one** mailbox only, with Exchange Online *RBAC for Applications* (a shared mailbox such as `projects@company.com` is best):

    ```powershell
    New-ServicePrincipal -AppId <Client ID> -ObjectId <Enterprise Application object ID> -DisplayName "pro-ject-ile"
    New-ManagementScope -Name "pro-ject-ile mailbox" -RecipientRestrictionFilter "PrimarySmtpAddress -eq 'projects@company.com'"
    New-ManagementRoleAssignment -App <Client ID> -Role "Application Mail.Send" -CustomResourceScope "pro-ject-ile mailbox"
    ```

    Do **not** grant `Mail.Send` as an application permission in Entra: that allows sending as anyone.
2. In `.env`: `MAIL_MAILER=graph`, `MAIL_FROM_ADDRESS=projects@company.com`, the real `MICROSOFT_TENANT_ID`; then `php artisan config:clear`.
3. **Admin → Settings → Sending email**: send a test email, then turn sending on.

## Microsoft 365 directory sync

Needs the Graph **application** permission `User.Read.All` (admin consent) on the same Entra app and the real `MICROSOFT_TENANT_ID`. In **Admin → Settings → Microsoft 365 sync** run a test, then switch it on. It runs nightly at 02:15 through the scheduler. New accounts wait in **Admin → Users → New from Microsoft 365**, where you pick a role and departments (pre-selected from the Microsoft 365 department when it matches).

## Scheduler (morning summary, directory sync)

The morning summary and the nightly sync need Laravel's scheduler running every minute:

- Linux: cron `* * * * * cd /path/to/app && php artisan schedule:run`. Docker: the `scheduler` service does it.
- Windows (e.g. Laragon): Task Scheduler → run every 1 minute → program `C:\laragon\bin\php\<version>\php.exe`, arguments `artisan schedule:run`, start in the application folder.

The time is set in **Admin → Settings → Morning summary** (default 08:30, Monday to Friday). `php artisan digest:send --force` sends it now.

## Where is my data? Backups

| What | Where |
| --- | --- |
| All records (projects, tasks, comments, people, audit log, settings) | The database in `.env` (SQLite: `database/database.sqlite` by default). |
| Attachments | `storage/app/private/attachments/` |
| Logo and favicon | `storage/app/pack/branding/` |
| Application log | `storage/logs/laravel.log` |

Back up the database **and** `storage/app/` together. `audit_logs` cannot be changed or deleted (database triggers), and `php artisan audit:verify` detects tampering.

## Useful commands

| Command | What it does |
| --- | --- |
| `php artisan pack:install <folder or zip>` | Install or update a company pack (idempotent) |
| `php artisan pack:install <path> --validate-only` | Check a pack and list every problem |
| `php artisan demo:seed` | Sample projects for the demo pack |
| `php artisan digest:send [--force]` | Send the morning summary |
| `php artisan entra:sync [--dry-run]` | Sync the roster with Microsoft 365 |
| `php artisan user:password <email>` | Set a local-login password |
| `php artisan audit:verify` | Verify the audit log hash chain |
| `php artisan test` | Run the test suite |

## Tech

Laravel 13, PHP 8.3, Blade with Alpine.js, Tailwind CSS 4 via Vite, SortableJS, Frappe Gantt, Tiptap (wiki editor) with tiptap-php, Laravel Socialite. Everything is bundled; nothing is loaded from a CDN.

## License

[Apache License 2.0](LICENSE). See [NOTICE](NOTICE) for third-party components.
