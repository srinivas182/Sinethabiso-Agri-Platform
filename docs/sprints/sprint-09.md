# Sprint 9: Weighing, quality and slips

**Goal:** the farmer sees the weight and says yes, nobody can change it alone afterwards, and food can be followed from a load back to each farm.

| Part | What | State |
|---|---|---|
| 9.1 Weighing | Farmer, food, crates, one empty crate taken off, place. The farmer touches "Yes" on a turned screen | Built |
| 9.2 Quality | A, B, C or refused, with a reason and a photo. The checker never sees whose food it is | Built |
| 9.3 Slips | A number and a code that anybody can check, without names. To share or print. The farmer has them under "My slips" | Built |
| 9.4 Changes | Only with a reason and a second person. The first weight stays | Built |
| 9.5 Loads | One food and one grade from one place leaves together, with all its farms | Built, on the website |
| 9.6 Without network | Weighing, slips, changes and grades in the field app. A farmer card can be scanned | Built |
| 9.7 Scale over bluetooth | The app can read the line that most scales send | **Prepared, no scale connected** |

## Choices
| Question | Chosen | Also possible |
|---|---|---|
| Is there spray or medicine on it? | It is refused by itself from the farm diary, and no grade changes that | Only warn |
| Who gives the grade? | Never the person who weighed, and never with the name | The clerk, which is quicker and less fair |
| The weight was wrong? | Somebody asks with a reason, somebody else decides, both weights stay | Let the clerk correct it |
| The farmer does not agree afterwards? | One touch: "This is not right. Call me" | A form |
| What does the public check show? | Food, weight, grade and day. Never the farmer | All of it |
| How are numbers made without network? | On the phone: the day and ten signs by chance. The server refuses one that is there already | Blocks of numbers for each phone |
| Kilos and eggs on one page? | One food at a time. They are never added up | One total that says nothing |

## Measured
One machine, 1,000,000 invented farmers, 3,000,000 slips, 2,000 wards and one ward with 5,000 farmers, one request at a time. Every page took 1 to 134 ms on the server, and the slips of 200 farmers for a phone 36 ms. The list of slips of a whole region took 465 ms at first, because it sorted them all. With an index for the newest it takes 6 ms.

## Found while building
- The phone let a clerk ask for a change that somebody had asked for already. Now every phone of the ward hears that one is waiting.
- A page part with the name `may` hid the rights that the menu needs. It is called `can`.

## Limits
- **No scale is connected.** The weight is written by hand until a customer chooses a scale.
- Scanning a card was built and never tried on a real phone.
- No prices and no money. That comes in sprint 15.
- What is weighed is not added to the harvest of the crop by itself.
- Loads are made on the website only, and nobody signs for them yet. The driver comes in sprint 14.
- A search by name among the slips looks at 200 farmers with that name at most. The slip number always finds it.
- The new farmer texts in isiZulu are a draft, like the others.
