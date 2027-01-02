import { Link, router } from '@inertiajs/react';
import {
	ArrowLeft,
	Camera,
	Check,
	CreditCard,
	Download,
	MessageSquareWarning,
	Printer,
	Trash2,
} from 'lucide-react';
import { useState } from 'react';
import { Shop } from '@/layouts/Shop';
import { type ClaimData, dayName, type OrderData, type OrderLine } from '@/lib/market';
import { rand } from '@/lib/money';
import { shortDay } from '@/lib/nursery';
import { exact } from '@/lib/weighing';
import { Button } from '@/ui/Button';
import { Field } from '@/ui/Field';
import { HowMuch, OrderLines, OrderWay, Problem, Signature } from '@/ui/MarketParts';
import { Panel } from '@/ui/Panel';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';

export default function OrderPage({
	order,
	buyer,
	bill,
	taken,
	sign,
	done,
	driver,
	from,
	claims,
	can,
	pays,
}: {
	order: OrderData;
	buyer: { name: string; address: string };
	bill: string | null;
	taken: string | null;
	sign: string | null;
	done: string | null;
	driver: string | null;
	from: {
		line: string;
		number: string;
		ward: string;
		farms: number;
		picked: string;
		amount: number;
		stopped: string | null;
	}[];
	claims: ClaimData[];
	can: { cancel: boolean; claim: boolean };
	pays: boolean;
}) {
	const [about, setAbout] = useState<OrderLine | null>(null);
	const [sure, setSure] = useState(false);
	const [data, setData] = useState<{ amount: number; words: string; photo: File | null }>({
		amount: 0,
		words: '',
		photo: null,
	});
	const [errors, setErrors] = useState<Record<string, string>>({});
	const [busy, setBusy] = useState(false);
	const options = {
		preserveScroll: true,
		onStart: () => setBusy(true),
		onFinish: () => setBusy(false),
		onError: setErrors,
		onSuccess: () => {
			setErrors({});
			setAbout(null);
			setSure(false);
		},
	};
	const today = new Date().toISOString().slice(0, 10);
	const bad = from.find((one) => one.stopped);
	return (
		<Shop
			title={order.state === 'done' ? `Order of ${shortDay(order.day)}` : `For ${dayName(order.day, today)}`}
			lead={
				order.state === 'gone'
					? 'This order is cancelled. You pay nothing.'
					: order.state === 'booked'
						? 'It is yours. We bring it on this day.'
						: order.state === 'driving'
							? `${driver ?? 'The driver'} is on the way to you.`
							: order.bill === 'paid' || order.bill === null
								? 'You have it, and it is paid. Thank you.'
								: `Please pay ${rand(order.due)} until ${shortDay(order.until ?? order.day)}.`
			}
		>
			<Link
				href="/shop/orders"
				className="mb-5 inline-flex min-h-11 items-center gap-2 font-semibold underline underline-offset-4 print:hidden"
			>
				<ArrowLeft size={20} aria-hidden="true" />
				My orders
			</Link>
			{bad && (
				<p role="alert" className="mb-5 flex items-center gap-4 rounded-3xl bg-tomato p-5 text-lg text-white">
					<Picture name="rotten" size={56} />
					<span>
						<strong className="block text-xl">Do not eat or sell this food.</strong>
						{bad.stopped}
					</span>
				</p>
			)}
			<Problem text={about || sure ? undefined : errors.work} />
			{order.state !== 'gone' && <OrderWay one={order} />}
			<div className="mt-7 grid items-start gap-8 lg:grid-cols-[1fr_340px]">
				<section aria-labelledby="what">
					<h2 id="what" className="mb-3 text-2xl">
						What you get
					</h2>
					<OrderLines
						one={order}
						more={(line) => {
							const claim = claims.find((one) => one.line === line.id);
							const origin = from.filter((one) => one.line === line.id);
							return (
								<div className="w-full">
									{origin.length > 0 && (
										<p className="text-lg leading-snug">
											{origin
												.map(
													(one) =>
														`From ${one.farms} ${one.farms === 1 ? 'farm' : 'farms'} in ${one.ward}, weighed ${shortDay(one.picked)}.`,
												)
												.join(' ')}
											<span className="block text-soil-soft tabular-nums">
												{origin.map((one) => one.number).join(', ')}
											</span>
										</p>
									)}
									{claim ? (
										<p className="mt-2 flex flex-wrap items-center gap-2 text-lg">
											<Status
												kind={claim.state === 'agreed' ? 'good' : claim.state === 'refused' ? 'bad' : 'wait'}
											>
												{claim.state === 'agreed'
													? `${rand(claim.cents)} less to pay`
													: claim.state === 'refused'
														? 'We do not agree'
														: 'We look at it'}
											</Status>
											{claim.answer}
										</p>
									) : (
										can.claim &&
										(line.got ?? 0) > 0 && (
											<Button
												tone="quiet"
												icon={MessageSquareWarning}
												className="mt-2 print:hidden"
												aria-label={`${line.name} is not good`}
												onClick={() => {
													setData({ amount: 0, words: '', photo: null });
													setErrors({});
													setAbout(line);
												}}
											>
												Something is not good
											</Button>
										)
									)}
								</div>
							);
						}}
					/>
				</section>
				<aside aria-label="Bill" className="grid gap-3 rounded-[30px] bg-mist p-5 text-lg print:bg-white">
					<p className="leading-snug">
						<strong className="block text-xl">{buyer.name}</strong>
						{buyer.address}
					</p>
					<p className="border-t-2 border-white pt-3">
						{order.state === 'done' ? 'To pay' : 'Together'}
						<strong className="block text-[38px] leading-none tabular-nums">
							{rand(order.state === 'done' ? order.due : order.cents)}
						</strong>
					</p>
					{bill && order.due > 0 && (
						<p className="rounded-2xl bg-white p-4 leading-snug">
							Write this number when you pay
							<strong className="block text-2xl tabular-nums">{bill}</strong>
						</p>
					)}
					{pays && (order.bill === 'open' || order.bill === 'late') && order.due > 0 && (
						<Button
							large
							icon={CreditCard}
							busy={busy}
							onClick={() => router.post(`/shop/orders/${order.id}/pay`, {}, options)}
						>
							Pay now
						</Button>
					)}
					<p>{`Order ${order.number}${order.ref ? `, your number ${order.ref}` : ''}`}</p>
					{taken && done && (
						<div className="grid gap-2">
							<p>{`${taken} took it on ${shortDay(done.slice(0, 10))}`}</p>
							{sign && <Signature path={sign} name={taken} />}
						</div>
					)}
					{order.note && <p>{`"${order.note}"`}</p>}
					{order.state === 'done' && (
						<>
							<Button tone="quiet" icon={Printer} className="print:hidden" onClick={() => window.print()}>
								Print the bill
							</Button>
							<a
								href="/shop/food-safety.csv"
								className="inline-flex min-h-11 items-center gap-2 font-semibold underline underline-offset-4 print:hidden"
							>
								<Download size={20} aria-hidden="true" />
								File for food safety
							</a>
							<p className="text-soil-soft">This is not a tax invoice.</p>
						</>
					)}
					{can.cancel && (
						<Button tone="quiet" icon={Trash2} onClick={() => setSure(true)}>
							I do not need it
						</Button>
					)}
				</aside>
			</div>
			{sure && (
				<Panel title="Cancel this order?" onClose={() => setSure(false)}>
					<Problem text={errors.work} />
					<p className="mb-5 text-lg">Then somebody else can buy this food. You pay nothing.</p>
					<Button
						large
						tone="danger"
						busy={busy}
						className="w-full"
						onClick={() => router.post(`/shop/orders/${order.id}/cancel`, {}, options)}
					>
						Cancel the order
					</Button>
				</Panel>
			)}
			{about && (
				<Panel title={`What is wrong with the ${about.name.toLowerCase()}?`} onClose={() => setAbout(null)}>
					<form
						className="grid gap-5"
						onSubmit={(event) => {
							event.preventDefault();
							router.post(`/shop/orders/${order.id}/claims`, { ...data, line: about.id }, options);
						}}
					>
						<div>
							<p className="mb-1.5 text-lg font-semibold">{`How much of ${exact(about.got ?? 0, about.unit)} is not good?`}</p>
							<div className="rounded-2xl border-2 border-soil-soft">
								<HowMuch
									label="is not good"
									unit={about.unit}
									most={about.got ?? 0}
									value={data.amount}
									onChange={(amount) => setData({ ...data, amount })}
								/>
							</div>
							{errors.amount && (
								<p role="alert" className="mt-2 font-semibold text-tomato-dark">
									{errors.amount}
								</p>
							)}
						</div>
						<label
							className={`flex min-h-16 cursor-pointer items-center justify-center gap-3 rounded-2xl border-3 border-dashed border-soil text-xl font-semibold has-focus-visible:outline-3 has-focus-visible:outline-water ${data.photo ? 'bg-spinach-soft' : ''}`}
						>
							{data.photo ? <Check size={28} aria-hidden="true" /> : <Camera size={28} aria-hidden="true" />}
							{data.photo ? 'The photo is there' : 'Take a photo'}
							<input
								type="file"
								accept="image/*"
								capture="environment"
								className="sr-only"
								onChange={(event) => setData({ ...data, photo: event.target.files?.[0] ?? null })}
							/>
						</label>
						{errors.photo && (
							<p role="alert" className="font-semibold text-tomato-dark">
								{errors.photo}
							</p>
						)}
						<Field
							label="What is not good?"
							value={data.words}
							onChange={(event) => setData({ ...data, words: event.target.value })}
							error={errors.words ?? errors.work}
							help="For example: brown leaves."
						/>
						<Button type="submit" large icon={Check} busy={busy}>
							Tell the market
						</Button>
					</form>
				</Panel>
			)}
		</Shop>
	);
}
