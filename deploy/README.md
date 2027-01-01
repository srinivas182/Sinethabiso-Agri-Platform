# Test server

1. Make a server: Ubuntu 24.04, 2 processors, 4 GB memory. DigitalOcean or another VPS.
2. Point a web address to it (an A record).
3. Copy `server-setup.sh` to the server and run it as root: `bash server-setup.sh test.example.com`
4. In GitHub: Settings, Environments, make `test`, and add the three secrets that the script shows.
5. Run "Deploy to the test site" one time by hand. After that, every merge goes live by itself.
6. Make the first owner on the server:
   `cd /opt/tshala && TSHALA_IMAGE=$(cat current) docker compose exec web php artisan tshala:owner you@example.com "Your name"`

**Each release:** backup of the database, new tables, new version, then a check. If the new version does not answer, the old one comes back. The last 14 backups stay on the server. Copies outside the server come in sprint 23; for real people, make them earlier.

**Limits:** a release stops the pages for a few seconds, because there is one server.
