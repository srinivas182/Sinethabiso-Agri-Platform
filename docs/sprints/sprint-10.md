# Sprint 10: Ward and region

**Goal:** a manager knows in ten seconds what to do first, no farmer is forgotten, and wards are compared in a fair way.

| Part | What | State |
|---|---|---|
| 10.1 The day of a ward | One sentence on top, what waits for a decision, whom to visit next, this week, six measures with a goal, the team | Built |
| 10.2 Visits | One touch on a face is a whole visit. Words, subjects and the next day if somebody wants. Who needs help comes first | Built |
| 10.3 Jobs | Who does what until when. A visit finishes the job to go there. Taken back or done, with a history | Built |
| 10.4 Map of a ward | Six by six fields with the worst state in each. Only farms of who said yes to the place | Built |
| 10.5 Region | Wards next to each other, who needs help first, why, and what helps. A call and a job in one touch | Built |
| 10.6 Without network | Jobs, whom to visit, and the visit in the field app. The card can be scanned at the farm | Built |

## Choices
| Question | Chosen | Also possible |
|---|---|---|
| Who is visited first? | Who asked for help, then whom we promised it, then who never saw anybody, then who waits longest | By name or by distance |
| How are wards compared? | In parts of a hundred, against a goal. With fewer than five farmers a ward is not judged | Totals, where a large ward always wins |
| Is there a ranking of people? | No. The page shows what each one did and has open, to help and not to shame | A list of the best and the worst |
| Do we follow people with GPS? | No. The proof of a visit is the card that the farmer shows, when somebody wants a proof | A live map of staff |
| Which map? | Our own fields. No other company hears where a farm is, and it needs no network | A map service with roads |
| When is a ward counted? | Once an hour, and at once when somebody opens it | At each change |
| Who sees numbers and no names? | People with the right to see numbers only, like an executive | Names for every manager |
| Where do numbers come from? | Each module gives its own. A module that is off is not there and harms nobody | One large page that knows all modules |

## The six measures
Visited in 30 days (80%), helped in two days (90%), heard a lesson (60%), good food at the scale (90%), asked all four questions (95%), jobs in time (80%). Two below three quarters of the goal, or an alarm: needs help.

## Measured
One machine, 1,000,000 invented farmers, 2,000,000 visits, 300,000 jobs, 2,000 wards and one ward with 5,000 farmers, one request at a time. Every page took 3 to 95 ms on the server. Counting one normal ward of 500 farmers took 22 ms, so 2,000 wards take less than a minute with one worker. The egg diaries and sick animals of these farmers were not part of this measurement. Sprint 8 measured them.

## Found while building
- Two people could be sent to the same farm. Now the list says who goes there already.
- "New" stood as "for 10 seconds". Now a fresh question is called new.

## Limits
- **The goals are ours and were not agreed with anybody.** They become a page where the customer sets them in sprint 11.
- The map has no roads and no way to a farm.
- Nobody gets a message about a new job yet. The phone hears it at the next contact. Messages come in sprint 12.
- The farmer does not see yet when somebody comes again. That comes with the messages too.
- "Compared with 4 weeks ago" is empty in the first four weeks.
- Scanning the card at a farm was not tried on a real phone.
