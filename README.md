# Cricket Tournament Management Platform (3D Edition)

Multi-Tenant Cricket Tournament Management, **3D Stadium Visualizer**, Live Scoring, YouTube Live Streaming & **3D OBS Broadcast Overlay** SaaS Platform  
**Developed by:** HK COMPUTERS – RUNIJA (Founder: Hariom Kushwah)  
**Tagline:** WE DESIGN | WE DEVELOP | WE DELIVER

## Technology Stack (100% HTML + PHP + CSS3D + Vanilla JS)
- **Backend:** Core PHP 8.2+ (OOP, PDO, zero Composer dependencies)
- **Database:** MySQL 8+ / MariaDB 10.6+ (InnoDB, `utf8mb4`, UTC internally)
- **Frontend:** HTML5, CSS3 / CSS3D, Bootstrap 5, Vanilla JavaScript + Native HTML5 Canvas 3D
- **Hosting:** Hostinger Shared Hosting / Apache compatible (no Node.js required)

## Current Status: v1.0.0 — Phases 0–12 Complete + Interactive 3D Edition
- **Phases 0–11:** Multi-tenant SaaS, Auth/RBAC (9 roles), Organizer Dashboard, Tournaments, Teams, Players + CSV Import, Venues, Fixtures & Calendar, Transactional Ball-by-Ball Live Scoring Engine, Scorecards/Points Table/NRR/Leaderboards/Awards, Public Cricket Website, PWA & Offline Scoring Queue.
- **Phase 12 (New):**
  - **YouTube Live Integration** (`/streaming`) with safe `youtube-nocookie.com` embeds on public Match Center pages (`/match/{uuid}`).
  - **3D OBS Broadcast Overlays** (`/overlay/{token}` & `/api/v1/overlay/{token}`) secured with SHA-256 hashed 192-bit tokens, transparent/chroma/dark modes, lower-third & corner-bug modes, and animated 3D `FOUR`/`SIX`/`WICKET` popups.
  - **Scorers & Officials Hub** (`/scorers`) and **Reports, CSV Exports & Audit Logs** (`/reports`, `/reports/export/{type}` with formula neutralization).
- **3D Stadium & Broadcast UI (New):**
  - Pure HTML/PHP/CSS3D depth system (`public/assets/css/theme-3d.css`) with tilt cards, tactile extruded buttons & scoring keypad, glossy 3D cricket ball chips, and spinning 3D ball emblem.
  - Interactive **3D Cricket Stadium Engine** (`public/assets/js/stadium-3d.js`) with drag-to-orbit camera, 4 broadcast presets, parabolic 3D ball trajectories, wagon-wheel trails, floodlights, LED boundary flashes, and shattering stumps physics.
  - Standalone **3D Stadium Simulator** at **`/3d-stadium`** (works even without a database connection!).
- **Bug Fix:** Resolved PHP 8 `Undefined array key` warnings in `TournamentService` points configuration validation.

## Quick Local Setup (PHP 8.2+ & MySQL 8+)
```bash
cp config/env.example.php config/env.php
# Edit config/env.php with local MySQL credentials and generate APP_KEY:
# php -r "echo bin2hex(random_bytes(32)) . PHP_EOL;"

php bin/migrate.php
mysql -u <USER> -p <DB> < database/seeds/003_phase3_roles_and_permissions.sql

php -S 127.0.0.1:8080 -t public
# Interactive 3D Stadium (works immediately, no DB needed):
# http://127.0.0.1:8080/3d-stadium
# Health check:
curl -i http://127.0.0.1:8080/api/v1/health
```

## Run Syntax Checks & Unit Tests
```bash
find app bin config public routes tests -name '*.php' -exec php -l {} \;
php tests/run_tests.php
```

## Documentation
- `/docs/PROJECT_ARCHITECTURE.md`
- `/docs/DATABASE_SCHEMA.md`
- `/docs/API_DOCUMENTATION.md`
- `/docs/DEVELOPMENT_STATUS.md`
- `/docs/CHANGELOG.md`
- `/docs/SECURITY_RULES.md`
- `/docs/SCORING_RULES.md`
- `/docs/TESTING_REPORT.md`
- `/docs/HOSTINGER_DEPLOYMENT.md`
