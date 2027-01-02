# Sprint 19: Buyers and outside systems

**Goal:** somebody from the street can buy the next day, a school can count on food for months, and the computer of a supermarket orders by itself.

| Part | What | State |
|---|---|---|
| The market from the street | `/market` shows what there is now and what still grows. No sign-in, and no name of a farmer | Built |
| Join | Few questions, then six numbers by SMS. The market says yes, and a second person agrees to the first limit | Built. No real SMS went out yet |
| More people, more doors | Who leads the shop lets others order, and writes down more addresses | Built |
| Contracts | The buyer says what, the market writes a price, a second person agrees, and then the buyer says yes. It comes each week at that price | Built |
| Does enough grow? | Week by week: what grows, and what is promised. A warning comes before it is too late | Built |
| Who brings how much | Each region gets its part when the contract starts | Built |
| For charities | Food that nobody buys goes to a charity that a person looked up, with a car and a signature | Built |
| The code on a crate | Sprays, waiting days, ward and farms. When food was stopped, the page is red | Built |
| File for food safety | Every load in every order of three months, for a spreadsheet | Built |
| Lists | Take the list of food, write how much, and give it back to the shop | Built |
| Systems of partners | A key for each system, with its own rights and limit, and a line for each call | Built |
| We tell them | Signed messages when an order moves, again for three days when nobody answers | Built. Tried with an invented answer only |
| Guide for programmers | Each call in words, to try with the own key, and as OpenAPI | Built |
| Paying at once | A place for a licensed service, with an example that moves no money | Prepared |
| What others pay | A person writes down the price, the place and the day | Built, by hand |

## Choices
| Question | Chosen | Also possible |
|---|---|---|
| May everybody see the prices? | Yes, from what price it starts | Only after signing in, and then fewer shops come |
| Who may order at once? | Nobody. First a yes, then a small limit | Everybody, and then bills stay open |
| Too little for a contract? | Everybody gets a fair part, and contracts come before weekly wishes | The first one gets everything |
| Does a contract have a fine? | No. That is for a lawyer and the customer | A fine for the buyer or the programme |
| The price of a contract? | It does not move | It follows the market |
| A partner sends an order again? | The same answer, and no second order | Two orders |
| Prices of other markets by themselves? | No. We found no free source with a clear licence for it | Reading the web pages of others, which we do not do |

## Measured
One machine. With 60,000 loads for sale, 20,000 buyers, 20,000 contracts, 5,000 partners, 3 million calls and 1 million messages in the list: the page `/market` took 0.13 seconds, and 0.25 seconds when nothing was kept ready. A partner got the list of food in 4 milliseconds and booked in 0.04 seconds. The page with all contracts took 0.5 seconds. Making the orders of 2,857 contracts took 94 seconds, early in the morning.

## Limits
- No real payment, and no real partner yet.
- What comes is known only for what is planted already. So a contract for half a year shows empty weeks at the end.
- What grows is not split by grade before it is weighed.
- The register of charities is looked up by a person, and not by the program.
- No thermometer is connected. The file says "not measured".
- Weather comes with the key for OpenWeather. It is not used for contracts yet.
- The words of a contract are not a legal text. A lawyer must write it.
- The part of each region is a plan. Nobody is punished for it, and wards do not get a message about it yet.
