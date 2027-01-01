# Sprint 2: Design system, languages and website

**Goal:** everybody builds with the same parts, in every language, and a visitor sees at once what the platform is.

| Part | What | State |
|---|---|---|
| 2.1 Building blocks | Big buttons, picture tiles, speaker, phone screens, region map. All on one page: `/hq/look` | Built |
| 2.2 Languages and voice | 11 languages, checked text by text, voices recorded in the browser | Built. **isiZulu farmer texts are a draft by a computer: a person who speaks it must check them** |
| 2.3 Website | Front page with a phone that works, a region map, a story, a form for a demo | Built as the module `landing` |
| 2.4 Brand of the customer | Name, logo, two colours, with a check that words stay readable | Built |

## Choices
| Question | Chosen | Also possible |
|---|---|---|
| When may a visitor choose a language? | When a person has checked every text of that group | At once, with mistakes that cost trust |
| What if the English text changes later? | The check and the recording of that text count no more, and a person looks again | Keep a voice that says something old |
| Which voice reads a screen? | A recording by a person, then a voice of the browser, then no button | A button that stays silent |
| How many colours can a customer change? | Two. Green, yellow and red for a status stay the same everywhere | All: then red can mean "good" |
| Which logo files? | PNG, JPG, WebP, drawn again on the server | SVG: it can hold a script |
| Who sees the website? | The module is off for a new customer. Search engines stay away until `TSHALA_LAUNCHED=true` | Open from the first day |

## Database
`settings`, `translations`, `demo_requests` (erased after 12 months; the history holds no name or number).

## Limits
- The office pages are in English. Farmer screens and the website can be translated.
- A text with a name in it ("Hello, {name}") can be recorded, but the recording cannot say the name.
- The website is drawn in the browser. For search engines and very slow phones it can be drawn on the server later.
- South African Sign Language is the twelfth official language. It has no written texts; it comes with the lesson videos in sprint 6.
- Nobody tested the pictures with farmers yet.
