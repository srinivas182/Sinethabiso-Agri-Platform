# Sprint 11: Province, nation and CEO

**Goal:** one sentence tells a leader what matters most today, one look tells if the season reaches the plan, and three touches lead from the nation to one ward.

| Part | What | State |
|---|---|---|
| 11.1 Every level | The same page for a region, a province and the nation, added up from the wards | Built |
| 11.2 The plan | What was brought, what still comes, and what was wanted, until the end of the season | Built |
| 11.3 What comes | Twelve weeks for each food, with the best week | Built |
| 11.4 Questions | One touch asks the person who leads an area why. The answer must have words | Built, also in the field app |
| 11.5 Goals and plans | The customer sets them, with a reason and a history. A plan can be shared among the areas below | Built |
| 11.6 Paper and wall | One sheet of A4 to print or to keep as a PDF, and a large page for a meeting room | Built |

## Choices
| Question | Chosen | Also possible |
|---|---|---|
| What is compared with the plan? | What came, and what still comes. So it is known in time | Only what came, when it is too late |
| How far do we look? | 26 weeks. A plan that goes further is never called late | Guess the rest |
| Who sets goals? | The national executive or the programme administrator. Who adds farmers or corrects weights never does | Each manager for the own area |
| One goal for all? | Yes, for the whole nation. Nobody gets a lower one | Goals for each area |
| How is a plan shared? | By how many farmers an area has, and it adds up exactly | The same for each |
| One late job in a province? | With fewer than five cases there is no percentage | 0%, and a red province |
| Does one sick flock make a province red? | No. It stands on top of the page, and only the ward is red | Yes |
| Does a CEO see farmers? | No names on any of these pages, also not on paper | Names for the top |
| Who may ask and give jobs? | A right of its own, "Give jobs and ask questions". An auditor does not have it | Everybody who sees numbers |

## Measured
One machine, the kept counts of 4,500 invented wards with 1.2 million farmers in 52 regions, 936,000 lines of coming harvest and 864,000 months of weights, one request at a time. The nation took 431 ms at first, because the forecast was read twice. Now it takes 272 ms for the first person and about 60 ms for everybody in the ten minutes after that. Provinces and regions took 10 to 130 ms.

## Limits
- **What comes is an estimate** from growing times that no expert has checked yet.
- Food that is weighed is not taken off the coming harvest when nobody wrote down the picking. A plan can look a little too good for a few weeks.
- The page says that a food stays below the plan, and not yet which area brings too little. Each area with an own plan shows its part.
- No money in it yet: prices and budgets come in the finance stage.
- No weather, no satellite.
- The sheet is printed by the browser. Nobody gets it by email yet. That comes with the messages in sprint 12.
- In the demo the sums of earlier weeks are invented, and no slips stand behind them.
