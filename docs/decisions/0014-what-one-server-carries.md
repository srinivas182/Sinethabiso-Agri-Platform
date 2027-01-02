# 14. What one server carries, and what a hundred thousand people need

**The program stays in memory.** Before, every page built the whole program again. Now FrankenPHP keeps it, and Octane cleans up after each page. A danger comes with it: what one person leaves behind, the next one could see. So we looked at every shared object, put a test on it that reads all of them, let Octane throw away the rest, and let each worker begin again after a thousand pages. The whole browser suite runs against this kind of server, here and in the checks. We found one thing that stayed too long, the library of the helper, and it was wrong in the queue already before.

**Measured, and where.** One computer with two processors held the web server, the database and the visitors at the same time. A million invented farmers, two thousand wards, a million weighings. So these numbers are low for a real server, and they say nothing about a network.

| | Built new for each page | In memory |
|---|---|---|
| Calls in a second, 64 visitors without a pause | 36 | 74 |
| The same with 16, and with 200 | | 72 and 76 |
| One visitor alone: pages of a farmer | 19 to 33 ms | 6 to 12 ms |
| One visitor alone: a phone sends five weighings | 51 ms | 31 to 33 ms |
| One visitor alone: a phone asks what is new | 46 ms | 25 ms |
| One visitor alone: the nation with a million farmers | | 31 ms |
| Memory of the web server | 154 to 189 MB | 199 to 291 MB |

With 200 visitors who never pause, a page took 2.6 seconds in the middle, and no call failed. All jobs of the night for a million farmers took 45 seconds.

**Worked out, and not measured.** One call costs about 27 thousandths of a second of one processor, with the database and the visitors in it. We say that somebody who uses the platform asks for something every 30 seconds, and that a server should be busy for 60 percent at most.

| People at the same time | What it needs |
|---|---|
| 1,300 | The small test server, 2 processors |
| 5,000 | One server with 8 processors |
| 100,000 | 3,300 calls in a second, about 150 processors together: for example twelve web servers with 8 processors, a database with 32 and two copies, and workers of their own |

If people ask every ten seconds, it is three times as much. If a million farmers look at their money in the same hour, that is about 1,000 calls in a second, when each opens three or four pages. Only a test with a real network, real servers and as many visitors proves it, and the database is the place to look at first. Before a customer that large starts, that test is a must.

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
