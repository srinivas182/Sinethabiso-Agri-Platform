# 4. A service looks at photos of sick plants, and an officer decides

**Decided:** we do not build our own model. A service looks at the photo, behind one small interface (`Modules\PhotoAi\Eyes`). The first is crop.health by Kindwise. Another one is one more class.

**Why a service:** a good model needs hundreds of thousands of photos that experts named. We have none yet.

**Why this one first:** it has a public price, anybody can open an account, it needs no place, and a photo can be erased there. Its list of 23 crops has five of our twelve start crops: tomato, potato, onion, maize and orange. Another service lists ten of the twelve. It asks for the place of each photo and for wide rights to use the photos, and its price is not public. It can be added when those terms fit.

**What leaves the platform:** the photo and nothing else. No name, no phone, no place, no farm. Every photo is drawn again when it arrives, so the hidden place inside is gone. An officer looks first and says that no person is in it. After the answer we erase it at the service, and we try every night until it is gone.

**What comes back:** up to three names with how sure the service is. We do not ask for treatments. There is no field for a spray or a dose, so none can be shown by mistake.

**Who decides:** the officer. The farmer only sees what the officer wrote. We count how often the officers agreed, and show a percentage only after 20 answers.

**The example:** for the demo and the tests there is an example that always says the same. Each page calls it "Example, not real". It throws an error in production.
