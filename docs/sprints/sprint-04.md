# Sprint 4: Farmers and consent

**Goal:** every farmer is known once, and only with what the farmer agreed to.

| Part | What | State |
|---|---|---|
| 4.1 Farmer and household | Name, phone, ID number, ward, what they farm, who lives there, a photo or a drawn face, papers, a card to print | Built |
| 4.2 Consent | Four questions, each with its own yes or no, read aloud, changed at any time, also by the farmer | Built. **The words are a draft: a lawyer must check them** |
| 4.3 Doubles | Looked for before the long questions, and two records can become one | Built |
| 4.4 Lists | A list from Excel is checked first, each mistake is explained by row, then added in the background | Built |

## Choices
| Question | Chosen | Also possible |
|---|---|---|
| What happens after "no"? | The farmer stays in the programme. A photo or a place is erased at once | Ask until they say yes |
| What is the proof of a "yes"? | The exact words, the language, who asked and when. The database refuses a later change | A tick in a box |
| Is a list from another system a consent? | No. Each farmer is "Still to ask" | Yes, and nobody can prove it |
| Who reads an ID number? | Nobody, after it is written. Pages show the last three digits | Everybody in the office |
| How are doubles found without reading ID numbers? | By a hash with a secret key | Plain numbers in the database |
| What does the change history say? | The farmer number, never the name: the history stays for ever, and a farmer may ask to be forgotten | Names |
| Who sees farmers? | Roles in the same area. Platform HQ sees none | Every administrator |

## Measured
One machine, 1,000,000 invented farmers, 2,000 wards, one request at a time: every list and search took 1 to 14 ms on the server. Before, a search for a common first name took 2 seconds: now it stops after 300 and asks for more letters. Looking for doubles took about 0.4 seconds with all million farmers in one region; on the page of a farmer it runs after the page is there.

## Found while building
New texts stayed hidden for up to an hour after a release, because the cache did not know the files had changed. Now it does.

## Limits
- It needs a network. Work without network comes in sprint 5.
- Photos pass through the web server. Direct upload to storage comes with the first server that has S3 storage.
- No check against the population register, and no check of who owns a phone number.
- Two records that became one cannot be taken apart on a page.
- Erasing a farmer completely, with the time limits of the law, comes in sprint 21. The history of sign-ins still holds names.
- Lists are CSV, not XLSX.
