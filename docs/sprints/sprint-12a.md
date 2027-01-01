# Sprint 12a: Photo AI for sick plants

**Goal:** an officer who sees a sick leaf gets a second pair of eyes in seconds, and the farmer gets advice that a person stands behind.

| Part | What | State |
|---|---|---|
| 12a.1 Connection | The key on the page Integrations. The test says how many photos are left and costs none | Built. Not tried with a real key yet |
| 12a.2 In the office | One touch on a photo, one question about persons, up to three ideas, and the start of the answer | Built |
| 12a.3 In the field app | Ask together with the photo, also without network. The ideas come by themselves | Built |
| 12a.4 Is it worth it? | How often the officers agreed, for each crop, and a limit of photos in a month | Built |
| 12a.5 Messages of forms | A photo that loads never erases the message of a form any more | Repaired, for all modules |

The choice of the service is in [decision 4](../decisions/0004-photo-ai.md).

## Choices
| Question | Chosen | Also possible |
|---|---|---|
| Does each photo go to the service by itself? | No. An officer looks first. That protects people and saves money | Yes, and faster |
| Who sees the ideas? | Only who may write about farmers in that ward | The farmer too |
| How sure? | A word and a number: quite sure from 70%, maybe from 40% | Only a number |
| A crop that the service does not know? | The page says so, and the officer answers like before | Ask anyway, and get nonsense |
| The limit of the month is reached? | It stops. The help itself goes on without it | Go on and pay |
| No answer in three days? | Somebody can ask again | Wait for ever |

## Measured
One machine, one million invented questions, one request at a time. The list of problems took 5 to 23 ms. The page that says how good it is took about 170 to 220 ms.

## Limits
- **No real photo went to the real service yet.** That needs an account. All tests use invented answers in the shape that the published client of the service reads.
- It knows five of our twelve start crops. Spinach, cabbage, carrot, beans, pumpkin, peach and avocado are not among them.
- How good it is on South African farms is not known. The service tells its own numbers from its own photos. Our page will say it after the first 20 answers.
- The names of diseases are in English.
- Animals are not included.
- The picture in the demo is a drawing and no real leaf.
