# Bad days

For our own team. The page **Health, A bad day** has the same plan for the customer, in plain words and to print. Practise one of these each quarter, and write the minutes down.

First, always: one person leads, one person writes down what happens and when. Tell the customer within half an hour, also when you know little.

## The server is dead
Field phones keep their work and send it later. So nobody hurries the field.
1. Platform HQ, Customers: make a new line for the same customer. Run it on a new server.
2. Bring the newest backup from elsewhere, with its `.sha256`, `forgotten.txt` and the kept `backup.key`.
3. `BACKUP_KEY=backup.key tshala restore FILE --yes`
4. Point the web address to the new server. Then `tshala status`.
5. What came after the backup is gone on the server. Ask field officers to keep the app open until it says that everything is sent, and compare the day.

At worst one day is lost, because there is one backup a day. A managed database with copies by the minute makes it minutes.

## The database is broken, or the numbers are wrong
1. `docker compose stop web worker clock`, so that nothing else changes.
2. `tshala backup`, also of the broken state. It is the proof.
3. `docker compose run --rm web tshala:proof` checks the seals of the change history.
4. One wrong thing: correct it as a person, in the program, so that the history knows. Everything wrong: restore as above.
5. With a copy of the database: the copy repeats each mistake. It helps when a machine dies, and not when a person errs.

## A new version is broken
It goes back by itself after about a minute and a half. If not: `tshala status` shows the version before. On HQ press Stop at the release, so that nobody else gets it.

## A key is stolen
| Which | First | Then |
|---|---|---|
| SMS, email, AI, bank | End the old key at that company | New key on the page Integrations. Look what was sent or paid |
| Password of a person | Block the person | New invitation, and read the history of that person |
| `APP_KEY` of an installation | `tshala new-key --yes`. It makes a backup, locks everything again with a new key, and everybody signs in again. Payment lists on their way are finished or sent back first | Whoever had the key may have read what it locked: end every key on the page Integrations at its company, write new ones, and ask people to set up their second step again. Erase old backups |
| Key of a backup | New key, new backup, erase the old copies elsewhere | It is a leak: see below |
| Key that signs releases | Stop all releases on HQ | Sign a release with the second key that takes the first one out of the trust. So there must always be a second person with a key |
| Server | Switch it off from the network, keep its disk | New server, new keys for everything above |

## Data went to the wrong people
1. Close the way: block, take the list back, switch the module off. Data stays when a module is off.
2. Privacy, Leaks: write it down. The clock starts there.
3. The privacy officer of the customer tells the Information Regulator and the people, as soon as reasonably possible. We help with the facts. A lawyer reads the letter.
4. The change history says who opened a sensitive thing and when. Keep the server logs, they end after some days.

## Too many people, or somebody attacks
1. Health shows which page is slow and if many passwords are tried.
2. Switch on the shield of the provider in front (DigitalOcean, Cloudflare). Limits for each address are in the program already.
3. One server: switch off parts that can wait, like the helper or reports. Many servers: add a web server, or a worker when the queue is long.

## Money went wrong
1. Call the payment service or bank. Minutes count.
2. Payments: stop every list that did not go out.
3. Two people compare the list, the answer of the bank and the change history.
4. Nobody corrects a payment in the database by hand.

## After each bad day
Within a week, one page: what happened, what it did to people, why it could happen, and what changes. Without looking for a guilty person.
