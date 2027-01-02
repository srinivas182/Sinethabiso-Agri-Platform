# 13. Updates are asked for, and never pushed

**Two installations that never meet.** Our team sees every customer, so its place must not hold a single farmer. The module Platform HQ refuses to stand next to the modules for farms, and the message of a customer has a fixed shape: version, modules, parts, backup, space. More is refused and not only ignored. Reasons are words from a list, so that no name can travel in them.

**The server asks.** Every ten minutes the caretaker calls HQ. There is no address on the server that HQ could call, and no answer is ever run as a command. The worst answer is a file with a wrong signature, and that is thrown away.

**A person signs.** The list of a release holds the version, the print of the package, the print of each file, the last day, and the oldest version that it fits. It is signed with Ed25519 on the computer of a person. HQ checks it, and the server checks it again with keys that it already has. More than one person can be asked for. We know the ideas of The Update Framework and took the parts that fit: prints, no older versions, a last day, keys that change only through a signed release. We have no separate online key that proves "this is really the newest", so HQ can hide a release.

**Only adding.** A release may add tables and columns. Taking away comes one release later. A test reads each new migration. So the old version still works with the new tables, and going back needs no restore.

**It works when every part works.** Not when the page answers: database, memory, files, jobs, clock and modules must all be well. If not, the package, the files and the keys from before come back. What went back once is not tried again by itself.

**A backup is a promise until it was opened.** Each week the newest copy from elsewhere is unlocked, filled into a second database, and looked at with the seals of the change history. Only that gives the green mark.

**A backup remembers who was forgotten.** We cannot take one person out of a locked copy. So copies end after eight weeks, and the ids of forgotten farmers lie next to them. A restore forgets them again before the pages open. An id alone says nothing about a person. Privacy authorities in Europe describe this way; a lawyer must say if it is enough here.

**A program of 300 lines and not a big tool.** Everybody who runs a server can read it. It needs docker, openssl, age, rclone and jq, and all of them come with Ubuntu or docker.
