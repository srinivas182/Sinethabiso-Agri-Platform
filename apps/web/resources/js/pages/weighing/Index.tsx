import { Link, router } from '@inertiajs/react';
import { Check, ChevronRight, Clock, MapPin, Plus, Scale, Trash2 } from 'lucide-react';
import { useState } from 'react';
import type { PictureName } from '@/art/art';
import { Office } from '@/layouts/Office';
import { shortDay } from '@/lib/crops';
import { type Change, total, type Unit } from '@/lib/weighing';
import { Button } from '@/ui/Button';
import { ChangeCard } from '@/ui/ChangeCard';
import { useSend } from '@/ui/FarmParts';
import { Field } from '@/ui/Field';
import { Panel } from '@/ui/Panel';
import { Picture } from '@/ui/Picture';
import { WeighTabs } from '@/ui/WeighTabs';

interface Props {
	range: number;
	product: string | null;
	products: {
		key: string;
		name: string;
		picture: PictureName;
		unit: Unit;
		good: number;
		refused: number;
		waiting: number;
		slips: number;
	}[];
	days: { day: string; net: number }[];
	wards: { name: string; net: number }[];
	places: { name: string; net: number }[];
	queue: number;
	changes: Change[];
	points: { id: string; name: string; ward: string }[];
	wardsToSet: { id: string; name: string }[];
	can: { weigh: boolean; decide: boolean };
}

function PointForm({ wards, onClose }: { wards: Props['wardsToSet']; onClose: () => void }) {
	const { errors, busy, send } = useSend(onClose);
	const [name, setName] = useState('');
	const [ward, setWard] = useState(wards[0]?.id ?? '');
	return (
		<Panel title="New place" onClose={onClose}>
			<form
				className="grid gap-5"
				onSubmit={(event) => {
					event.preventDefault();
					send('/hq/weighing/points', { name, ward });
				}}
			>
				<Field
					label="How do people call it?"
					placeholder="Behind the school"
					value={name}
					maxLength={80}
					onChange={(event) => setName(event.target.value)}
					error={errors.name}
				/>
				{wards.length > 1 && (
					<label className="grid min-w-0 gap-1.5 text-lg font-semibold">
						Ward
						<select
							value={ward}
							onChange={(event) => setWard(event.target.value)}
							className="min-h-14 w-full min-w-0 rounded-xl border-2 border-soil-soft bg-white px-3 font-normal"
						>
							{wards.map((one) => (
								<option key={one.id} value={one.id}>
									{one.name}
								</option>
							))}
						</select>
					</label>
				)}
				<Button type="submit" large icon={Check} busy={busy}>
					Save the place
				</Button>
			</form>
		</Panel>
	);
}

export default function Index(props: Props) {
	const { range, products, days, wards, places, queue, changes, points, can } = props;
	const [adding, setAdding] = useState(false);
	const chosen = products.find((one) => one.key === props.product);
	const go = (more: Record<string, string | number | null>) =>
		router.get(
			'/hq/weighing',
			Object.fromEntries(
				Object.entries({ days: range, product: props.product, ...more }).filter(
					([, value]) => value !== null,
				),
			) as never,
			{ preserveState: true, preserveScroll: true },
		);
	const when = range === 1 ? 'today' : `in ${range} days`;
	const unit = chosen?.unit ?? 'kg';
	const most = Math.max(1, ...days.map((one) => one.net));
	const list = (title: string, rows: { name: string; net: number }[]) => (
		<section>
			<h2 className="mb-4 text-2xl">{title}</h2>
			<ol className="grid gap-2">
				{rows.map((one) => (
					<li
						key={one.name}
						className="flex min-h-14 items-center justify-between gap-4 rounded-2xl border-2 border-line px-4 text-lg"
					>
						<span className="font-semibold">{one.name}</span>
						<span className="font-bold tabular-nums">{total(one.net, unit)}</span>
					</li>
				))}
			</ol>
		</section>
	);
	return (
		<Office
			title="Weighing"
			lead={
				changes.length > 0
					? `${changes.length === 1 ? 'One slip waits' : `${changes.length} slips wait`} for a decision.`
					: chosen
						? `${total(chosen.good + chosen.waiting, unit)} of ${chosen.name.toLowerCase()} ${when}.`
						: `Nothing was weighed ${when}.`
			}
		>
			<WeighTabs at="today" />
			{can.weigh && (
				<Link
					href="/hq/weighing/new"
					className="mb-6 flex min-h-24 items-center gap-5 rounded-3xl bg-maize p-5 text-2xl font-bold"
				>
					<Scale size={44} aria-hidden="true" className="flex-none" />
					<span className="flex-1">Weigh food</span>
					<ChevronRight size={32} aria-hidden="true" className="flex-none" />
				</Link>
			)}
			{changes.length > 0 && (
				<section className="mb-8">
					<h2 className="mb-3 text-2xl">Somebody says it is wrong</h2>
					<ul className="grid gap-3 lg:grid-cols-2">
						{changes.map((one) => (
							<ChangeCard key={one.id} one={one} decide={can.decide} link />
						))}
					</ul>
				</section>
			)}
			{queue > 0 && (
				<Link
					href="/hq/weighing/slips?show=waiting"
					className="mb-7 flex min-h-18 items-center gap-4 rounded-3xl bg-water-soft p-4 text-xl font-bold"
				>
					<Clock size={32} aria-hidden="true" className="flex-none" />
					<span className="flex-1">
						{queue >= 100 ? '100 or more' : queue} {queue === 1 ? 'slip waits' : 'slips wait'} for a grade
					</span>
					<ChevronRight size={28} aria-hidden="true" className="flex-none" />
				</Link>
			)}
			<div className="mb-5 flex flex-wrap gap-2.5">
				{(
					[
						[1, 'Today'],
						[7, '7 days'],
						[30, '30 days'],
					] as const
				).map(([value, name]) => (
					<button
						key={value}
						type="button"
						aria-pressed={range === value}
						onClick={() => go({ days: value })}
						className={`min-h-12 rounded-xl px-5 text-lg font-semibold ${range === value ? 'bg-soil text-white' : 'bg-mist'}`}
					>
						{name}
					</button>
				))}
			</div>
			{products.length === 0 && (
				<div className="grid place-items-center gap-3 rounded-3xl bg-mist p-10 text-center">
					<Picture name="scale" size={130} />
					<p className="text-xl font-bold">Nothing was weighed {when}.</p>
				</div>
			)}
			<div className="mb-7 flex flex-wrap gap-2.5">
				{products.map((one) => (
					<button
						key={one.key}
						type="button"
						aria-pressed={props.product === one.key}
						onClick={() => go({ product: one.key })}
						className={`flex min-h-15 items-center gap-2.5 rounded-2xl border-3 px-3.5 text-left leading-tight ${props.product === one.key ? 'border-soil bg-maize' : 'border-line bg-white'}`}
					>
						<Picture name={one.picture} size={38} />
						<span>
							<span className="block font-semibold">{one.name}</span>
							<span className="block">{total(one.good + one.waiting, one.unit)}</span>
						</span>
					</button>
				))}
			</div>
			{chosen && (
				<>
					<dl className="mb-8 grid grid-cols-2 gap-3 sm:grid-cols-3">
						{(
							[
								['Good', chosen.good, 'bg-spinach-soft'],
								['Waits for a grade', chosen.waiting, 'bg-water-soft'],
								['Refused', chosen.refused, chosen.refused > 0 ? 'bg-tomato-soft' : 'bg-mist'],
							] as const
						).map(([name, net, look]) => (
							<div key={name} className={`rounded-3xl p-5 ${look}`}>
								<dt className="text-lg">{name}</dt>
								<dd className="text-3xl font-bold tabular-nums">{total(net, unit)}</dd>
							</div>
						))}
					</dl>
					{days.length > 0 && (
						<section className="mb-9">
							<h2 className="mb-4 text-2xl">By day</h2>
							<ol className="flex h-56 items-end gap-1 rounded-3xl bg-mist p-4 sm:gap-2">
								{days.map((one, n) => (
									<li
										key={one.day}
										className="flex h-full min-w-0 flex-1 flex-col justify-end gap-1 text-center"
									>
										<span
											aria-hidden="true"
											className={`w-full rounded-t-md ${one.net === most ? 'bg-maize' : 'bg-spinach'}`}
											style={{ height: `${(one.net / most) * 84}%`, minHeight: 3 }}
										/>
										<span className={`text-sm ${range === 7 || n % 7 === 1 ? '' : 'invisible'}`}>
											{Number(one.day.slice(8))}
										</span>
										<span className="sr-only">{`${shortDay(one.day)}: ${total(one.net, unit)}`}</span>
									</li>
								))}
							</ol>
						</section>
					)}
					<div className="grid gap-9 lg:grid-cols-2">
						{list('By place', places)}
						{list('By ward', wards)}
					</div>
				</>
			)}
			{props.wardsToSet.length > 0 && (
				<section className="mt-10 max-w-2xl">
					<h2 className="mb-3 text-2xl">Places to bring food</h2>
					<ul className="mb-4 grid gap-2">
						{points.map((one) => (
							<li
								key={one.id}
								className="flex min-h-14 items-center gap-3 rounded-2xl border-2 border-line pl-4 text-lg leading-tight"
							>
								<MapPin size={22} aria-hidden="true" className="flex-none" />
								<span className="min-w-0 flex-1">
									<strong>{one.name}</strong>, {one.ward}
								</span>
								<button
									type="button"
									aria-label={`Take ${one.name} off the list`}
									onClick={() => router.delete(`/hq/weighing/points/${one.id}`, { preserveScroll: true })}
									className="grid size-13 shrink-0 place-items-center rounded-xl hover:bg-mist"
								>
									<Trash2 size={20} aria-hidden="true" />
								</button>
							</li>
						))}
					</ul>
					<Button tone="quiet" large icon={Plus} onClick={() => setAdding(true)}>
						Add a place
					</Button>
				</section>
			)}
			{adding && <PointForm wards={props.wardsToSet} onClose={() => setAdding(false)} />}
		</Office>
	);
}
