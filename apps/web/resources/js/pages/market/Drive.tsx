import { router } from '@inertiajs/react';
import { Check, DoorClosed, Phone, Printer, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { Office } from '@/layouts/Office';
import { type FetchLoad, type OrderData, whys } from '@/lib/market';
import { shortDay } from '@/lib/nursery';
import { exact } from '@/lib/weighing';
import { Button } from '@/ui/Button';
import { Field } from '@/ui/Field';
import { GradeMark } from '@/ui/GradeMark';
import { HowMuch, MarketTabs, Problem, Signature } from '@/ui/MarketParts';
import { Panel } from '@/ui/Panel';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';

type Stop = OrderData & {
	buyer: string;
	kind: string;
	phone: string;
	address: string;
	area: string;
	taken: string | null;
	sign: string | null;
};

/** One car: first what to fetch, then where to bring it. The driver has the same list on the phone. */
export default function Drive({
	drive,
	loads,
	stops,
	can,
}: {
	drive: {
		id: string;
		driver: string;
		day: string;
		car: string | null;
		state: 'planned' | 'driving' | 'done';
	};
	loads: FetchLoad[];
	stops: Stop[];
	can: boolean;
}) {
	const [open, setOpen] = useState<Stop | null>(null);
	const [lines, setLines] = useState<Record<string, { got: number; why: string }>>({});
	const [name, setName] = useState('');
	const [errors, setErrors] = useState<Record<string, string>>({});
	const close = () => {
		setOpen(null);
		setErrors({});
	};
	const options = { preserveScroll: true, onError: setErrors, onSuccess: close };
	const places = [...new Set(loads.map((one) => `${one.place}, ${one.ward}`))];
	const came = stops.filter((one) => one.state === 'done').length;
	const fetched = loads.every((one) => one.has !== null);
	return (
		<Office
			title={`${drive.driver}, ${shortDay(drive.day)}`}
			lead={
				drive.state === 'done'
					? 'Every buyer has the food.'
					: fetched
						? `${came} of ${stops.length} buyers have it.`
						: `Fetch the food at ${places.length} ${places.length === 1 ? 'place' : 'places'}, then bring it to ${stops.length} ${stops.length === 1 ? 'buyer' : 'buyers'}.`
			}
		>
			{can && <MarketTabs at="orders" />}
			<Problem text={open ? undefined : Object.values(errors)[0]} />
			<h2 className="mb-3 text-2xl">1. Fetch it</h2>
			<ul className="mb-9 grid gap-4">
				{places.map((place) => (
					<li key={place} className="rounded-[28px] bg-maize-soft p-4 print:break-inside-avoid sm:p-5">
						<h3 className="mb-3 text-xl">{place}</h3>
						<ul className="grid gap-2.5">
							{loads
								.filter((one) => `${one.place}, ${one.ward}` === place)
								.map((one) => (
									<li
										key={one.number}
										className="flex flex-wrap items-center gap-x-4 gap-y-2 rounded-2xl bg-white p-3 text-lg"
									>
										<Picture name={one.picture} size={46} />
										<GradeMark grade={one.grade} size={36} />
										<span className="min-w-0 flex-1 basis-36 leading-snug">
											<strong className="block text-xl">{`${exact(one.amount, one.unit)}, ${one.name.toLowerCase()}`}</strong>
											<span className="tabular-nums">{one.number}</span>
										</span>
										{one.has === null ? (
											<Button
												tone="strong"
												icon={Check}
												className="min-h-13 print:hidden"
												aria-label={`${one.name} ${one.number} is in the car`}
												onClick={() =>
													router.post(
														`/hq/market/drives/${drive.id}/load`,
														{ offer: one.number, amount: one.amount },
														options,
													)
												}
											>
												In the car
											</Button>
										) : (
											<Status kind={one.has >= one.amount ? 'good' : 'bad'}>
												{one.has >= one.amount ? 'In the car' : `Only ${one.has} were there`}
											</Status>
										)}
									</li>
								))}
						</ul>
					</li>
				))}
			</ul>
			<h2 className="mb-3 text-2xl">2. Bring it</h2>
			<ol className="grid gap-4">
				{stops.map((one, n) => (
					<li
						key={one.id}
						aria-label={one.buyer}
						className={`rounded-[28px] border-2 p-4 print:break-inside-avoid sm:p-5 ${one.state === 'done' ? 'border-spinach' : 'border-line'}`}
					>
						<div className="mb-3 flex flex-wrap items-center gap-4">
							<span
								className={`grid size-13 flex-none place-items-center rounded-full text-2xl font-bold ${one.state === 'done' ? 'bg-spinach text-white' : 'bg-maize'}`}
							>
								{one.state === 'done' ? <Check size={28} strokeWidth={3.2} aria-label="Done" /> : n + 1}
							</span>
							<div className="min-w-0 flex-1 basis-44 text-lg leading-tight">
								<h3 className="text-2xl">{one.buyer}</h3>
								{`${one.address}, ${one.area}`}
								{one.note && <span className="block font-semibold">{`"${one.note}"`}</span>}
							</div>
							<a
								href={`tel:${one.phone}`}
								aria-label={`Call ${one.buyer}`}
								className="grid size-12 flex-none place-items-center rounded-xl bg-soil text-white print:hidden"
							>
								<Phone size={22} aria-hidden="true" />
							</a>
						</div>
						<ul className="grid gap-1.5">
							{one.lines
								.filter((line) => line.amount > 0)
								.map((line) => (
									<li key={line.id} className="flex items-center gap-3 rounded-2xl bg-mist px-3 py-2 text-lg">
										<Picture name={line.picture} size={36} />
										<span className="flex-1 font-semibold">{line.name}</span>
										<GradeMark grade={line.grade} size={30} />
										<strong className="tabular-nums">{exact(line.got ?? line.amount, line.unit)}</strong>
									</li>
								))}
						</ul>
						{one.state === 'done' ? (
							<div className="mt-3 flex flex-wrap items-center gap-4 text-lg">
								<span>{`${one.taken} took it`}</span>
								{one.sign && one.taken && <Signature path={one.sign} name={one.taken} />}
							</div>
						) : (
							one.state === 'driving' && (
								<div className="mt-3 flex flex-wrap gap-2 print:hidden">
									<Button
										large
										icon={Check}
										className="flex-1"
										aria-label={`Hand over to ${one.buyer}`}
										onClick={() => {
											setLines(
												Object.fromEntries(one.lines.map((it) => [it.id, { got: it.amount, why: 'bad' }])),
											);
											setName('');
											setErrors({});
											setOpen(one);
										}}
									>
										Hand over
									</Button>
									<Button
										large
										tone="quiet"
										icon={DoorClosed}
										aria-label={`Nobody was at ${one.buyer}`}
										onClick={() => router.post(`/hq/market/orders/${one.id}/closed`, {}, options)}
									>
										Nobody there
									</Button>
								</div>
							)
						)}
					</li>
				))}
			</ol>
			<div className="mt-8 flex flex-wrap gap-3 print:hidden">
				<Button large tone="quiet" icon={Printer} onClick={() => window.print()}>
					Print the list
				</Button>
				{can && drive.state === 'planned' && (
					<Button
						large
						tone="quiet"
						icon={Trash2}
						onClick={() => router.post(`/hq/market/drives/${drive.id}/cancel`, {}, options)}
					>
						This car does not go
					</Button>
				)}
			</div>
			{open && (
				<Panel title={`Hand over to ${open.buyer}`} onClose={close}>
					<form
						className="grid gap-5"
						onSubmit={(event) => {
							event.preventDefault();
							router.post(
								`/hq/market/orders/${open.id}/hand`,
								{
									proof: 'name',
									name,
									lines: open.lines
										.filter((line) => line.amount > 0)
										.map((line) => ({
											id: line.id,
											got: lines[line.id]?.got ?? line.amount,
											why: (lines[line.id]?.got ?? line.amount) < line.amount ? lines[line.id]?.why : null,
										})),
								},
								options,
							);
						}}
					>
						<Problem text={errors.work} />
						<ul className="grid max-h-[42dvh] gap-4 overflow-y-auto">
							{open.lines
								.filter((line) => line.amount > 0)
								.map((line) => {
									const now = lines[line.id] ?? { got: line.amount, why: 'bad' };
									return (
										<li key={line.id} className="rounded-3xl bg-mist p-3">
											<p className="mb-2 flex items-center gap-3 text-lg font-semibold">
												<Picture name={line.picture} size={38} />
												{`${line.name}, of ${exact(line.amount, line.unit)} the buyer takes`}
											</p>
											<HowMuch
												label={line.name.toLowerCase()}
												unit={line.unit}
												most={line.amount}
												value={now.got}
												onChange={(got) => setLines({ ...lines, [line.id]: { ...now, got } })}
											/>
											{now.got < line.amount && (
												<div className="mt-2 grid grid-cols-3 gap-2">
													{(['missing', 'bad', 'other'] as const).map((why) => (
														<button
															key={why}
															type="button"
															aria-pressed={now.why === why}
															onClick={() => setLines({ ...lines, [line.id]: { ...now, why } })}
															className={`grid min-h-22 place-items-center content-center rounded-2xl border-3 p-1 text-center leading-tight font-semibold ${now.why === why ? 'border-spinach bg-spinach-soft' : 'border-white bg-white'}`}
														>
															<Picture name={whys[why]?.picture ?? 'hands'} size={34} />
															{whys[why]?.name}
														</button>
													))}
												</div>
											)}
										</li>
									);
								})}
						</ul>
						<Field
							label="Who took it?"
							value={name}
							onChange={(event) => setName(event.target.value)}
							error={errors.name}
						/>
						<Button type="submit" large icon={Check}>
							Handed over
						</Button>
					</form>
				</Panel>
			)}
		</Office>
	);
}
