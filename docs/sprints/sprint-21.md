# Sprint 21: Privacy, support, funders and the start

**Goal:** a farmer sees everything we know and can take it along or be forgotten. A helper can help without seeing much. A funder sees results and no name. A new customer answers six questions and sees what is missing.

| Part | What | State |
|---|---|---|
| My data | `/my/data`: everything we know, in pictures and plain words, at once and without asking. A file to take along | Built |
| Four wishes | See it, correct it, stop it, forget me. From the page of the farmer, the field app without network, and the office | Built |
| The time of the law | 30 days, counted down in days. An alert comes a week before | Built. A lawyer must check the days |
| Forgetting | The privacy officer agrees, a second person when the officer wrote it, then seven days to change the mind. It waits while money, plants or a grade are open | Built |
| What stays | Papers about money and the safety of food, without a name, for the years in one list | Built. An accountant must check the years |
| Who gets what | `/privacy`, open for everybody: each outside service, what it gets, and if it is switched on | Built |
| A leak | Four steps with a clock: stop it, tell the regulator, tell the people, learn. The text for the portal can be copied | Built. Nothing is sent to the regulator by itself |
| Help | `/help` without signing in: ten problems in pictures, and "Please call me" | Built, in English only |
| A helper | Takes a call, finds a person only by the whole number, asks a question, and needs a yes and a reason. Then 30 minutes with the sign-in, the phones and the SMS. Never money, never the farm, never in the name of the person | Built |
| Programmes | A name, a time, places and goals. The results count themselves every night | Built |
| For funders | A page, the same on paper, and a link that ends. Groups below ten people are hidden, and the next smallest too | Built |
| The start | `/hq/start`: six steps, each can be done later, and a list of what is missing with who must do it | Built |

## Choices
| Question | Chosen | Also possible |
|---|---|---|
| Must a farmer ask to see the own data? | No, it is there at once | A form and 30 days |
| Erase everything? | The person goes, and the papers that the law wants stay without a name | Keep all, or break the accounts |
| Erase at once? | A week later, because nobody can bring it back | At once |
| May a helper sign in as the farmer? | Never | Many systems allow it. Then nobody knows who did what |
| How does a helper find a person? | The whole phone or card number | By name, which is a door to every farmer |
| From how many people is a number shown? | Ten | Five, which is easier to guess |
| One question or a long form for a new customer? | One question on a page | One long form |

## Measured
One machine with two processors, one million farmers and 200,000 requests. Counting a programme of the whole nation took 0.6 seconds, in the queue. Opening its page took 2 milliseconds, everything about one farmer 7, the list of requests 1, and forgetting one farmer 7 to 15.

## Limits
- **A lawyer has not read any of this.** The days, the years, the words of the notice and the four questions are our reading of the rules.
- The privacy officer must be registered with the Information Regulator by the customer. We only keep the number.
- Forgetting does not reach old backups. Since sprint 22 they end after eight weeks, and a restore forgets the same people again.
- Outside services that already got something, like an SMS, are not told to erase it.
- The question of a helper is not strong proof: somebody in the family may know the year of birth or the card.
- Help pages are not in isiZulu yet. The words for "My data" are a draft in isiZulu.
- Languages that are chosen at the start are only written down. Each needs a person who reads every text.
- The number of people in the homes is what farmers said, and nobody counted.
