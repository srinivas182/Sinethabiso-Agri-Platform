# Sprint 7: Crops and orchards

**Goal:** a farmer sees with one look when to pick and when not to, and the office knows how much comes, where and in which week.

| Part | What | State |
|---|---|---|
| 7.1 Plots | Name and size. In the field app the officer walks around the land and sees it drawn and measured | Built |
| 7.2 Plantings and trees | Choose a picture, rows times plants, the day. A ring closes until the harvest | Built. 12 crops come with the platform, **as drafts** |
| 7.3 Care and sprays | Water, feed, weed, cut, spray. A spray needs the name and the waiting days from its label, and closes the harvest until then | Built |
| 7.4 Problems | Worms, spots, dry, weeds, animals, with a photo. The own officer answers, and the farmer hears it | Built |
| 7.5 Harvest | Kg with one touch. What comes by crop, ward and week | Built |
| 7.6 Without network | All of it in the field app, also the photo of the plant | Built |

## Choices
| Question | Chosen | Also possible |
|---|---|---|
| Who says how many days to wait after a spray? | The label, written down by a person. We never fill it in | A list of ours, which may be wrong or old |
| Somebody picked too early? | It is written down, marked red, and goes to the office | Forbid it, and then nobody tells us |
| Two sprays with different days? | The longer one counts | The last one |
| Who sees where the land is? | The corners stay only with the yes of the farmer to "place". With a no they are erased and only the size stays | Always keep them |
| Who decides how long a crop grows? | A person who knows farming opens it, and the name is kept | Ours at once |
| Who finds out what is wrong with a plant? | The own officer, from the photo | A computer. It comes in sprint 20, and never alone |
| A step of the walk that is not exact? | Left out when it may be more than 20 metres wrong | Keep it, and the size is wrong |
| The harvest of a tree? | By months, and a young tree gives less | By days, like a crop |

## Measured
One machine, 1,000,000 invented farmers, 3,000,000 plantings, 6,000,000 jobs in the diary, 2,000 wards, one request at a time. The harvest that comes: about 0.1 s for a nation. Problems: 0.01 to 0.07 s. The farms of 200 farmers for a phone: 0.2 s. Counting one ward took 0.15 to 0.35 s, so all wards take about ten minutes with one worker at night, and less with more workers. The same dates are now worked out once per crop and day.

## Found while building
- "Picked" was the big green button while the farmer had to wait for a spray. Now it is quiet until the day.
- The photo of a sick plant was only on the list of problems. Now it is on the farm as well.
- Choosing a day was a long column of buttons on a small phone. Now it is a small table.

## Limits
- **Growing times and kg per plant are written by us and not checked by an expert in farming.** They stay drafts until somebody does. The expected harvest is an estimate.
- Walking around a plot was tested with an invented walk, not yet on real land. Satellites can be some metres wrong, which matters for a small garden.
- No map of all plots yet, and no photo from above.
- The new farmer texts in isiZulu are a draft, like the others.
- Weather does not change the expected harvest.
