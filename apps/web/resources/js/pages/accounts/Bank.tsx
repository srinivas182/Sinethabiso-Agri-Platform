import { Link, router } from '@inertiajs/react';
import { Check, FileUp, Plus, RotateCcw, TriangleAlert } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Office } from '@/layouts/Office';
import { incomeKinds, type PotKey, pots } from '@/lib/accounts';
import { rand } from '@/lib/money';
import { number, shortDay } from '@/lib/nursery';
import { AccountsTabs } from '@/ui/AccountsTabs';
import { Button } from '@/ui/Button';
import { ChoosePicture, selectLook } from '@/ui/Choose';
import { Field } from '@/ui/Field';
import { Pages } from '@/ui/Pages';
import { Panel } from '@/ui/Panel';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';

interface Line {
	id: string;
	day: string;
	cents: number;
	text: string;
	why: 'amount' | 'twice' | 'none' | null;
	note: string | null;
	about: string | null;
	by: string | null;
	ideas: { about: string; id: string; title: string; text: string }[];
}
interface File {
	id: string;
	name: string;
	state: 'reading' | 'done' | 'failed';
	message: string | null;
	from: string | null;
	to: string | null;
	lines: number;
	new: number;
	fitted: number;
	gap: boolean;
	by: string;
	day: string;
}
const whys = {
	twice: 'This farmer was paid before. Call the bank today.',
	amount: 'Our number is right, but the amount is another one.',
	none: 'It has a number of ours that we do not know.',
};
const abouts: Record<string, string> = {
	payment: 'Payment of a farmer',
	run: 'A payment list',
	cost: 'A cost',
	income: 'Income',
	move: 'Between two pots',
	fee: 'Bank fee',
	putback: 'Fee put back',
};

/** The bank is the proof. A person sees only the lines that do not explain themselves. */
export default function Bank({
	accounts,
	account,
	free,
	show,
	lines,
	next,
	before,
	putback,
	files,
	can,
}: {
	accounts: {
		id: string;
		name: string;
		pot: PotKey;
		last: string;
		balance: number | null;
		on: string | null;
		open: number;
	}[];
	account: string | null;
	free: PotKey[];
	show: 'open' | 'done';
	lines: Line[];
	next: string | null;
	before: string | null;
	putback: number;
	files: File[];
	can: { manage: boolean };
}) {
	const [form, setForm] = useState<{ name: string; pot: string; number: string } | null>(null);
	const [income, setIncome] = useState<{ line: Line; kind: string; who: string; what: string } | null>(null);
	const [note, setNote] = useState<{ line: Line; text: string } | null>(null);
	const [errors, setErrors] = useState<Record<string, string>>({});
	const file = useRef<HTMLInputElement>(null);
	const now = accounts.find((one) => one.id === account);
	const reading = files.some((one) => one.state === 'reading');
	useEffect(() => {
		if (!reading) return;
		const again = setInterval(() => router.reload(), 1500);
		return () => clearInterval(again);
	}, [reading]);
	const close = () => {
		setForm(null);
		setIncome(null);
		setNote(null);
		setErrors({});
	};
	const options = { preserveScroll: true, onError: setErrors, onSuccess: close };
	const say = (line: Line, what: string, data: Record<string, string> = {}) =>
		router.post(`/hq/accounts/lines/${line.id}/${what}`, data, options);
	const at = `/hq/accounts/bank?account=${account}`;
	const newest = files[0];
	return (
		<Office
			title="Bank"
			lead={
				!now
					? 'Each pot has its own bank account. Write down the first one.'
					: show === 'done'
						? 'These lines are explained.'
						: now.open === 0
							? now.balance === null
								? 'Bring a statement from the page of the bank.'
								: 'Every line is explained.'
							: `${number(now.open)} ${now.open === 1 ? 'line needs' : 'lines need'} you. Everything else fits by its number.`
			}
		>
			<AccountsTabs at="bank" />
			<div className="mb-6 flex flex-wrap gap-3">
				{accounts.map((one) => (
					<Link
						key={one.id}
						href={`/hq/accounts/bank?account=${one.id}`}
						aria-current={one.id === account ? 'page' : undefined}
						className={`flex min-h-20 flex-1 basis-60 items-center gap-3 rounded-3xl border-3 p-3 ${pots[one.pot].soft} ${one.id === account ? 'border-soil' : 'border-transparent'}`}
					>
						<Picture name={pots[one.pot].picture} size={46} />
						<span className="min-w-0 flex-1 text-lg leading-tight">
							<strong className="block">{pots[one.pot].name}</strong>
							{`${one.name}, ends with ${one.last}`}
						</span>
						{one.open > 0 && (
							<span className="grid min-h-9 min-w-9 place-items-center rounded-full bg-soil px-2 font-bold text-white">
								{number(one.open)}
								<span className="sr-only"> open</span>
							</span>
						)}
					</Link>
				))}
				{can.manage && free.length > 0 && (
					<button
						type="button"
						onClick={() => setForm({ name: '', pot: free[0] ?? '', number: '' })}
						className="flex min-h-20 flex-1 basis-60 items-center justify-center gap-2 rounded-3xl border-3 border-dashed border-soil-soft text-lg font-semibold"
					>
						<Plus size={24} aria-hidden="true" />
						Add a bank account
					</button>
				)}
			</div>
			{errors.work && !income && !note && (
				<p role="alert" className="mb-5 rounded-2xl bg-tomato-soft p-4 text-lg font-semibold">
					{errors.work}
				</p>
			)}
			{now && can.manage && (
				<div className="mb-7 flex flex-wrap items-center gap-4 rounded-[28px] bg-mist p-5">
					<input
						ref={file}
						type="file"
						accept=".csv,.ofx,.txt,.sta,.940,.mt940,.qfx"
						className="sr-only"
						aria-label="Statement of the bank"
						onChange={(event) => {
							const chosen = event.target.files?.[0];
							if (chosen)
								router.post(
									`/hq/accounts/bank/${now.id}`,
									{ file: chosen },
									{ ...options, forceFormData: true },
								);
							event.target.value = '';
						}}
					/>
					<Button large icon={FileUp} busy={reading} onClick={() => file.current?.click()}>
						{reading ? 'We read it' : 'Bring a statement'}
					</Button>
					<p className="min-w-0 flex-1 basis-64 text-lg leading-snug">
						{errors.file ??
							(newest?.state === 'failed'
								? newest.message
								: newest?.state === 'done'
									? `${newest.name}: ${number(newest.lines)} ${newest.lines === 1 ? 'line' : 'lines'}, ${number(newest.new)} new, ${number(newest.fitted)} fitted by themselves.`
									: 'CSV, OFX or MT940 from the page of the bank. We delete the file when it is read.')}
					</p>
					{newest?.state === 'failed' && <Status kind="bad">Not read</Status>}
					{newest?.gap && <Status kind="bad">Some days are missing before this file</Status>}
				</div>
			)}
			{now && (
				<nav aria-label="Show" className="mb-4 flex flex-wrap gap-2">
					{(
						[
							['open', `Needs you (${number(now.open)})`],
							['done', 'Explained'],
						] as const
					).map(([key, name]) => (
						<Link
							key={key}
							href={`${at}&show=${key}`}
							preserveScroll
							aria-current={show === key ? 'page' : undefined}
							className={`flex min-h-12 items-center rounded-xl px-4 text-lg font-semibold ${show === key ? 'bg-soil text-white' : 'bg-mist'}`}
						>
							{name}
						</Link>
					))}
				</nav>
			)}
			<ul className="grid grid-cols-1 gap-3">
				{lines.map((one) => (
					<li
						key={one.id}
						aria-label={one.text}
						className={`grid gap-3 rounded-3xl border-2 p-4 lg:grid-cols-[1fr_1.1fr] lg:gap-6 ${one.why === 'twice' ? 'border-tomato bg-tomato-soft' : 'border-line'}`}
					>
						<div className="min-w-0">
							<p className="flex flex-wrap items-baseline justify-between gap-x-4">
								<strong
									className={`text-[26px] whitespace-nowrap tabular-nums ${one.cents > 0 ? 'text-spinach-dark' : ''}`}
								>
									{`${one.cents > 0 ? '+ ' : ''}${rand(one.cents)}`}
								</strong>
								<span className="text-lg">{shortDay(one.day)}</span>
							</p>
							<p className="text-lg break-words">{one.text}</p>
							{one.why && (
								<p className="mt-1 flex gap-2 text-lg font-semibold">
									<TriangleAlert size={24} aria-hidden="true" className="flex-none" />
									{whys[one.why]}
								</p>
							)}
							{one.note && <p className="mt-1 text-lg">{`Note: ${one.note}`}</p>}
						</div>
						{show === 'done' ? (
							<div className="flex flex-wrap items-center gap-3 lg:justify-end">
								<Status kind="good">{`${abouts[one.about ?? ''] ?? ''}, by ${one.by?.toLowerCase() === 'the number' ? 'its number' : one.by}`}</Status>
								{can.manage && one.about !== 'payment' && one.about !== 'run' && (
									<Button tone="quiet" icon={RotateCcw} onClick={() => say(one, 'loosen')}>
										It was something else
									</Button>
								)}
							</div>
						) : (
							can.manage && (
								<div className="grid content-start gap-2">
									{one.ideas.map((idea) => (
										<button
											key={idea.id}
											type="button"
											onClick={() => say(one, 'match', { about: idea.about, id: idea.id })}
											className="flex min-h-16 items-center gap-3 rounded-2xl bg-spinach-soft p-3 text-left text-lg leading-tight"
										>
											<span className="grid size-10 flex-none place-items-center rounded-full bg-spinach text-white">
												<Check size={24} strokeWidth={3} aria-hidden="true" />
											</span>
											<span className="min-w-0">
												<strong className="block">{`It is ${idea.title}`}</strong>
												{idea.text}
											</span>
										</button>
									))}
									<div className="flex flex-wrap gap-2">
										{one.cents < 0 && one.why === null && (
											<Button tone="quiet" onClick={() => say(one, 'fee')}>
												Bank fee
											</Button>
										)}
										{one.cents < 0 && now?.pot === 'costs' && one.ideas.length === 0 && (
											<Link
												href="/hq/costs"
												className="inline-flex min-h-11 items-center rounded-xl border-2 border-soil px-5 font-semibold"
											>
												Write the cost first
											</Link>
										)}
										{one.cents > 0 && now?.pot === 'farmers' && putback >= one.cents && (
											<Button onClick={() => say(one, 'putback')}>Fees put back</Button>
										)}
										{one.cents > 0 && (now?.pot === 'income' || now?.pot === 'duties') && (
											<Button
												tone="quiet"
												onClick={() =>
													setIncome({
														line: one,
														kind: now.pot === 'duties' ? 'grant' : 'sale',
														who: '',
														what: '',
													})
												}
											>
												Somebody paid us
											</Button>
										)}
										<Button tone="quiet" onClick={() => setNote({ line: one, text: '' })}>
											Write a note
										</Button>
									</div>
								</div>
							)
						)}
					</li>
				))}
			</ul>
			{now && lines.length === 0 && (
				<div className="grid place-items-center gap-3 rounded-[28px] bg-spinach-soft p-8 text-center">
					<Picture name="bank" size={90} />
					<p className="text-xl font-semibold">
						{show === 'open' ? 'Nothing needs you here.' : 'No line yet.'}
					</p>
				</div>
			)}
			<Pages before={before} next={next} />
			{form && (
				<Panel title="A bank account" onClose={close}>
					<form
						className="grid gap-5"
						onSubmit={(event) => {
							event.preventDefault();
							router.post('/hq/accounts/bank', form, options);
						}}
					>
						<label className="grid gap-1.5 text-lg font-semibold">
							For which pot?
							<select
								value={form.pot}
								onChange={(event) => setForm({ ...form, pot: event.target.value })}
								className={selectLook}
							>
								{free.map((one) => (
									<option key={one} value={one}>
										{pots[one].name}
									</option>
								))}
							</select>
						</label>
						<Field
							label="Name of the bank"
							value={form.name}
							onChange={(event) => setForm({ ...form, name: event.target.value })}
							error={errors.name}
						/>
						<Field
							label="The last 4 numbers of the account"
							inputMode="numeric"
							maxLength={30}
							autoComplete="off"
							value={form.number}
							onChange={(event) => setForm({ ...form, number: event.target.value })}
							error={errors.number ?? errors.pot ?? errors.work}
							help="We never keep the whole number."
						/>
						<Button type="submit" large icon={Check}>
							Save
						</Button>
					</form>
				</Panel>
			)}
			{income && (
				<Panel title={`Who paid ${rand(income.line.cents)}?`} onClose={close}>
					<form
						className="grid gap-5"
						onSubmit={(event) => {
							event.preventDefault();
							say(income.line, 'income', { kind: income.kind, who: income.who, what: income.what });
						}}
					>
						<ChoosePicture
							label="What is it?"
							all={Object.fromEntries(Object.entries(incomeKinds).filter(([, one]) => one.pot === now?.pot))}
							value={income.kind}
							onChange={(kind) => setIncome({ ...income, kind })}
							error={errors.kind}
						/>
						<Field
							label="Who?"
							value={income.who}
							onChange={(event) => setIncome({ ...income, who: event.target.value })}
							error={errors.who}
						/>
						<Field
							label="For what?"
							value={income.what}
							onChange={(event) => setIncome({ ...income, what: event.target.value })}
							error={errors.what ?? errors.work}
						/>
						<Button type="submit" large icon={Check}>
							Save
						</Button>
					</form>
				</Panel>
			)}
			{note && (
				<Panel title="A note" onClose={close}>
					<form
						className="grid gap-5"
						onSubmit={(event) => {
							event.preventDefault();
							say(note.line, 'note', { note: note.text });
						}}
					>
						<Field
							label="What do you know about it?"
							value={note.text}
							onChange={(event) => setNote({ ...note, text: event.target.value })}
							error={errors.note ?? errors.work}
						/>
						<Button type="submit" large icon={Check}>
							Save the note
						</Button>
					</form>
				</Panel>
			)}
		</Office>
	);
}
