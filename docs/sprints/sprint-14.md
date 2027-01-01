# Sprint 14: From the nursery to the field

**Goal:** a farmer says what she wants to plant, gets a fair share, knows where to fetch it, and the nursery hears what became of it. A bad batch is followed to every farm.

| Part | What | State |
|---|---|---|
| Wishes | By the field officer, also without network, or by the farmer with two presses on pictures. The last number and the good months help | Built |
| The ward says yes | Wishes added up by week. One press, and the plan of the nursery counts back from it. Beside it: what the goals in kilos would need | Built |
| Fair shares | The rule in one sentence, and what each ward gets, before anything changes. It can be taken back until a car is planned | Built |
| Goods | Bags of feed, packets of seed and tools go the same way | Built |
| Cars | Places in the order of the road, a driver, a time, and an SMS only to who gets something there | Built. No real SMS went out yet |
| The driver | In the field app without network: fill the car, one place after the other, the card, a signature or a name, broken plants, who did not come | Built |
| In the field | "Planted" makes the planting by itself. What died, and why, lowers the expected harvest and goes back to the nursery | Built |
| Follow a batch | From the seed to every farm, also through another nursery. Stopped: promises are taken back, the farmers hear it, and the ward and the officer see who to visit first | Built |
| Between regions | Plants go to another nursery with their whole story | Built |
| Numbers | Asked, shared, given, planted, died, from the nation to the ward | Built |

## Choices
| Question | Chosen | Also possible |
|---|---|---|
| Not enough plants? | Who asked for little gets all, all others get the same number | The same part for everybody. Then who asks for too much wins |
| Who may get more? | Nobody, by this page. A rule like "women first" needs a decision of the customer | A hidden preference |
| How do we know that she got it? | The card, a signature on the glass, or the name of who took it | Only a tick by the driver |
| The place of the driver all day? | No. A hand-over has a person and a time | Following the car |
| A driver sees which farmers? | Only who is on his car, and they leave the phone with the trip | The list of the ward |
| Plants that nobody fetched? | Back to the nursery. The wish keeps its place | Given to somebody who stands there |
| Handed over, and stopped in the same hour? | The hand-over stays a fact, and the farmer is on the list of who to visit | Refuse it, and nobody knows where the plants are |

## Measured
One machine, one request at a time, with 220,000 invented farmers in 2,200 wards, 880,000 wishes and 440,000 hand-overs. Sharing 2.2 million plants among 20,000 farmers took 2.9 seconds. The page before it took 0.2 seconds, the numbers of the nation 0.1 seconds, one hand-over 11 ms, and the day of a driver with 500 farmers 36 ms. Finding all warnings took 1.5 seconds once an hour.

## Limits
- No map and no shortest way: the manager presses the places in the order of the road.
- The card was scanned in no test. Tests write the number, and a real phone was not tried.
- A farmer without a phone hears it from the field officer.
- The warning about bad plants exists in English only as an SMS. Her page shows it in every open language.
- No price and no payment for plants or goods. Money starts with the next sprint.
