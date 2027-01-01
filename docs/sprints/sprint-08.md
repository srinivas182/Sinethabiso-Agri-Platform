# Sprint 8: Poultry, eggs and fish

**Goal:** one touch a day is enough for the farmer, food with medicine in it never reaches a plate, and the ward hears within a minute when animals die on several farms.

| Part | What | State |
|---|---|---|
| 8.1 Flocks and ponds | Kind, number, age. Eggs, feed, deaths, sales, count again. Two weeks of eggs as bars | Built. 6 kinds come with the platform, **as drafts** |
| 8.2 Health | Medicines and vaccines with waiting days for eggs and for meat from the label. A vaccine plan that a vet fills in. Problems with a photo, and an answer | Built. The plan is empty until a vet writes it |
| 8.3 Ponds | Colour and warmth of the water, feed, deaths, fish at the top | Built |
| 8.4 Warnings and alarm | Too many deaths, far fewer eggs, and an alarm when three farms of one ward have many deaths in a week | Built |
| 8.5 What comes | Eggs, birds and fish by week and ward | Built |
| 8.6 Without network | All of it in the field app | Built |

## Choices
| Question | Chosen | Also possible |
|---|---|---|
| Who says what the sickness is? | A vet. People choose what they see, and the platform never names a sickness or a dose | Guess it, and be wrong |
| Hens lay on while there is medicine in the eggs? | Written down, marked as thrown away, and not counted as harvest | Forbid to write, and then nobody knows |
| Birds were sold too early? | Written down, marked red, and goes to the office | Forbid it |
| How many eggs will come? | What her own hens laid in the last two weeks, moved along the curve of their age. The book only when fewer than five days are written down | Only the book |
| When is it an alarm? | Three farms of one ward with too many deaths in seven days. Birds and fish apart | Each dead bird, and then nobody listens |
| Who sees the alarm? | The office, the field officers on the phone, and every farmer of the ward with such animals. Never which farms | Only the office |
| Who closes it? | A person who may change farmers there, with what was done | It closes by itself |
| A day without eggs written down? | A small dot and not a zero | Zero, and a wrong warning |

## Measured
One machine, 1,000,000 invented farmers, 2,000,000 flocks and ponds, 8,000,000 diary lines, 2,000 wards, one request at a time. Every page took 2 to 70 ms on the server, and the animals of 200 farmers for a phone 70 ms. Counting one ward took 920 ms at first, nearly all of it arithmetic with dates. Now it counts in whole days and takes about 130 ms: all wards in four minutes with one worker.

## Found while building
- A form that was opened quickly still knew the old number of birds. Now it always reads the flock as it is.
- A medicine with a long name made its list wider than a small phone.

## Limits
- **Laying curves, weights, ages and limits for deaths are written by us and not checked by an expert.** They stay drafts until somebody does.
- The alarm is seen by who opens the platform. Messages and calls come in sprint 12. Nobody outside, like a state vet, hears it by itself.
- The alarm looks at one ward. Farms on both sides of a ward border are not added up.
- No goats, pigs or cattle yet.
- Feed has no stock and no price yet. That comes with the money in stage 5.
- The new farmer texts in isiZulu are a draft, like the others.
