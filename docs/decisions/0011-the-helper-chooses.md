# 11. The helper chooses, and never writes

**No farmer reads a word that a machine wrote.** The service gets our checked sentences with a number before each, and answers with numbers in a fixed shape. We take only numbers that exist. A tricked or confused service can at worst choose a true sentence that does not fit. It cannot invent a dose.

This also keeps recordings useful: a sentence that a person recorded can be played, and a sentence in isiZulu is the one that a person checked.

**Our own rules come first.** A question with one of our words for danger, medicine, sickness, loans or promises never reaches the service. A word that we do not have can slip through, and then the service has the same rule. Neither do questions about the own farm: we know from our own words what is meant, and read it from our own data. When the service itself says "this is about money", we show the same page, and the amount never leaves.

**What leaves the house.** The words of the question, without long numbers, mail addresses, the names of the person who asks, and words with a big letter in the middle of a sentence that no lesson knows. No id, no ward, no farm. The sentences are public. A name in small letters can slip through, and the page for the office says so.

**The same rules twice.** `Finder.php` and `helper.ts` find sentences by words, so that a phone without network answers too. `content/book.json` holds the words, and `content/cases.json` holds questions with the right result. Both programs must pass all of them.

**Rather silent than wrong.** A sentence must hold most of what was asked, a word that we never saw counts against it, and a lesson about fish answers only who names fish. Then a person answers.

**It works when the service does not.** The queue asks, never the web server. After 20 seconds, or when the service is broken, tired, switched off or over its limit, our own words answer. The same question of another farmer is taken from the cache for a week.

**The office gets fixed numbers.** Each module registers numbers with a right. Words or the service choose the key, we find the area among those the person may see, and no text ever becomes a query.

**The log.** Each question is kept for a year with what was said, in monthly parts that are dropped as a whole. Own facts are not in it, only that they were shown. The change history says that somebody answered, without the words of the farmer, because it is kept for ever.

**No recording.** Speech becomes words in the phone or the browser. We ask once before the microphone opens, and say that the company of the speech service may hear it.

**Claude Haiku 5.5**, because the task is small, the shape of the answer can be forced, and it costs little: about 0.02 US cents for a question with the sentences of today, by the price list of January 2027. Behind the interface `Brain` another service can stand. The example never runs in production.
