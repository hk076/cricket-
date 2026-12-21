# Hostinger Shared Hosting Deployment & Operations Guide

**Platform:** Cricket Tournament Management Platform — **HK COMPUTERS – RUNIJA**  
**Stack:** Core PHP 8.2+ (zero Composer), MySQL 8+ / MariaDB 10.6+ (InnoDB, `utf8mb4`, UTC), Apache `.htaccess`, HTML5 / CSS3 / Bootstrap 5 / Vanilla JS  
**Implemented Scope:** Phases 0–11 (Auth, Multi-Tenant SaaS, Organizer Dashboard, Tournaments, Teams & Players, Matches/Venues/Fixtures, Transactional Live Scoring Engine, Scorecards/Points Table/NRR/Leaderboards/Awards, Public Cricket Website, PWA & Offline Scoring Queue).  
**Note:** Phase 12 (YouTube Integration & OBS Overlay) is **not yet implemented** (only the `streaming_links` table exists in Migration `004`).

> **Safety Rule:** Never deploy over an existing production installation without explicit owner approval and a verified database + file backup.

---

## 1. Prerequisites on Hostinger
1. **PHP Version:** Select **PHP 8.2** or **PHP 8.3** in hPanel → *Websites → Advanced → PHP Configuration*.
2. **Required Extensions:** Confirm `pdo_mysql`, `mbstring`, `fileinfo`, `json`, `openssl`, and `gd` are enabled.
3. **Apache Modules:** Hostinger provides `mod_rewrite`, `mod_headers`, and `mod_mime` enabled by default.
4. **Upload Limit:** Set `upload_max_filesize = 8M` and `post_max_size = 12M` (app validates image uploads strictly at 2 MB PNG/JPEG/WebP).

---

## 2. Database Creation
1. Open hPanel → *Databases → Management → Create a New MySQL Database and User*.
2. Record:
   - `DB_HOST` (typically `localhost` or `127.0.0.1`)
   - `DB_DATABASE` (e.g., `u123456789_cricket`)
   - `DB_USERNAME` (e.g., `u123456789_cricuser`)
   - `DB_PASSWORD` (strong unique password generated in hPanel)
3. Ensure default collation is `utf8mb4_unicode_ci` (migrations also declare `ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci`).

---

## 3. Public Document Root & File Upload Layout
**Preferred (Most Secure):** Point the domain/subdomain document root in hPanel directly to `<project_root>/public`.  
**Alternative (Shared `public_html`):** Keep `<project_root>` inside `public_html` only when the root `.htaccess` is intact — it blocks direct HTTP access to `app/`, `bin/`, `config/`, `database/`, `docs/`, `routes/`, `storage/`, `tests/`, hidden files, and `.sql`/`.log`/`.md`/`.json`/`.env` files while forwarding traffic into `/public/`. Each internal folder also contains its own `Require all denied` `.htaccess` defense-in-depth file.

Confirm `public/uploads/.htaccess` is uploaded so script execution inside uploaded image directories stays disabled (`Options -Indexes -ExecCGI`, denies `.php`/`.phtml`/`.phar`/`.sh`/etc., `php_flag engine off`).

---

## 4. Environment Configuration (`config/env.php`)
1. Copy `config/env.example.php` to `config/env.php` **on the server** (never commit `config/env.php` to Git).
2. Generate a strong `APP_KEY` via SSH:
   ```bash
   php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
   ```
3. Set mandatory **production** values:
   - `'APP_ENV' => 'production'`
   - `'APP_DEBUG' => false` *(critical — prevents stack traces or DB details leaking)*
   - `'APP_URL' => 'https://yourdomain.com'`
   - `'SESSION_SECURE' => true` *(requires HTTPS)*
   - `'SESSION_SAMESITE' => 'Lax'`
   - `'DB_HOST'`, `'DB_DATABASE'`, `'DB_USERNAME'`, `'DB_PASSWORD'`
   - `'MAIL_ENABLED' => true` (once Hostinger domain email/SPF/DKIM are configured)
   - `'VAPID_PUBLIC_KEY'` / `'VAPID_PRIVATE_KEY'` (optional — leave blank until enabling live Web Push delivery)
4. Lock down permissions on `config/env.php`:
   ```bash
   chmod 600 config/env.php
   ```

---

## 5. HTTPS Setup
1. In hPanel → *Security → SSL*, install the free Let's Encrypt / Lifetime SSL certificate for your domain and enable **Force HTTPS**.
2. HTTPS is **mandatory** for:
   - Secure session cookies (`SESSION_SECURE => true`)
   - Service Worker registration (`/sw.js`)
   - PWA installation prompt (`beforeinstallprompt`)
   - IndexedDB offline queue origin consistency
   - Web Push notifications
3. Verify `/sw.js` returns headers `Content-Type: application/javascript`, `Cache-Control: no-cache, no-store, must-revalidate`, and `Service-Worker-Allowed: /`, and `/manifest.webmanifest` returns `Content-Type: application/manifest+json`.

---

## 6. Database Migrations & Seed Order
Run over SSH from `<project_root>` (**take a backup before migrating an existing DB**):
```bash
# Check PHP version & syntax across entire codebase
php -v
find app bin config public routes tests -name '*.php' -exec php -l {} \;

# Apply Migrations 001–009 idempotently (tracked in schema_migrations)
php bin/migrate.php
```
For a fresh empty production database, apply **only** the roles/permissions seed `database/seeds/003_phase3_roles_and_permissions.sql` (do **not** run `002_dev_sample_data.sql` in production), verify the created schema (`42` tables, `98` foreign keys), and immediately rotate/remove any temporary bootstrap credentials.

---

## 7. File Permissions
```bash
# Directories: 755 (internal app code)
find app bin config database docs routes tests -type d -exec chmod 755 {} \;
find app bin config database docs routes tests -type f -exec chmod 644 {} \;

# Public web assets
chmod 755 public public/assets public/assets/css public/assets/js public/assets/icons
chmod 644 public/index.php public/sw.js public/manifest.webmanifest public/offline.html public/.htaccess

# Sensitive config
chmod 600 config/env.php

# Writable runtime directories (logs, cache, uploads)
mkdir -p storage/logs storage/cache/public public/uploads/{org-logos,team-logos,player-photos,tournament-logos,tournament-banners}
chmod 750 storage storage/logs storage/cache storage/cache/public
chmod 750 public/uploads public/uploads/*
chmod 644 public/uploads/.htaccess
```

---

## 8. Production Error Handling & Logging
- `App\Core\ErrorHandler` enforces `display_errors = 0` and `log_errors = 1` when `APP_DEBUG = false`.
- All uncaught exceptions and fatals write structured JSON entries to `storage/logs/`.
- API requests (`/api/*`) always receive clean HTTP `500` JSON envelopes with zero stack traces.
- Web requests receive a clean branded HTTP `500` HTML page with zero internal paths or SQL errors.
- Rotate/archive `storage/logs/` monthly so shared hosting disk quota is not exhausted.

---

## 9. Backup Procedure (Required Before Every Deployment)
```bash
STAMP=$(date -u +%Y%m%d_%H%M%S)
mkdir -p ~/backups/cricket_saas

# 1. Database dump (consistent InnoDB snapshot, no lock)
mysqldump --single-transaction --routines --triggers \
  -u "$DB_USER" -p "$DB_NAME" | gzip > ~/backups/cricket_saas/db_${STAMP}.sql.gz

# 2. Config + uploaded user media
tar -czf ~/backups/cricket_saas/media_${STAMP}.tar.gz \
  public/uploads config/env.php

# 3. Verify backup integrity (non-empty, readable gzip/tar)
gzip -t ~/backups/cricket_saas/db_${STAMP}.sql.gz && ls -lh ~/backups/cricket_saas/*_${STAMP}*
```
Keep at least 7 daily + 4 weekly backups off-host in addition to Hostinger hPanel automated backups.

---

## 10. Restore Procedure
```bash
# 1. Enable maintenance page (rename public/maintenance.html or temporary 503 rule in .htaccess)
# 2. Restore database from verified backup
gunzip -c ~/backups/cricket_saas/db_YYYYMMDD_HHMMSS.sql.gz | mysql -u "$DB_USER" -p "$DB_NAME"

# 3. Restore uploaded media (if affected)
tar -xzf ~/backups/cricket_saas/media_YYYYMMDD_HHMMSS.tar.gz -C /path/to/project_root

# 4. Clear stale public file cache
rm -f storage/cache/public/*.json

# 5. Re-verify health endpoint and remove maintenance rule
curl -fsS https://yourdomain.com/api/v1/health
```

---

## 11. Cron Configuration (Recommended Housekeeping)
Configure in hPanel → *Advanced → Cron Jobs* (runs safely with zero web exposure):

| Schedule | Command | Purpose |
|---|---|---|
| Every 15 min | `find /path/to/project/storage/cache/public -name '*.json' -mmin +10 -delete` | Removes expired public live-score cache files |
| Daily 02:30 UTC | `mysql --defaults-extra-file=~/.my.cnf "$DB_NAME" -e "DELETE FROM rate_limits WHERE expires_at < (UTC_TIMESTAMP() - INTERVAL 1 HOUR); DELETE FROM user_sessions WHERE expires_at < (UTC_TIMESTAMP() - INTERVAL 7 DAY);"` | Purges expired `rate_limits` and stale `user_sessions` (no extra PHP script needed) |
| Daily 03:00 UTC | `mysqldump --single-transaction ... \| gzip > ~/backups/...` | Automated off-peak DB backup |

Optional safe SQL cleanup (can be scheduled via MySQL Event or CLI script):
```sql
DELETE FROM rate_limits WHERE expires_at < (UTC_TIMESTAMP() - INTERVAL 1 HOUR);
DELETE FROM user_sessions WHERE expires_at < (UTC_TIMESTAMP() - INTERVAL 7 DAY);
```

---

## 12. Rollback Procedure
1. **Before switching live code**, keep the previous release directory intact (e.g., `releases/prev` and `releases/current`).
2. If post-deploy smoke checks (`/api/v1/health`, `/login`, `/live`, `/scoring`) fail:
   - Point the domain back to the previous release folder (or restore code tarball).
   - If a migration was applied and must be reverted, execute the matching SQL rollback script from `database/rollbacks/` **only after** restoring the pre-deploy DB backup if data schema changed destructively.
   - Bump `CACHE_VERSION` inside `public/sw.js` if a broken static JS/CSS asset was cached by clients so browsers replace it immediately.
   - Clear `storage/cache/public/*.json` and re-check `storage/logs/`.
3. Record the rollback cause in `docs/CHANGELOG.md` before retrying deployment.

---

## 13. Pre-Go-Live Verification Checklist
- [ ] `APP_ENV=production`, `APP_DEBUG=false`, `SESSION_SECURE=true`, strong 64-char `APP_KEY`
- [ ] SSL certificate active + Force HTTPS enabled
- [ ] `php -l` passes on all PHP files
- [ ] `php bin/migrate.php` applied cleanly (`001`–`009`)
- [ ] `php tests/run_tests.php` passes (100%)
- [ ] All 9 `tests/Integration/*.php` scripts pass against staging MySQL
- [ ] `php tests/Performance/simulate_load.php` run against staging DB (record actual measured latencies — never guess capacity)
- [ ] Pre-deployment backup verified (`gzip -t` passes)
- [ ] Direct HTTP probe to `/config/env.php`, `/storage/`, `/database/`, `/public/uploads/test.php` returns `403`
- [ ] `/api/v1/health` returns HTTP `200`, `/sw.js` returns `Service-Worker-Allowed: /`, `/manifest.webmanifest` returns `application/manifest+json`
