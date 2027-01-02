import { router } from '@inertiajs/react';
import { Check, Download, RotateCcw, Search, ShoppingBasket, Upload } from 'lucide-react';
import { useState } from 'react';
import type { PictureName } from '@/art/art';
import { Shop } from '@/layouts/Shop';
import { dayName, food, type Good, readList } from '@/lib/market';
import { rand } from '@/lib/money';
import { number, shortDay } from '@/lib/nursery';
import { exact } from '@/lib/weighing';
import { Button } from '@/ui/Button';
import { selectLook } from '@/ui/Choose';
import { Field } from '@/ui/Field';
import { GradeMark } from '@/ui/GradeMark';
import { FoodPhoto, HowMuch, Problem } from '@/ui/MarketParts';
import { Panel } from '@/ui/Panel';
import { Picture } from '@/ui/Picture';

const keyOf = (one: Pick<Good, 'product' | 'grade' | 'off'>) => `${one.product}|${one.grade}|${one.off}`;
const looks = ['bg-spinach-soft', 'bg-maize-soft', 'bg-beetroot-soft', 'bg-water-soft', 'bg-mist'];

/** The market. What is there now, with one price. Plus and minus, and it is ordered. */
export default function ShopPage({
	buyer,
	places,
	day,
	first,
	last,
	goods: all,
	usual,
	soon: grows,
	late,
	warned,
}: {
	buyer: { name: string; free: number; limit: number; open: boolean; place: string; new: boolean };
	places: { id: string; name: string; address: string }[];
	day: string;
	first: string;
	last: string;
	goods: Good[];
	usual: { product: string; grade: string; amount: number }[] | null;
	soon: { name: string; picture: PictureName; unit: 'kg' | 'eggs'; weeks: Record<string, number> }[];
	late: { n: number; cents: number };
	warned: { order: string; name: string; why: string }[];
}) {
	const goods = all.map((one) => ({ ...one, name: food(one.name) }));
	const soon = grows.map((one) => ({ ...one, name: food(one.name) }));
	const [basket, setBasket] = useState<Record<string, number>>({});
	const [find, setFind] = useState('');
	const [open, setOpen] = useState(false);
	const [note, setNote] = useState('');
	const [place, setPlace] = useState('');
	const [said, setSaid] = useState('');
	const [busy, setBusy] = useState(false);
	const [errors, setErrors] = useState<Record<string, string>>({});
	const today = new Date(Date.parse(`${first}T12:00:00Z`) - 86_400_000).toISOString().slice(0, 10);
	const days = Array.from(
		{ length: Math.round((Date.parse(last) - Date.parse(first)) / 86_400_000) + 1 },
		(_, n) => new Date(Date.parse(`${first}T12:00:00Z`) + n * 86_400_000).toISOString().slice(0, 10),
	);
	const chosen = goods
		.map((one) => ({ ...one, want: Math.min(one.amount, basket[keyOf(one)] ?? 0) }))
		.filter((one) => one.want > 0);
	const sum = chosen.reduce((all, one) => all + one.want * one.price, 0);
	const shown = goods.filter((one) => one.name.toLowerCase().includes(find.trim().toLowerCase()));
	const names = [...new Set(goods.map((one) => one.name))];
	const again = () =>
		setBasket(
			Object.fromEntries(
				(usual ?? []).flatMap((one) => {
					const it = goods.find((some) => some.product === one.product && some.grade === one.grade);
					return it ? [[keyOf(it), Math.min(it.amount, one.amount)]] : [];
				}),
			),
		);
	const go = (one: string) =>
		router.get('/shop', { day: one }, { preserveState: true, preserveScroll: true, replace: true });
	const send = () =>
		router.post(
			'/shop/orders',
			{
				day,
				note: note || null,
				place: place || null,
				lines: chosen.map(({ product, grade, off, price, want }) => ({
					product,
					grade,
					off,
					price,
					amount: want,
				})),
			},
			{
				preserveScroll: true,
				onStart: () => setBusy(true),
				onFinish: () => setBusy(false),
				onError: setErrors,
			},
		);
	return (
		<Shop
			title="Fresh from our farms"
			lead={
				goods.length === 0
					? 'Nothing is ready for this day. Try another day, or see below what comes soon.'
					: `${names.length} kinds of food are ready. You get it ${dayName(day, today) === 'tomorrow' ? 'tomorrow' : `on ${shortDay(day)}`}.`
			}
			above={
				<div className="mt-5">
					<p id="which-day" className="mb-2 text-lg font-semibold">
						When do you need it?
					</p>
					<ul aria-labelledby="which-day" className="grid grid-cols-2 gap-2 sm:flex sm:flex-wrap">
						{days.slice(0, 3).map((one) => (
							<li key={one}>
								<button
									type="button"
									aria-pressed={one === day}
									onClick={() => go(one)}
									className={`min-h-14 w-full rounded-2xl px-2 text-lg leading-tight font-semibold sm:px-4 ${one === day ? 'bg-soil text-white' : 'bg-white'}`}
								>
									{dayName(one, today).replace(/^./, (letter) => letter.toUpperCase())}
								</button>
							</li>
						))}
						<li>
							<label
								className={`flex min-h-14 items-center justify-center gap-2 rounded-2xl px-2 text-lg sm:px-4 font-semibold ${days.indexOf(day) > 2 ? 'bg-soil text-white' : 'bg-white'}`}
							>
								Later
								<input
									type="date"
									min={first}
									max={last}
									value={days.indexOf(day) > 2 ? day : ''}
									onChange={(event) => days.includes(event.target.value) && go(event.target.value)}
									className="w-11 min-w-0 rounded-lg bg-white px-2 py-1 font-normal text-soil sm:w-auto"
								/>
							</label>
						</li>
					</ul>
				</div>
			}
		>
			{warned.map((one) => (
				<a
					key={one.order}
					href={`/shop/orders/${one.order}`}
					className="mb-5 flex items-center gap-4 rounded-3xl bg-tomato p-5 text-lg leading-snug text-white"
				>
					<Picture name="rotten" size={56} />
					<span>
						<strong className="block text-xl">{`Do not eat or sell the ${one.name.toLowerCase()} you got.`}</strong>
						{one.why}
					</span>
				</a>
			))}
			{late.n > 0 && (
				<a
					href="/shop/orders"
					className="mb-5 flex items-center gap-4 rounded-3xl bg-tomato-soft p-4 text-lg leading-snug"
				>
					<Picture name="money" size={48} />
					<span>
						<strong className="block text-xl">{`${rand(late.cents)} should be paid already.`}</strong>
						See what to pay
					</span>
				</a>
			)}
			{buyer.new ? (
				<div className="mb-6 flex items-center gap-4 rounded-3xl bg-spinach-soft p-5 text-lg leading-snug">
					<Picture name="glad" size={64} />
					<span>
						<strong className="block text-xl">{`Welcome, ${buyer.name}.`}</strong>
						We look at your shop now. Mostly it takes one day. Until then you can look around.
					</span>
				</div>
			) : (
				!buyer.open && <Problem text="You cannot order now. Call the market, they help you." />
			)}
			<Problem text={open ? undefined : errors.work} />
			{goods.length > 0 && (
				<div className="mb-6 flex flex-wrap gap-3">
					<label className="relative min-w-0 flex-1 basis-60">
						<span className="sr-only">Find food</span>
						<Search
							size={24}
							aria-hidden="true"
							className="pointer-events-none absolute top-1/2 left-4 -translate-y-1/2"
						/>
						<input
							type="search"
							value={find}
							onChange={(event) => setFind(event.target.value)}
							placeholder="Find food"
							className="min-h-14 w-full rounded-2xl border-2 border-soil-soft bg-white pr-4 pl-13 text-lg placeholder:text-soil-soft"
						/>
					</label>
					<ListFile
						goods={goods}
						onRead={(basket, text) => {
							setBasket(basket);
							setSaid(text);
						}}
					/>
					{usual && usual.length > 0 && (
						<Button large tone="quiet" icon={RotateCcw} onClick={again}>
							The same as last time
						</Button>
					)}
				</div>
			)}
			{said && (
				<p role="status" className="mb-5 rounded-2xl bg-maize-soft p-4 text-lg font-semibold">
					{said}
				</p>
			)}
			<ul aria-label="Food" className="grid grid-cols-1 gap-4 min-[520px]:grid-cols-2 lg:grid-cols-3">
				{shown.map((one) => {
					const want = Math.min(one.amount, basket[keyOf(one)] ?? 0);
					return (
						<li
							key={keyOf(one)}
							aria-label={`${one.name}, grade ${one.grade}`}
							className={`flex flex-col overflow-hidden rounded-[30px] ${looks[names.indexOf(one.name) % looks.length]} ${want > 0 ? 'outline-4 outline-spinach' : ''}`}
						>
							<div className="relative">
								<FoodPhoto photo={one.photo} picture={one.picture} name={one.name} className="h-44" />
								<span className="absolute top-3 left-3 rounded-full ring-4 ring-white">
									<GradeMark grade={one.grade} size={46} />
								</span>
								{one.off > 0 && (
									<strong className="absolute top-3 right-3 rounded-xl bg-tomato px-3 py-1.5 text-lg text-white">
										{`${one.off}% less`}
									</strong>
								)}
							</div>
							<div className="flex flex-1 flex-col gap-3 p-4">
								<div className="flex items-end justify-between gap-3">
									<h2 className="min-w-0 text-[25px] break-words">{one.name}</h2>
									<p className="flex-none text-right leading-tight">
										{one.off > 0 && <s className="block text-lg">{rand(one.full)}</s>}
										<strong className="text-[27px] tabular-nums">{rand(one.price)}</strong>
										<span className="block">{one.unit === 'eggs' ? 'for one egg' : 'for one kg'}</span>
									</p>
								</div>
								<p className="text-lg leading-snug">
									{`${exact(one.amount, one.unit)} there, from ${number(one.farms)} ${one.farms === 1 ? 'farm' : 'farms'}. Weighed ${shortDay(one.newest)}, good until ${shortDay(one.until)}.`}
								</p>
								<div className="mt-auto">
									<HowMuch
										label={`${one.name.toLowerCase()} ${one.grade}${one.off > 0 ? ', cheaper' : ''}`}
										unit={one.unit}
										value={want}
										most={one.amount}
										onChange={(value) => setBasket({ ...basket, [keyOf(one)]: value })}
									/>
								</div>
							</div>
						</li>
					);
				})}
			</ul>
			{goods.length > 0 && shown.length === 0 && (
				<p className="rounded-3xl bg-mist p-6 text-lg">{`There is no "${find}" today.`}</p>
			)}
			{soon.length > 0 && <Soon all={soon} />}
			{chosen.length > 0 && (
				<div className="sticky bottom-20 z-10 mt-8 md:bottom-4">
					<button
						type="button"
						onClick={() => setOpen(true)}
						className="flex min-h-18 w-full items-center gap-4 rounded-3xl bg-main px-5 text-left text-on-main shadow-xl hover:bg-main-dark"
					>
						<ShoppingBasket size={32} aria-hidden="true" className="flex-none" />
						<span className="flex-1 text-xl leading-tight font-bold">See my basket</span>
						<strong className="text-2xl tabular-nums">{rand(sum)}</strong>
					</button>
				</div>
			)}
			{open && (
				<Panel title={`For ${dayName(day, today)}`} onClose={() => setOpen(false)}>
					<Problem text={errors.work ?? Object.values(errors)[0]} />
					<ul className="mb-4 grid max-h-[38dvh] gap-1 overflow-y-auto">
						{chosen.map((one) => (
							<li key={keyOf(one)} className="flex items-center gap-3 border-b border-line py-2 text-lg">
								<Picture name={one.picture} size={38} />
								<span className="min-w-0 flex-1 leading-snug">
									<strong className="block">{`${one.name} ${one.grade}`}</strong>
									{exact(one.want, one.unit)}
								</span>
								<strong className="tabular-nums">{rand(one.want * one.price)}</strong>
							</li>
						))}
					</ul>
					<p className="mb-4 flex justify-between gap-3 text-2xl font-bold">
						<span>Together</span>
						<span className="tabular-nums">{rand(sum)}</span>
					</p>
					{sum > buyer.free && (
						<Problem
							text={`This is more than your limit. Now you can order for ${rand(Math.max(0, buyer.free))}.`}
						/>
					)}
					<div className="mb-5 grid gap-4">
						{places.length > 0 && (
							<label className="text-lg font-semibold">
								Where must the car go?
								<select
									value={place}
									onChange={(event) => setPlace(event.target.value)}
									className={`mt-1.5 ${selectLook}`}
								>
									<option value="">{buyer.place}</option>
									{places.map((one) => (
										<option key={one.id} value={one.id}>{`${one.name}, ${one.address}`}</option>
									))}
								</select>
							</label>
						)}
						<Field
							label="Something the driver must know?"
							value={note}
							maxLength={200}
							onChange={(event) => setNote(event.target.value)}
							help={`${places.length > 0 ? '' : `It comes to ${buyer.place}. `}You pay later, after you have it.`}
							error={errors.note}
						/>
					</div>
					<Button
						large
						icon={Check}
						className="w-full"
						busy={busy}
						disabled={sum > buyer.free || !buyer.open}
						onClick={send}
					>
						Order now
					</Button>
				</Panel>
			)}
		</Shop>
	);
}

/** For who works with lists: take the list, write how much, and give it back. It is read here and never leaves the phone. */
function ListFile({
	goods,
	onRead,
}: {
	goods: Good[];
	onRead: (basket: Record<string, number>, said: string) => void;
}) {
	const look =
		'inline-flex min-h-14 cursor-pointer items-center gap-2 rounded-2xl bg-mist px-4 text-lg font-semibold has-focus-visible:outline-3 has-focus-visible:outline-water';
	return (
		<div className="hidden gap-2 md:flex">
			<a href="/shop/list.csv" className={look}>
				<Download size={22} aria-hidden="true" />
				List
			</a>
			<label className={look}>
				<Upload size={22} aria-hidden="true" />
				List back
				<input
					type="file"
					accept=".csv,text/csv"
					className="sr-only"
					onChange={async (event) => {
						const file = event.target.files?.[0];
						event.target.value = '';
						if (!file) return;
						const { basket, missing } = readList(
							await file.text(),
							goods.map((one) => ({ key: keyOf(one), amount: one.amount })),
						);
						const n = Object.keys(basket).length;
						onRead(
							basket,
							n === 0
								? 'There was no number in the last column.'
								: `${n} ${n === 1 ? 'line is' : 'lines are'} in your basket.${missing > 0 ? ` ${missing} ${missing === 1 ? 'is' : 'are'} not there any more, or less.` : ''}`,
						);
					}}
				/>
			</label>
		</div>
	);
}

/** What grows now and is ready in the next weeks. A buyer can plan, and a farmer finds a buyer. */
function Soon({
	all,
}: {
	all: { name: string; picture: PictureName; unit: 'kg' | 'eggs'; weeks: Record<string, number> }[];
}) {
	const weeks = [...new Set(all.flatMap((one) => Object.keys(one.weeks)))].sort().slice(0, 5);
	return (
		<section aria-labelledby="soon" className="mt-12">
			<h2 id="soon" className="text-[28px]">
				Comes in the next weeks
			</h2>
			<p className="mb-4 text-lg">What grows now near you. The weather can change it.</p>
			<ul className="grid grid-cols-1 gap-3 md:grid-cols-2">
				{all.map((one) => {
					const top = Math.max(...Object.values(one.weeks), 1);
					return (
						<li key={one.name} className="flex items-center gap-4 rounded-3xl bg-mist p-4">
							<Picture name={one.picture} size={54} />
							<div className="min-w-0 flex-1">
								<strong className="block text-xl">{one.name}</strong>
								<ol
									className="mt-1 grid items-end gap-1.5"
									style={{ gridTemplateColumns: `repeat(${weeks.length}, minmax(0, 1fr))` }}
								>
									{weeks.map((week) => {
										const amount = one.weeks[week] ?? 0;
										return (
											<li key={week} className="text-center leading-tight">
												<span className="flex h-14 items-end">
													<span
														className="w-full rounded-t-lg bg-spinach"
														style={{ height: `${Math.max(amount > 0 ? 8 : 2, (amount / top) * 100)}%` }}
													/>
												</span>
												<strong className="block tabular-nums">{number(amount)}</strong>
												{shortDay(week)}
											</li>
										);
									})}
								</ol>
							</div>
						</li>
					);
				})}
			</ul>
			<p className="mt-2 text-soil-soft">The numbers are kg, or eggs. Each week starts on the day below.</p>
		</section>
	);
}
