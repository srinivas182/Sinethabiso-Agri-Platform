# The demo: ten steps, one farmer

The customer asked to see one journey, from one farmer to the Group CEO. The test `apps/web/e2e/journey.spec.ts` walks it on a computer, a tablet and a small phone at each change.

Start with fresh data: `php artisan migrate:fresh && php artisan tshala:demo`. This never runs in production. Sign in with the key of a role, like `field-officer@example.com`, `ward-manager@example.com` or `group-ceo@example.com`. The password stands in `MakeDemo.php`. All people in it are invented.

| Step | Who | Show | Say |
|---|---|---|---|
| 1. Register a farmer | Field officer | Farmers, Add a farmer. Best on a phone, in the field app, with the network switched off | It works without network and arrives later |
| 2. Give her a ward | Field officer | The ward stands under the number. A manager of many wards chooses it | Everything after this counts for that ward by itself |
| 3. Household and training | Field officer, trainer | Who lives there, the four questions, a training day and who came | Each yes and no is kept, with the words |
| 4. Seedlings and planting | Field officer, ward manager, nursery manager, driver | The wish at the farm, Ask the nursery, Share out, Cars, the driver's phone with the network off, then Planted today | Who asked for little gets all, the others get the same. Every plant has a batch, a hand-over and a field |
| 5. Harvest and delivery | Weighing clerk, quality checker | Weigh, turn the screen, the farmer says yes, the slip | The checker never sees whose food it is |
| 6. The ward reports | Ward manager | My area today, then Reports, Send the week | Nobody types a number again |
| 7. The region receives | Regional manager | Reports: who sent, who did not, what they need | A missing report calls by itself |
| 8. The province compares | Provincial manager | My area today | Parts of a hundred, so a large region does not always win |
| 9. The nation | National executive | The plan, what came and what still comes | The same numbers, added up, no second list |
| 10. Down to one farm | Group CEO | South Africa, province, region, ward, Farms, one number | The name opens with a reason, and that is written down |

After that, if there is time: Alerts, Write a message, Photo AI, and the change history, where the whole journey stands with names and times.

## The nursery, in five minutes

| Who | Show | Say |
|---|---|---|
| Nursery manager | Plan | The wards say what they need. The page counts back to the day of sowing, and how much seed it takes |
| Nursery worker, in the field app with the network off | Jobs of the day, water, sow | Nobody hands out work in the morning. The jobs come from the plants |
| Seedling quality officer | Check plants, five looks | Who worked on the plants can never let them leave |
| Anybody with a phone | The code on a label | Checked or not, and until when to plant. No name |
| Driver, `082 000 0010` in the field app | Your car: fill it, drive, hand over with the card, a signature or a name | It works in a valley without network |
| Nursery manager | A batch, Where did they go? Then Seed, This seed is bad | Every farmer who got such plants hears it, and the officer goes there first |
| Group CEO | Seedlings | Which region has too few, and which one can help in the same week |

## The money, in five minutes

People with money need six numbers from an app. Put the secret that stands in `MakeDemo.php` into an authenticator app once. Each number works one time.

| Who | Show | Say |
|---|---|---|
| Weighing clerk | Weigh, then turn the screen | The farmer sees what it is worth in each grade before she says yes |
| Farmer | My money: three pictures, one payment, each slip | Who cannot read sees how far the money is |
| Finance manager, `finance-1@example.com` | Payments, Prices, By area | Every rand comes from a slip. A slip cannot be paid twice |
| Payment approver, `approver-1@example.com` | The list of today, Agree, the six numbers | Nobody can prepare and agree. If somebody changes the list in between, nothing goes out |
| Farmer | My money again | It is green now |
| Ward manager | Bank details | The account came back once. A second person looks, and the farmer can stop a change with one touch |

## The accounts, in five minutes

| Who | Show | Say |
|---|---|---|
| Field officer, `082 000 0045` in the field app with the network off | Costs: the photo, a picture, the amount | The receipt is safe before the paper is lost |
| Ward manager | Costs, then Budgets | The photo, the amount and what is left of the budget stand on one card |
| Finance manager, `finance-1@example.com` | Accounts: the four pots. Then Bank, Running costs, touch a green line | Farmer money never pays for diesel, and the bank explains itself |
| The same | Bank, Farmer money, Bank fee | The bank took a fee from farmers. The page says what must be put back |
| Payment approver, `approver-1@example.com` | Move money, Months | Two people, and a closed month never changes |
| Group CEO | Accounts, By area | For each 100 rand that farmers got, what did the work cost? |

## Yes and audit, in five minutes

| Who | Show | Say |
|---|---|---|
| Ward manager | Waits for you: the photo, the budget, yes or no | Everything that needs you is on one page, and nothing else |
| Manager of Ward 44, `082 000 0046` in the field app | Look at the photo, network off, Yes | It works in the field. Without the photo there is no yes |
| Provincial manager | Away: choose a person and two days | The work goes on during a wedding, and this person can do nothing else |
| Payment approver, `approver-1@example.com` and then `approver-2@example.com` | Rules, then the water pump: two yes | The more money, the more eyes |
| Internal auditor | Audit, Money in Region 7, touch a payment | From the scale to the bank, with every name |
| The same | Not usual | A question, and never a blame |
| The same | History: the number | Write it on paper. In a year we can prove that nobody changed a letter |

## The market, in five minutes

| Who | Show | Say |
|---|---|---|
| Buyer, `buyer@example.com` | The shop: plus, plus, Order now. Then Each week | Whoever can use a shop on a phone can use this. A kilo is never sold twice |
| Market manager | Market: what must go tomorrow, Cheaper. Then Orders, press two, a car | Nothing rots because nobody looked |
| Driver, `082 000 0048` in the field app with the network off | Food for buyers: fetch it, press minus for what is not good, sign | The buyer pays only for what stays |
| Buyer | The order: the four pictures, where it comes from, Something is not good | From which ward and how many farms, and never a name |
| Market manager | A load, It is not safe | One touch, and everybody who has it knows it |
| Group CEO | Sales | Of each rand, this much is for the farmer |

## Buyers and other systems, in five minutes

| Who | Show | Say |
|---|---|---|
| Anybody | `/market`, then Buy here. The six numbers stand on the page in the demo | From the street to the shop in two minutes |
| Market manager, `market-manager@example.com` | Waits for you: a new buyer. Then Contracts, Ubuntu Foods | The bar is what grows, the line is what we promised |
| Buyer, `buyer@example.com` | Each week, Contracts: Yes. Then an order, Pay now | The price never moves, and the page says that it is an example |
| Anybody | The code on a crate | Which sprays, and if the waiting days were kept. Never a name |
| Owner | Integrations, Systems of partners. Then `/partners` | The program of a supermarket orders, and the same order never comes twice |

## The helper, in five minutes

Use Chrome or an Android phone, and try the microphone once before.

| Who | Show | Say |
|---|---|---|
| Farmer, `farmer@example.com` | Ask: press, say "My birds pant in the sun" | She speaks and hears. The sentence is from a lesson, and the name of who checked it stands below |
| The same | When do I get my money? | Her own money, read at this moment. No outside service hears it |
| The same | "Which medicine for a sick hen?" Then "My child drank the spray" | It never guesses. A person answers, and for danger the number to call is there at once |
| Field officer | Questions: answer, then Good for everybody | What one farmer asks, all farmers can hear, after an expert read it |
| Field officer, `082 000 0049` in the field app with the network off | Ask: "How do I keep eggs clean?" | The phone answers by itself |
| Regional manager | Ask: How many farmers are in Ward 12? | Plain words, one number, and only of the own area |
| Internal auditor | The AI helper | Every question with what was said, and what it costs |

## Trust, in five minutes

| Who | Show | Say |
|---|---|---|
| Farmer, `farmer@example.com` | My data: open two pictures, Take it along, then Forget me and No, I stay | Everything we know, at once, in plain words |
| Field officer, `082 000 0090` in the field app with the network off | A farmer, Privacy, Something is wrong | Also a farmer without a phone can ask |
| Privacy officer, `privacy-officer@example.com` | Privacy: the days that are left. Then a farmer who wants to be forgotten, and Leaks | The law has a clock, and so do we |
| Anybody | `/help`, and Please call me | Pictures first, then a person |
| Support agent, `support-agent@example.com` | Find `082 000 0102`, the year is 1968, and the yes | A helper sees why it does not work, and never money |
| Funder, `funder@example.com` | The results, then Print | Numbers for the board, and never a name |
| Owner | Start: one question on a page, and what is still missing | This is how the next customer begins |

## Many customers, in five minutes

This is for our own team, and not for a customer. It is a second installation: make a database `tshala_hq`, and start the program with `DB_DATABASE=tshala_hq` and `CACHE_PREFIX=hq-` on another port. Then `php artisan migrate && php artisan tshala:hq demo`.

| Who | Show | Say |
|---|---|---|
| Owner of HQ | Customers: three need us. Limpopo Fruit Programme | We see that a backup is old, and no farmer |
| The same | New customer: a name, an address, and the line to paste | Minutes, and not weeks |
| The same | Releases: test, a few, all | Nothing goes to everybody before others tried it |
| Owner of a customer, `asha@example.com` in the first installation | Updates and backups: the practice, then Wait a week | Our backup was opened three days ago. And the customer chooses the hour |

## Is it safe and does it hold, in three minutes

| Who | Show | Say |
|---|---|---|
| Owner, `asha@example.com` | Health: ten lights, slow places, faults | We hear about a problem before a farmer calls |
| The same | A bad day, then Print | Six bad days, and the first step of each. It hangs on the wall, because on a bad day no page opens |
| Anybody | Sign in on a second browser, then the change history | The owner of an account hears about a new place |

## The pilot, in three minutes

| Who | Show | Say |
|---|---|---|
| Owner, `asha@example.com` | Start: what is still missing | We do not hide what is not ready |
| National executive, `national-executive@example.com` | Pilot: five numbers, what people say was hard, the start list | This is an example with invented numbers. In yours they come from the work |
| Farmer, `farmer@example.com` | How was this week? A face, a picture, Send | Two touches, without a name |
| The executive again | Repair first, and why | The numbers advise, and a person decides |
| Anybody | My guide, then Print | One sheet for each person |

## What we say before they ask
- No money moves in the demo. The service or the bank that pays is the choice of the customer.
- The files of the bank in the demo are invented. We try a real one of each bank before the start.
- Not built yet: paying with a real service, WhatsApp, MoyaApp, weather.
- The AI behind the helper is an example in the demo. It knows a few questions by heart. The rules about danger and medicine are real.
- SMS, email and photo AI are examples in the demo, and each page says so.
- Growing times, lessons and advice are drafts until an expert checks them. isiZulu is a draft until a person who speaks it checks it.
- Load was measured on one small computer with a million invented farmers. 100,000 people at one time is worked out and not tried. No real farmer used it yet.
- We tested the safety ourselves. Nobody from outside did it yet, and that must come before real farmers.
- The demo answers from one computer. The real one needs a server, a domain and the accounts of the customer.
