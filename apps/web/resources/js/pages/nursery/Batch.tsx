import { Link, router, usePage } from '@inertiajs/react';
import { BadgeCheck, Check, Minus, Printer, Trash2, Truck, X } from 'lucide-react';
import { useState } from 'react';
import type { PictureName } from '@/art/art';
import { Office } from '@/layouts/Office';
import {
	type About,
	type Batch as BatchOne,
	type Job,
	type Lot,
	losses,
	number,
	type Place,
	plants,
	points,
	type Spray,
	say,
	shortDay,
	states,
	trays,
} from '@/lib/nursery';
import { Button } from '@/ui/Button';
import { Line, NurseryTabs, standing, TrayOf, WorkPanel } from '@/ui/NurseryParts';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';

interface Entry {
	kind: string;
	day: string;
	amount: number | null;
	words: string | null;
	wait: number | null;
	by: string;
}
const wrote = (one: Entry, cells: number): [PictureName, string] =>
	(
		({
			sow: ['seed', `${trays(one.amount ?? 0, cells)} sown`],
			feed: ['feed', 'Feed'],
			spray: ['spray', `${one.words}, wait ${one.wait} days`],
			count: ['tray', `${plants(one.amount ?? 0)} counted`],
			move: ['house', `Moved to ${one.words}`],
			step: ['scissors', `${one.words}${one.amount === null ? '' : `: ${plants(one.amount)}`}`],
			leave: ['truck', `${plants(one.amount ?? 0)} went to ${one.words}`],
			lose: [
				losses[one.words ?? '']?.picture ?? 'gone',
				`${plants(one.amount ?? 0)} gone: ${(losses[one.words ?? '']?.name ?? '').toLowerCase()}`,
			],
		}) as Record<string, [PictureName, string]>
	)[one.kind] ?? ['tray', one.kind];

const actions: [Exclude<About, 'water' | 'sow' | 'step'>, string, PictureName][] = [
	['count', 'Count', 'tray'],
	['feed', 'Feed', 'feed'],
	['move', 'Move', 'house'],
	['spray', 'Spray', 'spray'],
	['lose', 'Plants are gone', 'dry'],
];

export default function Batch({
	batch,
	seed,
	diary,
	checks,
	places,
	lots,
	sprays,
	jobs,
	code,
	today,
	can,
}: {
	batch: BatchOne & {
		waits: boolean;
		endReason: string | null;
		placeName: string | null;
		nurseryName: string;
	};
	seed: Lot | null;
	diary: Entry[];
	checks: {
		id: string;
		points: Record<string, boolean>;
		result: 'yes' | 'later' | 'no';
		note: string | null;
		by: string;
		day: string;
		photo: string | null;
	}[];
	places: Place[];
	lots: Lot[];
	sprays: Spray[];
	jobs: Job[];
	code: string;
	today: string;
	can: { work: boolean; plan: boolean; release: boolean };
}) {
	const [open, setOpen] = useState<{ about: Exclude<About, 'water'>; step?: string | null } | null>(null);
	const { modulesOn } = usePage<{ modulesOn: string[] }>().props;
	const [sure, setSure] = useState(false);
	const due = jobs.filter((one) => one.kind !== 'water');
	const grows = batch.state !== 'planned' && batch.state !== 'ended';
	return (
		<Office
			title={`${batch.name}, ${trays(batch.trays, batch.way.cells)}`}
			lead={`${standing(batch, today)}.`}
		>
			<NurseryTabs at="batches" />
			<div className="grid grid-cols-1 items-start gap-7 lg:grid-cols-[1fr_330px]">
				<div className="min-w-0">
					<section
						aria-label="How it stands"
						className={`rounded-[32px] p-5 sm:p-7 ${batch.state === 'stopped' ? 'bg-tomato-soft' : batch.state === 'ready' ? 'bg-spinach-soft' : 'bg-mist'}`}
					>
						<div className="mx-auto max-w-md">
							<TrayOf one={batch} today={today} />
						</div>
						<div className="mt-4 flex flex-wrap items-center justify-between gap-3">
							<p className="text-3xl font-bold tabular-nums">
								{batch.counted ? plants(batch.alive) : `${number(batch.seeds)} seeds`}
							</p>
							<Status kind={states[batch.state].kind}>{states[batch.state].name}</Status>
						</div>
						{batch.counted && batch.state !== 'ended' && (
							<p className="text-lg">{`${Math.round((batch.alive / batch.seeds) * 100)} of 100 seeds are a plant now`}</p>
						)}
						{batch.state !== 'ended' && <Line one={batch} today={today} />}
						{batch.safe && (
							<p className="mt-3 flex items-center gap-3 rounded-2xl bg-white p-3 text-lg">
								<Picture name="spray" size={40} />
								{`There is spray on them until ${shortDay(batch.safe)}. It is written on the way to the farmer.`}
							</p>
						)}
					</section>

					{can.work && due.length > 0 && (
						<section className="mt-6 grid gap-3">
							{due.map((job) => {
								const words = say(
									job,
									batch,
									places.find((one) => one.id === job.place),
								);
								return (
									<div
										key={`${job.kind}${job.step}`}
										className="flex flex-wrap items-center gap-4 rounded-3xl bg-maize-soft p-4"
									>
										<Picture name={words.picture} size={52} />
										<strong className="min-w-36 flex-1 text-xl leading-snug">{words.title}</strong>
										<Button
											large
											icon={Check}
											aria-label={`${words.go}: ${words.title}`}
											onClick={() =>
												setOpen({
													about: job.kind === 'harden' ? 'move' : (job.kind as Exclude<About, 'water'>),
													step: job.step,
												})
											}
										>
											{words.go}
										</Button>
									</div>
								);
							})}
						</section>
					)}
					{can.release && (batch.waits || batch.state === 'ready' || batch.state === 'stopped') && (
						<Link
							href={`/hq/nursery/check${batch.waits ? '' : `?batch=${batch.id}`}`}
							className="mt-6 flex min-h-15 items-center justify-center gap-2.5 rounded-xl bg-main px-6 text-xl font-semibold text-on-main"
						>
							<BadgeCheck size={26} aria-hidden="true" />
							Check these plants
						</Link>
					)}
					{can.work && grows && (
						<section className="mt-8">
							<h2 className="mb-3 text-2xl">Write down</h2>
							<div className="grid grid-cols-2 gap-2.5 sm:grid-cols-5">
								{actions.map(([about, name, picture]) => (
									<button
										key={about}
										type="button"
										onClick={() => setOpen({ about })}
										className="flex min-h-28 flex-col items-center justify-center gap-1.5 rounded-2xl border-2 border-line p-2 text-center leading-tight font-semibold hover:border-soil"
									>
										<Picture name={picture} size={46} />
										{name}
									</button>
								))}
							</div>
						</section>
					)}

					{checks.length > 0 && (
						<section className="mt-9">
							<h2 className="mb-3 text-2xl">Checks</h2>
							<ul className="grid gap-3">
								{checks.map((one) => (
									<li key={one.id} className="rounded-3xl border-2 border-line p-4 text-lg">
										<div className="flex flex-wrap items-center gap-3">
											<Status kind={one.result === 'yes' ? 'good' : one.result === 'later' ? 'wait' : 'bad'}>
												{one.result === 'yes'
													? 'May leave'
													: one.result === 'later'
														? 'Look again'
														: 'Stopped'}
											</Status>
											<span>{`${one.by}, ${shortDay(one.day)}`}</span>
										</div>
										<ul className="mt-3 flex flex-wrap gap-x-5 gap-y-2">
											{Object.entries(one.points).map(([key, good]) => (
												<li key={key} className="flex items-center gap-1.5">
													{good ? (
														<Check size={20} strokeWidth={3} className="text-spinach" aria-label="Good:" />
													) : (
														<X size={20} strokeWidth={3} className="text-tomato" aria-label="Not good:" />
													)}
													{points[key]?.name}
												</li>
											))}
										</ul>
										{one.note && <p className="mt-2">{one.note}</p>}
										{one.photo && (
											<img
												src={one.photo}
												alt="The plants on the day of the check"
												className="mt-3 max-h-72 rounded-2xl"
											/>
										)}
									</li>
								))}
							</ul>
						</section>
					)}

					<section className="mt-9">
						<h2 className="mb-3 text-2xl">What was done</h2>
						{diary.length === 0 ? (
							<p className="rounded-3xl bg-mist p-5 text-lg">Nothing yet.</p>
						) : (
							<ol className="grid gap-1.5">
								{diary.map((one, n) => {
									const [picture, words] = wrote(one, batch.way.cells);
									return (
										<li
											// biome-ignore lint/suspicious/noArrayIndexKey: a list that is only read
											key={n}
											className="flex items-center gap-3.5 border-b-2 border-line py-2.5 text-lg last:border-0"
										>
											<Picture name={picture} size={40} />
											<span className="min-w-0 flex-1 leading-snug">
												<strong className="block">{words}</strong>
												{`${shortDay(one.day)}, ${one.by}`}
											</span>
										</li>
									);
								})}
							</ol>
						)}
					</section>
				</div>

				<aside className="grid gap-4">
					<div className="rounded-[28px] border-2 border-line p-5 text-center">
						<img src={code} alt={`Code of the batch ${batch.code}`} className="mx-auto w-40" />
						<p className="mt-3 text-2xl font-bold tabular-nums">{batch.code}</p>
						<Link
							href={`/hq/nursery/batches/${batch.id}/label`}
							className="mt-3 inline-flex min-h-12 items-center gap-2 rounded-xl border-2 border-soil px-5 text-lg font-semibold"
						>
							<Printer size={22} aria-hidden="true" />
							Labels
						</Link>
					</div>
					<dl className="grid gap-3 rounded-[28px] bg-mist p-5 text-lg leading-snug">
						{(
							[
								['Nursery', batch.nurseryName],
								['Stands in', batch.placeName],
								['Variety', batch.variety],
								['Seed', seed && [seed.number, seed.supplier].filter(Boolean).join(', ')],
								['Let go by', batch.releasedBy],
							] as const
						)
							.filter(([, value]) => value)
							.map(([name, value]) => (
								<div key={name}>
									<dt>{name}</dt>
									<dd className="font-semibold">{value}</dd>
								</div>
							))}
					</dl>
					{modulesOn.includes('distribution') && batch.state !== 'planned' && (
						<Link
							href={`/hq/giving/batch/${batch.id}`}
							className="flex min-h-14 items-center justify-center gap-2.5 rounded-xl border-2 border-soil px-5 text-lg font-semibold"
						>
							<Truck size={22} aria-hidden="true" />
							Where did they go?
						</Link>
					)}
					{can.plan && batch.state !== 'ended' && (
						<Button
							tone={sure ? 'danger' : 'quiet'}
							icon={sure ? Minus : Trash2}
							onClick={() =>
								sure
									? router.post(
											`/hq/nursery/batches/${batch.id}/end`,
											{},
											{ onSuccess: () => setSure(false) },
										)
									: setSure(true)
							}
						>
							{sure
								? 'Yes, I am sure'
								: batch.state === 'planned'
									? 'Take it out of the plan'
									: 'Throw all plants away'}
						</Button>
					)}
				</aside>
			</div>
			{open && (
				<WorkPanel
					about={open.about}
					step={open.step}
					batch={batch}
					places={places}
					lots={lots}
					sprays={sprays}
					today={today}
					onClose={() => setOpen(null)}
				/>
			)}
		</Office>
	);
}
