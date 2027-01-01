# Sprint 15: Farmer payments

**Goal:** a farmer sees what her food is worth before she sells, gets the money once, on the right account, and can see why it is so much. No single person can send money.

| Part | What | State |
|---|---|---|
| Prices | For each product and grade, from a day on. One person writes it, another one agrees. Shown on the scale, in the field app, and on My money | Built |
| Where the money goes | Bank account, PayShap or cash by phone. Written by the farmer or the officer, also without network. Locked, only the last four numbers are shown. A second person looks, a change waits three days, and the farmer hears it on the phone that we know | Built. No real SMS went out yet |
| The list | Worked out from slips with a grade, each with the price of its day. A slip can be in one payment only, and the database itself refuses a second one | Built |
| Look twice | New bank details, one account with many farmers, a payment that came back before, far more than usual, too much for cash, and a farmer who weighed the own food | Built |
| Two people | The finance manager prepares, the payment approver agrees with the six numbers from the phone. Never the same person, and never for the own money | Built |
| A seal | If somebody changes an amount or an account after the list was prepared, nothing goes out, and an alert comes | Built |
| Sending | By a service, or with a file for the bank. A broken line never pays twice | The way is built. An example service runs in the demo only. No real service is connected |
| Came back | The reason in plain words, and what to do. A wrong account is not used again, and the food is paid with the next list | Built |
| Paying back | Feed or seed, a part of each payment, at most half. Only after the farmer says yes on her page or signs | Built |
| The farmer | Three pictures: weighed, checked, paid. Each slip, grade and price. "This is not right" goes to the finance manager, and the answer comes back to the same place | Built |
| Paper | A slip to print, with every kilo and every price | Built |
| Numbers | Earned, on its way, paid, from the nation to the ward, and who waits longer than two weeks | Built |

## Choices
| Question | Chosen | Also possible |
|---|---|---|
| Who holds the money? | Nobody here. A licensed service or the bank of the customer pays | A wallet of our own. That needs a licence |
| How much stands in the SMS? | No amount. Families share a phone | The amount |
| Who sees what a farmer earns? | Who helps her, who leads her ward, and who works with money. Not the clerk, the driver or the trainer | Everybody who sees the farmer |
| The weight of a slip that is paid? | It stays. A question is always possible | A correction, and nobody can explain the payment |
| The price was agreed too late? | It starts on the day of the yes | In the past, and old payments are wrong |
| Cents | Rounded for each slip, so the paper adds up | At the end |

## Measured
One machine, one worker, with 220,000 invented farmers in 2,200 wards and 1.1 million slips. 198,000 payments were worked out in 68 seconds, and each ward is its own piece of work, so ten workers need about a tenth of that. Closing and sealing the list took 0.5 seconds, checking the seal and agreeing 0.4 seconds, and sending 100 payments with the example 37 ms. The list opened in 0.3 seconds and the numbers of the nation in 0.1 seconds.

## Limits
- No money moved, and no account was opened. Each service has its own form, and the file is a general one until the bank is known.
- No tax and no VAT invoice. An accountant must say what is needed.
- A service that answers later, by itself, needs a way in. It comes with the service that is chosen.
- Comparing the whole bank statement comes with sprint 16. Today a person marks what came back.
- The branch codes of the banks must be checked with the bank before the first real file.
- The limit of R 5 000 a day for cash is an example of one bank. The chosen service decides.
