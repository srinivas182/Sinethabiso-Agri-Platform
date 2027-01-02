# Tshala

A platform for large farmer programmes: from the first seedling to the final payment, on five levels from the ward to the group CEO. "Tshala" is a working name.

**State:** all 24 sprints are built. This is a candidate (1.0.0-rc.1): no real farmer used it yet. See [what is built and what was never tried](docs/overview.md), and [the way to the first farmer](docs/launch/README.md).

| Folder | What |
|---|---|
| `apps/web` | Website, back office and API (Laravel, React) |
| `apps/web/modules` | The modules. Each one can be switched on or off |
| `apps/web/extensions` | Parts for one customer only. Empty here, never touched by an update |
| `apps/mobile` | The field app for Android and iPhone (Expo). Works without network |
| `deploy` | Server setup and safe releases |
| `docs` | Overview, launch, bad days, decisions and sprints |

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

The field app, in a browser, against the server on port 8010:

```bash
cd apps/mobile
npm ci && npm run web && node e2e/serve.mjs       # http://127.0.0.1:8020, phone 082 000 0002
```

`npx expo run:android` puts it on a phone. Set `EXPO_PUBLIC_API_URL` to the address of the server first.

## Before each change goes in

```bash
composer check                                    # style, types, server tests
npm run lint && npm run typecheck && npm test     # screens
npm run e2e                                       # computer, tablet, small phone, accessibility
```
