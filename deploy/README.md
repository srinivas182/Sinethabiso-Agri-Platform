# Servers

## The test platform
1. Make a server: Ubuntu 24.04, 2 processors, 4 GB memory. DigitalOcean or another VPS.
2. Point a web address to it (an A record).
3. Copy `server-setup.sh` to the server and run it as root: `bash server-setup.sh test.example.com`
4. In GitHub: Settings, Environments, make `test`, and add the three secrets that the script shows.
5. Run "Deploy to the test site" one time by hand. After that, every merge goes live by itself.
6. Make the first owner on the server:
   `cd /opt/tshala && TSHALA_IMAGE=$(cat current) docker compose exec web php artisan tshala:owner you@example.com "Your name"`

## Our own team
A second server like the first one. Then `php artisan tshala:hq on`, and the page Customers is there. It never stands next to farms.

## A customer
On the page Customers press "New customer" and paste the line on a fresh server. The scripts are `install.sh` in the module `platform-hq`, and `tshala` here.

## A release
```
deploy/make-release.sh key ~/keys/asha                                     # one time. The .pem goes on the page Releases
deploy/make-release.sh make 0.22.1 ghcr.io/…@sha256:… BUILD notes.txt > draft.json
deploy/make-release.sh sign draft.json asha ~/keys/asha.key > release.json  # asks for the word of the key
```
Bring `release.json` on the page Releases. Keep the `.key` with a person, never on a server or on GitHub.

## On a server
`tshala status`, `tshala backup`, `tshala practice`, `tshala update`, `tshala restore FILE --yes`, `tshala new-key --yes`. Every ten minutes `tshala round` does what is due.

**A bad day:** make a new line for the customer on the page, run it on a new server, copy the newest backup, its `.sha256`, `forgotten.txt` and the kept `backup.key` there, and run `BACKUP_KEY=backup.key tshala restore FILE --yes`.

**Copies elsewhere:** set up a place in `/opt/tshala/rclone.conf` (for DigitalOcean Spaces: type `s3`), and write `BACKUP_TO="spaces:name"` in `/opt/tshala/care.env`. Switch on versions or a lock for deleted files there, so that nobody who owns the server can erase the copies.

## Many servers
`compose.many.yml` shows how the parts stand when one server is not enough: a front, three web servers, workers, a database with a copy, and files that all servers share. `roll.sh IMAGE` changes one web server after the other, so that no page stops. For a real customer take the database, the memory, the files and the front from the provider, with their own backups. The caretaker `tshala` is only for one server.

**When something goes wrong:** [docs/bad-days.md](../docs/bad-days.md).

`check.sh` and `check-many.sh` play all of this with real containers in the checks on GitHub.
