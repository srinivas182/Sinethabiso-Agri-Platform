import { Link, router, usePage } from '@inertiajs/react';
import { Check, TriangleAlert } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import {
	type About,
	type Batch,
	between,
	full,
	grown,
	inDays,
	kinds,
	type Lot,
	losses,
	number,
	type Place,
	plants,
	type Spray,
	shortDay,
	states,
	trays,
} from '@/lib/nursery';
import { Button } from './Button';
import { Field } from './Field';
import { Panel } from './Panel';
import { Picture } from './Picture';
import { Status } from './Status';
import { Tray } from './Tray';

const tabs = [
	['today', '/hq/nursery', 'Today'],
	['batches', '/hq/nursery/batches', 'Batches'],
	['plan', '/hq/nursery/plan', 'Plan'],
	['seed', '/hq/nursery/seed', 'Seed'],
	['check', '/hq/nursery/check', 'Check'],
	['stock', '/hq/nursery/stock', 'All regions'],
] as const;

/** With more than one nursery, the chosen one stays chosen from page to page. */
export function NurseryTabs({
	at,
	nurseries = [],
	nursery,
}: {
	at: (typeof tabs)[number][0];
	nurseries?: { id: string; name: string }[];
	nursery?: string | null;
}) {
	const may = usePage<{ may: string[] }>().props.may;
	const on = (key: string) =>
		key === 'check'
			? may.includes('nursery.release')
			: key === 'stock' ||
				may.some((one) => one === 'nursery.write' || one === 'nursery.plan' || one === 'nursery.release');
	const query = nurseries.length > 1 && nursery ? `?nursery=${nursery}` : '';
	return (
		<div className="mb-7 grid gap-4">
			<nav aria-label="Nursery" className="flex flex-wrap gap-2">
				{tabs
					.filter(([key]) => on(key))
					.map(([key, href, name]) => (
						<Link
							key={key}
							href={key === 'check' || key === 'stock' ? href : href + query}
							aria-current={at === key ? 'page' : undefined}
							className={`flex min-h-12 items-center rounded-xl px-4 text-lg font-semibold ${at === key ? 'bg-soil text-white' : 'bg-mist'}`}
						>
							{name}
						</Link>
					))}
			</nav>
			{nurseries.length > 1 && (
				<label className="flex flex-wrap items-center gap-3 text-lg font-semibold">
					Nursery
					<select
						value={nursery ?? ''}
						onChange={(event) => router.get(window.location.pathname, { nursery: event.target.value })}
						className="min-h-12 min-w-0 rounded-xl border-2 border-soil-soft bg-white px-3 font-normal"
					>
						{nurseries.map((one) => (
							<option key={one.id} value={one.id}>
								{one.name}
							</option>
						))}
					</select>
				</label>
			)}
		</div>
	);
}

/** One sentence about where a batch stands. */
export const standing = (one: Batch, today: string) =>
	one.state === 'planned'
		? `Sow ${inDays(one.sow, today)}`
		: one.state === 'ready'
			? one.old < today
				? 'Too old to plant'
				: `Plant before ${shortDay(one.old)}`
			: one.state === 'stopped'
				? 'These plants cannot leave'
				: one.state === 'ended'
					? 'Finished'
					: one.ready > today
						? `Ready ${inDays(one.ready, today)}`
						: 'Ready for the check';

export const look = (one: Batch) =>
	one.state === 'planned'
		? 'plan'
		: one.state === 'ready'
			? 'ready'
			: one.state === 'stopped'
				? 'stop'
				: 'grows';

export const TrayOf = ({ one, today, className }: { one: Batch; today: string; className?: string }) => (
	<Tray
		part={grown(one, today)}
		full={full(one)}
		look={look(one)}
		bags={one.way.cells === 1}
		className={className}
		label={`${Math.round(grown(one, today) * 100)} of 100 on the way to ready, ${one.counted ? `${Math.round(full(one) * 100)} of 100 seeds came up` : 'not counted yet'}`}
	/>
);

export function BatchCard({ one, today }: { one: Batch; today: string }) {
	return (
		<Link
			href={`/hq/nursery/batches/${one.id}`}
			className="flex h-full flex-col overflow-hidden rounded-[28px] border-2 border-line hover:border-soil"
		>
			<span
				className={`block px-5 pt-5 ${one.state === 'stopped' ? 'bg-tomato-soft' : one.state === 'ready' ? 'bg-spinach-soft' : 'bg-maize-soft'}`}
			>
				<TrayOf one={one} today={today} className="-mb-1" />
			</span>
			<span className="grid gap-1.5 p-4 leading-snug">
				<span className="flex items-center gap-2.5">
					<Picture name={one.picture} size={38} />
					<strong className="min-w-0 flex-1 text-xl">{one.name}</strong>
				</span>
				<span className="text-lg">{standing(one, today)}</span>
				<span>
					{one.counted ? plants(one.alive) : `${trays(one.trays, one.way.cells)}, ${number(one.seeds)} seeds`}
				</span>
				<span className="flex flex-wrap items-center justify-between gap-2">
					<Status kind={states[one.state].kind}>{states[one.state].name}</Status>
					<span className="tabular-nums">{one.code}</span>
				</span>
			</span>
		</Link>
	);
}

const select = 'min-h-14 w-full rounded-xl border-2 border-soil-soft bg-white px-3 text-lg font-normal';

/** The questions of one job. Only what is really needed, and never more than four. */
export function WorkPanel({
	about,
	batch,
	step,
	places,
	lots,
	sprays,
	today,
	onClose,
}: {
	about: Exclude<About, 'water'>;
	batch: Batch;
	step?: string | null;
	places: Place[];
	lots: Lot[];
	sprays: Spray[];
	today: string;
	onClose: () => void;
}) {
	const seed = lots.filter((one) => one.crop === batch.crop && !one.old);
	const name = batch.name.toLowerCase();
	const now = batch.way.steps.find((one) => one.key === step);
	const outside = places.filter((one) => one.id !== batch.place);
	const [data, setData] = useState({
		day: today,
		lot: seed[0]?.id ?? '',
		place: about === 'move' ? (outside.find((one) => one.kind === 'shade')?.id ?? '') : (places[0]?.id ?? ''),
		trays: String(batch.trays),
		alive: '',
		plants: '',
		reason: '',
		spray: '',
		wait: '',
		step: step ?? '',
	});
	const [errors, setErrors] = useState<Record<string, string>>({});
	const [busy, setBusy] = useState(false);
	const change = (more: Partial<typeof data>) => setData({ ...data, ...more });
	const send = (event: FormEvent) => {
		event.preventDefault();
		setBusy(true);
		router.post(
			`/hq/nursery/do/${about}`,
			{ ...data, of: batch.id, alive: data.alive === '' ? null : data.alive },
			{
				preserveScroll: true,
				preserveState: true,
				onSuccess: onClose,
				onError: setErrors,
				onFinish: () => setBusy(false),
			},
		);
	};
	const title = {
		sow: `Sow ${name}`,
		feed: `Feed the ${name}`,
		spray: `Spray the ${name}`,
		count: `How many ${name} plants?`,
		move: `Where does the ${name} go?`,
		step: now?.name ?? 'Done',
		lose: 'How many are gone?',
	}[about];
	const chosen = seed.find((one) => one.id === data.lot);
	const needs = Number(data.trays) * batch.way.cells;
	const wrong = errors.work ?? errors.of ?? errors.day ?? errors.reason ?? errors.step;
	return (
		<Panel title={title} onClose={onClose}>
			<form onSubmit={send} className="grid gap-5">
				{about === 'sow' && seed.length === 0 && (
					<p className="rounded-2xl bg-tomato-soft p-4 text-lg">
						There is no good seed of {name} in the store. Ask the nursery manager.
					</p>
				)}
				{about === 'sow' && seed.length > 0 && (
					<>
						<label className="grid gap-1.5 text-lg font-semibold">
							Number on the packet
							<select
								value={data.lot}
								onChange={(event) => change({ lot: event.target.value })}
								className={select}
							>
								{seed.map((one) => (
									<option key={one.id} value={one.id}>
										{[one.number, one.variety, `${number(one.left)} seeds`].filter(Boolean).join(', ')}
									</option>
								))}
							</select>
						</label>
						<Field
							label={batch.way.cells === 1 ? 'How many bags?' : 'How many trays?'}
							inputMode="numeric"
							value={data.trays}
							onChange={(event) => change({ trays: event.target.value.replace(/\D/g, '') })}
							error={errors.trays}
							help={
								chosen && needs > 0
									? `${number(needs)} seeds. ${number(Math.max(0, chosen.left - needs))} stay in the store.`
									: undefined
							}
						/>
					</>
				)}
				{(about === 'sow' || about === 'move') && (
					<fieldset className="grid gap-2">
						<legend className="mb-1.5 text-lg font-semibold">Where?</legend>
						<div className="grid grid-cols-2 gap-2.5">
							{(about === 'move' ? outside : places).map((one) => (
								<button
									key={one.id}
									type="button"
									aria-pressed={data.place === one.id}
									onClick={() => change({ place: one.id })}
									className={`flex min-h-24 flex-col items-center justify-center gap-1 rounded-2xl border-3 p-2 text-center leading-tight font-semibold ${data.place === one.id ? 'border-spinach bg-spinach-soft' : 'border-line'}`}
								>
									<Picture name={kinds[one.kind].picture} size={44} />
									{one.name}
								</button>
							))}
						</div>
						{errors.place && (
							<p role="alert" className="font-semibold text-tomato-dark">
								{errors.place}
							</p>
						)}
					</fieldset>
				)}
				{(about === 'count' || (about === 'step' && step === 'look')) && (
					<>
						{batch.way.cells > 1 && about === 'count' && (
							<p className="text-lg">
								Count three trays, and take the middle one times {number(batch.trays)}.
							</p>
						)}
						<Field
							label="Good plants"
							inputMode="numeric"
							value={data.alive}
							onChange={(event) => change({ alive: event.target.value.replace(/\D/g, '') })}
							error={errors.alive}
							help={`Of ${number(about === 'count' ? batch.seeds : batch.alive)}`}
						/>
						{data.alive !== '' && batch.way.cells > 1 && (
							<p className="text-lg">
								That is{' '}
								<strong>{Math.round((Number(data.alive) / Math.max(1, batch.trays)) * 10) / 10}</strong> in
								one tray of {batch.way.cells}.
							</p>
						)}
					</>
				)}
				{about === 'step' && step !== 'look' && (
					<p className="text-lg">Is this done for all {plants(batch.alive)}?</p>
				)}
				{about === 'lose' && (
					<>
						<Field
							label="Plants"
							inputMode="numeric"
							value={data.plants}
							onChange={(event) => change({ plants: event.target.value.replace(/\D/g, '') })}
							error={errors.plants}
							help={`Of ${number(batch.alive)}`}
						/>
						<fieldset>
							<legend className="mb-2 text-lg font-semibold">Why?</legend>
							<div className="grid grid-cols-3 gap-2.5">
								{Object.entries(losses).map(([key, one]) => (
									<button
										key={key}
										type="button"
										aria-pressed={data.reason === key}
										onClick={() => change({ reason: key })}
										className={`flex min-h-24 flex-col items-center justify-center gap-1 rounded-2xl border-3 p-1 font-semibold ${data.reason === key ? 'border-spinach bg-spinach-soft' : 'border-line'}`}
									>
										<Picture name={one.picture} size={42} />
										{one.name}
									</button>
								))}
							</div>
						</fieldset>
					</>
				)}
				{about === 'spray' && (
					<>
						<label className="grid gap-1.5 text-lg font-semibold">
							Name on the bottle
							<input
								list="sprays"
								value={data.spray}
								onChange={(event) => {
									const known = sprays.find((one) => one.name === event.target.value);
									change({ spray: event.target.value, ...(known ? { wait: String(known.wait) } : {}) });
								}}
								className={select}
							/>
							<datalist id="sprays">
								{sprays.map((one) => (
									<option key={one.name} value={one.name} />
								))}
							</datalist>
						</label>
						{errors.spray && (
							<p role="alert" className="font-semibold text-tomato-dark">
								{errors.spray}
							</p>
						)}
						<Field
							label="Waiting days on the label"
							inputMode="numeric"
							value={data.wait}
							onChange={(event) => change({ wait: event.target.value.replace(/\D/g, '') })}
							error={errors.wait}
							help="They go along with the plants to the farmer."
						/>
					</>
				)}
				<label className="grid gap-1.5 text-lg font-semibold">
					Day
					<input
						type="date"
						value={data.day}
						max={today}
						onChange={(event) => change({ day: event.target.value })}
						className={select}
					/>
				</label>
				{wrong && (
					<p
						role="alert"
						className="flex gap-2 rounded-2xl bg-tomato-soft p-3 text-lg font-semibold text-tomato-dark"
					>
						<TriangleAlert size={22} aria-hidden="true" className="mt-0.5 flex-none" />
						{wrong}
					</p>
				)}
				<Button type="submit" large icon={Check} busy={busy} disabled={about === 'sow' && seed.length === 0}>
					{about === 'step' && step !== 'look' ? 'Yes, it is done' : 'Save'}
				</Button>
			</form>
		</Panel>
	);
}

/** From sowing to planting, with today on it. */
export function Line({ one, today }: { one: Batch; today: string }) {
	const start = one.sown ?? one.sow;
	const all = Math.max(1, between(start, one.old));
	const at = (day: string) => `${Math.min(100, Math.max(0, (between(start, day) / all) * 100))}%`;
	return (
		<div className="my-2">
			<div className="relative h-7 overflow-hidden rounded-full bg-maize-soft">
				<span className="absolute inset-y-0 right-0 bg-spinach" style={{ left: at(one.ready) }} />
				{one.state !== 'planned' && (
					<span className="absolute inset-y-0 left-0 bg-maize" style={{ width: at(today) }} />
				)}
				{one.state !== 'planned' && (
					<span className="absolute inset-y-0 w-1.5 -translate-x-1/2 bg-soil" style={{ left: at(today) }} />
				)}
			</div>
			<dl className="mt-2 flex justify-between gap-3 leading-tight">
				{[
					['Sown', start],
					['Ready', one.ready],
					['Plant before', one.old],
				].map(([name, day]) => (
					<div key={name} className="last:text-right">
						<dt className="flex items-center gap-1.5">
							{name === 'Ready' && <span className="size-3.5 rounded bg-spinach" />}
							{name === 'Sown' && one.sown === null ? 'Sow' : name}
						</dt>
						<dd className="font-semibold">{shortDay(day ?? '', one.way.ready_days > 300)}</dd>
					</div>
				))}
			</dl>
		</div>
	);
}
