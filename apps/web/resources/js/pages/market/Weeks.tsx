import { router } from '@inertiajs/react';
import { CalendarSync, Check, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import type { PictureName } from '@/art/art';
import { Shop } from '@/layouts/Shop';
import { food, type SellGrade, weekdays } from '@/lib/market';
import { rand } from '@/lib/money';
import { exact } from '@/lib/weighing';
import { Button } from '@/ui/Button';
import { GradeMark } from '@/ui/GradeMark';
import { HowMuch, Problem } from '@/ui/MarketParts';
import { Panel } from '@/ui/Panel';
import { Picture } from '@/ui/Picture';

interface Product {
	key: string;
	name: string;
	picture: PictureName;
	unit: 'kg' | 'eggs';
	prices: Partial<Record<SellGrade, number>>;
}

/** What comes each week without asking again. */
export default function Weeks({
	weekly: each,
	products: list,
}: {
	weekly: {
		id: string;
		name: string;
		picture: PictureName;
		unit: 'kg' | 'eggs';
		grade: SellGrade;
		amount: number;
		weekday: number;
		said: string | null;
		price: number | null;
	}[];
	products: Product[];
}) {
	const weekly = each.map((one) => ({ ...one, name: food(one.name) }));
	const products = list.map((one) => ({ ...one, name: food(one.name) }));
	const [open, setOpen] = useState(false);
	const [product, setProduct] = useState<Product | null>(null);
	const [data, setData] = useState<{ grade: SellGrade; amount: number; weekday: number }>({
		grade: 'A',
		amount: 0,
		weekday: 1,
	});
	const [errors, setErrors] = useState<Record<string, string>>({});
	const close = () => {
		setOpen(false);
		setProduct(null);
		setErrors({});
	};
	const days = weekdays
		.map((name, n) => ({ name, all: weekly.filter((one) => one.weekday === n + 1) }))
		.filter((one) => one.all.length > 0);
	return (
		<Shop
			title="Each week"
			lead={
				weekly.length === 0
					? 'Choose what you always need. Then you never have to order it again.'
					: 'This comes by itself. When there is too little, everybody gets a fair part.'
			}
		>
			<Button large icon={Plus} className="mb-7 w-full sm:w-auto" onClick={() => setOpen(true)}>
				Something each week
			</Button>
			{weekly.length === 0 && (
				<div className="grid place-items-center gap-3 rounded-[30px] bg-mist p-10 text-center">
					<CalendarSync size={76} strokeWidth={1.6} aria-hidden="true" />
					<p className="text-xl font-semibold">Nothing comes by itself yet.</p>
				</div>
			)}
			<div className="grid grid-cols-1 items-start gap-5 md:grid-cols-2">
				{days.map((day) => (
					<section key={day.name} aria-label={day.name} className="rounded-[30px] bg-spinach-soft p-5">
						<h2 className="mb-3 text-[26px]">{day.name}</h2>
						<ul className="grid gap-2.5">
							{day.all.map((one) => (
								<li key={one.id} className="rounded-2xl bg-white p-3">
									<div className="flex flex-wrap items-center gap-3">
										<Picture name={one.picture} size={46} />
										<span className="min-w-0 flex-1 basis-24 text-lg leading-snug">
											<strong className="block text-xl">
												{one.name === 'Eggs'
													? exact(one.amount, one.unit)
													: `${exact(one.amount, one.unit)}, ${one.name.toLowerCase()}`}
											</strong>
											{one.price ? `about ${rand(one.price * one.amount)}` : 'No price now'}
										</span>
										<GradeMark grade={one.grade} size={36} />
										<button
											type="button"
											aria-label={`No ${one.name.toLowerCase()} on ${day.name} any more`}
											onClick={() => router.delete(`/shop/weeks/${one.id}`, { preserveScroll: true })}
											className="grid size-12 flex-none place-items-center rounded-xl bg-mist"
										>
											<Trash2 size={22} aria-hidden="true" />
										</button>
									</div>
									{one.said && (
										<p className="mt-2 rounded-xl bg-maize-soft px-3 py-2 leading-snug font-semibold">
											{one.said}
										</p>
									)}
								</li>
							))}
						</ul>
					</section>
				))}
			</div>
			{open && (
				<Panel title={product ? `${product.name}, each week` : 'What do you always need?'} onClose={close}>
					{product === null ? (
						<ul className="grid max-h-[60dvh] grid-cols-2 gap-2.5 overflow-y-auto min-[380px]:grid-cols-3">
							{products.map((one) => (
								<li key={one.key}>
									<button
										type="button"
										onClick={() => {
											setData({ grade: 'A', amount: one.unit === 'eggs' ? 30 : 10, weekday: 1 });
											setProduct(one);
										}}
										className="grid min-h-28 w-full place-items-center content-center gap-1 rounded-2xl border-3 border-line p-2 text-center text-lg leading-tight font-semibold"
									>
										<Picture name={one.picture} size={54} />
										{one.name}
									</button>
								</li>
							))}
						</ul>
					) : (
						<form
							className="grid gap-5"
							onSubmit={(event) => {
								event.preventDefault();
								router.post(
									'/shop/weeks',
									{ ...data, product: product.key },
									{ preserveScroll: true, onError: setErrors, onSuccess: close },
								);
							}}
						>
							<Problem text={Object.values(errors)[0]} />
							<fieldset>
								<legend className="mb-2 text-lg font-semibold">How good?</legend>
								<div className="grid grid-cols-3 gap-2">
									{(['A', 'B', 'C'] as const).map((grade) => (
										<button
											key={grade}
											type="button"
											aria-pressed={data.grade === grade}
											onClick={() => setData({ ...data, grade })}
											className={`grid justify-items-center gap-1 rounded-2xl border-3 p-2 text-lg font-semibold ${data.grade === grade ? 'border-spinach bg-spinach-soft' : 'border-line'}`}
										>
											<GradeMark grade={grade} size={40} />
											{rand(product.prices[grade] ?? 0)}
										</button>
									))}
								</div>
							</fieldset>
							<div>
								<p className="mb-2 text-lg font-semibold">{`How much, in ${product.unit}?`}</p>
								<div className="rounded-2xl border-2 border-soil-soft">
									<HowMuch
										label="each week"
										unit={product.unit}
										value={data.amount}
										onChange={(amount) => setData({ ...data, amount })}
									/>
								</div>
							</div>
							<fieldset>
								<legend className="mb-2 text-lg font-semibold">On which day?</legend>
								<div className="grid grid-cols-4 gap-2">
									{weekdays.map((name, n) => (
										<button
											key={name}
											type="button"
											aria-label={name}
											aria-pressed={data.weekday === n + 1}
											onClick={() => setData({ ...data, weekday: n + 1 })}
											className={`min-h-13 rounded-xl border-3 text-lg font-semibold ${data.weekday === n + 1 ? 'border-spinach bg-spinach-soft' : 'border-line'}`}
										>
											{name.slice(0, 3)}
										</button>
									))}
								</div>
							</fieldset>
							<Button type="submit" large icon={Check} disabled={data.amount < 1}>
								Bring it each week
							</Button>
						</form>
					)}
				</Panel>
			)}
		</Shop>
	);
}
