# Sprint 17: Approvals and audit

**Goal:** nothing stands still because somebody did not see it, no person is strong enough alone, and an auditor can prove what happened without asking for a favour.

| Part | What | State |
|---|---|---|
| Waits for you | One page for eleven kinds of things: costs, budgets, money between pots, months, payment lists, prices, bank details, SMS, weights, stand-ins and rules. What matters stands on the card: the photo, the budget, what is unusual | Built |
| The nearest person | A thing waits for the nearest person above it who may decide and did not ask for it. After 48 hours the next level sees it too | Built |
| In the field app | A manager says yes or no without network. Before a yes to a receipt the photo must be seen, and that needs network | Built, for costs, weights, bank details and SMS |
| When I am away | Somebody else says yes for at most six weeks, and only that. It ends by itself. About payments a second person agrees to it first | Built |
| Two people | From an amount on, two different people agree to a payment list, a big cost or money between pots | Built. Off until the customer sets the amount |
| The rules | They change only when another person agrees | Built |
| Forgotten | The person who decides is told, and for payments also who leads the nation | Built |
| Audit | Chance chooses payments, slips, costs or bank details. Each one shows its whole way from the scale to the bank, and what the platform sees by itself | Built |
| Questions and findings | One person answers until a day, with a file. Nothing that was said can change. A finding is finished only with an answer | Built |
| Not usual | Shown as a question, with why it is there and that it can have a good reason | Built. Seven kinds |
| Proof | Every ten minutes the new lines of the change history are sealed with a sum that holds all the sums before it. Lines are read again all the time | Built |
| Outside proof | Anybody can write the number down and check it years later. Once a week it goes to the auditor by email | Built. No real email went out yet |
| File for the auditor | Each line with its own print, for a program of somebody else | Built |

## Choices
| Question | Chosen | Also possible |
|---|---|---|
| One touch for everything that waits? | No. Each thing is seen once | Faster, and nobody looks any more |
| Who sees what waits? | The nearest one, and after two days the next one | Everybody above, and nobody feels responsible |
| What goes to the person who stands in? | Only to look, and to say yes or no | All rights, which nobody would notice |
| May a stand-in decide what the absent person asked for? | Never. And both together count as one person | Then one person could do both |
| Is something unusual a mistake? | It is a question, with the possible good reason beside it | A score for each person. We do not do that |
| The auditor finds a mistake? | Writes it down and asks. The people who do the work correct it | The auditor corrects it, and then checks the own work |
| A chain in a public network? | A number on paper and in a mailbox proves the same and costs nothing | A blockchain |

## Measured
One machine. With 4 million lines of history, 1.1 million slips, 506,000 costs, 11,000 open changes of bank details and 2,200 ward managers: the page "Waits for you" took 0.15 seconds for a ward manager and 0.75 seconds for a province when nothing was kept ready. Sealing 4 million lines took 23 seconds, reading them all again 23 seconds. Choosing 50 of 1.1 million slips took one second. A file with 396,000 lines took 5 seconds.

## Limits
- Whoever has both the database and our key could make a new chain. That is why the number also goes outside. Somebody must keep it.
- The seal proves that a line was not changed later. It does not prove that the person told the truth.
- How fast an approver answers is not measured.
- The stand-in takes over nothing else of the work, like jobs of the day.
- The amounts R 500, R 10 000 and 48 hours are ours. The customer decides, with an accountant.
- A yes in the app to payments and prices is not possible. That needs the website and the six numbers.
- An auditor from outside has no own way in yet, only an account with this role.
