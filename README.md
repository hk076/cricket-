# Cricket Tournament Management Platform

Multi-Tenant Cricket Tournament Management & Live Scoring SaaS Platform  
**Developed by:** HK COMPUTERS – RUNIJA (Founder: Hariom Kushwah)  
**Tagline:** WE DESIGN | WE DEVELOP | WE DELIVER

## Technology Stack
- **Backend:** Core PHP 8.2+ (OOP, PDO, zero Composer dependencies)
- **Database:** MySQL 8+ / MariaDB 10.6+ (InnoDB, `utf8mb4`, UTC internally)
- **Server-rendered frontend:** HTML5, CSS3, Bootstrap 5, Vanilla JavaScript (`app/`, `public/`)
- **React live experience (`src/`):** React 19 + Vite 8 + TypeScript + Tailwind CSS v4, framer-motion, three.js / @react-three/fiber (this is what Google AI Studio previews)
- **Hosting:** Hostinger Shared Hosting / Apache compatible

## Current Status
| Area | Status |
|---|---|
| PHP Phases 0–11 (foundation, DB, auth, multi-tenant SaaS, organizer dashboard, tournaments, teams/players, venues, matches & fixtures, transactional scoring engine, stats/NRR, public website & Match Center API, PWA + offline scoring) | **Done** (implemented & statically audited; PHP/MySQL test suites written, awaiting execution on a PHP 8.2 + MySQL 8 environment) |
| Phase 12 — YouTube / OBS live-stream overlays | **Pending** (schema only) |
| Phase 13 — production testing & deployment readiness | In progress — see `docs/DEVELOPMENT_STATUS.md` and `docs/HOSTINGER_DEPLOYMENT.md` |
| React live experience (`src/`) | 3D/animated UI upgrade — see below |

Player Auction is out of scope for the initial release.

## React Live Experience (`src/`)
A mobile-first, installable-feel scoring & match-center app that runs fully in the browser
(state in `localStorage`) and can optionally read live matches from the PHP public API.

**App shell**
- Bottom tab bar — **Home · Live · Tournaments · Stats · Scorer** — with a top bar (hash routes `#/live`, `#/scorer` …)
- Dark / Light mode toggle (persisted) and **हिंदी / English** toggle for the main UI labels

**3D (react-three-fiber, code-split)**
- Home hero: oval stadium with striped outfield, pitch, stumps & bails, floodlight towers, a spinning red ball with seam and a slow orbiting camera
- 3D coin-toss animation inside the **New Match → Toss** flow (Team A calls heads/tails; winner is set automatically)
- Loaded lazily with `Suspense`; static gradient fallback when WebGL is unavailable, `prefers-reduced-motion` is on, or the device looks low-powered. Force with `?3d=on` / `?3d=off`.

**Animations (framer-motion)**
- Animated score counter, pulsing red LIVE dot, ball chips sliding in, page transitions, skeleton shimmer
- Full-screen celebrations: **FOUR** (green burst), **SIX** (golden confetti + ball flying), **WICKET** (red flash + shaking stumps), **winner trophy** at match end
- Haptic feedback (`navigator.vibrate`) on scorer taps where supported

**Live Match Center** — tabs **Live · Scorecard · Overs · Graphs · Squads**
- Pure-SVG graphs (no chart library): Worm, Manhattan (with wicket markers), CRR vs RRR, win-probability (chase) and partnership bars
- Win probability is a transparent estimate from runs needed, balls left and wickets in hand — formula documented in `src/lib/analytics.ts`

**Extras**
- WhatsApp share (`wa.me` link with the live score / result)
- Result poster generator (canvas → PNG, 1080×1350) with teams, scores, result, Man of the Match and HK COMPUTERS branding
- Milestone badges in scorecards (50, 100, 3W, 5W) and Man of the Match auto-suggestion (points formula in `src/lib/analytics.ts`)
- Printable scorecard (`window.print()` with print-only CSS, both innings)
- Tournaments page with points table & NRR — **demo data** until connected to `/api/v1/public/*`

**Code map**
```
src/
  App.tsx                    app shell, routing, celebrations, modals
  api/client.ts              typed fetch helpers: /api/v1/public/live, /api/v1/public/match/{uuid}
  engine/scoringEngine.ts    existing pure scoring engine (unchanged)
  lib/analytics.ts           over series, run rates, win probability, partnerships, milestones, MoM, share text
  lib/{i18n,theme,router,device}.ts(x)
  components/three/          StadiumScene, StadiumHero, CoinToss3D, CoinToss (lazy + fallbacks)
  components/anim/           AnimatedNumber, LiveDot, CelebrationOverlay, Skeleton
  components/graphs/         SVG charts
  components/match/          ScoreHeader, ShareBar, PosterModal, PrintableScorecard, MomCard, RemoteLiveFeed …
  pages/                     Home, Live (Match Center), Tournaments (demo), Stats, Scorer
  data/demoTournament.ts     demo points table data + NRR calculation
```

### Run the React app
```bash
npm install          # plain install works (no --legacy-peer-deps needed)
npm run dev          # http://localhost:3000
npm run lint         # tsc --noEmit
npm run build        # production build to dist/
```

Optional — read live matches from the PHP backend (falls back to local state when unset):
```bash
# .env.local
VITE_API_BASE=https://your-domain.example
```
The PHP API must allow the React app's origin (CORS) if it is served from a different domain.

## PHP Backend — Quick Local Setup (PHP 8.2+ & MySQL 8+)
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
