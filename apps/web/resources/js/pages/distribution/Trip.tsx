import { router } from '@inertiajs/react';
import { Check, Printer, Trash2, TriangleAlert, Undo2 } from 'lucide-react';
import { useState } from 'react';
import { Office } from '@/layouts/Office';
import { much, type Person, proofs } from '@/lib/giving';
import { number, shortDay } from '@/lib/nursery';
import { Button } from '@/ui/Button';
import { Field } from '@/ui/Field';
import { GivingTabs } from '@/ui/GivingTabs';
import { Panel } from '@/ui/Panel';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';

interface Stop {
	id: string;
	place: string;
	time: string | null;
	ward: string;
	done: boolean;
	people: Person[];
}

export default function Trip({
	trip,
	told,
	can,
	today,
}: {
	trip: {
		id: string;
		day: string;
		car: string | null;
		state: 'planned' | 'driving' | 'done';
		from: string;
		driver: string;
		loaded: Record<string, number>;
		stops: Stop[];
	};
	told: { people: number; example: boolean; asks: boolean } | null;
	can: { plan: boolean };
	today: string;
}) {
	const [open, setOpen] = useState<Person | null>(null);
	const [data, setData] = useState({ got: '', broken: '0' });
	const [errors, setErrors] = useState<Record<string, string>>({});
	const all = trip.stops.flatMap((one) => one.people);
	const came = all.filter((one) => one.state === 'given').length;
	const load = [
		...all
			.reduce((map, one) => {
				const so = map.get(one.load);
				return map.set(one.load, { ...one, amount: (so?.amount ?? 0) + one.amount });
			}, new Map<string, Person>())
			.values(),
	];
	const options = { preserveScroll: true, onError: setErrors, onSuccess: () => setErrors({}) };
	return (
		<Office
			title={`${trip.driver}, ${shortDay(trip.day, true)}`}
			lead={
				trip.state === 'planned'
					? `From ${trip.from}. The driver did not start yet.`
					: `${came} of ${all.length} handed over.`
			}
		>
			<div className="print:hidden">
				<GivingTabs at="trips" />
			</div>
			{errors.work && (
				<p role="alert" className="mb-5 rounded-2xl bg-tomato-soft p-4 text-lg font-semibold">
					{errors.work}
				</p>
			)}
			<div className="mb-8 h-6 overflow-hidden rounded-full bg-line print:hidden">
				<div
					className="h-full rounded-full bg-spinach"
					style={{ width: `${(came / Math.max(1, all.length)) * 100}%` }}
				/>
			</div>
			<section className="mb-8">
				<h2 className="mb-3 text-2xl">In the car</h2>
				<ul className="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
					{load.map((one) => {
						const has = trip.loaded[one.load];
						return (
							<li key={one.load} className="flex items-center gap-4 rounded-3xl bg-mist p-4">
								<Picture name={one.picture} size={52} />
								<span className="leading-snug">
									<strong className="block text-xl">{much(one.amount, one.unit)}</strong>
									<span className="block">
										{[one.what, one.load.startsWith('B-') && one.load].filter(Boolean).join(', ')}
									</span>
									{has !== undefined && (
										<Status kind={has >= one.amount ? 'good' : 'bad'}>
											{has >= one.amount ? 'All loaded' : `Only ${number(has)} loaded`}
										</Status>
									)}
								</span>
							</li>
						);
					})}
				</ul>
			</section>
			{told && (
				<p className="mb-8 rounded-3xl bg-water-soft p-4 text-lg print:hidden">
					{told.asks
						? 'The SMS waits for a second person, because it goes to many farmers.'
						: `${told.people} ${told.people === 1 ? 'farmer hears' : 'farmers hear'} it by SMS${told.example ? ' (an example, nothing went out)' : ''}. Tell the others yourself.`}
				</p>
			)}
			<ol className="grid gap-7">
				{trip.stops.map((stop, n) => {
					const waits = stop.people.filter((one) => one.state === 'set').length;
					return (
						<li key={stop.id} className="rounded-[32px] border-2 border-line p-5 print:break-inside-avoid">
							<div className="mb-4 flex flex-wrap items-center gap-4">
								<span
									className={`grid size-14 flex-none place-items-center rounded-full text-2xl font-bold ${stop.done ? 'bg-spinach text-white' : 'bg-maize'}`}
								>
									{stop.done ? <Check size={30} strokeWidth={3.2} aria-label="Done" /> : n + 1}
								</span>
								<div className="min-w-40 flex-1 leading-tight">
									<h2 className="text-2xl">{stop.place}</h2>
									<p className="text-lg">{[stop.ward, stop.time].filter(Boolean).join(', ')}</p>
								</div>
								{can.plan && !stop.done && trip.state !== 'planned' && (
									<Button
										tone="quiet"
										icon={Undo2}
										className="print:hidden"
										onClick={() => router.post(`/hq/giving/stops/${stop.id}`, {}, options)}
									>
										{waits === 0 ? 'Finish' : `${waits} did not come`}
									</Button>
								)}
							</div>
							<ul className="grid gap-1.5">
								{stop.people.map((one) => (
									<li
										key={one.id}
										className="flex flex-wrap items-center gap-x-4 gap-y-1.5 rounded-2xl bg-mist px-4 py-2.5 text-lg"
									>
										<Picture name={one.picture} size={36} />
										<span className="min-w-44 flex-1 leading-snug">
											<strong className="block">{one.name}</strong>
											{[
												one.number,
												much(one.got ?? one.amount, one.unit),
												one.broken > 0 && `${one.broken} broken`,
											]
												.filter(Boolean)
												.join(', ')}
											{one.proof && (
												<span className="block">{`${proofs[one.proof]}${one.by ? ` ${one.by}` : ''}`}</span>
											)}
										</span>
										{one.sign && (
											<svg
												viewBox="0 0 300 120"
												role="img"
												aria-label={`Signature of ${one.name}`}
												className="h-14 w-36 rounded-xl bg-white"
											>
												<path
													d={one.sign}
													className="fill-none stroke-soil"
													strokeWidth="5"
													strokeLinecap="round"
												/>
											</svg>
										)}
										{one.state === 'given' ? (
											<Status kind="good">Has it</Status>
										) : one.state === 'back' ? (
											<Status kind="bad">{one.stopped ? 'Stopped' : 'Did not come'}</Status>
										) : (
											<Status kind="none">Waits</Status>
										)}
										{can.plan && one.state !== 'given' && !one.stopped && (
											<Button
												tone="quiet"
												className="print:hidden"
												aria-label={`Hand over to ${one.name}`}
												onClick={() => {
													setData({ got: String(one.amount), broken: '0' });
													setOpen(one);
												}}
											>
												Hand over
											</Button>
										)}
									</li>
								))}
							</ul>
						</li>
					);
				})}
			</ol>
			<div className="mt-8 flex flex-wrap gap-3 print:hidden">
				<Button large tone="quiet" icon={Printer} onClick={() => window.print()}>
					Print the list
				</Button>
				{can.plan && trip.state === 'planned' && trip.day >= today && (
					<Button
						large
						tone="quiet"
						icon={Trash2}
						onClick={() => router.post(`/hq/giving/trips/${trip.id}/cancel`, {}, options)}
					>
						This car does not go
					</Button>
				)}
			</div>
			{open && (
				<Panel title={`Hand over to ${open.name}`} onClose={() => setOpen(null)}>
					<form
						className="grid gap-5"
						onSubmit={(event) => {
							event.preventDefault();
							router.post(`/hq/giving/give/${open.id}`, data, {
								...options,
								onSuccess: () => {
									setErrors({});
									setOpen(null);
								},
							});
						}}
					>
						<p className="text-lg">
							Only when somebody fetched it here, or the phone of the driver does not work. Your name stands
							next to it.
						</p>
						<Field
							label="How many"
							inputMode="numeric"
							value={data.got}
							onChange={(event) => setData({ ...data, got: event.target.value.replace(/\D/g, '') })}
							error={errors.got ?? errors.work}
							help={`Of ${much(open.amount, open.unit)}`}
						/>
						<Field
							label="Broken"
							inputMode="numeric"
							value={data.broken}
							onChange={(event) => setData({ ...data, broken: event.target.value.replace(/\D/g, '') })}
							error={errors.broken}
						/>
						<Button type="submit" large icon={Check}>
							Handed over
						</Button>
					</form>
				</Panel>
			)}
			{all.some((one) => one.stopped) && (
				<p className="mt-6 flex gap-3 rounded-3xl bg-tomato-soft p-4 text-lg font-semibold">
					<TriangleAlert size={26} aria-hidden="true" className="flex-none" />
					Some plants were stopped. Do not hand them over.
				</p>
			)}
		</Office>
	);
}
