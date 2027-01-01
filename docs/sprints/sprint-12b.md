# Sprint 12b: Messages, alerts, reports and the rehearsal

**Goal:** farmers hear what matters in time, the right person hears when something goes wrong, reports come by themselves, and one farmer can be followed through all ten steps that the customer asked to see.

| Part | What | State |
|---|---|---|
| 12b.1 Messages | Write with ready words, see it as on the phone, see the cost, send by area and kind of farm. Answers come back to a person | Built. Not tried with a real key yet |
| 12b.2 Alerts | Animals that die, silence from a ward, missed goals, a fall, late plans, late jobs, unanswered farmers, missing reports | Built |
| 12b.3 Reports | The week of each ward with a name under it, months and quarters that are kept, letters by email, a list for a spreadsheet | Built. Email not tried with a real key yet |
| 12b.4 Rehearsal | One farmer from sign-up to the Group CEO, as a test that runs on three devices at each change | Built. See [the demo guide](../demo.md) |
| 12b.5 In the field app | What the farmers of the ward were told, also without network | Built |

Why SMS first, and the rules: [decision 5](../decisions/0005-messages.md).

## Choices
| Question | Chosen | Also possible |
|---|---|---|
| Who hears an alert? | Who leads that area. Nobody there, or a bad thing for two days: one level up | Everybody above, and nobody feels called |
| Many of the same? | More than five become one line with a number | A list that nobody reads |
| When does it go away? | By itself, when it is solved | Somebody must click it away |
| Email? | One letter each morning. Bad things at once only for who wants it | A letter for each alert |
| SMS to staff? | Only who asks for it, at most three a day, never at night | Always |
| Does a ward manager type the numbers of the week? | No. They are counted, and cannot be changed. She adds what went well and what she needs | A form with numbers |
| A report of a month changes later? | No. It stays as it was on the first of the next month | Count it again |
| May the CEO see one farmer? | Yes, by number, with all facts. The name opens with a reason, for one hour, and stands in the change history | Names for everybody at the top |
| Ready words in other languages? | Only after a person who speaks it checked them | A computer translation |

## Measured
One machine, one request at a time, one million invented farmers in 6,500 wards. Counting who gets a message took 10 ms for a ward and 1.7 seconds for the whole nation. Preparing one batch of 500 took about 130 ms, without the time of the service, so a million phones are about four and a half minutes of our work with one worker. Finding all alerts took 0.8 seconds. Pages took 4 to 13 ms.

## Limits
- **No real SMS and no real email went out yet.** That needs the accounts. The tests use answers in the form that the services describe.
- No WhatsApp, no voice call and no MoyaApp yet. MoyaApp needs an agreement with its owner first.
- No weather alerts and no market prices yet. Payment and seedling messages come with those modules.
- The ready words exist in English only.
- A farmer who cannot read needs somebody who reads the SMS. Voice comes in sprint 20.
- The days of public holidays are those of the law. A day that the president adds is not in it.
