# 2. Built for millions

1 January 2027, accepted. Nothing here has been load tested yet. That is sprint 23, and a first measurement comes in sprint 11.

## What the base already does
- **Web servers keep nothing.** Sessions, cache and jobs are in Redis, files in storage. Any number of servers can share the work. `/status` tells the load balancer which one can serve.
- **Ids are UUID v7.** A phone without network can make them itself, and they stay in time order.
- **Big tables are parted by month,** first the change history. New parts are made ahead by a daily job.
- **Lists use cursors,** so page 1,000 is as fast as page 1.
- **Slow work goes to the queue.** Workers are added without touching the web servers.

## What comes, and when
| What | Why | Sprint |
|---|---|---|
| Sync interface that accepts the same record twice without doubling it | Phones send again after a bad connection | 5 |
| Totals per ward and day, updated by events | A CEO page must not add up millions of weights | 10 |
| Read copies of the database, and PgBouncer | Reports must not slow down the weighing | 11 |
| Files in S3-compatible storage with direct upload | Photos do not pass through the web servers | 4 |
| Octane (program stays in memory) | More answers per server. Needs a check of every shared object first | 23 |
| Load test: harvest day with 100,000 people at one time | Proof instead of hope | 23 |

## From one server to many
1. **Test and pilot:** one server, `deploy/compose.yml`.
2. **First large customer:** managed PostgreSQL and Redis, two or more web servers behind a load balancer, separate workers.
3. **Millions:** read copies, more workers per kind of job, files and screens from a CDN, several regions.

The program stays the same in all three steps. Only the settings change.
