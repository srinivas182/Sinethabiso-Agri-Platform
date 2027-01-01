import { router } from '@inertiajs/react';
import { Check, Pencil, X } from 'lucide-react';
import { useState } from 'react';
import type { PictureName } from '@/art/art';
import { Office } from '@/layouts/Office';
import { rand, toCents } from '@/lib/money';
import { shortDay } from '@/lib/nursery';
import { Button } from '@/ui/Button';
import { Field } from '@/ui/Field';
import { GradeMark } from '@/ui/GradeMark';
import { MoneyTabs } from '@/ui/MoneyTabs';
import { Panel } from '@/ui/Panel';
import { Picture } from '@/ui/Picture';

const grades = ['A', 'B', 'C'] as const;
type Cents = Partial<Record<(typeof grades)[number], number>>;
interface Product {
	key: string;
	name: string;
	picture: PictureName;
	unit: 'kg' | 'eggs';
	prices: Cents;
	asks: { cents: Cents; from: string; by: string; mine: boolean } | null;
	next: { from: string; cents: Cents } | null;
}

const Three = ({ cents, old }: { cents: Cents; old?: Cents }) => (
	<ul className="grid grid-cols-3 gap-2">
		{grades.map((one) => {
			const was = old?.[one];
			const now = cents[one];
			return (
				<li key={one} className="grid justify-items-center gap-1 rounded-2xl bg-white p-2.5 text-center">
					<GradeMark grade={one} size={34} />
					<strong className="text-xl leading-tight tabular-nums">{now ? rand(now) : '-'}</strong>
					{was !== undefined && now !== undefined && was !== now && (
						<span className="leading-tight">{`was ${rand(was)}`}</span>
					)}
				</li>
			);
		})}
	</ul>
);

export default function Prices({
	products,
	today,
	tomorrow,
	can,
}: {
	products: Product[];
	today: string;
	tomorrow: string;
	can: { write: boolean; agree: boolean };
}) {
	const [form, setForm] = useState<{ one: Product; A: string; B: string; C: string; from: string } | null>(
		null,
	);
	const [no, setNo] = useState<{ one: Product; why: string } | null>(null);
	const [errors, setErrors] = useState<Record<string, string>>({});
	const text = (cents?: number) => (cents ? (cents / 100).toFixed(2).replace('.', ',') : '');
	const asks = products.filter((one) => one.asks).length;
	const none = products.filter((one) => !one.prices.A && !one.asks).length;
	const options = {
		preserveScroll: true,
		onError: setErrors,
		onSuccess: () => [setForm(null), setNo(null), setErrors({})],
	};
	return (
		<Office
			title="Prices"
			lead={
				asks > 0
					? asks === 1
						? 'One new price waits for a second person.'
						: `${asks} new prices wait for a second person.`
					: none > 0
						? `${none} products have no price yet. Nobody can be paid for them.`
						: 'The farmer sees these prices before selling.'
			}
		>
			<MoneyTabs at="prices" />
			{errors.work && !form && !no && (
				<p role="alert" className="mb-5 rounded-2xl bg-tomato-soft p-4 text-lg font-semibold">
					{errors.work}
				</p>
			)}
			<ul className="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
				{products.map((one) => (
					<li
						key={one.key}
						aria-label={one.name}
						className={`grid content-start gap-3 rounded-[28px] p-5 ${one.asks ? 'bg-maize' : one.prices.A ? 'bg-spinach-soft' : 'bg-mist'}`}
					>
						<div className="flex items-center gap-3">
							<Picture name={one.picture} size={56} />
							<div className="min-w-0 flex-1 leading-tight">
								<h2 className="text-[22px]">{one.name}</h2>
								<p className="text-lg">{one.unit === 'eggs' ? 'for one egg' : 'for one kg'}</p>
							</div>
							{can.write && (
								<button
									type="button"
									aria-label={`New price for ${one.name.toLowerCase()}`}
									onClick={() => {
										const from = one.asks?.cents ?? one.prices;
										setForm({
											one,
											A: text(from.A),
											B: text(from.B),
											C: text(from.C),
											from: one.prices.A ? tomorrow : today,
										});
									}}
									className="grid size-12 flex-none place-items-center rounded-xl bg-white"
								>
									<Pencil size={22} aria-hidden="true" />
								</button>
							)}
						</div>
						{one.asks ? (
							<>
								<Three cents={one.asks.cents} old={one.prices} />
								<p className="text-lg leading-snug">{`New from ${shortDay(one.asks.from)}, by ${one.asks.by}`}</p>
								{can.agree && !one.asks.mine && (
									<div className="grid grid-cols-2 gap-2">
										<Button
											large
											tone="strong"
											icon={Check}
											aria-label={`Yes to the price of ${one.name.toLowerCase()}`}
											onClick={() =>
												router.post('/hq/money/prices/decide', { product: one.key, yes: true }, options)
											}
										>
											Yes
										</Button>
										<Button
											large
											tone="quiet"
											icon={X}
											aria-label={`No to the price of ${one.name.toLowerCase()}`}
											onClick={() => setNo({ one, why: '' })}
										>
											No
										</Button>
									</div>
								)}
							</>
						) : one.prices.A ? (
							<Three cents={one.prices} />
						) : (
							<p className="text-lg">No price yet</p>
						)}
						{one.next && !one.asks && (
							<p className="text-lg leading-snug">
								{`From ${shortDay(one.next.from)}: ${grades.map((it) => rand(one.next?.cents[it] ?? 0)).join(', ')}`}
							</p>
						)}
					</li>
				))}
			</ul>
			{products.length === 0 && (
				<p className="rounded-3xl bg-mist p-6 text-lg">First open a crop or an animal that can be weighed.</p>
			)}
			{form && (
				<Panel title={`New price for ${form.one.name.toLowerCase()}`} onClose={() => setForm(null)}>
					<form
						className="grid gap-5"
						onSubmit={(event) => {
							event.preventDefault();
							router.post(
								'/hq/money/prices',
								{
									product: form.one.key,
									cents: { A: toCents(form.A), B: toCents(form.B), C: toCents(form.C) },
									from: form.from,
								},
								options,
							);
						}}
					>
						{grades.map((one) => (
							<Field
								key={one}
								label={`Grade ${one}, rand for one ${form.one.unit === 'eggs' ? 'egg' : 'kg'}`}
								inputMode="decimal"
								placeholder="0,00"
								value={form[one]}
								onChange={(event) => setForm({ ...form, [one]: event.target.value })}
								error={errors[`cents.${one}`]}
							/>
						))}
						<Field
							label="From which day?"
							type="date"
							min={form.one.prices.A ? tomorrow : undefined}
							value={form.from}
							onChange={(event) => setForm({ ...form, from: event.target.value })}
							error={errors.from ?? errors.work}
							help="What was weighed before keeps its price."
						/>
						<Button type="submit" large icon={Check}>
							Ask the second person
						</Button>
					</form>
				</Panel>
			)}
			{no && (
				<Panel title={`No to ${no.one.name.toLowerCase()}`} onClose={() => setNo(null)}>
					<form
						className="grid gap-5"
						onSubmit={(event) => {
							event.preventDefault();
							router.post(
								'/hq/money/prices/decide',
								{ product: no.one.key, yes: false, why: no.why },
								options,
							);
						}}
					>
						<Field
							label="Why not?"
							value={no.why}
							onChange={(event) => setNo({ ...no, why: event.target.value })}
							error={errors.why ?? errors.work}
						/>
						<Button type="submit" large tone="danger">
							Keep the old price
						</Button>
					</form>
				</Panel>
			)}
		</Office>
	);
}
