# Sprint 6: Training and advice

**Goal:** a farmer who cannot read learns one thing well, and the office knows who still needs to learn it.

| Part | What | State |
|---|---|---|
| 6.1 Lessons | One picture and one sentence on each screen, read aloud, with a spoken video, a video in South African Sign Language, and a recorded voice for every sentence. Every language | Built. 8 lessons in English come with the platform, **as drafts** |
| 6.2 Training days | Plan a day, touch the face of each farmer who came, finish. Also on the phone without network | Built |
| 6.3 Questions and certificate | Picture questions. Two of three right gives a certificate with a code that anybody can check | Built |
| 6.4 Advice and who needs what | One sentence for the right farm, month and area. Farmers who never heard a lesson, by ward | Built. 9 pieces of advice, **as drafts** |

## Choices
| Question | Chosen | Also possible |
|---|---|---|
| Who decides that a lesson is right? | A person who knows farming opens it, and the name is kept. Nothing that we wrote reaches a farmer by itself | Open at once |
| What happens after a wrong answer? | "Look again", until the right one is found. Only the first answer counts | A mark at the end |
| Does a pass end? | No. It stays, also when somebody plays the questions again | Every year again |
| What does a stranger see who checks a certificate? | The lesson and the month. Never the name | The name |
| When does a phone load a video? | When somebody asks, and it shows the size first. Voices come by themselves | All at once, and the data of the month is gone |
| Two people mark the same list? | For each farmer the newest mark counts | The last phone that is online |
| What may a trainer do in the app? | See farmers, give training. Nothing else about a farmer changes | The same as a field officer |
| What happens to a voice when its sentence changes? | It is erased, so that nobody hears other words than are on the screen | It stays |

## Measured
One machine, 1,000,000 invented farmers, 3,000,000 lesson records, 2,000 wards, one request at a time. Who still needs a lesson took 8 seconds for a nation at first. Now each ward keeps its number, counted in the background: every page took 1 to 18 ms on the server. Counting one ward takes about 60 ms, all wards about two minutes, every night and after each change.

## Found while building
- Two quick touches on a face both said "came", because the screen was a moment late. Now the phone decides from what it has saved.
- A finished training day was away from the screen until the next news came from the server. Now it stays.

## Limits
- **The lessons and the advice are written by us and not checked by an expert in farming.** They stay drafts until somebody does.
- No real video, sign language or recorded voice is there yet. The pages to add them work.
- The 19 new farmer texts in isiZulu are a draft, like the others.
- Videos up to 18 MB, as MP4 or WebM. They are not made smaller by us.
- A farmer learns on the website with network. Without network the lessons are on the phone of the trainer or the officer.
- Advice depends on the month and the area, not yet on the weather.
- Nobody signs for being there. The name of the person who marked the list is kept.
