import { Link, router, usePage } from '@inertiajs/react';
import { Check, Minus, Plus } from 'lucide-react';
import { useId, useState } from 'react';
import { food, type OrderData, type OrderLine, step, weekdays, whys } from '@/lib/market';
import { rand } from '@/lib/money';
import { exact } from '@/lib/weighing';
import { Button } from './Button';
import { selectLook } from './Choose';
import { Field } from './Field';
import { GradeMark } from './GradeMark';
import { Picture } from './Picture';

const tabs = [
	['stock', '/hq/market', 'Food', ['market.write', 'payments.see']],
	['orders', '/hq/market/orders', 'Orders', ['market.write', 'payments.see']],
	['contracts', '/hq/market/contracts', 'Contracts', ['market.write', 'payments.see']],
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
					{office && n === 2 ? 'With the buyer' : one.gift && n === 3 ? 'A gift' : name}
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
							{line.contract && <span className="block">Price of your contract</span>}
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

/** What comes by itself: each week as long as somebody likes, or for months at a price that does not move. */
export const WeekTabs = ({ at }: { at: 'weeks' | 'contracts' }) => (
	<nav aria-label="Comes by itself" className="mb-6 flex flex-wrap gap-2">
		{(
			[
				['weeks', '/shop/weeks', 'Each week'],
				['contracts', '/shop/contracts', 'Contracts'],
			] as const
		).map(([key, href, name]) => (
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

/** One of the days of the week. */
export const WeekdayPick = ({ value, onChange }: { value: number; onChange: (day: number) => void }) => (
	<fieldset>
		<legend className="mb-2 text-lg font-semibold">On which day?</legend>
		<div className="grid grid-cols-4 gap-2">
			{weekdays.map((name, n) => (
				<button
					key={name}
					type="button"
					aria-label={name}
					aria-pressed={value === n + 1}
					onClick={() => onChange(n + 1)}
					className={`min-h-13 rounded-xl border-3 text-lg font-semibold ${value === n + 1 ? 'border-spinach bg-spinach-soft' : 'border-line'}`}
				>
					{name.slice(0, 3)}
				</button>
			))}
		</div>
	</fieldset>
);

/** Where in the country. Regions stand under their province. */
export const RegionPick = ({
	regions,
	value,
	onChange,
	error,
	label,
}: {
	regions: Region[];
	value: string;
	onChange: (id: string) => void;
	error?: string;
	label: string;
}) => (
	<div>
		<label className="text-lg font-semibold">
			{label}
			<select
				value={value}
				onChange={(event) => onChange(event.target.value)}
				aria-invalid={error ? true : undefined}
				className={`mt-1.5 ${selectLook} ${error ? 'border-tomato' : ''}`}
			>
				<option value="">Choose</option>
				{[...new Set(regions.map((one) => one.province))].map((province) => (
					<optgroup key={province} label={province}>
						{regions
							.filter((one) => one.province === province)
							.map((one) => (
								<option key={one.id} value={one.id}>
									{one.name}
								</option>
							))}
					</optgroup>
				))}
			</select>
		</label>
		{error && (
			<p role="alert" className="mt-2 font-semibold text-tomato-dark">
				{error}
			</p>
		)}
	</div>
);
export interface Region {
	id: string;
	name: string;
	province: string;
}

export interface WantProduct {
	key: string;
	name: string;
	picture: OrderLine['picture'];
	unit: 'kg' | 'eggs';
}
/** What somebody needs for months. The same questions for a buyer and for the office. */
export function ContractForm({
	products,
	places,
	first,
	url,
	more,
	onDone,
	children,
}: {
	products: WantProduct[];
	places: { id: string; name: string }[];
	first: string;
	url: string;
	more?: Record<string, string>;
	onDone: () => void;
	children?: React.ReactNode;
}) {
	const [product, setProduct] = useState<WantProduct | null>(null);
	const [data, setData] = useState({
		grade: 'A',
		amount: 50,
		weekday: 1,
		from: first,
		to: '',
		place: '',
		note: '',
	});
	const [errors, setErrors] = useState<Record<string, string>>({});
	const [busy, setBusy] = useState(false);
	if (product === null)
		return (
			<ul className="grid max-h-[60dvh] grid-cols-2 gap-2.5 overflow-y-auto min-[380px]:grid-cols-3">
				{products.map((one) => (
					<li key={one.key}>
						<button
							type="button"
							onClick={() => {
								setData({ ...data, amount: one.unit === 'eggs' ? 300 : 50 });
								setProduct(one);
							}}
							className="grid min-h-28 w-full place-items-center content-center gap-1 rounded-2xl border-3 border-line p-2 text-center text-lg leading-tight font-semibold"
						>
							<Picture name={one.picture} size={54} />
							{food(one.name)}
						</button>
					</li>
				))}
			</ul>
		);
	return (
		<form
			className="grid gap-5"
			onSubmit={(event) => {
				event.preventDefault();
				router.post(
					url,
					{ ...data, ...more, place: data.place || null, note: data.note || null, product: product.key },
					{
						preserveScroll: true,
						onStart: () => setBusy(true),
						onFinish: () => setBusy(false),
						onError: setErrors,
						onSuccess: onDone,
					},
				);
			}}
		>
			<Problem text={errors.work ?? errors.buyer ?? errors.amount ?? errors.product} />
			<p className="flex items-center gap-3 text-2xl font-bold">
				<Picture name={product.picture} size={52} />
				{food(product.name)}
			</p>
			{children}
			<fieldset>
				<legend className="mb-2 text-lg font-semibold">How good?</legend>
				<div className="grid grid-cols-3 gap-2">
					{(['A', 'B', 'C'] as const).map((grade) => (
						<button
							key={grade}
							type="button"
							aria-pressed={data.grade === grade}
							onClick={() => setData({ ...data, grade })}
							className={`grid justify-items-center rounded-2xl border-3 p-2 ${data.grade === grade ? 'border-spinach bg-spinach-soft' : 'border-line'}`}
						>
							<GradeMark grade={grade} size={40} />
						</button>
					))}
				</div>
			</fieldset>
			<div>
				<p className="mb-2 text-lg font-semibold">{`How much each week, in ${product.unit}?`}</p>
				<div className="rounded-2xl border-2 border-soil-soft">
					<HowMuch
						label="each week"
						unit={product.unit}
						value={data.amount}
						onChange={(amount) => setData({ ...data, amount })}
					/>
				</div>
			</div>
			<WeekdayPick value={data.weekday} onChange={(weekday) => setData({ ...data, weekday })} />
			<div className="grid gap-4 sm:grid-cols-2">
				<Field
					label="From"
					type="date"
					min={first}
					value={data.from}
					onChange={(event) => setData({ ...data, from: event.target.value })}
					error={errors.from}
				/>
				<Field
					label="Until"
					type="date"
					min={data.from}
					value={data.to}
					onChange={(event) => setData({ ...data, to: event.target.value })}
					error={errors.to}
				/>
			</div>
			{places.length > 0 && (
				<label className="text-lg font-semibold">
					Where must the car go?
					<select
						value={data.place}
						onChange={(event) => setData({ ...data, place: event.target.value })}
						className={`mt-1.5 ${selectLook}`}
					>
						<option value="">The first address</option>
						{places.map((one) => (
							<option key={one.id} value={one.id}>
								{one.name}
							</option>
						))}
					</select>
				</label>
			)}
			<Field
				label="Something we must know?"
				value={data.note}
				maxLength={300}
				onChange={(event) => setData({ ...data, note: event.target.value })}
				error={errors.note}
			/>
			<Button type="submit" large icon={Check} busy={busy} disabled={data.amount < 1}>
				Ask for a price
			</Button>
		</form>
	);
}
