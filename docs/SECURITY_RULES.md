# Security Rules

1. **Secrets & Credentials:** Never commit `config/env.php` or real DB/API secrets. Use `config/env.example.php` as the template. Keep `APP_DEBUG=false` and `SESSION_SECURE=true` in production HTTPS deployments.
2. **Prepared Statements Only:** `App\Core\Database` disables `PDO::ATTR_EMULATE_PREPARES` and enforces `ERRMODE_EXCEPTION`. Never concatenate untrusted variables into SQL.
3. **Multi-Tenant Isolation:**
   - Never trust `organization_id` sent from the browser or API payload without server-side membership authorization.
   - `TenantMiddleware` resolves `organization_id` and role permissions strictly from `organization_members`.
   - Every tenant-owned table enforces composite foreign keys `(organization_id, <fk_id>)`.
4. **Authentication & Sessions:**
   - Passwords hashed using `PASSWORD_ARGON2ID` (with `PASSWORD_BCRYPT` fallback).
   - Sessions use `use_strict_mode=1`, `use_only_cookies=1`, `httponly=true`, `samesite=Lax`, and `session_regenerate_id(true)` on login.
5. **CSRF & XSS Prevention:**
   - State-changing session requests must pass `CsrfMiddleware` (`hash_equals`).
   - All HTML template outputs must use `e()` (`htmlspecialchars` with `ENT_QUOTES | ENT_SUBSTITUTE` and UTF-8).
   - `Response::view()` enforces realpath confinement inside `app/Views/`.
6. **Rate Limiting & Audit Trail:**
   - Sensitive endpoints apply `RateLimitMiddleware` backed by MySQL `rate_limits`.
   - Security and score correction events write to `audit_logs` via `Logger::audit()`. Never log passwords, session IDs, or raw overlay tokens.
7. **OBS Overlay & Public API Separation:**
   - Public endpoints expose only approved `visibility = 'public'` fields.
   - OBS overlays authenticate via dedicated `overlay_tokens` stored as SHA-256 hashes only.
8. **Apache Protection:**
   - Root `.htaccess` blocks direct HTTP access to `app/`, `bin/`, `config/`, `database/`, `docs/`, `routes/`, `storage/`, `tests/`, `.env*`, and `*.sql`.
