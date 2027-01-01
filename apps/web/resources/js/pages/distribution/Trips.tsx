import { Link, router } from '@inertiajs/react';
import { Check, TriangleAlert, Truck } from 'lucide-react';
import { useState } from 'react';
import { Office } from '@/layouts/Office';
import { much, type Thing } from '@/lib/giving';
import { shortDay } from '@/lib/nursery';
import { Button } from '@/ui/Button';
import { GivingTabs } from '@/ui/GivingTabs';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';

interface Wait {
	key: string;
	area: string | null;
	nursery: string | null;
	name: string;
	farmers: number;
	load: (Thing & { amount: number })[];
}
const input = 'min-h-14 w-full rounded-xl border-2 border-soil-soft bg-white px-3 text-lg font-normal';

export default function Trips({
	nurseries,
	nursery,
	waits,
	places,
	drivers,
	trips,
	next,
	today,
}: {
	nurseries: { id: string; name: string }[];
	nursery: { id: string; name: string } | null;
	waits: Wait[];
	places: Record<string, string>;
	drivers: { id: string; name: string }[];
	trips: {
		id: string;
		day: string;
		driver: string;
		state: 'planned' | 'driving' | 'done';
		late: boolean;
		stops: { name: string; done: boolean }[];
	}[];
	next: string | null;
	today: string;
}) {
	const tomorrow = new Date(`${today}T12:00:00Z`);
	tomorrow.setUTCDate(tomorrow.getUTCDate() + 1);
	const [data, setData] = useState({
		day: tomorrow.toISOString().slice(0, 10),
		driver: drivers[0]?.id ?? '',
		car: '',
		tell: true,
	});
	// In the order in which somebody presses them. That is the way of the car.
	const [stops, setStops] = useState<{ key: string; place: string; time: string }[]>([]);
	const [errors, setErrors] = useState<Record<string, string>>({});
	const [busy, setBusy] = useState(false);
	const press = (one: Wait) =>
		setStops(
			stops.some((it) => it.key === one.key)
				? stops.filter((it) => it.key !== one.key)
				: [...stops, { key: one.key, place: places[one.key] ?? (one.nursery ? one.name : ''), time: '' }],
		);
	const change = (key: string, more: object) =>
		setStops(stops.map((one) => (one.key === key ? { ...one, ...more } : one)));
	const save = () => {
		setBusy(true);
		router.post(
			`/hq/giving/${nursery?.id}/trips`,
			{
				...data,
				stops: stops.map((one) => {
					const wait = waits.find((it) => it.key === one.key);
					return {
						area: wait?.area ?? null,
						nursery: wait?.nursery ?? null,
						place: one.place,
						time: one.time || null,
					};
				}),
			},
			{ onError: setErrors, onFinish: () => setBusy(false) },
		);
	};
	const wrong = Object.values(errors)[0];
	return (
		<Office
			title="Cars"
			lead={
				waits.length === 0
					? 'Nothing waits for a car.'
					: `${waits.length} ${waits.length === 1 ? 'place waits' : 'places wait'} for a car.`
			}
		>
			<GivingTabs at="trips" nurseries={nurseries} nursery={nursery?.id} />
			{waits.length > 0 && (
				<section className="mb-10">
					<h2 className="text-2xl">Where does the car go?</h2>
					<p className="mt-1 mb-4 text-lg">Press the places in the order of the road.</p>
					<ul className="grid grid-cols-1 gap-3 lg:grid-cols-2">
						{waits.map((one) => {
							const turn = stops.findIndex((it) => it.key === one.key);
							const stop = stops[turn];
							return (
								<li
									key={one.key}
									className={`rounded-[28px] border-3 p-4 ${stop ? 'border-spinach bg-spinach-soft' : 'border-line'}`}
								>
									<button
										type="button"
										aria-pressed={turn >= 0}
										onClick={() => press(one)}
										className="flex w-full items-center gap-4 text-left"
									>
										<span
											className={`grid size-14 flex-none place-items-center rounded-full text-2xl font-bold ${stop ? 'bg-spinach text-white' : 'border-3 border-soil-soft'}`}
										>
											{stop ? turn + 1 : <Truck size={26} aria-hidden="true" />}
										</span>
										<span className="min-w-0 flex-1 leading-snug">
											<strong className="block text-xl">{one.name}</strong>
											<span className="block text-lg">
												{one.nursery
													? 'Another nursery'
													: `${one.farmers} ${one.farmers === 1 ? 'farmer' : 'farmers'}`}
											</span>
											<span className="mt-1 flex flex-wrap gap-x-4 gap-y-1">
												{one.load.map((it) => (
													<span key={it.key} className="flex items-center gap-1.5">
														<Picture name={it.picture} size={26} />
														{`${much(it.amount, it.unit)}, ${it.name.toLowerCase()}`}
													</span>
												))}
											</span>
										</span>
									</button>
									{stop && (
										<div className="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-[1fr_150px]">
											<label className="grid gap-1 font-semibold">
												Where do they come?
												<input
													value={stop.place}
													onChange={(event) => change(one.key, { place: event.target.value })}
													className={input}
												/>
											</label>
											<label className="grid gap-1 font-semibold">
												Time
												<input
													type="time"
													value={stop.time}
													onChange={(event) => change(one.key, { time: event.target.value })}
													className={input}
												/>
											</label>
										</div>
									)}
								</li>
							);
						})}
					</ul>
					{stops.length > 0 && (
						<div className="mt-5 grid gap-5 rounded-[28px] bg-mist p-5">
							<div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
								<label className="grid gap-1.5 text-lg font-semibold">
									Day
									<input
										type="date"
										min={today}
										value={data.day}
										onChange={(event) => setData({ ...data, day: event.target.value })}
										className={input}
									/>
								</label>
								<label className="grid gap-1.5 text-lg font-semibold">
									Driver
									<select
										value={data.driver}
										onChange={(event) => setData({ ...data, driver: event.target.value })}
										className={input}
									>
										{drivers.length === 0 && <option value="">Nobody yet</option>}
										{drivers.map((one) => (
											<option key={one.id} value={one.id}>
												{one.name}
											</option>
										))}
									</select>
								</label>
								<label className="grid gap-1.5 text-lg font-semibold">
									Number of the car
									<input
										value={data.car}
										onChange={(event) => setData({ ...data, car: event.target.value })}
										className={input}
									/>
								</label>
							</div>
							<label className="flex min-h-12 items-center gap-3 text-lg font-semibold">
								<input
									type="checkbox"
									checked={data.tell}
									onChange={(event) => setData({ ...data, tell: event.target.checked })}
									className="size-7 accent-spinach"
								/>
								Tell these farmers by SMS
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
							<Button large icon={Check} busy={busy} onClick={save} className="w-full sm:w-fit">
								Give it to the driver
							</Button>
						</div>
					)}
				</section>
			)}
			<section>
				<h2 className="mb-3 text-2xl">All cars</h2>
				{trips.length === 0 && <p className="rounded-3xl bg-mist p-6 text-lg">No car went out yet.</p>}
				<ul className="grid gap-3">
					{trips.map((one) => (
						<li key={one.id}>
							<Link
								href={`/hq/giving/trips/${one.id}`}
								className="flex flex-wrap items-center gap-x-5 gap-y-2 rounded-3xl border-2 border-line p-4 text-lg hover:border-soil"
							>
								<Picture name="truck" size={48} />
								<span className="min-w-40 flex-1 leading-snug">
									<strong className="block text-xl">{shortDay(one.day, true)}</strong>
									{`${one.driver}: ${one.stops.map((it) => it.name).join(', ')}`}
								</span>
								<Status
									kind={
										one.late
											? 'bad'
											: one.state === 'done'
												? 'good'
												: one.state === 'driving'
													? 'wait'
													: 'none'
									}
								>
									{one.late
										? 'Not finished'
										: one.state === 'done'
											? 'Done'
											: one.state === 'driving'
												? 'On the way'
												: 'Planned'}
								</Status>
							</Link>
						</li>
					))}
				</ul>
				{next && (
					<Link
						href={next}
						className="mt-5 inline-flex min-h-13 items-center rounded-xl border-2 border-soil px-6 text-lg font-semibold"
					>
						Older ones
					</Link>
				)}
			</section>
		</Office>
	);
}
