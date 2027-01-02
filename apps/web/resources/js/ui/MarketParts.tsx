import { Link, usePage } from '@inertiajs/react';
import { Check, Minus, Plus } from 'lucide-react';
import { useId } from 'react';
import { food, type OrderData, type OrderLine, step, whys } from '@/lib/market';
import { rand } from '@/lib/money';
import { exact } from '@/lib/weighing';
import { GradeMark } from './GradeMark';
import { Picture } from './Picture';

const tabs = [
	['stock', '/hq/market', 'Food', ['market.write', 'payments.see']],
	['orders', '/hq/market/orders', 'Orders', ['market.write', 'payments.see']],
	['prices', '/hq/market/prices', 'Prices', ['market.write', 'payments.see']],
	['buyers', '/hq/market/buyers', 'Buyers', ['market.write']],
	['numbers', '/hq/market/numbers', 'Numbers', ['market.write', 'payments.see', 'reports.see']],
] as const;

export function MarketTabs({ at }: { at: (typeof tabs)[number][0] }) {
	const may = usePage<{ may: string[] }>().props.may;
	const shown = tabs.filter(([, , , rights]) => rights.some((one) => may.includes(one)));
	return shown.length < 2 ? null : (
		<nav aria-label="Market" className="mb-7 flex flex-wrap gap-2 print:hidden">
			{shown.map(([key, href, name]) => (
				<Link
					key={key}
					href={href}
					aria-current={at === key ? 'page' : undefined}
					className={`flex min-h-12 items-center rounded-xl px-4 text-lg font-semibold ${at === key ? 'bg-soil text-white' : 'bg-mist'}`}
				>
					{name}
				</Link>
			))}
		</nav>
	);
}

export const Problem = ({ text }: { text?: string }) =>
	text ? (
		<p role="alert" className="mb-5 rounded-2xl bg-tomato-soft p-4 text-lg font-semibold">
			{text}
		</p>
	) : null;

/** Less, more, or write it. */
export function HowMuch({
	label,
	value,
	onChange,
	unit,
	most,
}: {
	label: string;
	value: number;
	onChange: (value: number) => void;
	unit: 'kg' | 'eggs';
	most?: number;
}) {
	const id = useId();
	const by = step(unit);
	const set = (next: number) => onChange(Math.max(0, most === undefined ? next : Math.min(most, next)));
	const press = 'grid size-13 flex-none place-items-center rounded-xl disabled:opacity-40';
	return (
		<div className="flex items-center gap-1.5 rounded-2xl bg-white p-1.5">
			<button
				type="button"
				aria-label={`Less ${label}`}
				disabled={value <= 0}
				onClick={() => set(value % by === 0 ? value - by : value - (value % by))}
				className={`${press} bg-mist`}
			>
				<Minus size={24} strokeWidth={3} aria-hidden="true" />
			</button>
			<label htmlFor={id} className="sr-only">{`How much ${label}`}</label>
			<span className="flex min-w-0 flex-1 items-baseline justify-center gap-1">
				<input
					id={id}
					inputMode="numeric"
					value={value || ''}
					placeholder="0"
					onChange={(event) => set(Number(event.target.value.replace(/\D/g, '').slice(0, 7)))}
					className="h-13 w-full min-w-0 rounded-lg bg-white text-center text-2xl font-bold tabular-nums"
				/>
			</span>
			<button
				type="button"
				aria-label={`More ${label}`}
				disabled={most !== undefined && value >= most}
				onClick={() => set(value - (value % by) + by)}
				className={`${press} bg-soil text-white`}
			>
				<Plus size={24} strokeWidth={3} aria-hidden="true" />
			</button>
		</div>
	);
}

const way = [
	['Booked', 'pair'],
	['On the way', 'truck'],
	['With you', 'crate'],
	['Paid', 'money'],
] as const;

/** Where the order is. Four pictures, so nobody has to read. */
export function OrderWay({ one, office }: { one: OrderData; office?: boolean }) {
	const at =
		one.state === 'booked'
			? 0
			: one.state === 'driving'
				? 1
				: one.bill === 'paid' || one.bill === null
					? 3
					: 2;
	return (
		<ol className="grid grid-cols-4 gap-1.5 sm:gap-3 print:hidden" aria-label="Where it is">
			{way.map(([name, picture], n) => (
				<li
					key={name}
					aria-current={n === at ? 'step' : undefined}
					className={`relative grid justify-items-center gap-1 rounded-2xl px-1 py-3 text-center leading-tight font-semibold sm:rounded-3xl sm:text-lg ${n < at ? 'bg-spinach-soft' : n === at ? 'bg-maize' : 'bg-mist'}`}
				>
					<Picture name={picture} size={44} />
					{office && n === 2 ? 'With the buyer' : name}
					{n < at && (
						<span className="absolute top-1.5 right-1.5 grid size-6 place-items-center rounded-full bg-spinach text-white">
							<Check size={16} strokeWidth={3.5} aria-label="Done" />
						</span>
					)}
				</li>
			))}
		</ol>
	);
}

/** What is in an order, as on a bill. */
export function OrderLines({ one, more }: { one: OrderData; more?: (line: OrderLine) => React.ReactNode }) {
	const done = one.state === 'done';
	return (
		<ul className="grid gap-2.5">
			{one.lines.map((line) => {
				const amount = line.got ?? line.amount;
				return (
					<li
						key={line.id}
						className="flex flex-wrap items-center gap-x-4 gap-y-2 rounded-3xl border-2 border-line p-3.5 print:break-inside-avoid"
					>
						<Picture name={line.picture} size={52} />
						<GradeMark grade={line.grade} size={36} />
						<span className="min-w-0 flex-1 basis-36 leading-snug">
							<strong className="block text-xl">{food(line.name)}</strong>
							<span className="block text-lg">{`${exact(amount, line.unit)}, ${rand(line.price)} each${line.unit === 'kg' ? ' kg' : ''}`}</span>
							{line.off > 0 && <span className="block">{`${line.off} of 100 cheaper`}</span>}
							{line.amount < line.asked && (
								<span className="block">{`You asked for ${exact(line.asked, line.unit)}`}</span>
							)}
							{done && line.got !== null && line.got < line.amount && (
								<span className="block">{`${exact(line.amount - line.got, line.unit)} did not stay. ${whys[line.why ?? 'other']?.name}`}</span>
							)}
							{line.amount === 0 && line.why && <span className="block">{whys[line.why]?.name}</span>}
						</span>
						<strong className="text-xl whitespace-nowrap tabular-nums">{rand(amount * line.price)}</strong>
						{more?.(line)}
					</li>
				);
			})}
		</ul>
	);
}

export const Signature = ({ path, name }: { path: string; name: string }) => (
	<svg
		viewBox="0 0 300 120"
		role="img"
		aria-label={`Signature of ${name}`}
		className="h-20 w-48 rounded-xl border-2 border-line bg-white"
	>
		<path d={path} className="fill-none stroke-soil" strokeWidth="5" strokeLinecap="round" />
	</svg>
);

/** The food itself. A real photo when there is one. */
export const FoodPhoto = ({
	photo,
	picture,
	name,
	className = 'h-36',
}: {
	photo: string | null;
	picture: OrderLine['picture'];
	name: string;
	className?: string;
}) =>
	photo ? (
		<img
			src={`/market/photo/${photo}`}
			alt={`${name}, as it is now`}
			loading="lazy"
			className={`w-full bg-white object-cover ${className}`}
		/>
	) : (
		<span className={`furrows grid w-full place-items-center ${className}`}>
			<Picture name={picture} size={104} />
		</span>
	);
