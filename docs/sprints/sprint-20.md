# Sprint 20: Voice and AI helper

**Goal:** a farmer who cannot read presses one button, speaks, and hears a sentence that an expert checked. What nobody checked, a person answers.

| Part | What | State |
|---|---|---|
| Ask by voice or in writing | `/my/ask` for farmers, `/hq/ask` for the office, "Ask" in the field app | Built. Tried with an invented voice, not with a real microphone |
| Only checked sentences | Open lessons, advice of this month, open crops and open answers. Each one says where it comes from and who checked it | Built |
| The own farm | Money, slips, plants, fields and the own officer, read at that moment from our own data. No service hears it | Built |
| Danger | "Call 112" at once, also without network, and the officer gets an alert | Built |
| Medicine, sprays, sickness, loans, promises | Nobody guesses. A person answers | Built |
| The AI | Claude Haiku 5.5, through the key on the Integrations page. It chooses among our sentences and writes nothing | Built. Never tried with a real key |
| Without the AI | Our own list of words finds the sentence, on the server and on the phone, by the same rules | Built |
| Reading aloud | A recording first, then the voice of the phone. Who spoke hears the answer by itself | Built |
| A yes before listening | The page says who can hear the voice. We keep no recording | Built |
| Questions nobody knew | The officer of the ward answers, calls, or asks an expert. After two days an alert comes | Built |
| One answer for everybody | "Good for everybody", then an expert reads it, and then the helper knows it | Built |
| Did it help? | One touch. "No" brings the question to a person | Built |
| Numbers for the office | 16 fixed questions, with the rights of the person, for the area that was named | Built |
| How it goes | How many were answered, costs, limits, a switch, and every question with what was said, without a name | Built |
| WhatsApp and weather | The helper does not know where a question comes from, so WhatsApp can be added as one more door | Not built. Both need a key of the customer |

## Choices
| Question | Chosen | Also possible |
|---|---|---|
| May the AI write an answer? | No. It gives numbers of our sentences | Yes, with checks. Then a wrong dose is possible |
| Who decides about danger and medicine? | Our own rules, before the AI hears anything | The AI |
| What does the AI get? | The question without long numbers and the names we find, and our public sentences | More about the farm, for better answers |
| What when it is not sure? | A person | A guess |
| How long are questions kept? | A year. The sums stay | For ever |
| May the office ask anything? | Only fixed numbers | Free questions to the database, which we never do |
| Which speech service? | The one of the phone or the browser | Our own, which needs recordings and money |

## Measured
One machine with two processors, one million questions and 1,578 sentences. An answer with our own words took 4 to 14 milliseconds, the money of a farmer 21, a number for the office 5 to 10, and the open questions of a ward 16. 20 programs asked 2,000 questions at the same time in 7.3 seconds, and every one was counted.

## Limits
- No real key yet, so we do not know how well the AI chooses, and how well it understands isiZulu. Before real farmers use it, 100 real questions must be asked and judged.
- The helper knows only what the lessons say. That is little today: eight lessons, nine pieces of advice and the crops. Each good answer makes it wiser.
- Our own words understand English, and only some words of isiZulu and Afrikaans.
- Speech works in the languages that the phone or the browser knows. Where it does not listen, the page says so and offers to write.
- The speech service of the phone belongs to another company. In most phones it needs network.
- A name in small letters can stay in a question to the AI.
- The list of words for danger is short. It was not read by a doctor.
- A farmer sees the answer of the officer on the page, and gets no SMS about it yet.
- Sentences about animals come only from lessons, not from the animal pages.
