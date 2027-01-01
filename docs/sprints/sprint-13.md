# Sprint 13: Nursery production

**Goal:** every ward gets strong seedlings in the right week, a person who reads little knows what to do in the nursery today, and every plant can be followed back to its packet of seed.

| Part | What | State |
|---|---|---|
| Plan | What each ward needs by week. The page counts back: day of sowing, trays, seeds, and how much seed is in the store | Built |
| Seed | Each packet with its number, how many come up, and the last day. "This seed is bad" stops everything that grew from it | Built |
| Batches | Trays that were sown together, with a code on a label, a picture that grows with the plants, and everything that was done | Built |
| Jobs of the day | Water, sow, count, feed, bring outside, graft. They come from the plants by themselves | Built, on the website and in the field app without network |
| Trees | The same batch for 18 months, with its steps: graft, look, tie | Built |
| Check | Five looks by a person who never worked on these plants. Leave, look again in 3 days, or stop | Built, also with a photo |
| All regions | What is needed, grows and may leave, and which region can help which one in the same week | Built |
| Alerts | Not sown, no water written down, waits for a check, gets too old, not enough seed for two weeks | Built |
| Label | Anybody can look: checked, plant before, spray until. No name of a person | Built |

## Choices
| Question | Chosen | Also possible |
|---|---|---|
| Who gives out the jobs? | Nobody. They come from the day of sowing and the growing times | A manager fills in a list every morning |
| Are our growing times right? | They are drafts. The plan cannot use one before a person with a name opens it | Trust a table from a book |
| Change a growing time later? | It is a draft again. Batches that grow already keep their own numbers | Every date moves without a word |
| Who lets plants leave? | Never a person who did any job on that batch, also not with two roles | The manager |
| Plants for next week count for this week? | No. A need takes only from plants that are good in that week, those that get old first go first | One big sum, and it looks like enough |
| How many plants can we count on? | Before the count what the packet promises, after it what was counted, both less 5 of 100 | Count every seed as a plant |
| Spray on seedlings? | The waiting days come from the label, and go along with the plants | Forget it when they leave |
| One label for each tray? | One code for the batch, as many labels as you want | A code for each tray, and much more scanning |

## Measured
One machine, one request at a time, with 200 invented nurseries, 225,000 batches (75,000 open), 112,000 needs and 1.8 million lines in the diary. All 50 regions on one page took 0.7 seconds, the plan of one region 0.25 seconds, the day of a nursery with 375 open batches 0.5 seconds, writing down one job 4 ms.

## Limits
- **The growing times and the steps of grafting were written by us.** A person who knows nurseries must read them.
- Allocation to farmers, the way there and the signature come in sprint 14. So "may leave" is the end for now.
- The needs of the wards are typed in by the nursery manager. In sprint 14 they come from the farms and the goals.
- No climate computer, no water computer and no counting by camera. The costs of a batch come with the accounts.
- Scanning a label was tried in tests by number only, not with the camera of a real phone.
- The words exist in English only.
