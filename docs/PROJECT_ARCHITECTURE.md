# Project Architecture

**Project:** Cricket Tournament Management Platform  
**Developer:** HK COMPUTERS – RUNIJA (Founder: Hariom Kushwah)  
**Tagline:** WE DESIGN | WE DEVELOP | WE DELIVER  
**Stack:** Core PHP 8.2+, MySQL 8+ / MariaDB 10.6+ (InnoDB, `utf8mb4`), HTML5, CSS3, Bootstrap 5, Vanilla JavaScript.  
**Hosting Target:** Hostinger Shared Hosting (Apache, zero mandatory Node.js processes, zero Composer dependencies).

## Folder Structure (Phase 0)

```text
/
├── .htaccess                     # Root protection + rewrite to /public
├── README.md
├── app/
│   ├── .htaccess                 # Deny direct HTTP access
│   ├── bootstrap.php             # PSR-4 autoloader (App\*), env(), e(), Config loader
│   ├── Core/
│   │   ├── Config.php
│   │   ├── Database.php          # Hardened PDO singleton (emulation off, UTC enforced)
│   │   ├── ErrorHandler.php      # Centralized error, exception & shutdown handler
│   │   ├── Logger.php            # Structured JSON file logger + DB audit_logs writer
│   │   ├── Request.php           # HTTP request abstraction (JSON + form)
│   │   ├── Response.php          # Standardized /api/v1/ JSON envelope + view renderer
│   │   ├── Router.php            # REST/Web router with middleware pipeline
│   │   ├── Session.php           # Hardened session cookies & CSRF helpers
│   │   ├── TenantContext.php     # Server-verified tenant & RBAC context holder
│   │   └── Validator.php         # Zero-dependency server-side input validator
│   ├── Middleware/
│   │   ├── AuthMiddleware.php
│   │   ├── CsrfMiddleware.php
│   │   ├── PermissionMiddleware.php
│   │   ├── RateLimitMiddleware.php
│   │   └── TenantMiddleware.php
│   ├── Controllers/
│   │   ├── Api/V1/HealthController.php
│   │   └── Web/HomeController.php
│   ├── Models/                   # Placeholder (upcoming phases)
│   ├── Repositories/             # Placeholder (upcoming phases)
│   ├── Services/                 # Placeholder (ScoringEngine deferred)
│   ├── Validators/               # Placeholder (upcoming phases)
│   └── Views/
│       ├── layouts/main.php      # Reusable Bootstrap 5 layout shell
│       ├── partials/             # header.php, footer.php, flash.php
│       └── home/index.php        # Minimal Phase 0 shell
├── bin/
│   ├── .htaccess
│   └── migrate.php               # Zero-dependency CLI migration runner
├── config/
│   ├── .htaccess                 # Deny direct HTTP access
│   ├── app.php
│   ├── database.php
│   ├── env.example.php           # Copy to gitignored config/env.php
│   └── security.php
├── database/
│   ├── .htaccess
│   ├── migrations/
│   │   └── 001_initial_core_schema.sql
│   ├── rollbacks/
│   │   └── 001_initial_core_schema.rollback.sql
│   └── seeds/
│       └── 001_dev_roles_and_permissions.sql
├── docs/
│   └── .htaccess
├── public/
│   ├── .htaccess                 # Front controller rewrite + security headers
│   ├── index.php                 # Single application entry point
│   └── assets/css/theme.css      # Design system (#0B1F4D, #FF7A00, #F5F7FB, #FFFFFF)
├── routes/
│   ├── .htaccess
│   ├── api.php                   # /api/v1/*
│   └── web.php
├── storage/
│   ├── .htaccess                 # Deny direct HTTP access to logs
│   └── logs/
└── tests/
    ├── .htaccess
    ├── run_tests.php
    └── Unit/
        ├── ResponseTest.php
        ├── RouterTest.php
        └── ValidatorTest.php
```

## Phase 0 Scope Boundary
No tournament tables, scoring logic, authentication screens, or fake dashboards are included in Phase 0.
