# 10. Three yes for a contract, and one narrow door for other computers

**Joining costs the stranger an SMS and us a yes.** The phone is checked before anything is saved. Messages to unknown phones have a limit for one address and for the whole day, because somebody could make us send thousands. Who never becomes a buyer is erased after 90 days.

**A contract is a row with a price, and orders do the work.** Each early morning contracts make normal orders, before the weekly wishes, with the same guard against selling twice. There is no second way to book.

**The limit of a buyer does not count for a contract.** Two people agreed to its price, its amount and its length. That is the stronger yes.

**Facts about a load come from the modules.** `LotFacts` asks each module what it knows: crops about sprays, the market if it was stopped. The page behind the code, the file and the partners get the same facts.

**One key, one buyer.** A partner sees the orders of its own buyer and nothing else. We keep only the print of a key (SHA-256 of 48 random letters), so a stolen database opens no door. Keys are made on a page under Integrations, shown once, and never written to a log.

**An order has a word.** `Idempotency-Key` with the same content gives the same answer for seven days. With another content it is refused. A "no" is not kept, so that the same word can try again.

**Messages are written down with the step.** The message stands in the same transaction as the order, so it is neither lost nor sent for something that did not happen. It can come twice, and has an id for that. The signature is an HMAC of time and content.

**We never knock inside our own house.** The address of a partner must be https on the open internet. We look at every address behind the name, connect to exactly the one we looked at, and follow no redirects.

**Paying has an interface and no service.** A bill is paid only when the service itself says so, never because a browser came back. The example never runs in production.
