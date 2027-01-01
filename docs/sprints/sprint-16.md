# Sprint 16: Matching, budgets and accounts

**Goal:** every rand has a place. The bank proves what the platform says, a person sees only what does not explain itself, and the money of farmers never pays for anything else.

| Part | What | State |
|---|---|---|
| Four pots | Farmer money, company income, running costs, and money for others like tax and grants. Each has its own bank account. The database refuses a booking between two pots | Built |
| From one pot to another | A reason, a second person, and the six numbers. Farmer money never goes into another pot | Built. The bank does the transfer, not we |
| The bank | Statements as CSV, OFX or SWIFT MT940. Payments fit by our number, by themselves. For the rest the page shows what it could be, and one touch is enough | Built. Tried with invented files only |
| What is wrong | A farmer paid twice, another amount, a payment that came back, missing days, a file of another account, lines that do not add up | Built |
| Bank fees | If the bank takes a fee from farmer money, the page says how much the company must put back | Built |
| Costs | A photo, a picture, an amount. On the website and in the field app without network. The page says what is left of the budget while somebody still writes | Built |
| Who says yes | Small costs with a photo need nobody. Then the manager of the area, and from R 10 000 on the payment approver. Many small ones on one day are not small | Built. The payment approver can change the limits |
| Budgets | For each area, season and kind, from the nation to the ward, with a line that shows today. A warning at 80 of 100 | Built |
| Income | Written by hand until the market is there, with a bill and a receipt | Built. Not a tax invoice |
| By area | What farmers got and what the work cost, month by month, from the ward to the nation | Built |
| Months | One person says that a month is finished, another one closes it. After that the database refuses every change | Built |
| For the accountant | A file with debit and credit for each booking | Built. A general file, not yet tried in Sage or Xero |

## Choices
| Question | Chosen | Also possible |
|---|---|---|
| A mistake in the book? | A second line the other way round. Nothing is ever changed or erased | Correct it, and nobody can prove anything |
| Something comes after the month is closed? | It stands in the month of today | Open the month again |
| Does the platform guess what a line is? | It shows ideas with the same amount, and a person decides. Only our own number decides by itself | Let it decide, and be wrong quietly |
| The file of the bank? | Read, and erased at once. Only the lines stay | Keep it, with all account numbers |
| The number of our bank account? | Only the last four numbers | All of it |
| One line in the book for each farmer? | One for each ward and list. Each farmer stands in the payments | Millions of lines that nobody reads |

## Measured
One machine, one worker. A statement with 198,000 lines was read and matched with 198,000 payments in 55 seconds. Agreeing to that list and writing its books took 0.5 seconds. With 1.1 million slips, 506,000 costs, 325,000 kept sums and 2,200 budgets each page opened in less than 0.3 seconds.

## Limits
- Banks change their files. The first real file of each bank must be tried, and may need a new word for a column. A PDF cannot be read.
- No link to a bank that brings the lines by itself.
- No tax, no VAT, no wages with their rules, no assets. That stays with the accountant and the accounting program.
- The numbers of the accounts (1000, 2000, ...) are ours. The accountant should say which ones are wanted.
- The app does not read the amount from the photo.
- Income from buyers comes by hand until sprint 18.
