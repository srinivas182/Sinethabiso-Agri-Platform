# Sprint 1: Foundation

**Goal:** a place to build where mistakes are found early.

| Part | What | State |
|---|---|---|
| 1.1 Repository and tests | Server, screens, three devices and accessibility are checked on each change | Built |
| 1.2 Test site | Package, server setup, release with backup and return | Built. **Not live: there is no server yet** |
| 1.3 Settings and secrets | Integrations page, 7 services with a real test, keys encrypted | Built. **Not tried with real keys** |
| 1.4 Module frame | 18 modules and more described, switch with needs, extensions for one customer | Built |
| Extra | Change history that the database protects, health page, sign-in for the first owner | Built |

## Choices
| Question | Chosen | Also possible |
|---|---|---|
| Can a module be erased? | No. Off means hidden | Erase on removal: one wrong press loses years |
| What if others need it? | The page names what stops too, before you press | Stop them in silence |
| When is a key tested? | At once, when it is saved, with a call that only reads | Later, when the first message fails |
| Who sees the health page? | The owner sees parts and what to do. `/status` tells the world only ok or not | Everything in public |
| Sign-in | Email and password, five tries. Roles, codes and a second step come in sprint 3 | |

## Database
`users`, `history_entries` (parted by month), `module_states`, `integration_connections`.

## Limits
- One kind of person: the owner. Roles come in sprint 3.
- English only. Languages come in sprint 2.
- A release stops the pages for a few seconds on one server.
- No load test yet.

## Found while checking

- The first sign-in limit counted every sign-in from one internet address. Phones on one mobile network often share an address, so honest people could be locked out. Now only wrong tries count: 5 for a person from one place, 20 for a person from anywhere, 300 for an address, each in 5 minutes.
- The ports of the package can be set with `HTTP_PORT` and `HTTPS_PORT`.
