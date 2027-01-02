# Brief for a safety test from outside

**What:** a web platform with a field app for Android. About 24 roles, from farmer to group CEO. Money lists, prices, personal data of farmers.

**Where:** a test installation with invented people, made for the test. Never the one of a customer.

**What matters most**
1. Somebody of one ward reads or changes things of another ward.
2. Somebody agrees to a payment that the same person prepared, or changes an amount or an account afterwards.
3. A farmer, buyer, driver or funder gets more than the own things. Shared links and codes on crates.
4. Sign-in by phone: guessing the six numbers, taking over a phone number, the second step, sessions.
5. The phone: what lies on a stolen phone, and what it can still do.
6. Platform HQ: can somebody who owns it bring a program onto the server of a customer without a signature?
7. Files: photos, lists of farmers, bank files.
8. The helper: can a question make it tell something about somebody else?

**How:** with accounts for each role and with this source. By hand, not only with a scanner. Following the OWASP testing guide and ASVS 5.0 level 2.

**We want back:** each finding with how to do it again, how bad it is and how to repair it, and a second look after the repair. Findings never go into the public repository.

**Not part of it:** the services behind SMS, email and payments, and stopping the server with many requests.
