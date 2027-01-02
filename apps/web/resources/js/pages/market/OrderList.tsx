import { Link, router, usePage } from '@inertiajs/react';
import { Check, TriangleAlert, Truck } from 'lucide-react';
import { useState } from 'react';
import { Office } from '@/layouts/Office';
import { dayName, type OrderData, stand } from '@/lib/market';
import { rand } from '@/lib/money';
import { shortDay } from '@/lib/nursery';
import { exact } from '@/lib/weighing';
import { Button } from '@/ui/Button';
import { selectLook } from '@/ui/Choose';
import { Field } from '@/ui/Field';
import { MarketTabs, Problem } from '@/ui/MarketParts';
import { Pages } from '@/ui/Pages';
import { Panel } from '@/ui/Panel';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';

type Row = OrderData & { buyer: string; kind: string; area: string; address: string };
const shows = { plan: 'Needs a car', way: 'On the way', late: 'Must pay', all: 'All orders' };

/** From an order to a car: press the orders in the way the car drives. */
export default function OrderList({
	show,
	orders,
	next,
	before,
	counts,
	drivers,
	drives,
	today,
}: {
	show: keyof typeof shows;
	orders: Row[];
	next: string | null;
	before: string | null;
	counts: { plan: number; way: number };
	drivers: { id: string; name: string; area: string }[];
	drives: {
		id: string;
		driver: string;
		day: string;
		car: string | null;
		state: 'planned' | 'driving' | 'done';
		orders: number;
	}[];
	today: string;
}) {
	const may = usePage<{ may: string[] }>().props.may.includes('market.write');
	const [chosen, setChosen] = useState<string[]>([]);
	const [open, setOpen] = useState(false);
	const [data, setData] = useState({ driver: drivers[0]?.id ?? '', car: '' });
	const [errors, setErrors] = useState<Record<string, string>>({});
	const day = orders.find((one) => one.id === chosen[0])?.day;
	const days = [...new Set(orders.map((one) => one.day))];
	const press = (one: Row) =>
		setChosen(
			chosen.includes(one.id)
				? chosen.filter((id) => id !== one.id)
				: day === undefined || day === one.day
					? [...chosen, one.id]
					: [one.id],
		);
	const late = orders.filter((one) => one.day < today).length;
	const card = (one: Row) => (
		<>
			<span className="flex flex-none -space-x-3">
				{one.lines.slice(0, 3).map((line) => (
					<span key={line.id} className="rounded-full bg-mist p-1 ring-3 ring-white">
						<Picture name={line.picture} size={34} />
					</span>
				))}
			</span>
			<span className="min-w-0 flex-1 basis-44 text-lg leading-snug">
				<strong className="block text-xl">{one.buyer}</strong>
				<span className="block">{`${one.address}, ${one.area}`}</span>
				<span className="block">
					{one.lines
						.map((line) => `${exact(line.got ?? line.amount, line.unit)} ${line.name.toLowerCase()}`)
						.join(', ')}
				</span>
			</span>
			<strong className="text-xl tabular-nums">{rand(one.state === 'done' ? one.due : one.cents)}</strong>
		</>
	);
	return (
		<Office
			title="Orders"
			lead={
				show === 'plan' && late > 0
					? `${late} ${late === 1 ? 'order is' : 'orders are'} late. Send a car today.`
					: counts.plan === 0
						? 'Every order has a car.'
						: `${counts.plan} ${counts.plan === 1 ? 'order needs' : 'orders need'} a car.`
			}
		>
			<MarketTabs at="orders" />
			<nav aria-label="Show" className="mb-6 flex flex-wrap gap-2">
				{(Object.keys(shows) as (keyof typeof shows)[]).map((key) => (
					<Link
						key={key}
						href={`/hq/market/orders?show=${key}`}
						aria-current={show === key ? 'page' : undefined}
						className={`flex min-h-11 items-center gap-2 rounded-xl border-2 px-4 text-lg font-semibold ${show === key ? 'border-soil bg-maize' : 'border-line'}`}
					>
						{shows[key]}
						{key in counts && <span className="tabular-nums">{counts[key as 'plan' | 'way']}</span>}
					</Link>
				))}
			</nav>
			<Problem text={open ? undefined : errors.work} />
			{orders.length === 0 && (
				<div className="grid place-items-center gap-3 rounded-[28px] bg-spinach-soft p-10 text-center">
					<Picture name="truck" size={100} />
					<p className="text-xl font-semibold">
						{show === 'late' ? 'Nobody is late with money.' : 'Nothing is here now.'}
					</p>
				</div>
			)}
			{show === 'plan' && may ? (
				days.map((one) => (
					<section key={one} className="mb-8">
						<h2 className="mb-3 flex items-center gap-3 text-2xl">
							{`For ${dayName(one, today)}`}
							{one < today && <Status kind="bad">Late</Status>}
						</h2>
						<ul className="grid gap-2.5">
							{orders
								.filter((order) => order.day === one)
								.map((order) => {
									const turn = chosen.indexOf(order.id);
									return (
										<li key={order.id} className="flex items-stretch gap-2">
											<button
												type="button"
												aria-pressed={turn >= 0}
												aria-label={`Choose the order of ${order.buyer}`}
												onClick={() => press(order)}
												className={`flex min-w-0 flex-1 flex-wrap items-center gap-x-4 gap-y-2 rounded-3xl border-3 p-3.5 text-left ${turn >= 0 ? 'border-spinach bg-spinach-soft' : 'border-line hover:border-soil'}`}
											>
												<span
													className={`grid size-11 flex-none place-items-center rounded-full text-xl font-bold ${turn >= 0 ? 'bg-spinach text-white' : 'border-3 border-soil-soft'}`}
												>
													{turn >= 0 ? turn + 1 : ''}
												</span>
												{card(order)}
											</button>
											<Link
												href={`/hq/market/orders/${order.id}`}
												aria-label={`Open the order of ${order.buyer}`}
												className="hidden w-16 flex-none place-items-center rounded-3xl bg-mist font-semibold underline underline-offset-4 sm:grid"
											>
												Open
											</Link>
										</li>
									);
								})}
						</ul>
					</section>
				))
			) : (
				<ul className="grid gap-2.5">
					{orders.map((one) => {
						const [kind, word] = stand(one);
						return (
							<li key={one.id}>
								<Link
									href={`/hq/market/orders/${one.id}`}
									className="flex flex-wrap items-center gap-x-4 gap-y-2 rounded-3xl border-2 border-line p-4 hover:border-soil"
								>
									{card(one)}
									<span className="text-right">
										<Status kind={kind}>{word}</Status>
										<span className="block">{shortDay(one.day)}</span>
									</span>
								</Link>
							</li>
						);
					})}
				</ul>
			)}
			<Pages before={before} next={next} />
			{chosen.length > 0 && (
				<div className="sticky bottom-4 z-10 mt-5">
					<Button
						large
						icon={Truck}
						className="min-h-18 w-full shadow-xl"
						onClick={() => {
							setErrors({});
							setOpen(true);
						}}
					>
						{`A car for ${chosen.length} ${chosen.length === 1 ? 'order' : 'orders'}`}
					</Button>
				</div>
			)}
			{drives.length > 0 && (
				<section aria-labelledby="cars" className="mt-10">
					<h2 id="cars" className="mb-3 text-2xl">
						Cars
					</h2>
					<ul className="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
						{drives.map((one) => (
							<li key={one.id}>
								<Link
									href={`/hq/market/drives/${one.id}`}
									className={`flex items-center gap-4 rounded-3xl p-4 text-lg leading-snug ${one.state === 'done' ? 'bg-spinach-soft' : one.state === 'driving' ? 'bg-maize' : 'bg-mist'}`}
								>
									<Picture name="truck" size={56} />
									<span className="min-w-0 flex-1">
										<strong className="block text-xl">{one.driver}</strong>
										{`${shortDay(one.day)}, ${one.orders} ${one.orders === 1 ? 'buyer' : 'buyers'}`}
										<span className="flex items-center gap-1.5 font-semibold">
											{one.state === 'done' && <Check size={20} aria-hidden="true" />}
											{one.state !== 'done' && one.day < today && (
												<TriangleAlert size={20} aria-hidden="true" />
											)}
											{one.state === 'done'
												? 'Everything is there'
												: one.state === 'driving'
													? 'On the way'
													: 'Did not start yet'}
										</span>
									</span>
								</Link>
							</li>
						))}
					</ul>
				</section>
			)}
			{open && day && (
				<Panel
					title={`A car ${dayName(day, today) === 'tomorrow' || dayName(day, today) === 'today' ? dayName(day, today) : `on ${dayName(day, today)}`}`}
					onClose={() => setOpen(false)}
				>
					<form
						className="grid gap-5"
						onSubmit={(event) => {
							event.preventDefault();
							router.post(
								'/hq/market/drives',
								{ ...data, car: data.car || null, day: day < today ? today : day, orders: chosen },
								{ onError: setErrors },
							);
						}}
					>
						<Problem text={errors.work ?? errors.orders ?? errors.day} />
						<label className="text-lg font-semibold">
							Who drives?
							<select
								value={data.driver}
								onChange={(event) => setData({ ...data, driver: event.target.value })}
								className={`mt-1.5 ${selectLook}`}
							>
								{drivers.map((one) => (
									<option key={one.id} value={one.id}>{`${one.name}, ${one.area}`}</option>
								))}
							</select>
						</label>
						{errors.driver && (
							<p role="alert" className="font-semibold text-tomato-dark">
								{errors.driver}
							</p>
						)}
						<Field
							label="Which car? You can leave it empty"
							value={data.car}
							maxLength={40}
							onChange={(event) => setData({ ...data, car: event.target.value })}
							error={errors.car}
						/>
						<Button type="submit" large icon={Check}>
							Send the list to the driver
						</Button>
					</form>
				</Panel>
			)}
		</Office>
	);
}
