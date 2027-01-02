import { Head } from '@inertiajs/react';
import { Check, Copy, Download, KeyRound, Play } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/ui/Button';
import { Field } from '@/ui/Field';
import { Logo } from '@/ui/Logo';

interface Call {
	method: 'GET' | 'POST';
	path: string;
	title: string;
	text: string;
	may: string;
	ask: object | null;
	answer: object;
}
const box =
	'rounded-2xl bg-deep p-4 pr-16 text-base break-words whitespace-pre-wrap [overflow-wrap:anywhere] leading-relaxed text-white';

function Code({ text, name }: { text: string; name: string }) {
	const [copied, setCopied] = useState(false);
	return (
		<figure className="relative min-w-0" aria-label={name}>
			<pre className={box}>
				<code className="font-mono">{text}</code>
			</pre>
			<button
				type="button"
				aria-label={`Copy: ${name}`}
				onClick={() => navigator.clipboard?.writeText(text).then(() => setCopied(true))}
				className="absolute top-2 right-2 grid size-11 place-items-center rounded-xl bg-white text-soil"
			>
				{copied ? <Check size={20} aria-hidden="true" /> : <Copy size={20} aria-hidden="true" />}
			</button>
		</figure>
	);
}

/** For who writes the other program. Everything can be tried here, with the own key, which stays in this page. */
export default function Guide({ base, calls }: { base: string; calls: Call[] }) {
	const [key, setKey] = useState('');
	const [said, setSaid] = useState<Record<string, { status: number; text: string }>>({});
	const [busy, setBusy] = useState('');
	const id = (one: Call) => `${one.method} ${one.path}`;
	const tryIt = async (one: Call) => {
		setBusy(id(one));
		try {
			const answer = await fetch(base + one.path, {
				headers: { Authorization: `Bearer ${key.trim()}`, Accept: 'application/json' },
				credentials: 'omit',
			});
			const text = JSON.stringify(await answer.json(), null, 2);
			setSaid({ ...said, [id(one)]: { status: answer.status, text: text.slice(0, 6000) } });
		} catch {
			setSaid({ ...said, [id(one)]: { status: 0, text: 'There is no network. Try again.' } });
		}
		setBusy('');
	};
	const curl = (one: Call) =>
		[
			`curl ${one.method === 'POST' ? '-X POST ' : ''}${base}${one.path}`,
			'  -H "Authorization: Bearer YOUR_KEY"',
			one.ask && '  -H "Content-Type: application/json"',
			one.ask && '  -H "Idempotency-Key: PO-1001-first"',
			one.ask && `  -d '${JSON.stringify(one.ask)}'`,
		]
			.filter(Boolean)
			.join(' \\\n');
	return (
		<div className="min-h-dvh bg-white">
			<Head title="Connect your system" />
			<header className="bg-water text-white">
				<div className="mx-auto max-w-5xl px-4 py-6 sm:px-6">
					<Logo look="white" size={26} />
					<h1 className="mt-7 max-w-3xl text-[40px] leading-[1.02] sm:text-[60px]">
						Your system orders. Ours brings the food.
					</h1>
					<p className="mt-4 max-w-2xl text-xl leading-snug">
						Read what is there, order, and hear when the car comes. Eight calls, one key.
					</p>
				</div>
			</header>
			<main className="mx-auto max-w-5xl px-4 py-10 sm:px-6">
				<section aria-labelledby="start" className="grid gap-6 rounded-[32px] bg-mist p-6 lg:grid-cols-2">
					<div className="text-lg leading-snug">
						<h2 id="start" className="mb-3 text-[28px]">
							Start here
						</h2>
						<ol className="grid list-decimal gap-2 pl-6">
							<li>Ask the market for a key. It is shown once, so keep it safe on your server.</li>
							<li>Send it with each call, as Authorization: Bearer and the key.</li>
							<li>Call /me. When it says your name, everything works.</li>
						</ol>
						<p className="mt-4">
							Money is in cents, days are like 2027-03-06. When something is wrong, the answer has a message
							in plain words.
						</p>
						<a
							href="/partners/openapi.json"
							className="mt-4 inline-flex min-h-12 items-center gap-2 font-semibold underline underline-offset-4"
						>
							<Download size={22} aria-hidden="true" />
							The same for programs, as OpenAPI
						</a>
					</div>
					<div className="rounded-3xl bg-white p-5">
						<Field
							label="Your key, to try it here"
							secret
							autoComplete="off"
							spellCheck={false}
							value={key}
							onChange={(event) => setKey(event.target.value)}
							help="It stays in this page and is gone when you close it. Only looking can be tried, so nothing is ordered by mistake."
						/>
						<p className="mt-4 flex gap-2 text-lg">
							<KeyRound size={22} aria-hidden="true" className="mt-0.5 flex-none" />
							Never put a key into an app or a page that others can open.
						</p>
					</div>
				</section>
				<ul className="mt-10 grid gap-12" aria-label="Calls">
					{calls.map((one) => {
						const answer = said[id(one)];
						const can = one.method === 'GET' && !one.path.includes('{');
						return (
							<li key={id(one)} className="grid min-w-0 gap-5 lg:grid-cols-[1fr_1.25fr]">
								<div className="min-w-0 text-lg leading-snug">
									<h2 className="text-[28px]">{one.title}</h2>
									<p className="my-2 font-mono text-base font-bold break-all">
										<span
											className={`mr-2 rounded-lg px-2 py-1 ${one.method === 'GET' ? 'bg-spinach-soft' : 'bg-maize'}`}
										>
											{one.method}
										</span>
										{one.path}
									</p>
									<p>{one.text}</p>
									{one.may && <p className="mt-2">{`The key needs the right "${one.may}".`}</p>}
									{can && (
										<Button
											large
											icon={Play}
											className="mt-4"
											busy={busy === id(one)}
											disabled={key.trim() === ''}
											aria-label={`Try ${one.path}`}
											onClick={() => void tryIt(one)}
										>
											Try it
										</Button>
									)}
								</div>
								<div className="grid min-w-0 content-start gap-3">
									<Code name={`Ask ${one.path}`} text={curl(one)} />
									<Code
										name={`Answer of ${one.path}`}
										text={answer ? `${answer.status}\n${answer.text}` : JSON.stringify(one.answer, null, 2)}
									/>
								</div>
							</li>
						);
					})}
				</ul>
				<section
					aria-labelledby="hear"
					className="mt-14 grid gap-5 rounded-[32px] bg-spinach-soft p-6 lg:grid-cols-2"
				>
					<div className="text-lg leading-snug">
						<h2 id="hear" className="mb-3 text-[28px]">
							We tell you
						</h2>
						<p>
							Give us an address, and we send a message when an order is booked, on the way, delivered,
							cancelled, or when food was stopped because it is not safe. Answer with 200 within ten seconds.
							When you do not, we come again after 1, 5 and 30 minutes, 2 and 12 hours, and twice after a day.
						</p>
						<p className="mt-3">
							The same message can come two times. Look at its id. Check the signature before you believe it,
							and refuse what is older than five minutes.
						</p>
					</div>
					<Code
						name="Check a signature"
						text={[
							'// Node',
							"const mine = crypto.createHmac('sha256', SECRET)",
							"  .update(req.headers['tshala-time'] + '.' + rawBody)",
							"  .digest('hex');",
							'const real = crypto.timingSafeEqual(',
							"  Buffer.from(mine), Buffer.from(req.headers['tshala-signature']));",
						].join('\n')}
					/>
				</section>
			</main>
		</div>
	);
}
