# Sprint 3: Sign-in, roles and areas

**Goal:** everybody gets in easily, and sees and does only what their work needs.

| Part | What | State |
|---|---|---|
| 3.1 Sign-in | Phone number and six numbers by SMS, or email and password. A family can share one phone | Built. **No SMS was sent yet: it needs a BulkSMS key** |
| 3.2 Second step | Numbers from an app for roles with money, people or rules, with spare codes | Built |
| 3.3 24 roles | Ready to use, in plain words. A customer can change what a role may do | Built |
| 3.4 Areas and people | Nation, province, region, ward. Paste a whole list. Add a person in three questions | Built |
| Extra | Block at once, sign out everywhere, last day of a role, history of each person | Built |

## Choices
| Question | Chosen | Also possible |
|---|---|---|
| Is a phone number enough? | For a farmer and field staff, yes. Not for money, people or rules: a SIM can be stolen | SMS for everybody |
| Is a phone number unique? | No. Families share a phone, so we ask "Who are you?" | One number, one person: then half a family stays out |
| What does a stranger learn from the sign-in? | Nothing. An unknown number gets the same answer, and costs no SMS | "This number is unknown" |
| How are rights given? | Role and area together. A right in a region counts in every ward of it | Hundreds of single rights |
| Who gives roles? | A manager, only below the own level. Roles with money or rules only from a person for the whole nation. Nobody changes their own | Every administrator everything |
| Which rights never go together? | Prepare and approve payments; weigh and approve; grow and release seedlings. An auditor has no other role | Trust |
| Can an area be erased? | No. It is closed, and its history stays | Erase |

## Measured
On one machine with 1,000,000 invented people and 2,000 wards, the people list took 1 to 73 ms on the server. Before, two of the lists took about a second: now `users.is_staff` and its own index keep farmers out of the office lists.
This is the time of one request. It is not a load test with many people at the same time; that is sprint 23.

## Limits
- SMS only through BulkSMS. WhatsApp and a spoken code come in sprint 12.
- No check whether a SIM was swapped lately. That needs a contract with a provider.
- Passkeys come later, for people with a phone that can do it.
- An area cannot be moved to another parent yet.
- A sensitive role is given by one person. A second person who agrees comes in sprint 17.
- Texts for the sign-in exist in English, and as a draft in isiZulu.
