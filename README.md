# Cricket Tournament Management Platform

Multi-Tenant Cricket Tournament Management & Live Scoring SaaS Platform  
**Developed by:** HK COMPUTERS – RUNIJA (Founder: Hariom Kushwah)  
**Tagline:** WE DESIGN | WE DEVELOP | WE DELIVER

## Technology Stack
- **Backend:** Core PHP 8.2+ (OOP, PDO, zero Composer dependencies)
- **Database:** MySQL 8+ / MariaDB 10.6+ (InnoDB, `utf8mb4`, UTC internally)
- **Frontend:** HTML5, CSS3, Bootstrap 5, Vanilla JavaScript
- **Hosting:** Hostinger Shared Hosting / Apache compatible

## Current Status: Phase 0 — Foundation & Architecture
Includes folder structure, front controller, protected config system, PDO wrapper, centralized error handling, structured logging, router, middleware foundation, JSON response helper, input validator, reusable Bootstrap 5 layout templates, migration runner, and health-check endpoint (`GET /api/v1/health`).

**Intentionally deferred:** Tournament/team/player/match tables, authentication UI, scoring engine, dashboards, and player auction.

## Quick Local Setup (PHP 8.2+ & MySQL 8+)
```bash
cp config/env.example.php config/env.php
# Edit config/env.php with local MySQL credentials and generate APP_KEY:
# php -r "echo bin2hex(random_bytes(32)) . PHP_EOL;"

php bin/migrate.php
mysql -u <USER> -p <DB> < database/seeds/001_dev_roles_and_permissions.sql

php -S 127.0.0.1:8080 -t public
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
