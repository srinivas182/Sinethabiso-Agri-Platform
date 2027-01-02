import { Link, router } from '@inertiajs/react';
import { Check, Dices, Flag, LoaderCircle, Printer, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { PictureName } from '@/art/art';
import { Office } from '@/layouts/Office';
import { number, shortDay } from '@/lib/nursery';
import { type Point, pointStates, type Trail, weights } from '@/lib/yes';
import { AskPanel, type Start } from '@/ui/AskPanel';
import { Button } from '@/ui/Button';
import { ChoosePicture } from '@/ui/Choose';
import { Field } from '@/ui/Field';
import { Panel } from '@/ui/Panel';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';
import { TrailView } from '@/ui/TrailView';
import { Words } from '@/ui/Words';
import { YesTabs } from '@/ui/YesTabs';

interface Item {
	id: string;
	place: number;
	kind: string;
	about: string;
	label: string;
	cents: number | null;
	ok: boolean | null;
	note: string | null;
	by: string | null;
}
interface Sample {
	id: string;
	name: string;
	picture: PictureName;
	total: number | null;
	wanted: number;
	seed: string;
	by: string;
	items: Item[];
}

/** One audit: some things chosen by chance, each with its whole way, and what must become better. */
export default function Audit({
	audit,
	can,
	samples,
	points,
	kinds,
	today,
	due,
}: {
	audit: {
		id: string;
		name: string;
		area: string;
		from: string;
		to: string;
		open: boolean;
		words: string | null;
		by: string;
		closed: string | null;
	};
	can: boolean;
	samples: Sample[];
	points: Point[];
	kinds: { kind: string; name: string; picture: PictureName }[];
	today: string;
	due: string;
}) {
	const [pick, setPick] = useState<{ kind: string; many: string } | null>(null);
	const [at, setAt] = useState<Item | null>(null);
	const [trail, setTrail] = useState<Trail | 'gone' | null>(null);
	const [note, setNote] = useState<string | null>(null);
	const [ask, setAsk] = useState<Start | null>(null);
	const [end, setEnd] = useState<string | null>(null);
	const [errors, setErrors] = useState<Record<string, string>>({});
	const [busy, setBusy] = useState(false);
	const all = samples.flatMap((one) => one.items);
	const seen = all.filter((one) => one.ok !== null).length;
	const wrong = all.filter((one) => one.ok === false).length;
	const choosing = samples.some((one) => one.total === null);
	useEffect(() => {
		if (!choosing) return;
		const turn = setInterval(() => router.reload({ only: ['samples'] }), 1500);
		return () => clearInterval(turn);
	}, [choosing]);
	useEffect(() => {
		setTrail(null);
		setNote(null);
		setErrors({});
		if (!at) return;
		const stop = new AbortController();
		fetch(`/hq/audit/trail/${at.kind}/${at.about}`, {
			headers: { Accept: 'application/json' },
			signal: stop.signal,
		})
			.then((answer) => (answer.ok ? answer.json() : { trail: 'gone' }))
			.then((json: { trail: Trail | 'gone' }) => setTrail(json.trail))
			.catch(() => {});
		return () => stop.abort();
	}, [at]);
	const options = {
		preserveScroll: true,
		onStart: () => setBusy(true),
		onFinish: () => setBusy(false),
		onError: setErrors,
	};
	const mark = (ok: boolean) => {
		if (!at) return;
		const next = all.find((one) => one.ok === null && one.id !== at.id) ?? null;
		router.post(
			`/hq/audit/items/${at.id}`,
			{ ok, note: ok ? null : note },
			{ ...options, onSuccess: () => setAt(next) },
		);
	};
	const findings = points.filter((one) => one.what === 'finding');
	const proofs = points.filter((one) => one.what === 'proof');
	return (
		<Office
			title={audit.name}
			lead={
				all.length === 0
					? `${audit.area}, ${shortDay(audit.from)} to ${shortDay(audit.to, true)}.`
					: `${number(seen)} of ${number(all.length)} seen. ${wrong === 0 ? 'All of them are right.' : `${number(wrong)} ${wrong === 1 ? 'is' : 'are'} not right.`}`
			}
		>
			<YesTabs at="audit" />
			<h1 className="mb-1 hidden text-3xl print:block">{audit.name}</h1>
			<p className="mb-6 hidden text-lg print:block">
				{`${audit.area}, ${shortDay(audit.from, true)} to ${shortDay(audit.to, true)}. ${number(seen)} of ${number(all.length)} seen, ${number(wrong)} not right. Auditor: ${audit.by}.`}
			</p>
			{!audit.open && (
				<section aria-labelledby="report" className="mb-8 rounded-[28px] bg-spinach-soft p-6 text-lg">
					<h2 id="report" className="text-2xl">{`Report of ${shortDay(audit.closed ?? today, true)}`}</h2>
					<p className="mt-2 whitespace-pre-line">{audit.words}</p>
					<p className="mt-3 font-semibold">{audit.by}</p>
				</section>
			)}
			<div className="mb-8 flex flex-wrap gap-3 print:hidden">
				{can && (
					<>
						<Button large icon={Dices} onClick={() => setPick({ kind: kinds[0]?.kind ?? '', many: '20' })}>
							Choose by chance
						</Button>
						<Button large tone="quiet" icon={Flag} onClick={() => setAsk({ what: 'finding' })}>
							Write a finding
						</Button>
					</>
				)}
				{!audit.open && (
					<Button large tone="quiet" icon={Printer} onClick={() => window.print()}>
						Print
					</Button>
				)}
			</div>
			{all.length === 0 && !choosing && (
				<div className="mb-8 grid place-items-center gap-3 rounded-[28px] bg-mist p-10 text-center">
					<Picture name="lens" size={100} />
					<p className="max-w-md text-xl font-semibold">
						Let chance choose some payments or slips. Then look at the way of each one.
					</p>
				</div>
			)}
			{samples.map((one) => (
				<section key={one.id} aria-label={one.name} className="mb-9 break-inside-avoid">
					<div className="mb-3 flex flex-wrap items-center gap-3">
						<Picture name={one.picture} size={44} />
						<h2 className="text-2xl">{one.name}</h2>
						<span className="text-lg">
							{one.total !== null && `${number(one.items.length)} of ${number(one.total)}, chosen by chance`}
						</span>
					</div>
					{one.total === null && (
						<p role="status" className="flex items-center gap-3 rounded-2xl bg-mist p-4 text-lg">
							<LoaderCircle size={24} aria-hidden="true" className="motion-safe:animate-spin" />
							Chance is choosing
						</p>
					)}
					{one.total === 0 && (
						<p className="rounded-2xl bg-mist p-4 text-lg">There is nothing of this kind in these days.</p>
					)}
					<ol className="grid grid-cols-5 gap-2 sm:grid-cols-10">
						{one.items.map((item) => (
							<li key={item.id}>
								<button
									type="button"
									onClick={() => setAt(item)}
									aria-label={`${item.label}: ${item.ok === null ? 'not seen yet' : item.ok ? 'right' : 'not right'}`}
									className={`grid aspect-square w-full min-w-11 place-items-center rounded-2xl text-xl font-bold hover:outline-3 hover:outline-soil ${item.ok === null ? 'bg-mist' : item.ok ? 'bg-spinach text-white' : 'bg-tomato text-white'}`}
								>
									{item.ok === null ? (
										item.place
									) : item.ok ? (
										<Check size={28} strokeWidth={3.4} aria-hidden="true" />
									) : (
										<X size={28} strokeWidth={3.4} aria-hidden="true" />
									)}
								</button>
							</li>
						))}
					</ol>
					{one.items.some((item) => item.ok === false) && (
						<ul className="mt-3 grid gap-2 text-lg">
							{one.items
								.filter((item) => item.ok === false)
								.map((item) => (
									<li key={item.id} className="rounded-2xl bg-tomato-soft p-3 leading-snug">
										<strong className="block break-words">{item.label}</strong>
										{item.note}
									</li>
								))}
						</ul>
					)}
					{one.total !== null && one.total > 0 && (
						<p className="mt-3 text-soil-soft">{`With the word ${one.seed} anybody gets the same choice again.`}</p>
					)}
				</section>
			))}
			{[
				['Findings', findings],
				['Proofs', proofs],
			].map(
				([title, list]) =>
					(list as Point[]).length > 0 && (
						<section key={title as string} className="mb-9">
							<h2 className="mb-2 text-2xl">{title as string}</h2>
							<ul>
								{(list as Point[]).map((one) => (
									<li key={one.id} className="border-b border-line">
										<Link
											href={`/hq/audit/points/${one.id}`}
											className="flex min-h-16 flex-wrap items-center gap-x-4 gap-y-1.5 py-3 text-lg hover:bg-mist"
										>
											<span className="min-w-0 flex-1 basis-52 leading-snug">
												<strong className="block">{one.title}</strong>
												{`${one.to}, until ${shortDay(one.due)}`}
											</span>
											{one.what === 'finding' && (
												<Status kind={one.weight === 3 ? 'bad' : one.weight === 2 ? 'wait' : 'none'}>
													{weights[one.weight] ?? ''}
												</Status>
											)}
											<Status kind={one.late ? 'bad' : pointStates[one.state][0]}>
												{one.late ? 'Late' : pointStates[one.state][1]}
											</Status>
										</Link>
									</li>
								))}
							</ul>
						</section>
					),
			)}
			{can && all.length > 0 && (
				<Button large tone="strong" onClick={() => setEnd('')} className="print:hidden">
					Finish with a report
				</Button>
			)}
			{pick && (
				<Panel title="Choose by chance" onClose={() => setPick(null)}>
					<form
						className="grid gap-5"
						onSubmit={(event) => {
							event.preventDefault();
							router.post(`/hq/audit/${audit.id}/samples`, pick, {
								...options,
								onSuccess: () => setPick(null),
							});
						}}
					>
						<ChoosePicture
							label="Of what?"
							all={Object.fromEntries(kinds.map((one) => [one.kind, one]))}
							value={pick.kind}
							onChange={(kind) => setPick({ ...pick, kind })}
							error={errors.kind}
						/>
						<Field
							label="How many?"
							inputMode="numeric"
							value={pick.many}
							onChange={(event) => setPick({ ...pick, many: event.target.value })}
							error={errors.many ?? errors.work}
							help="Nobody knows before which ones come. Not even you."
						/>
						<Button type="submit" large icon={Dices} busy={busy}>
							Choose
						</Button>
					</form>
				</Panel>
			)}
			{at && !ask && (
				<Panel title={trail && trail !== 'gone' ? trail.title : at.label} onClose={() => setAt(null)}>
					{trail === null && (
						<p role="status" className="flex items-center gap-3 text-lg">
							<LoaderCircle size={24} aria-hidden="true" className="motion-safe:animate-spin" /> One moment
						</p>
					)}
					{trail === 'gone' && (
						<p className="rounded-2xl bg-tomato-soft p-4 text-lg font-semibold">
							This is not there any more. The change history says who did it.
						</p>
					)}
					{trail && trail !== 'gone' && <TrailView trail={trail} />}
					{at.ok === false && at.note && (
						<p className="mt-4 rounded-2xl bg-tomato-soft p-3 text-lg">{at.note}</p>
					)}
					{can && trail && (
						<div className="mt-6 grid gap-3">
							{note === null ? (
								<div className="grid grid-cols-2 gap-2">
									<Button large icon={Check} busy={busy} onClick={() => mark(true)}>
										Right
									</Button>
									<Button large tone="quiet" icon={X} onClick={() => setNote('')}>
										Not right
									</Button>
								</div>
							) : (
								<form
									className="grid gap-3"
									onSubmit={(event) => {
										event.preventDefault();
										mark(false);
									}}
								>
									<Field
										label="What is not right?"
										value={note}
										onChange={(event) => setNote(event.target.value)}
										error={errors.note ?? errors.work}
									/>
									<Button type="submit" large tone="danger" busy={busy}>
										Write it down
									</Button>
								</form>
							)}
							<button
								type="button"
								onClick={() =>
									setAsk({
										what: 'proof',
										kind: at.kind,
										about: at.about,
										title: trail === 'gone' ? at.label : trail.title,
									})
								}
								className="min-h-12 text-lg font-semibold underline underline-offset-4"
							>
								Ask somebody about it
							</button>
						</div>
					)}
				</Panel>
			)}
			{ask && (
				<AskPanel
					start={ask}
					audit={audit.id}
					due={due}
					today={today}
					onClose={() => {
						setAsk(null);
						setAt(null);
					}}
				/>
			)}
			{end !== null && (
				<Panel title="Finish with a report" onClose={() => setEnd(null)}>
					<form
						className="grid gap-5"
						onSubmit={(event) => {
							event.preventDefault();
							router.post(
								`/hq/audit/${audit.id}/close`,
								{ words: end },
								{ ...options, onSuccess: () => setEnd(null) },
							);
						}}
					>
						<Words
							label="What did you find, in a few sentences?"
							rows={6}
							value={end}
							onChange={setEnd}
							error={errors.words ?? errors.work}
						/>
						<p className="text-lg">
							Nothing in this audit can change after that. Open findings go on until they are finished.
						</p>
						<Button type="submit" large tone="strong" busy={busy}>
							Finish
						</Button>
					</form>
				</Panel>
			)}
		</Office>
	);
}
