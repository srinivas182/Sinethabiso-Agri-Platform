# 14. What one server carries, and what a hundred thousand people need

**The program stays in memory.** Before, every page built the whole program again. Now FrankenPHP keeps it, and Octane cleans up after each page. A danger comes with it: what one person leaves behind, the next one could see. So we looked at every shared object, put a test on it that reads all of them, let Octane throw away the rest, and let each worker begin again after a thousand pages. The whole browser suite runs against this kind of server, here and in the checks. We found one thing that stayed too long, the library of the helper, and it was wrong in the queue already before.

**Measured, and where.** One computer with two processors held the web server, the database and the visitors at the same time. A million invented farmers, two thousand wards, a million weighings. So these numbers are low for a real server, and they say nothing about a network.

MEASURED

**Worked out, and not measured.** WORKED

**Several web servers.** They keep nothing, so three stand behind a front that leaves out who does not answer. Sign-in and cache are in Redis, photos in storage that speaks S3. The checks on GitHub play it with real containers: one dies, a new version comes, a broken one goes back, and four visitors look at pages the whole time.

**A copy of the database, only for sums.** Pages of a region or a nation and the numbers for funders read from it. What a person wrote a second ago always comes from the first database, because a copy is late by a moment. If the copy does not answer, the first one does.

**Update without a stop.** New tables first, because a release only adds. Then one web server after the other. If one does not work, all go back.

**We watch ourselves before we buy a tool.** Faults, slow pages, late jobs and many wrong passwords are counted in Redis and shown on the page Health. A page is named by its pattern and a fault by its place in the program, so no name of a farmer gets in. A letter goes out only when it is wrong twice in twenty minutes. When all of a server is gone, it cannot write, and then Platform HQ notices the silence. A large customer will want a real monitoring service next to it.

**Not chosen**
| What | Why not |
|---|---|
| Kubernetes | Three servers and a script of thirty lines do it. Later it can come, the package is the same |
| Sessions that end only when nobody works | A stolen sign-in would live for ever. Now half a day for strong rights, a month for a farmer |
| The program rewritten in another language | The database is the limit first, and not PHP |
| One more door that recognises bad visitors | The provider in front does this better |
