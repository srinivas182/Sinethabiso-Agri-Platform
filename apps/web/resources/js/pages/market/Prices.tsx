import { router } from '@inertiajs/react';
import { Check, Pencil } from 'lucide-react';
import { useState } from 'react';
import type { PictureName } from '@/art/art';
import { Office } from '@/layouts/Office';
import { rand, toCents } from '@/lib/money';
import { shortDay } from '@/lib/nursery';
import { Button } from '@/ui/Button';
import { Field } from '@/ui/Field';
import { GradeMark } from '@/ui/GradeMark';
import { MarketTabs, Problem } from '@/ui/MarketParts';
import { Panel } from '@/ui/Panel';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';

const grades = ['A', 'B', 'C'] as const;
type Cents = Partial<Record<(typeof grades)[number], number>>;
interface Product {
	key: string;
	name: string;
	picture: PictureName;
	unit: 'kg' | 'eggs';
	now: Cents | null;
	farm: Cents | null;
	next: { from: string; asks: boolean; cents: Cents } | null;
}

/** What buyers pay, next to what farmers get. So nobody sets a price in the dark. */
export default function Prices({
	products,
	today,
	can,
}: {
	products: Product[];
	today: string;
	can: boolean;
}) {
	const [form, setForm] = useState<{ one: Product; A: string; B: string; C: string; from: string } | null>(
		null,
	);
	const [errors, setErrors] = useState<Record<string, string>>({});
	const text = (cents?: number) => (cents ? (cents / 100).toFixed(2).replace('.', ',') : '');
	const asks = products.filter((one) => one.next?.asks).length;
	const none = products.filter((one) => !one.now && !one.next).length;
	return (
		<Office
			title="Prices for buyers"
			lead={
				asks > 0
					? `${asks} new ${asks === 1 ? 'price waits' : 'prices wait'} for a second person.`
					: none > 0
						? `${none} ${none === 1 ? 'product has' : 'products have'} no price. Nobody can buy them.`
						: 'Every food has a price.'
			}
		>
			<MarketTabs at="prices" />
			<ul className="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
				{products.map((one) => (
					<li
						key={one.key}
						aria-label={one.name}
						className={`grid content-start gap-3 rounded-[28px] p-5 ${one.next?.asks ? 'bg-maize' : one.now ? 'bg-spinach-soft' : 'bg-mist'}`}
					>
						<div className="flex items-center gap-3">
							<Picture name={one.picture} size={54} />
							<div className="min-w-0 flex-1 leading-tight">
								<h2 className="text-[22px]">{one.name}</h2>
								<p className="text-lg">{one.unit === 'eggs' ? 'for one egg' : 'for one kg'}</p>
							</div>
							{can && (
								<button
									type="button"
									aria-label={`New price for ${one.name.toLowerCase()}`}
									onClick={() => {
										const from = one.next?.cents ?? one.now ?? {};
										setErrors({});
										setForm({ one, A: text(from.A), B: text(from.B), C: text(from.C), from: today });
									}}
									className="grid size-12 flex-none place-items-center rounded-xl bg-white"
								>
									<Pencil size={22} aria-hidden="true" />
								</button>
							)}
						</div>
						{one.now ? (
							<ul className="grid grid-cols-3 gap-2">
								{grades.map((grade) => {
									const sell = one.now?.[grade] ?? 0;
									const farm = one.farm?.[grade] ?? 0;
									return (
										<li
											key={grade}
											className="grid justify-items-center gap-1 rounded-2xl bg-white p-2.5 text-center"
										>
											<GradeMark grade={grade} size={32} />
											<strong className="text-xl leading-tight tabular-nums">{rand(sell)}</strong>
											<span
												className="mt-1 h-2.5 w-full overflow-hidden rounded-full bg-maize"
												aria-hidden="true"
											>
												<span
													className={`block h-full ${farm >= sell ? 'bg-tomato' : 'bg-spinach'}`}
													style={{ width: `${Math.min(100, (farm / Math.max(1, sell)) * 100)}%` }}
												/>
											</span>
											<span className="leading-tight">
												farmer
												<span className="block whitespace-nowrap">{rand(farm)}</span>
											</span>
										</li>
									);
								})}
							</ul>
						) : (
							<p className="text-lg">No price yet</p>
						)}
						{one.next && (
							<p className="flex flex-wrap items-center gap-2 text-lg leading-snug">
								{one.next.asks && <Status kind="wait">Waits for a yes</Status>}
								{`From ${shortDay(one.next.from)}: ${grades.map((it) => rand(one.next?.cents[it] ?? 0)).join(', ')}`}
							</p>
						)}
					</li>
				))}
			</ul>
			{form && (
				<Panel title={`What buyers pay for ${form.one.name.toLowerCase()}`} onClose={() => setForm(null)}>
					<form
						className="grid gap-4"
						onSubmit={(event) => {
							event.preventDefault();
							router.post(
								'/hq/market/prices',
								{
									product: form.one.key,
									cents: { A: toCents(form.A), B: toCents(form.B), C: toCents(form.C) },
									from: form.from,
								},
								{ preserveScroll: true, onError: setErrors, onSuccess: () => setForm(null) },
							);
						}}
					>
						<Problem text={errors.work ?? errors.cents} />
						{grades.map((grade) => {
							const farm = form.one.farm?.[grade];
							const now = toCents(form[grade]);
							return (
								<Field
									key={grade}
									label={`Grade ${grade}, rand for one ${form.one.unit === 'eggs' ? 'egg' : 'kg'}`}
									inputMode="decimal"
									placeholder="0,00"
									value={form[grade]}
									onChange={(event) => setForm({ ...form, [grade]: event.target.value })}
									error={errors[`cents.${grade}`]}
									help={
										farm
											? now !== null && now > 0
												? now > farm
													? `The farmer gets ${rand(farm)}. ${rand(now - farm)} are left for the car and the work.`
													: `Careful: the farmer gets ${rand(farm)}. Nothing is left.`
												: `The farmer gets ${rand(farm)}.`
											: undefined
									}
								/>
							);
						})}
						<Field
							label="From which day?"
							type="date"
							min={today}
							value={form.from}
							onChange={(event) => setForm({ ...form, from: event.target.value })}
							error={errors.from}
							help="What is booked already keeps its price."
						/>
						<Button type="submit" large icon={Check}>
							Ask the second person
						</Button>
					</form>
				</Panel>
			)}
		</Office>
	);
}
