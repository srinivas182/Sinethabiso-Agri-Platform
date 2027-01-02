import { Link, router } from '@inertiajs/react';
import { Check, Eye, TriangleAlert, X } from 'lucide-react';
import { useState } from 'react';
import { Office } from '@/layouts/Office';
import { happenings } from '@/lib/history';
import { rand } from '@/lib/money';
import { number, shortDay } from '@/lib/nursery';
import { ago, type Point, type Stand, type Yes } from '@/lib/yes';
import { Button } from '@/ui/Button';
import { Field } from '@/ui/Field';
import { Panel } from '@/ui/Panel';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';
import { YesTabs } from '@/ui/YesTabs';

/** Everything that waits for one person, the oldest first. What matters is on the card, so nobody has to search. */
export default function YesPage({
	items,
	counts,
	kind,
	names,
	questions,
	for: stands,
	done,
}: {
	items: Yes[];
	counts: Record<string, number>;
	kind: string | null;
	names: Record<string, string>;
	questions: Point[];
	for: Stand[];
	done: { id: string; at: string; action: string; subject: string; reason: string | null }[];
}) {
	const [ask, setAsk] = useState<{ one: Yes; yes: boolean } | null>(null);
	const [why, setWhy] = useState('');
	const [code, setCode] = useState('');
	const [errors, setErrors] = useState<Record<string, string>>({});
	const [busy, setBusy] = useState<string | null>(null);
	const all = Object.values(counts).reduce((sum, one) => sum + one, 0);
	const close = () => {
		setAsk(null);
		setWhy('');
		setCode('');
		setErrors({});
	};
	const send = (one: Yes, yes: boolean) =>
		router.post(
			`/hq/yes/${one.kind}/${encodeURIComponent(one.id)}`,
			{ yes, why: why || null, code: code || null },
			{
				preserveScroll: true,
				onStart: () => setBusy(one.id),
				onFinish: () => setBusy(null),
				onError: setErrors,
				onSuccess: close,
			},
		);
	const n = all + questions.length;
	return (
		<Office
			title="Waits for you"
			lead={
				n === 0
					? 'Nothing waits for you. Well done.'
					: n === 1
						? 'One thing waits for you.'
						: `${number(n)} things wait for you. The oldest comes first.`
			}
		>
			<YesTabs at="yes" />
			{stands.map((one) => (
				<p
					key={one.id}
					className="mb-4 flex items-center gap-4 rounded-3xl bg-beetroot-soft p-4 text-lg leading-snug"
				>
					<Picture name="suitcase" size={48} />
					<span>
						<strong>{`${one.away} is away until ${shortDay(one.to)}.`}</strong>
						{` You say yes for ${one.away}. What ${one.away} asked for goes to somebody else.`}
					</span>
				</p>
			))}
			{questions.length > 0 && (
				<ul aria-label="The auditor asks" className="mb-7 grid gap-3">
					{questions.map((one) => (
						<li key={one.id}>
							<Link
								href={`/hq/audit/points/${one.id}`}
								className="flex flex-wrap items-center gap-x-4 gap-y-2 rounded-3xl bg-water-soft p-4 text-lg hover:outline-3 hover:outline-soil"
							>
								<Picture name="lens" size={50} />
								<span className="min-w-0 flex-1 basis-48 leading-snug">
									<strong className="block text-xl">{one.title}</strong>
									{`${one.by} asks`}
								</span>
								<Status kind={one.late ? 'bad' : 'wait'}>
									{one.late ? 'The day is over' : `Until ${shortDay(one.due)}`}
								</Status>
							</Link>
						</li>
					))}
				</ul>
			)}
			{Object.keys(counts).length > 1 && (
				<nav
					aria-label="Show"
					// On a small phone the work itself comes first. The choice helps only when there is much.
					className={`mb-5 flex-wrap gap-2 ${all > 8 || kind ? 'flex' : 'hidden sm:flex'}`}
				>
					{[
						['', 'Everything', all] as const,
						...Object.entries(counts).map(([key, one]) => [key, names[key] ?? key, one] as const),
					].map(([key, name, one]) => (
						<Link
							key={key}
							href={key ? `/hq/yes?kind=${key}` : '/hq/yes'}
							aria-current={(kind ?? '') === key ? 'page' : undefined}
							className={`flex min-h-11 items-center gap-2 rounded-xl border-2 px-4 text-lg font-semibold ${(kind ?? '') === key ? 'border-soil bg-maize' : 'border-line'}`}
						>
							{name}
							<span className="tabular-nums">{one > 99 ? '99+' : one}</span>
						</Link>
					))}
				</nav>
			)}
			{errors.work && !ask && (
				<p role="alert" className="mb-5 rounded-2xl bg-tomato-soft p-4 text-lg font-semibold">
					{errors.work}
				</p>
			)}
			{n === 0 && (
				<div className="grid place-items-center gap-3 rounded-[28px] bg-spinach-soft p-10 text-center">
					<Picture name="glad" size={110} />
					<p className="text-xl font-semibold">When somebody needs your yes, it stands here.</p>
				</div>
			)}
			<ul aria-label="Waits for a yes" className="grid grid-cols-1 gap-5 lg:grid-cols-2">
				{items.map((one) => (
					<li
						key={one.kind + one.id}
						aria-label={one.title}
						className="flex flex-col overflow-hidden rounded-[28px] bg-maize-soft"
					>
						{one.photo && (
							<a href={one.photo} target="_blank" rel="noreferrer">
								<img
									src={one.photo}
									alt={`For ${one.title.toLowerCase()}`}
									loading="lazy"
									className="h-48 w-full bg-white object-cover object-top"
								/>
							</a>
						)}
						{one.warn && (
							<p className="flex items-center gap-3 bg-tomato-soft px-5 py-3 text-lg leading-snug font-semibold">
								<TriangleAlert size={25} aria-hidden="true" className="flex-none text-tomato-dark" />
								{one.warn}
							</p>
						)}
						<div className="flex flex-1 flex-col gap-3 p-5">
							<div className="flex flex-wrap items-center gap-3">
								<Picture name={one.picture} size={54} />
								<div className="min-w-0 flex-1 basis-40 text-lg leading-snug">
									<h2 className="text-xl break-words">{one.title}</h2>
									{one.text}
								</div>
								{!!one.cents && (
									<strong className="text-2xl whitespace-nowrap tabular-nums">{rand(one.cents)}</strong>
								)}
							</div>
							{one.good && <p className="text-lg leading-snug break-words">{one.good}</p>}
							{one.first && <Status kind="good">{`${one.first} said yes. You are the second`}</Status>}
							<p className="mt-auto text-soil-soft">{`Asked ${ago(one.at)}`}</p>
							{one.look ? (
								<Link
									href={one.look}
									className="inline-flex min-h-15 items-center justify-center gap-2.5 rounded-xl bg-main px-6 text-xl font-semibold text-on-main hover:bg-main-dark"
								>
									<Eye size={26} aria-hidden="true" />
									Look at it first
								</Link>
							) : (
								<div className="grid grid-cols-2 gap-2">
									<Button
										large
										icon={Check}
										busy={busy === one.id}
										aria-label={`Yes to ${one.title}`}
										onClick={() => (one.code ? setAsk({ one, yes: true }) : send(one, true))}
									>
										Yes
									</Button>
									<Button
										large
										tone="quiet"
										icon={X}
										aria-label={`No to ${one.title}`}
										onClick={() => setAsk({ one, yes: false })}
									>
										No
									</Button>
								</div>
							)}
						</div>
					</li>
				))}
			</ul>
			{done.length > 0 && (
				<section aria-labelledby="done" className="mt-10">
					<h2 id="done" className="mb-2 text-2xl">
						Your last answers
					</h2>
					<ol>
						{done.map((one) => {
							const word = happenings[one.action];
							const Icon = word?.icon ?? Check;
							return (
								<li key={one.id} className="flex items-center gap-4 border-b border-line py-3 text-lg">
									<span
										className={`grid size-10 flex-none place-items-center rounded-full ${word?.look ?? 'bg-mist'}`}
									>
										<Icon size={20} aria-hidden="true" />
									</span>
									<span className="min-w-0 flex-1 leading-snug">
										{`You ${word?.text(one.subject) ?? `answered ${one.subject}`}`}
										{one.reason && <span className="block text-soil-soft">{one.reason}</span>}
									</span>
									<span className="text-right">{ago(one.at)}</span>
								</li>
							);
						})}
					</ol>
				</section>
			)}
			{ask && (
				<Panel title={`${ask.yes ? 'Yes' : 'No'} to ${ask.one.title}`} onClose={close}>
					<form
						className="grid gap-5"
						onSubmit={(event) => {
							event.preventDefault();
							send(ask.one, ask.yes);
						}}
					>
						{ask.yes ? (
							<Field
								label="6 numbers from the app on your phone"
								inputMode="numeric"
								autoComplete="one-time-code"
								maxLength={11}
								value={code}
								onChange={(event) => setCode(event.target.value)}
								error={errors.code ?? errors.work}
							/>
						) : (
							<Field
								label="Why not?"
								value={why}
								onChange={(event) => setWhy(event.target.value)}
								error={errors.why ?? errors.work}
								help={`${ask.one.text.includes('by ') ? 'The person who asked' : 'Somebody'} reads this.`}
							/>
						)}
						<Button
							type="submit"
							large
							tone={ask.yes ? 'main' : 'danger'}
							icon={ask.yes ? Check : undefined}
							busy={busy !== null}
						>
							{ask.yes ? 'Yes' : 'Say no'}
						</Button>
					</form>
				</Panel>
			)}
		</Office>
	);
}
