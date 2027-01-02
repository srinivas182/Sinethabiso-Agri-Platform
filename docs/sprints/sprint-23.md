# Sprint 23: Security and load

**Goal:** we look for our own holes before others do, know what a server carries, and have a plan for a bad day.

| Part | What | State |
|---|---|---|
| Every door has a lock | A test walks all routes: sign-in, a right, or a place on the short list of open pages | Built |
| Nobody reaches another ward | A person with four roles at the other end of the country tries everything of Ward 12 with its real number, more than 300 times | Built |
| A sign-in ends | After 12 hours for strong rights, after 30 days for a farmer, also when it is used all the time | Built |
| A letter about a new place | Somebody signs in from a browser that was never used, or tries many passwords: the owner of the account hears it | Built. Needs the email key |
| Only our own styles and programs | Each page has a number of its own, and the browser runs nothing else | Built |
| No key in the files | Each check reads every version of every file that ever was | Built |
| The program stays in memory | Twice as many pages from one computer, and a farmer waits a third as long | Built |
| Many web servers | Shared sign-in and photos, a copy of the database for sums, one dies and nobody notices | Built. Tried with containers |
| Update without a stop | One server after the other, and all back when one does not work | Built. Tried with containers |
| Health | Ten lights instead of six: also faults, slow pages, late jobs and attacks. A letter when it stays wrong | Built |
| A bad day | Six bad days in plain words for the customer, with room for the phone numbers, to print. Our own plan with the commands is [here](../bad-days.md) | Built |

## Looked at, with the list of OWASP
We used ASVS 5.0 and the ten risks for interfaces as a list of questions. Found and corrected: files could be reached through a second way of the framework that we did not use (it asked for a signed address, and is now off), a sign-in could live without an end, styles were allowed more than needed, nobody heard of a strange sign-in, and one helper kept old settings for too long. Nobody from outside could reach a thing of another ward.

**We tested ourselves.** That finds what we think of. Before real farmers, somebody from outside must try.

## Measured
See [decision 14](../decisions/0014-what-one-server-carries.md).

## Limits
- No outside test, no real server, no real network. 100,000 people at one time is worked out.
- The caretaker and its backups are for one server. With many, the provider keeps the backups.
- When the main key of an installation must change, the seals of the history and the prints of ID numbers must be made again. That command is not built.
- Health counts for some days and not for years. It is no monitoring service.
- A letter about a new place goes only to people with an email. A farmer with only a phone number gets none.
