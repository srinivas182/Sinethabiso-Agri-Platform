# Sprint 5: The field app

**Goal:** a field officer works a whole day without network, and nothing is lost.

| Part | What | State |
|---|---|---|
| 5.1 The app | Phone number once, then 4 numbers. Home, farmers, a farmer, the menu. Android, iPhone and a browser preview from one code | Built |
| 5.2 Without network | Farmers of the officer's own wards on the phone: search, add, change, ask the questions, photo, place | Built |
| 5.3 Sending | Goes by itself when there is network. Each piece of work has its own id, so it arrives once, however often it is sent | Built |
| 5.4 Two people, one farmer | Different answers are joined. The same answer changed twice: both are shown and a person decides | Built |
| 5.5 A lost phone | One button in the office. At the next contact everything on the phone is erased | Built |

## Choices
| Question | Chosen | Also possible |
|---|---|---|
| Is the data on the phone locked? | Always, with a key made on the phone. If the phone cannot lock it, the app does not start | A setting that somebody forgets |
| Who wins when two people changed the same thing? | The person in the field sees both and chooses | The last one wins, silently |
| What does a phone get? | Only the wards of its person, without ID numbers: only the last three digits | Everything |
| What happens after five wrong tries? | A new sign-in with the phone number. The work stays | Erase everything |
| Another person signs in on the phone? | The work of the first person is erased, after a clear warning | Mixed work |
| How is "no" shown in the questions? | As big as "yes" | Smaller, and then people press yes |

## How it is tried
- The rules of the phone run against a real SQLite: a cut connection, the same work sent twice, two people, a refused ID number.
- A whole day runs in a browser at 320 px and on a tablet against the real server: sign in, network gone, add a farmer with a photo, close and open the app, the office changes the same farmer, network back, decide, and erase the lost phone.
- The real Android app is built on every change and opened on an emulator. It checks that the database file cannot be read.

## Found while building
A farmer number without any digit, typed without dashes, was treated as a name and not found. That is about one number in eleven. Repaired on the website and in the app.

## Limits
- The Android file for trying is 73 MB, because it holds the parts for three kinds of phones. A store sends each phone only its own part.
- **Not yet tried on a real phone in a real field.** That is part of the pilot, and should happen earlier when phones are there.
- The Android file is signed with a test key. A key of the company and a store account are needed before people install it.
- A phone that is switched off or never finds network again is not erased. Its data stays locked.
- A message "Sent" means the server has it. Photos go after the text, one by one.
- The app does not send while it is closed. It sends when it is open.
- Reading aloud needs a voice for the language on the phone. Recorded voices come in sprint 20.
- Photos kept for sending are in the locked database, and are erased after they arrive.
