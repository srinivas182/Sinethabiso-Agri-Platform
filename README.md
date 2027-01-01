# Tshala

A platform for large farmer programmes: from the first seedling to the final payment, on five levels from the ward to the group CEO. "Tshala" is a working name.

**State:** sprint 1 of 24. See [docs/sprints](docs/sprints).

| Folder | What |
|---|---|
| `apps/web` | Website, back office and API (Laravel, React) |
| `apps/web/modules` | The modules. Each one can be switched on or off |
| `apps/web/extensions` | Parts for one customer only. Empty here, never touched by an update |
| `deploy` | Server setup and safe releases |
| `docs` | Decisions and sprints |

## Start on your computer

You need PHP 8.3 or newer, Node 22, PostgreSQL 16 or newer and Redis.

```bash
cd apps/web
composer install && npm ci
cp .env.example .env && php artisan key:generate
php artisan migrate && php artisan tshala:demo
npm run build && php artisan serve
```

Sign in with `asha@example.com` and `a-long-test-password`. This demo person cannot be made in production.

## Before each change goes in

```bash
composer check                                    # style, types, server tests
npm run lint && npm run typecheck && npm test     # screens
npm run e2e                                       # computer, tablet, small phone, accessibility
```
