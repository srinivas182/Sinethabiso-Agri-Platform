# 3. The field app keeps its own locked copy and sends pieces of work

**Decided:** the phone has its own database (SQLite, locked with SQLCipher). Every change is a piece of work with an id from the phone. The server remembers each id with its answer, so sending again is harmless.

**Why:** villages lose network for hours. Sending whole records would overwrite the work of others. Sending pieces lets us join them, and ask a person only when two people changed the same thing.

**For millions:** a phone asks only for what changed since its last time, in pages, for its own wards. Nothing about a phone is kept in the memory of a web server.

**Also looked at:** a ready-made sync service (one more server per customer, and it decides conflicts alone), and a website that works offline (the browser may erase its data, and it cannot lock it).
