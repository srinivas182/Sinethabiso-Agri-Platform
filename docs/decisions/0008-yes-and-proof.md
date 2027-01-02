# 8. One list for every yes, seats and not names, and a history that proves itself

**One list, many owners.** Each module says what waits and decides by its own rules (`Asks`). The common page only shows and passes on. So it can never do more than the page of the module, and a module that is off is not there.

**Seats.** A right belongs to a seat. A person who stands in sits on the seat of somebody else. "Another person" means another seat: who stands in cannot decide what the absent person asked for, and the two never count as two. Standing in never joins rights that must stay apart. That is checked at each request and not only once.

**The nearest.** Who may decide is found from the areas and the roles, at the moment of looking. Nothing is assigned, so nothing is lost when somebody leaves.

**The chain.** New lines of the history are closed every ten minutes. The sum of a part is `sha256(sum of the part before + sha256(all prints of its lines))`. The print of a line is `sha256` of its values as one JSON list: id, time in milliseconds, actor id, actor, action, subject type, id and name, before, after, reason, address. The seal is an HMAC of number, sum and count with our key. A trigger refuses a new line in a part that is closed, so a line cannot be put in later.

**Why not one chain of single lines?** Then every change in the country would wait for the one before it. Parts let a thousand people work at the same moment.

**The auditor only asks.** The right to audit never goes together with a right to do the work.
