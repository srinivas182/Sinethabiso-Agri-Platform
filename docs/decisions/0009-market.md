# 9. Food is booked in the database, and the programme stands between farmer and buyer

**An offer is a load.** The scale makes a load, and the market listens (`LotMade`). The number of the load is the number of the offer. So the way back to every farm is there without writing anything.

**Booked, not reserved.** `left` goes down in the same transaction that makes the order. Two guards: orders for the same product and grade stand in a queue (`pg_advisory_xact_lock`), and each change is an `UPDATE` that only works when enough is left. And if our program is wrong one day, the rule `market_left` of the table stops it.

**Always in the same order.** Lines are booked sorted by product and grade, so two buyers never wait for each other.

**A pick is the truth.** Each line of an order has picks: so much from this load. The list of the driver, the recall, the origin for the buyer and the place on the slip of the farmer all come from the picks.

**The bill is an income.** It is written by the accounts module at the hand-over, only for what the buyer took. The market holds no money and no second book. When a paid bill gets smaller, the rest goes off the next bill.

**Two sides that never see each other.** A buyer sees wards and the number of farms. A farmer sees the kind of place and the area. The market sees both.

**Apart.** Who sells does not buy. Who buys does not agree to payments. Who audits does not sell.

**The same list for all.** The shop keeps what is there for ten seconds, for every buyer together. The booking itself always looks at the real number.
