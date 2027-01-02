import { Link, router } from '@inertiajs/react';
import { ArrowLeft, Ban, Check, Copy, KeyRound, RotateCcw, Send, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { Office } from '@/layouts/Office';
import { number, shortDay } from '@/lib/nursery';
import { ago } from '@/lib/yes';
import { Button } from '@/ui/Button';
import { Field } from '@/ui/Field';
import { Problem } from '@/ui/MarketParts';
import { Panel } from '@/ui/Panel';
import { Status } from '@/ui/Status';
import type { May, PartnerRow } from './Index';

/** Something that is shown once. */
function Once({ title, text, value }: { title: string; text: string; value: string }) {
	const [copied, setCopied] = useState(false);
	return (
		<div className="mb-7 rounded-3xl bg-maize p-5 text-lg">
			<strong className="block text-2xl">{title}</strong>
			{text}
			<p className="my-3 rounded-2xl bg-white p-4 font-bold break-all">{value}</p>
			<Button
				tone="strong"
				icon={copied ? Check : Copy}
				onClick={() => navigator.clipboard?.writeText(value).then(() => setCopied(true))}
			>
				{copied ? 'Copied' : 'Copy it'}
			</Button>
		</div>
	);
}

export default function Show({
	partner,
	rights,
	steps,
	secret,
	hook,
	days,
	calls,
	sends,
	fresh,
}: {
	partner: PartnerRow & { made: string; keyAt: string };
	rights: May;
	steps: string[];
	secret: string | null;
	hook: { url: string; steps: string[]; fails: number; off: boolean } | null;
	days: { day: string; n: number; bad: number }[];
	calls: {
		id: string;
		method: string;
		path: string;
		status: number;
		ms: number;
		said: string | null;
		created_at: string;
	}[];
	sends: {
		id: string;
		step: string;
		about: string;
		tries: number;
		state: 'done' | 'waits' | 'gone';
		answer: string | null;
		at: string;
	}[];
	fresh: string | null;
}) {
	const [open, setOpen] = useState<'key' | 'hook' | null>(null);
	const [data, setData] = useState({ url: hook?.url ?? '', steps: hook?.steps ?? steps });
	const [errors, setErrors] = useState<Record<string, string>>({});
	const url = `/hq/integrations/partners/${partner.id}`;
	const options = {
		preserveScroll: true,
		onError: setErrors,
		onSuccess: () => {
			setErrors({});
			setOpen(null);
		},
	};
	const top = Math.max(1, ...days.map((one) => one.n));
	const all = days.reduce((sum, one) => sum + one.n, 0);
	const bad = days.reduce((sum, one) => sum + one.bad, 0);
	return (
		<Office
			title={partner.name}
			lead={
				partner.stopped
					? 'This key does not work.'
					: hook?.off
						? 'We cannot reach this computer any more.'
						: all === 0
							? 'This computer did not call yet.'
							: `${number(all)} calls in 14 days, ${number(bad)} with a mistake.`
			}
		>
			<Link
				href="/hq/integrations/partners"
				className="mb-5 inline-flex min-h-11 items-center gap-2 font-semibold underline underline-offset-4"
			>
				<ArrowLeft size={20} aria-hidden="true" />
				Systems of partners
			</Link>
			{fresh && (
				<Once
					title="This is the key. We show it only now."
					text="Give it to the partner in a safe way, and not by email or SMS. Nobody can read it here again."
					value={fresh}
				/>
			)}
			{secret && (
				<Once
					title="This is the word for the signature. We show it only now."
					text="With it, the partner sees that a message really comes from us."
					value={secret}
				/>
			)}
			<Problem text={open ? undefined : errors.work} />
			<div className="grid items-start gap-7 xl:grid-cols-[1fr_340px]">
				<div className="grid min-w-0 gap-9">
					<section aria-labelledby="calls">
						<h2 id="calls" className="mb-4 text-2xl">
							Calls
						</h2>
						<ol className="mb-5 grid grid-cols-14 items-end gap-1 sm:gap-2" aria-label="Calls each day">
							{days.map((one, n) => (
								<li key={one.day} className="min-w-0 text-center text-sm">
									<span className="sr-only">{`${shortDay(one.day)}: ${one.n} calls, ${one.bad} with a mistake`}</span>
									<span
										aria-hidden="true"
										className="flex h-28 flex-col justify-end overflow-hidden rounded-lg bg-mist"
									>
										<span className="bg-tomato" style={{ height: `${(one.bad / top) * 100}%` }} />
										<span className="bg-spinach" style={{ height: `${((one.n - one.bad) / top) * 100}%` }} />
									</span>
									<span aria-hidden="true" className={n % 2 === 1 ? 'invisible' : ''}>
										{one.day.slice(8)}
									</span>
								</li>
							))}
						</ol>
						<ul className="grid gap-1.5" aria-label="Last calls">
							{calls.map((one) => (
								<li
									key={one.id}
									className="flex flex-wrap items-center gap-x-4 gap-y-1 rounded-2xl bg-mist px-4 py-2.5 text-lg"
								>
									<Status kind={one.status < 400 ? 'good' : 'bad'}>{String(one.status)}</Status>
									<span className="min-w-0 flex-1 basis-40 leading-snug break-words">
										<strong>{`${one.method} ${one.path}`}</strong>
										{one.said && <span className="block">{one.said}</span>}
									</span>
									<span className="tabular-nums">{`${one.ms} ms`}</span>
									<span>{ago(one.created_at)}</span>
								</li>
							))}
							{calls.length === 0 && (
								<li className="rounded-3xl bg-mist p-5 text-lg">
									The first call should be /me. It only says who you are.
								</li>
							)}
						</ul>
					</section>
					{hook && (
						<section aria-labelledby="sends">
							<h2 id="sends" className="mb-4 text-2xl">
								What we told them
							</h2>
							<ul className="grid gap-1.5">
								{sends.map((one) => (
									<li
										key={one.id}
										className="flex flex-wrap items-center gap-x-4 gap-y-2 rounded-2xl bg-mist px-4 py-2.5 text-lg"
									>
										<Status kind={one.state === 'done' ? 'good' : one.state === 'waits' ? 'wait' : 'bad'}>
											{one.state === 'done' ? 'Heard' : one.state === 'waits' ? 'Again soon' : 'Not heard'}
										</Status>
										<span className="min-w-0 flex-1 basis-40 leading-snug">
											<strong>{one.step}</strong>
											<span className="block tabular-nums">{one.about}</span>
										</span>
										<span>{`${one.answer ?? 'On its way'}, ${one.tries} ${one.tries === 1 ? 'try' : 'tries'}`}</span>
										{one.state !== 'done' && (
											<Button
												tone="quiet"
												icon={Send}
												aria-label={`Send again: ${one.step}, ${one.about}`}
												onClick={() => router.post(`${url}/sends/${one.id}`, {}, options)}
											>
												Again
											</Button>
										)}
									</li>
								))}
								{sends.length === 0 && (
									<li className="rounded-3xl bg-mist p-5 text-lg">Nothing happened yet.</li>
								)}
							</ul>
						</section>
					)}
				</div>
				<aside aria-label="The key" className="grid gap-4 rounded-[30px] bg-mist p-5 text-lg">
					<p className="leading-snug">
						<strong className="block text-xl">{partner.buyer ?? 'Only looks'}</strong>
						{`Key ends with ${partner.end}, made ${ago(partner.keyAt)} by ${partner.made}. ${partner.minute} calls in a minute.`}
					</p>
					<ul className="grid gap-1.5">
						{partner.may.map((one) => (
							<li key={one} className="flex items-center gap-2 font-semibold">
								<Check size={22} strokeWidth={3} aria-hidden="true" className="flex-none text-spinach" />
								{rights[one]?.name}
							</li>
						))}
					</ul>
					<Button tone="quiet" icon={KeyRound} className="min-h-13" onClick={() => setOpen('key')}>
						New key
					</Button>
					{partner.stopped ? (
						<Button
							icon={RotateCcw}
							className="min-h-13"
							onClick={() => router.post(`${url}/stop`, { stop: false }, options)}
						>
							Open it again
						</Button>
					) : (
						<Button
							tone="danger"
							icon={Ban}
							className="min-h-13"
							onClick={() => router.post(`${url}/stop`, { stop: true }, options)}
						>
							Stop it now
						</Button>
					)}
					{partner.buyer && (
						<div className="grid gap-3 rounded-3xl bg-white p-4">
							<strong className="text-xl">Do we tell them?</strong>
							{hook ? (
								<p className="leading-snug break-words">{hook.url}</p>
							) : (
								<p className="leading-snug">
									When an order moves, we can tell their computer at once. Then it need not ask.
								</p>
							)}
							{hook?.off && <Status kind="bad">Switched off, no answer</Status>}
							<Button
								tone="quiet"
								icon={Send}
								onClick={() => {
									setErrors({});
									setOpen('hook');
								}}
							>
								{hook ? 'Change' : 'Tell them'}
							</Button>
							{hook && (
								<Button
									tone="quiet"
									icon={Trash2}
									onClick={() => router.delete(`${url}/hook`, { ...options })}
								>
									Do not tell them
								</Button>
							)}
						</div>
					)}
				</aside>
			</div>
			{open === 'key' && (
				<Panel title="Make a new key?" onClose={() => setOpen(null)}>
					<p className="mb-5 text-lg">The old key stops at once. Tell the partner first.</p>
					<Button
						large
						tone="danger"
						icon={KeyRound}
						className="w-full"
						onClick={() => router.post(`${url}/key`, {}, options)}
					>
						Make a new key
					</Button>
				</Panel>
			)}
			{open === 'hook' && (
				<Panel title="Where do we tell them?" onClose={() => setOpen(null)}>
					<form
						className="grid gap-5"
						onSubmit={(event) => {
							event.preventDefault();
							router.post(`${url}/hook`, data, options);
						}}
					>
						<Problem text={errors.work ?? errors.steps} />
						<Field
							label="Address of their computer"
							type="url"
							placeholder="https://"
							value={data.url}
							onChange={(event) => setData({ ...data, url: event.target.value })}
							error={errors.url}
						/>
						<fieldset>
							<legend className="mb-2 text-lg font-semibold">When?</legend>
							<div className="grid grid-cols-2 gap-2">
								{steps.map((one) => {
									const on = data.steps.includes(one);
									return (
										<button
											key={one}
											type="button"
											aria-pressed={on}
											onClick={() =>
												setData({
													...data,
													steps: on ? data.steps.filter((it) => it !== one) : [...data.steps, one],
												})
											}
											className={`min-h-13 rounded-xl border-3 px-2 text-lg leading-tight font-semibold first-letter:uppercase ${on ? 'border-spinach bg-spinach-soft' : 'border-line'}`}
										>
											{one}
										</button>
									);
								})}
							</div>
						</fieldset>
						<Button type="submit" large icon={Check}>
							Save
						</Button>
					</form>
				</Panel>
			)}
		</Office>
	);
}
