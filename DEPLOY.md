# Deployment Guide

## Requirements

- PHP 8.0+ with extensions: `pdo_mysql`, `curl`, `dom`, `xml` (XMLReader, SimpleXML), `mbstring`, `json`, `openssl`, `zlib` (gzip sitemaps), `iconv` (PDF text)
- MySQL 5.7+/8.0 or MariaDB 10.3+
- Apache (mod_rewrite, AllowOverride All) or LiteSpeed. The app must be served from the **domain root** (e.g. `https://audit.example.com/`), not a subfolder: URLs such as `/api/...` and `/report/<slug>` are absolute.

On Ubuntu/Debian: `sudo apt install php8.3-mysql php8.3-curl php8.3-xml php8.3-mbstring`

## 1. Upload files

Upload the project so that `index.php` is in the web root of the (sub)domain.

## 2. Configure environment

```bash
cp .env.example .env
```

Edit `.env`:

```
APP_ENV=production
APP_DEBUG=false
APP_URL=https://your-domain.com
DB_HOST=localhost
DB_DATABASE=your_db_name
DB_USERNAME=your_db_user
DB_PASSWORD=your_db_pass
SESSION_SECURE=true
TRUSTED_PROXIES=          # only if PHP sits behind a reverse proxy / load balancer
```

`.env` must contain only configuration. Do not keep API keys or other secrets in comments.

## 3. Database

**New installation:** create an empty database and import `database/install.sql` (phpMyAdmin → Import, or `mysql -u USER -p DB_NAME < database/install.sql`). It creates all tables and seeds the super admin and default settings.

**Existing installation (upgrade):** back up the database, then run once from the project folder:

```bash
php database/migrate_2026_12_fixes.php
```

It is idempotent: it adds `notification_reads`, keeps override history when an override is removed, stops `last_seen_at` auto-updating, creates `activity_log` if missing and seeds the security monitoring settings.

The old `database/migrations*.sql` files are historical; use `install.sql` for new databases. (Some use MariaDB-only `IF NOT EXISTS` syntax.)

## 4. Directory permissions

```bash
chmod 755 storage storage/cache storage/logs storage/rate_limits
```

The web server user must be able to write to them.

## 5. Cron (recommended)

```
* * * * * php /path/to/audit/cron/process_jobs.php >> /path/to/audit/storage/logs/cron.log 2>&1
0 3 * * * php /path/to/audit/cron/maintenance.php >> /path/to/audit/storage/logs/maintenance.log 2>&1
```

Without cron, audits still progress while the project page is open: the page asks the server to process the next batch every few seconds. A job pauses itself after about 55 seconds and is re-queued automatically.

## 6. First login

- Email: `admin@auditwithgufran.com`
- Password: `admin123`

**Change the password immediately** (Settings → Admins).

## 7. Security checklist

- [ ] Default password changed
- [ ] `APP_DEBUG=false`
- [ ] `SESSION_SECURE=true` (HTTPS)
- [ ] `/.env`, `/config/`, `/app/`, `/database/`, `/storage/`, `/docs/` and `/database/install.sql` return 403
- [ ] `TRUSTED_PROXIES` set only if a proxy actually sits in front of PHP (otherwise login rate limits can be bypassed with a fake `X-Forwarded-For`)

## Troubleshooting

**"Something went wrong" on every page**: database connection failed. Check the `DB_*` values and look at `storage/logs/errors.log`.

**CSRF token mismatch**: session cookies are not working. `SESSION_SECURE=true` requires HTTPS.

**Jobs not progressing**: check `storage/logs/cron.log`, or keep the project page open.

**Report export returns 403**: the server must honour the `[END]` rewrite flag (Apache 2.3.9+ / LiteSpeed).
