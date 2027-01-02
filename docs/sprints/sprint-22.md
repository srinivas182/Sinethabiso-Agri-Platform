# Sprint 22: Many customers and safe updates

**Goal:** a second customer starts in minutes on its own server. Updates come by themselves and go back by themselves. A backup counts only when it was opened and read.

| Part | What | State |
|---|---|---|
| Platform HQ | `/hq/customers`: each customer with its server, version, parts and backup. Who needs us stands on top | Built |
| Apart from farms | HQ is an installation of its own. The program refuses to put it next to farmers | Built |
| What HQ knows | Version, modules, if the parts work, backup, free space. Anything more is refused | Built |
| A letter for our team | When a server is quiet for an hour or something breaks, once for each trouble | Built. Needs the email key |
| Signed releases | `deploy/make-release.sh` on the computer of a person. HQ and the server of the customer both check the signature, and the secret key is on neither | Built |
| Step by step | Test platform, a few, all. Not before one day, and not when it went back somewhere | Built |
| The caretaker | `deploy/tshala` on each server asks every ten minutes. Backup, new tables, new version, a look at every part, or back to the old one | Built |
| The customer decides | `/hq/care`: the hour, at once, or wait up to two weeks. What is new, in plain words | Built |
| Backups | Database, files and the keys to read them, locked with age, copied elsewhere. 14 days and 8 weeks | Built. The place elsewhere must be chosen |
| Practice | Once a week the copy from elsewhere is opened in a second database, looked at, and thrown away | Built |
| Forgotten stays forgotten | The ids of forgotten farmers lie next to the backups. After a restore they are forgotten again before anybody can sign in | Built |
| A new customer | One line to paste on a fresh Ubuntu 24.04 server, then the six questions of sprint 21 | Built. Tried with containers, not on a rented server |

## Choices
| Question | Chosen | Also possible |
|---|---|---|
| One database for all customers? | No, a server for each | Cheaper, but one mistake shows one customer to another |
| May HQ push an update? | Never. The server asks | Faster, but whoever breaks into HQ owns every customer |
| Where is the secret key? | With a person | In the build on GitHub, which is easier and weaker |
| Go back with the database too? | No. New versions only add tables, so the old version still works | Bringing back the backup would lose the work of an hour |
| A wrong key word in the message | Refused as a whole | Left out quietly, and nobody would notice |

## Measured
Installing with the program already on the machine took 5 seconds. With one million farmers (47 MB locked, few photos) a backup took 3 seconds and the practice 13. A broken version was noticed and the old one back after 92 seconds, because we wait that long for an answer.

## Limits
- Not tried: a rented server, a real place for copies (only a folder), a real update over the internet, email.
- An update stops the pages for some seconds, because each customer has one server. Without any stop: sprint 23 looks at it.
- A customer with many servers, or with files in S3, needs the backup of that service. This caretaker is for one server.
- A backup is a whole copy, once a day. At worst the work of one day is lost. Copies by the minute need a managed database.
- At the first install the server trusts HQ once. From then on only signatures count.
- Somebody who owns HQ can hide an update. The server cannot know, but it says when HQ is silent.
- The server can open its own backups, because it tries them. Whoever owns the server can read them too.
- The packages must be readable for the servers of customers. When the repository becomes private, each server needs a reading key.
