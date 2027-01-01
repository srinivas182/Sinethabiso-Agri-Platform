import { Link, router } from '@inertiajs/react';
import { ArrowLeft, Check, Download, Eye, RotateCcw, Send, Trash2, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Office } from '@/layouts/Office';
import {
	fails,
	kinds,
	looks as lookTexts,
	type Payment,
	type Run as RunData,
	rand,
	states,
} from '@/lib/money';
import { number, shortDay } from '@/lib/nursery';
import { Button } from '@/ui/Button';
import { Face } from '@/ui/Face';
import { Field } from '@/ui/Field';
import { Line } from '@/ui/MoneyParts';
import { Panel } from '@/ui/Panel';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';

type Row = Payment & {
	looks: string[];
	slips: number;
	farmer: { name: string; number: string; face: number; ward: string };
};
type Ask = 'agree' | 'back' | 'file' | 'drop';

/** Where a list is. Everybody sees who did what. */
function Way({ run }: { run: RunData }) {
	const at = { counting: 0, draft: 0, stopped: 1, asks: 1, agreed: 2, sending: 2, done: 3, gone: 0 }[
		run.state
	];
	const steps = [
		['scale', 'Prepared', `by ${run.by}`],
		['pair', 'Agreed', run.agreed ? `by ${run.agreed}` : 'by a second person'],
		['phone', 'On its way', run.how === 'file' ? 'with a file for the bank' : 'with the service'],
		['money', 'Paid', ''],
	] as const;
	return (
		<ol className="mb-8 grid grid-cols-2 gap-2 lg:grid-cols-4">
			{steps.map(([picture, name, who], turn) => {
				const done = turn < at || run.state === 'done';
				return (
					<li
						key={name}
						aria-current={turn === at ? 'step' : undefined}
						className={`flex flex-col items-center gap-2 rounded-3xl p-3 text-center sm:flex-row sm:gap-3 sm:p-4 sm:text-left ${done ? 'bg-spinach-soft' : turn === at ? 'bg-maize' : 'bg-mist'}`}
					>
						<span className="relative grid size-14 flex-none place-items-center rounded-full bg-white">
							<Picture name={picture} size={38} />
							{done && (
								<span className="absolute -right-1 -bottom-1 grid size-6 place-items-center rounded-full bg-spinach text-white">
									<Check size={16} strokeWidth={4} aria-hidden="true" />
								</span>
							)}
						</span>
						<span className="min-w-0 leading-tight">
							<strong className="block text-lg">{name}</strong>
							{who}
						</span>
					</li>
				);
			})}
		</ol>
	);
}

export default function Run({
	run,
	counted,
	states: sums,
	looks,
	show,
	payments,
	next,
	before,
	can,
}: {
	run: RunData;
	counted: number;
	states: Partial<Record<Payment['state'], { n: number; cents: number }>>;
	looks: Record<string, number>;
	show: 'look' | 'failed' | 'all';
	payments: Row[];
	next: string | null;
	before: string | null;
	can: { prepare: boolean; approve: boolean };
}) {
	const [ask, setAsk] = useState<Ask | null>(null);
	const [open, setOpen] = useState<Row | null>(null);
	const [text, setText] = useState('');
	const [busy, setBusy] = useState(false);
	const [errors, setErrors] = useState<Record<string, string>>({});
	const moves = run.state === 'counting' || (run.state === 'sending' && run.how === 'service');
	useEffect(() => {
		if (!moves) return;
		const again = setInterval(() => router.reload(), 2000);
		return () => clearInterval(again);
	}, [moves]);
	const at = `/hq/money/runs/${run.id}`;
	const close = () => {
		setAsk(null);
		setOpen(null);
		setText('');
		setErrors({});
	};
	const post = (url: string, data: Record<string, string> = {}) =>
		router.post(url, data, {
			preserveScroll: true,
			onStart: () => setBusy(true),
			onFinish: () => setBusy(false),
			onError: setErrors,
			onSuccess: close,
		});
	const out = run.leftOut;
	const left = [
		[out.way, 'had no bank details'],
		[out.asked, 'slips are in question'],
		[out.price, 'slips have no price'],
	].filter(([n]) => n) as [number, string][];
	const failed = sums.failed?.n ?? 0;
	const fields = (
		<Field
			label="The 6 numbers from the app on your phone"
			inputMode="numeric"
			autoComplete="one-time-code"
			value={text}
			onChange={(event) => setText(event.target.value)}
			error={errors.code ?? errors.work}
		/>
	);
	/** A file is fetched and saved, and then the page tells the new state. */
	const file = async () => {
		setBusy(true);
		const token = decodeURIComponent(
			document.cookie
				.split('; ')
				.find((one) => one.startsWith('XSRF-TOKEN='))
				?.slice(11) ?? '',
		);
		const answer = await fetch(`${at}/file`, {
			method: 'POST',
			headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': token },
			body: JSON.stringify({ code: text }),
		}).catch(() => null);
		setBusy(false);
		if (!answer?.ok) {
			const json = await answer?.json().catch(() => null);
			return setErrors({ code: json?.message ?? 'The file did not come. Try again.' });
		}
		const url = URL.createObjectURL(await answer.blob());
		const link = document.createElement('a');
		link.href = url;
		link.download = `tshala-${run.day}.csv`;
		link.click();
		URL.revokeObjectURL(url);
		close();
		router.reload();
	};
	return (
		<Office
			title={run.name}
			lead={
				run.state === 'counting'
					? `We add up ${number(run.wards)} ${run.wards === 1 ? 'ward' : 'wards'}. ${number(counted)} are done.`
					: run.state === 'stopped'
						? 'Stopped: somebody changed this list after it was agreed. Call the auditor.'
						: `${rand(run.net)} for ${number(run.farmers)} ${run.farmers === 1 ? 'farmer' : 'farmers'} in ${run.area}, food until ${shortDay(run.until)}.`
			}
		>
			<Link
				href="/hq/money"
				className="mb-6 inline-flex min-h-12 items-center gap-2 text-lg font-semibold underline underline-offset-4"
			>
				<ArrowLeft size={22} aria-hidden="true" />
				All payments
			</Link>
			<Way run={run} />
			{run.example && (
				<p className="mb-5 rounded-2xl bg-maize-soft p-4 text-lg font-semibold">
					This is an example. No money moves.
				</p>
			)}
			{run.why && (
				<p className="mb-5 rounded-2xl bg-tomato-soft p-4 text-lg font-semibold">{`Sent back: ${run.why}`}</p>
			)}
			{errors.work && !ask && !open && (
				<p role="alert" className="mb-5 rounded-2xl bg-tomato-soft p-4 text-lg font-semibold">
					{errors.work}
				</p>
			)}
			{Object.keys(looks).length > 0 && run.state !== 'done' && (
				<section className="mb-6 rounded-[28px] bg-maize-soft p-5">
					<h2 className="mb-2 flex items-center gap-2 text-2xl">
						<Eye size={26} aria-hidden="true" />
						Look twice
					</h2>
					<ul className="grid gap-1 text-lg">
						{Object.entries(looks).map(([key, n]) => (
							<li key={key}>
								<strong>{`${number(n)}: `}</strong>
								{lookTexts[key]}
							</li>
						))}
					</ul>
				</section>
			)}
			{left.length > 0 && (
				<p className="mb-6 text-lg">
					{`Not in this list: ${left.map(([n, why]) => `${number(n)} ${why}`).join(', ')}. They wait for the next time. `}
					{can.prepare && !!out.way && (
						<Link href="/hq/money/ways" className="font-semibold underline underline-offset-4">
							Ask for bank details
						</Link>
					)}
				</p>
			)}
			<div className="mb-8 flex flex-wrap gap-3">
				{can.prepare && run.state === 'draft' && run.farmers > 0 && (
					<Button large icon={Send} busy={busy} onClick={() => post(`${at}/ask`)}>
						Give it to the second person
					</Button>
				)}
				{can.approve && run.state === 'asks' && (
					<>
						<Button large icon={Check} onClick={() => setAsk('agree')}>
							{`Agree to ${rand(run.net)}`}
						</Button>
						<Button large tone="quiet" icon={X} onClick={() => setAsk('back')}>
							Send it back
						</Button>
					</>
				)}
				{can.prepare && run.how === 'file' && (run.state === 'agreed' || run.state === 'sending') && (
					<Button
						large
						icon={Download}
						tone={run.state === 'agreed' ? 'main' : 'quiet'}
						onClick={() => setAsk('file')}
					>
						{run.state === 'agreed' ? 'Get the file for the bank' : 'Get the file again'}
					</Button>
				)}
				{can.prepare && run.how === 'file' && run.state === 'sending' && (
					<Button large icon={Check} busy={busy} onClick={() => post(`${at}/arrived`)}>
						The bank paid all the others
					</Button>
				)}
				{can.prepare && run.how === 'service' && run.state === 'sending' && (
					<Button large tone="quiet" icon={RotateCcw} busy={busy} onClick={() => post(`${at}/again`)}>
						Try again
					</Button>
				)}
				{can.prepare && ['counting', 'draft', 'asks'].includes(run.state) && (
					<Button large tone="quiet" icon={Trash2} onClick={() => setAsk('drop')}>
						Take the list away
					</Button>
				)}
			</div>
			{run.how === 'file' && run.state === 'sending' && (
				<p className="mb-6 rounded-2xl bg-mist p-4 text-lg">
					{`The file has ${number(sums.sent?.n ?? 0)} payments and ${rand(sums.sent?.cents ?? 0)}. Compare it with the bank. First touch each farmer whose money came back.`}
				</p>
			)}
			<nav aria-label="Show" className="mb-4 flex flex-wrap gap-2">
				{(
					[
						['look', 'Look twice', Object.keys(looks).length > 0],
						['failed', `Came back (${failed})`, failed > 0],
						['all', 'Everybody', true],
					] as const
				)
					.filter(([, , on]) => on)
					.map(([key, name]) => (
						<Link
							key={key}
							href={`${at}?show=${key}`}
							preserveScroll
							aria-current={show === key ? 'page' : undefined}
							className={`flex min-h-12 items-center rounded-xl px-4 text-lg font-semibold ${show === key ? 'bg-soil text-white' : 'bg-mist'}`}
						>
							{name}
						</Link>
					))}
			</nav>
			<ul className="grid gap-3">
				{payments.map((one) => (
					<li key={one.number}>
						<button
							type="button"
							onClick={() => setOpen(one)}
							className="flex w-full flex-wrap items-center gap-x-4 gap-y-2 rounded-3xl border-2 border-line p-4 text-left hover:border-soil"
						>
							<Face face={one.farmer.face} photo={null} size={56} />
							<span className="min-w-0 flex-1 basis-44 text-lg leading-snug">
								<strong className="block text-xl">{one.farmer.name}</strong>
								{`${one.farmer.ward}, ${one.slips} ${one.slips === 1 ? 'slip' : 'slips'}`}
							</span>
							<strong className="text-2xl whitespace-nowrap tabular-nums">{rand(one.net)}</strong>
							<span className="flex flex-wrap gap-1.5">
								{one.looks.length > 0 && one.state === 'ready' && (
									<Status kind="wait">
										{one.looks.length === 1 ? 'Look twice' : `${one.looks.length} things to look at`}
									</Status>
								)}
								{one.state !== 'ready' && <Status kind={states[one.state][0]}>{states[one.state][1]}</Status>}
							</span>
						</button>
					</li>
				))}
			</ul>
			{(next || before) && (
				<div className="mt-5 flex gap-3">
					{before && (
						<Link
							href={before}
							className="grid min-h-12 place-items-center rounded-xl bg-mist px-5 text-lg font-semibold"
						>
							Back
						</Link>
					)}
					{next && (
						<Link
							href={next}
							className="grid min-h-12 place-items-center rounded-xl bg-mist px-5 text-lg font-semibold"
						>
							More
						</Link>
					)}
				</div>
			)}
			{open && (
				<Panel title={open.farmer.name} onClose={close}>
					<p className="mb-3 text-lg">
						{`${kinds[open.kind].name}, ends with ${open.last}. ${open.farmer.ward}, ${open.farmer.number}.`}
					</p>
					{open.looks.map((one) => (
						<p key={one} className="mb-2 rounded-2xl bg-maize-soft p-3 text-lg font-semibold">
							{lookTexts[one]}
						</p>
					))}
					{open.why && (
						<p className="mb-2 rounded-2xl bg-tomato-soft p-3 text-lg">
							<strong>{`${fails[open.why]?.name}. `}</strong>
							{fails[open.why]?.todo}
						</p>
					)}
					<ul>
						{open.lines.map((one) => (
							<Line key={one.slip} one={one} />
						))}
						{open.backs.map((one) => (
							<li key={one.id} className="flex justify-between gap-3 border-b-2 border-line py-3 text-lg">
								<span>{`Pays back: ${one.what}`}</span>
								<strong className="whitespace-nowrap">{rand(-one.cents)}</strong>
							</li>
						))}
					</ul>
					<p className="mt-3 mb-5 flex justify-between text-2xl font-bold">
						<span>Gets</span>
						<span>{rand(open.net)}</span>
					</p>
					{can.prepare && run.state === 'draft' && (
						<form
							className="grid gap-3"
							onSubmit={(event) => {
								event.preventDefault();
								post(`/hq/money/slips/${open.number}/out`, { why: text });
							}}
						>
							<Field
								label="Why not now?"
								value={text}
								onChange={(event) => setText(event.target.value)}
								error={errors.why ?? errors.work}
							/>
							<Button type="submit" tone="danger" large busy={busy}>
								Take out of this list
							</Button>
						</form>
					)}
					{can.prepare && (open.state === 'sent' || open.state === 'paid') && run.how === 'file' && (
						<div className="grid gap-2">
							<p className="text-lg font-semibold">Did it come back? Why?</p>
							{Object.entries(fails)
								.filter(([key]) => key !== 'stopped')
								.map(([key, one]) => (
									<Button
										key={key}
										tone="quiet"
										large
										busy={busy}
										onClick={() => post(`/hq/money/slips/${open.number}/fail`, { why: key })}
									>
										{one.name}
									</Button>
								))}
						</div>
					)}
					{open.state !== 'ready' && (
						<Link
							href={`/hq/money/slips/${open.number}`}
							className="mt-4 inline-flex min-h-12 items-center text-lg font-semibold underline underline-offset-4"
						>
							Slip to print
						</Link>
					)}
				</Panel>
			)}
			{ask && (
				<Panel
					title={
						{
							agree: `Pay ${rand(run.net)}?`,
							back: 'Send it back',
							file: 'The file for the bank',
							drop: 'Take the list away?',
						}[ask]
					}
					onClose={close}
				>
					<form
						className="grid gap-5"
						onSubmit={(event) => {
							event.preventDefault();
							if (ask === 'file') void file();
							else if (ask === 'back') post(`${at}/back`, { why: text });
							else if (ask === 'drop') post(`${at}/drop`);
							else post(`${at}/agree`, { code: text });
						}}
					>
						{ask === 'agree' && (
							<p className="text-lg">
								{`${number(run.farmers)} ${run.farmers === 1 ? 'farmer gets' : 'farmers get'} money. This cannot be taken back.`}
							</p>
						)}
						{ask === 'file' && (
							<p className="text-lg">
								The file holds bank numbers. Keep it only until the bank has it, and then delete it.
							</p>
						)}
						{ask === 'drop' && (
							<p className="text-lg">Nobody is paid. What the farmers earned waits for the next list.</p>
						)}
						{(ask === 'agree' || ask === 'file') && fields}
						{ask === 'back' && (
							<Field
								label="What is wrong?"
								value={text}
								onChange={(event) => setText(event.target.value)}
								error={errors.why ?? errors.work}
							/>
						)}
						<Button type="submit" large busy={busy} tone={ask === 'drop' ? 'danger' : 'main'}>
							{
								{ agree: 'Yes, pay', back: 'Send it back', file: 'Get the file', drop: 'Yes, take it away' }[
									ask
								]
							}
						</Button>
					</form>
				</Panel>
			)}
		</Office>
	);
}
