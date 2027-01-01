import { Link, router } from '@inertiajs/react';
import { Check, Minus, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import type { PictureName } from '@/art/art';
import { Office } from '@/layouts/Office';
import { happenings } from '@/lib/history';
import { type Measure, monthName, much, type Small } from '@/lib/wards';
import { AreaLine } from '@/ui/AreaLine';
import { Button } from '@/ui/Button';
import { useSend } from '@/ui/FarmParts';
import { Field } from '@/ui/Field';
import { Panel } from '@/ui/Panel';
import { Picture } from '@/ui/Picture';

interface PlanRow {
	id: string;
	name: string;
	picture: PictureName;
	unit: 'kg' | 'eggs';
	from: string;
	to: string;
	amount: number;
	by: string;
	over: boolean;
}
interface Props {
	measures: Measure[];
	low: number;
	area: Small & { level: string };
	line: Small[];
	below: Small[];
	plans: PlanRow[];
	products: { key: string; name: string; picture: PictureName; unit: 'kg' | 'eggs' }[];
	history: { id: string; at: string; who: string; action: string; subject: string; reason: string | null }[];
	nation: boolean;
}
const time = new Intl.DateTimeFormat('en-ZA', { day: 'numeric', month: 'long' });
const monthIn = (months: number) => {
	const day = new Date();
	day.setDate(1);
	day.setMonth(day.getMonth() + months);
	return `${day.getFullYear()}-${String(day.getMonth() + 1).padStart(2, '0')}`;
};

function NewPlan({
	area,
	products,
	below,
	onClose,
}: Pick<Props, 'area' | 'products' | 'below'> & { onClose: () => void }) {
	const { errors, busy, send } = useSend(onClose);
	const [product, setProduct] = useState('');
	const [amount, setAmount] = useState('');
	const [from, setFrom] = useState(monthIn(0));
	const [to, setTo] = useState(monthIn(5));
	const [share, setShare] = useState(false);
	const unit = products.find((one) => one.key === product)?.unit ?? 'kg';
	const number = Number(amount.replace(/\s/g, '').replace(',', '.'));
	return (
		<Panel title={`New plan for ${area.name}`} onClose={onClose}>
			<form
				className="grid gap-5"
				onSubmit={(event) => {
					event.preventDefault();
					send(`/hq/goals/plans/${area.id}`, { product, amount: number || null, from, to, share });
				}}
			>
				<label className="grid min-w-0 gap-1.5 text-lg font-semibold">
					What?
					<select
						value={product}
						onChange={(event) => setProduct(event.target.value)}
						className={`min-h-14 w-full min-w-0 rounded-xl border-2 bg-white px-3 font-normal ${errors.product ? 'border-tomato' : 'border-soil-soft'}`}
					>
						<option value="">Choose</option>
						{products.map((one) => (
							<option key={one.key} value={one.key}>
								{one.name}
							</option>
						))}
					</select>
					{errors.product && (
						<span role="alert" className="text-tomato-dark">
							{errors.product}
						</span>
					)}
				</label>
				<Field
					label={unit === 'eggs' ? 'How many eggs?' : 'How many kg?'}
					inputMode="numeric"
					value={amount}
					onChange={(event) => setAmount(event.target.value)}
					error={errors.amount}
				/>
				{number >= 10_000 && unit === 'kg' && (
					<p className="-mt-3 text-lg font-semibold">That is {much(number, unit)}</p>
				)}
				<div className="grid gap-4 sm:grid-cols-2">
					<Field
						label="First month"
						type="month"
						value={from}
						onChange={(event) => setFrom(event.target.value)}
						error={errors.from}
					/>
					<Field
						label="Last month"
						type="month"
						value={to}
						onChange={(event) => setTo(event.target.value)}
						error={errors.to}
					/>
				</div>
				{below.length > 0 && (
					<label className="flex min-h-16 cursor-pointer items-center gap-3.5 rounded-2xl border-2 border-line px-4 text-lg leading-tight has-checked:border-spinach has-checked:bg-spinach-soft">
						<input
							type="checkbox"
							checked={share}
							onChange={(event) => setShare(event.target.checked)}
							className="size-7 flex-none accent-spinach"
						/>
						Share it among the areas below, by how many farmers they have
					</label>
				)}
				<Button type="submit" large icon={Check} busy={busy}>
					Save the plan
				</Button>
			</form>
		</Panel>
	);
}

function Goals({ measures, low }: Pick<Props, 'measures' | 'low'>) {
	const { errors, busy, send } = useSend(() => setWhy(''));
	const [goals, setGoals] = useState(Object.fromEntries(measures.map((one) => [one.key, one.goal])));
	const [why, setWhy] = useState('');
	const moved = measures.some((one) => goals[one.key] !== one.goal);
	const step = (key: string, by: number) =>
		setGoals((old) => ({ ...old, [key]: Math.min(100, Math.max(low, (old[key] ?? 0) + by)) }));
	return (
		<section className="mb-10">
			<h2 className="mb-1 text-2xl">How good is good?</h2>
			<p className="mb-4 max-w-2xl text-lg">
				Below three quarters of a goal a ward is red. The goals count for every ward in the same way.
			</p>
			<ul className="grid gap-3 md:grid-cols-2">
				{measures.map((one) => (
					<li
						key={one.key}
						className="flex flex-wrap items-center gap-3 rounded-3xl border-2 border-line p-3.5"
					>
						<Picture name={one.picture} size={46} />
						<p className="min-w-0 flex-1 basis-32 text-lg font-semibold leading-tight">{one.name}</p>
						<div className="flex items-center gap-1.5">
							<button
								type="button"
								aria-label={`${one.name}: less`}
								onClick={() => step(one.key, -5)}
								className="grid size-12 place-items-center rounded-xl bg-mist"
							>
								<Minus size={22} aria-hidden="true" />
							</button>
							<output className="w-16 text-center text-2xl font-bold tabular-nums">{goals[one.key]}%</output>
							<button
								type="button"
								aria-label={`${one.name}: more`}
								onClick={() => step(one.key, 5)}
								className="grid size-12 place-items-center rounded-xl bg-mist"
							>
								<Plus size={22} aria-hidden="true" />
							</button>
						</div>
					</li>
				))}
			</ul>
			{moved && (
				<form
					className="mt-4 grid gap-4 rounded-3xl bg-maize-soft p-5 sm:grid-cols-[1fr_auto] sm:items-end"
					onSubmit={(event) => {
						event.preventDefault();
						send('/hq/goals', { goals, why }, 'put');
					}}
				>
					<Field
						label="Why do you change it?"
						value={why}
						maxLength={300}
						onChange={(event) => setWhy(event.target.value)}
						error={errors.why}
					/>
					<Button type="submit" large icon={Check} busy={busy}>
						Change the goals
					</Button>
				</form>
			)}
		</section>
	);
}

export default function GoalsPage(props: Props) {
	const { measures, low, area, line, below, plans, products, history, nation } = props;
	const [adding, setAdding] = useState(false);
	const [erasing, setErasing] = useState<PlanRow | null>(null);
	const running = plans.filter((one) => !one.over);
	return (
		<Office
			title="Goals and plans"
			lead={
				running.length === 0
					? `${area.name} has no plan yet. Start with the food that matters most.`
					: `${area.name} has ${running.length === 1 ? 'one plan' : `${running.length} plans`}.`
			}
		>
			<AreaLine line={line} to="/hq/goals?area=" />
			<section className="mb-10">
				<div className="mb-4 flex flex-wrap items-center justify-between gap-3">
					<h2 className="text-2xl">Plans for {area.name}</h2>
					<Button icon={Plus} className="min-h-13 text-lg" onClick={() => setAdding(true)}>
						New plan
					</Button>
				</div>
				{plans.length === 0 && (
					<div className="grid place-items-center gap-3 rounded-3xl bg-mist p-8 text-center">
						<Picture name="crate" size={110} />
						<p className="max-w-md text-lg">
							A plan says how much of one food you want, and until when. Then everybody sees in time if it
							will be enough.
						</p>
					</div>
				)}
				<ul className="grid gap-3 md:grid-cols-2">
					{plans.map((one) => (
						<li
							key={one.id}
							className={`flex items-center gap-4 rounded-3xl border-2 border-line p-4 ${one.over ? 'bg-mist' : ''}`}
						>
							<Picture name={one.picture} size={56} />
							<p className="min-w-0 flex-1 text-lg leading-snug">
								<strong className="block text-xl">
									{one.name}, {much(one.amount, one.unit)}
								</strong>
								{monthName(one.from)} to {monthName(one.to)}
								<span className="block text-soil-soft">{one.over ? 'Over' : `Set by ${one.by}`}</span>
							</p>
							<button
								type="button"
								aria-label={`Erase the plan for ${one.name}`}
								onClick={() => setErasing(one)}
								className="grid size-12 flex-none place-items-center rounded-xl hover:bg-mist"
							>
								<Trash2 size={22} aria-hidden="true" />
							</button>
						</li>
					))}
				</ul>
				{below.length > 0 && (
					<div className="mt-5">
						<h3 className="mb-2 text-xl">Plans of the areas below</h3>
						<ul className="flex flex-wrap gap-2">
							{below.map((one) => (
								<li key={one.id}>
									<Link
										href={`/hq/goals?area=${one.id}`}
										className="flex min-h-12 items-center rounded-xl bg-mist px-4 text-lg font-semibold"
									>
										{one.name}
									</Link>
								</li>
							))}
						</ul>
					</div>
				)}
			</section>
			{nation && <Goals key={measures.map((one) => one.goal).join()} measures={measures} low={low} />}
			{history.length > 0 && (
				<section>
					<h2 className="mb-1 text-2xl">Who changed what</h2>
					<ol>
						{history.map((one) => (
							<li key={one.id} className="border-line border-b py-3 text-lg leading-snug">
								<strong>{one.who}</strong> {happenings[one.action]?.text(one.subject)}
								{one.reason && <span className="block">“{one.reason}”</span>}
								<span className="block text-base text-soil-soft">{time.format(new Date(one.at))}</span>
							</li>
						))}
					</ol>
				</section>
			)}
			{adding && <NewPlan area={area} products={products} below={below} onClose={() => setAdding(false)} />}
			{erasing && (
				<Panel title="Erase this plan?" onClose={() => setErasing(null)}>
					<p className="mb-5 text-lg">
						{erasing.name}, {much(erasing.amount, erasing.unit)}. The change history remembers it.
					</p>
					<Button
						tone="danger"
						large
						icon={Trash2}
						onClick={() =>
							router.delete(`/hq/goals/plans/${erasing.id}`, {
								preserveScroll: true,
								onSuccess: () => setErasing(null),
							})
						}
					>
						Erase
					</Button>
				</Panel>
			)}
		</Office>
	);
}
