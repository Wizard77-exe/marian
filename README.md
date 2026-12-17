# SAS Announcements & Information CMS

**Occidental Mindoro State University — Lubang Campus**
Student Affairs and Services (SAS) centralized announcement, approval and information platform.

Built with **PHP 8 · MySQL (XAMPP) · HTML5 · CSS3 · JavaScript** — no CSS framework, no chart
library, no icon pack. The entire visual system, motion layer and chart renderer are custom.

---

## 1. What this system does

- **11 SAS units** each publish and manage their own announcements under one roof.
- **Role-based workflow**: content manager → SAS coordinator/approver → published portal.
- **Public portal** with a cinematic landing page, category/unit filters, search, article pages,
  unit profiles, an events & deadlines calendar and a searchable archive.
- **Post-style media**: content managers can add photos, audio or video that render inside the
  notice itself (like a social feed post), alongside the downloadable PDFs and forms.
- **Administration**: accounts, units, categories, review decisions, scheduled publication,
  automatic archiving, reports with CSV export, and a complete audit trail.
- **Five visual identities** (Obsidian, Cyan, Purple, Blue, Pink), each with **dark and light mode**.

---

## 2. Quick start

### Option A — Arch Linux (Apache + PHP + MariaDB)

Arch ships PHP as modular packages, and two defaults differ from XAMPP: `pdo_mysql` is
**commented out** in `/etc/php/php.ini`, and MariaDB's `root` account uses `unix_socket`
authentication (so `root` with an empty password will not work from PHP).

```bash
sudo pacman -S --needed apache php php-apache mariadb
```

Enable the driver in `/etc/php/php.ini` (uncomment):

```ini
extension=pdo_mysql
```

Apache (`/etc/httpd/conf/httpd.conf`) — libphp needs the prefork MPM:

```apache
#LoadModule mpm_event_module modules/mod_mpm_event.so
LoadModule mpm_prefork_module modules/mod_mpm_prefork.so
LoadModule php_module modules/libphp.so
AddHandler php-script .php
Include conf/extra/php_module.conf
DirectoryIndex index.php index.html
```

Initialise and start the services, then create the database and a dedicated user:

```bash
sudo mariadb-install-db --user=mysql --basedir=/usr --datadir=/var/lib/mysql
sudo systemctl enable --now httpd mariadb
sudo mariadb -e "CREATE DATABASE IF NOT EXISTS sas_cms CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
  CREATE USER IF NOT EXISTS 'sas'@'localhost' IDENTIFIED BY 'saspass';
  GRANT ALL PRIVILEGES ON sas_cms.* TO 'sas'@'localhost'; FLUSH PRIVILEGES;"
```

Put those credentials in `config/config.php` (`'user' => 'sas', 'pass' => 'saspass'`), copy the
folder to `/srv/http/yanyan`, give Apache ownership of the uploads folder, and open
`http://localhost/yanyan/install.php`:

```bash
sudo chown -R http:http /srv/http/yanyan
sudo find /srv/http/yanyan -type d -exec chmod 755 {} +
sudo find /srv/http/yanyan -type f -exec chmod 644 {} +
sudo chown -R http:http /srv/http/yanyan/uploads
```

Using the SQLite preview instead: `sudo pacman -S php-sqlite`, uncomment `extension=pdo_sqlite`
and `extension=sqlite3`, then run `SAS_DB_DRIVER=sqlite php install.php --fresh`.

If a page returns a blank 500, Arch's `php.ini` has `display_errors = Off` by default — open
`diagnose.php` instead, or turn `display_errors` on temporarily.

Arch's PHP ships with `upload_max_filesize = 2M` and `post_max_size = 8M`, which is too small for
video and audio. In `/etc/php/php.ini` set `upload_max_filesize = 32M` and `post_max_size = 40M`,
then `sudo systemctl restart httpd`. The app caps each inline media file at 25 MB and rejects
anything PHP has already refused, with a message telling you which directive to raise.

### Option B — XAMPP (Windows / macOS, MySQL)

1. Install **XAMPP** and start **Apache** and **MySQL**.
2. Copy this folder into `C:\xampp\htdocs\sas-cms` (or any subfolder of `htdocs`).
3. Open `http://localhost/sas-cms/install.php`.
4. The installer creates the `sas_cms` database, imports the schema and seeds demo content.
5. Sign in at `http://localhost/sas-cms/login.php`.

Database settings live in `config/config.php` (default: `127.0.0.1`, database `sas_cms`,
user `root`, empty password — XAMPP defaults). You can also import
`database/schema.mysql.sql` manually through phpMyAdmin and then open `install.php`
(or run `php install.php` from the CLI) to seed the demo data.

### Option C — zero-setup SQLite preview

```bash
SAS_DB_DRIVER=sqlite php install.php --fresh
SAS_DB_DRIVER=sqlite php -S 127.0.0.1:8000
```

Open `http://127.0.0.1:8000`. This is how the preview environment in this workspace runs;
XAMPP deployments use MySQL by default.

### Demo accounts

| Username | Password | Role |
|---|---|---|
| `admin` | `admin123` | System Administrator |
| `approver` | `approver123` | SAS Coordinator / Approver |
| `registrar` | `manager123` | Registrar unit content manager |
| `medical`, `library`, `sports`, `scholarship`, etc. | `manager123` | Other unit managers |

> Change these credentials before any real deployment.

---

## 3. The design system

| Layer | Files | What it does |
|---|---|---|
| Design tokens & themes | `assets/css/tokens.css` | 5 themes × dark/light, typography, buttons, fields, status, dialogs, toasts, preloader |
| Public portal & auth | `assets/css/public.css` | Cinematic hero, holo card, announcement cards, units, calendar, articles, login |
| Workspace | `assets/css/app.css` | Sidebar shell, KPIs, charts, tables, editors, review desk, reports, print |
| Ambient environment | `assets/js/ambient.js` | Canvas particle field with cursor parallax, constellation threads and theme-reactive palette |
| Interaction layer | `assets/js/ui.js` | Theme transitions (View Transitions API), preloader, reveals, tilt, magnetic buttons, popovers, toasts, dialogs, loading states, page transitions |
| Charts | `assets/js/charts.js` | Hand-built SVG area/line charts, donuts, sparklines and animated bars |

Highlights:

- **No-flash theme boot** in `includes/head.php` applies the saved identity before first paint.
- **Ambient is page-scoped**: `data-ambient="cinematic"` on the landing/login pages,
  `data-ambient="calm"` inside the workspace, so administration stays readable.
- **Motion respects `prefers-reduced-motion`.**
- **Theme switching animates as a visual transformation** where the browser supports
  `document.startViewTransition`, and degrades to a CSS transition elsewhere.
- Announcement cover art is generated from each unit's colour and icon — no stock images,
  no external assets, and it stays coherent in every theme.

### Theme swatches

Each page includes the same dock: five colour fingerprints plus a dark/light toggle.
Selections persist in `localStorage` under `sas-theme` / `sas-mode`.

---

## 4. Project structure

```
index.php                  Cinematic public landing page
announcements.php          Searchable / filterable announcement index
announcement_details.php   Full notice, inline photos/audio/video, attachments
unit_page.php              SAS unit profile, services, announcements, forms
calendar.php               Month calendar of events and deadlines
archive.php                Public archive (toggleable by the administrator)
login.php / logout.php     Authentication
download.php               Controlled attachment download

dashboard.php              Role-aware dashboard (admin / approver / manager)
all_announcements.php      Content ledger with filters
my_announcements.php       Manager's own content and draft deletion
create_announcement.php    Authoring studio
edit_announcement.php      Edit drafts, returned notices and admin edits
preview_announcement.php   Preview with workflow state and review history
pending_approvals.php      Approver queue
review_announcement.php    Approve / return / reject with comments
published.php              Live library with archive controls
schedule.php               Scheduled publication and publish-now
archived.php               Archive management and restore
users.php                  Account management (admin)
units.php                  SAS unit configuration (admin)
categories.php             Category configuration (admin)
notifications.php          In-system notification center
reports.php                Filters, charts, unit summary, CSV export, print view
audit_logs.php             Full activity trail (admin)
settings.php               Profile, password, system settings

includes/                  db.php, functions.php, components.php, icons.php,
                           announcement_form.php, layout partials
assets/css, assets/js      The entire custom design and motion system
database/                  MySQL schema, SQLite schema, demo seeder
uploads/announcements/     Uploaded posters, PDFs and forms (protected)
config/config.php          Database + application configuration
install.php                One-step installer / seeder
```

---

## 5. Workflow rules implemented

1. A manager creates an announcement; the **unit is assigned automatically** from their account.
2. Saving as draft keeps it private. Submitting sets status **pending** and notifies approvers.
3. The approver may **approve**, **return for revision** (comment required) or **reject**
   (comment required). Every decision is written to `announcement_reviews` and `audit_logs`.
4. Approved notices publish on their **publish date** automatically (checked on each request by
   `sync_announcements()`), or immediately with **publish now**.
5. Published notices past their **expiry date** move to the archive automatically.
6. Restoring an archived notice clears its expiry and republishes it.
7. Returned notices go back to the author with the reviewer's comments; editing and resubmitting
   returns them to the pending queue.

---

## 6. Security measures

- PDO **prepared statements** everywhere (no string-concatenated user input).
- `password_hash()` / `password_verify()` for credentials.
- **CSRF tokens** on every state-changing form, verified with `hash_equals`.
- **Role guards** on every page (`require_cap`, `require_reviewer`, ownership checks).
- Server-side **upload validation**: extension allow-list, 5 MB limit, MIME inspection,
  random filenames, protected upload directory.
- Output escaped with `htmlspecialchars`; paragraph rendering escapes before formatting.
- Session hardening: HTTP-only, `SameSite=Lax`, ID regeneration on login, sign-in throttling.
- Attachment downloads validate the record and the file path, and only serve published
  or authorized content.
- Security headers: `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`,
  `Permissions-Policy`.
- Full **audit trail** of authentication, creation, edits, reviews, publication, archiving,
  account changes and exports.

`.htaccess` files deny directory listing and script execution in `uploads/`, `database/`
and `includes/` on Apache.

---

## 7. Suggested test walkthrough

1. Sign in as `registrar`, create an announcement, **submit for approval**.
2. Sign in as `approver` — the submission appears in *Pending approvals*. Open it and approve.
3. Sign in as `registrar` — the notification reports the decision; the notice is now public.
4. As `approver`, return another notice with a comment; as its manager, open the returned record,
   read the feedback, edit and resubmit.
5. Try opening `review_announcement.php` as a manager (403) and another unit's draft via
   `edit_announcement.php` (refused).
6. Search the public portal for "scholarship", filter by unit, open a detail page, download an
   attachment.
7. As an administrator, inspect *Reports*, export the CSV, open *Audit logs*, and toggle the
   public archive in *Settings*.

---

## 8. Notes for the panel / adviser

- The system is scoped to **OMSU Lubang Campus** and the 11 SAS units; names, colours, icons,
  contacts and services are configurable in *SAS units*.
- Sample content is illustrative. Real deadlines and requirements must come from the responsible
  unit.
- Email/SMS delivery, SIS integration and online scholarship processing are intentionally out of
  scope, as stated in the project guide.
- Student accounts are not required: the public portal is open, and only authorized staff
  authenticate.
