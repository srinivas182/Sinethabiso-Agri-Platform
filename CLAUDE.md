# Working rules

- Read `docs/sprints` and `docs/decisions` first. Keep them true in the same change.
- **This repository is public for now.** No customer data, no keys, no opinions about customers or competitors.
- All work goes through a pull request. Merge only when every check is green.
- Each sub-sprint: look at the leaders, design, build, test, rate for features and for ease of use (9 of 10 or more), update with pictures.

## Code
- PHP: thin controllers, rules in `app/Platform` or in the module. Larastan level 6, Pint, Pest on PostgreSQL.
- Screens: strict TypeScript, colours only from `resources/css/app.css`. No new colour.
- A module lives in `modules/<key>` with a `module.json`. Its routes get the guard `module:<key>` by themselves.
- Switching a module off never erases data. Migrations only add in one release; removing comes one release later.
- Every change a person makes goes through `History::record`, in the same transaction.
- Keys of outside services only through the Integrations page. Never in `.env`, a log or a page.

## Built for millions
- No state on a web server. Lists use cursors, never page numbers or `count(*)` on big tables.
- Ids are UUID v7. Big tables are parted by month. Slow work goes to the queue.
- No query inside a loop: strict models stop it while building.

## Screens
- One sentence on top that says the most important thing. Plain words that a farmer knows.
- A status has a colour, a sign and a word. Touch targets 40 px or more, 56 px in field apps.
- Works at 320 px. `expectEasyPage` must pass on all three devices.
