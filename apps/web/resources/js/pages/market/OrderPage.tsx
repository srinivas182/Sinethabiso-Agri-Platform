import { Link, router, usePage } from '@inertiajs/react';
import { ArrowLeft, Phone, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { Office } from '@/layouts/Office';
import { type ClaimData, type OrderData, stand } from '@/lib/market';
import { rand } from '@/lib/money';
import { shortDay } from '@/lib/nursery';
import { exact } from '@/lib/weighing';
import { Button } from '@/ui/Button';
import { Field } from '@/ui/Field';
import { OrderLines, OrderWay, Problem, Signature } from '@/ui/MarketParts';
import { Panel } from '@/ui/Panel';
import { Status } from '@/ui/Status';

export default function OrderPage({
	order,
	buyer,
	bill,
	taken,
	sign,
	done,
	by,
	drive,
	from,
	claims,
}: {
	order: OrderData;
	buyer: { id: string; name: string; phone: string; address: string; area: string };
	bill: string | null;
	taken: string | null;
	sign: string | null;
	done: string | null;
	by: string;
	drive: { id: string; driver: string; day: string } | null;
	from: {
		number: string;
		name: string;
		unit: 'kg' | 'eggs';
		ward: string;
		farms: number;
		amount: number;
		stopped: boolean;
	}[];
	claims: ClaimData[];
}) {
	const may = usePage<{ may: string[] }>().props.may.includes('market.write');
	const [open, setOpen] = useState(false);
	const [why, setWhy] = useState('');
	const [errors, setErrors] = useState<Record<string, string>>({});
	const [kind, word] = stand(order);
	return (
		<Office
			title={`${buyer.name}, ${shortDay(order.day)}`}
			lead={
				order.state === 'booked'
					? drive
						? `${drive.driver} brings it.`
						: 'It has no car yet.'
					: order.state === 'done'
						? order.bill === 'paid' || order.bill === null
							? 'Brought and paid.'
							: `Brought. ${rand(order.due)} must come until ${shortDay(order.until ?? order.day)}.`
						: order.state === 'driving'
							? 'The car is on the way.'
							: 'Cancelled. The food can be sold again.'
			}
		>
			<Link
				href="/hq/market/orders"
				className="mb-5 inline-flex min-h-11 items-center gap-2 font-semibold underline underline-offset-4"
			>
				<ArrowLeft size={20} aria-hidden="true" />
				Orders
			</Link>
			{order.state !== 'gone' && <OrderWay one={order} office />}
			<div className="mt-7 grid items-start gap-8 lg:grid-cols-[1fr_320px]">
				<div className="grid gap-7">
					<OrderLines one={order} />
					<section aria-labelledby="from">
						<h2 id="from" className="mb-3 text-2xl">
							Where it comes from
						</h2>
						<ul className="grid gap-2">
							{from.map((one) => (
								<li
									key={one.number + one.name}
									className="flex flex-wrap items-center gap-x-4 gap-y-1 rounded-2xl bg-mist px-4 py-2.5 text-lg"
								>
									<Link
										href={`/hq/market/loads/${one.number}`}
										className="inline-flex min-h-11 items-center font-bold tabular-nums underline underline-offset-4"
									>
										{one.number}
									</Link>
									<span className="flex-1">{`${one.name}, ${one.farms} ${one.farms === 1 ? 'farm' : 'farms'} in ${one.ward}`}</span>
									{one.stopped && <Status kind="bad">Stopped</Status>}
									<strong className="tabular-nums">{exact(one.amount, one.unit)}</strong>
								</li>
							))}
						</ul>
					</section>
					{claims.length > 0 && (
						<section aria-labelledby="claims">
							<h2 id="claims" className="mb-3 text-2xl">
								What was not good
							</h2>
							<ul className="grid gap-3">
								{claims.map((one) => (
									<li
										key={one.id}
										className="flex flex-wrap items-center gap-4 rounded-3xl bg-maize-soft p-4 text-lg"
									>
										{one.photo && (
											<a href={`/hq/market/claims/${one.id}/photo`} target="_blank" rel="noreferrer">
												<img
													src={`/hq/market/claims/${one.id}/photo`}
													alt={one.words}
													className="size-28 rounded-2xl object-cover"
												/>
											</a>
										)}
										<span className="min-w-0 flex-1 basis-40 leading-snug">
											<strong className="block text-xl">{one.words}</strong>
											{`${one.amount}, that is ${rand(one.cents)}`}
											{one.answer && <span className="block">{one.answer}</span>}
										</span>
										{one.state === 'asks' ? (
											<Link
												href="/hq/yes?kind=claim"
												className="inline-flex min-h-12 items-center rounded-xl bg-soil px-5 font-semibold text-white"
											>
												Answer
											</Link>
										) : (
											<Status kind={one.state === 'agreed' ? 'good' : 'bad'}>
												{one.state === 'agreed' ? 'Agreed' : 'Not agreed'}
											</Status>
										)}
									</li>
								))}
							</ul>
						</section>
					)}
				</div>
				<aside aria-label="Buyer" className="grid gap-3 rounded-[28px] bg-mist p-5 text-lg">
					<Status kind={kind}>{word}</Status>
					<strong className="text-[34px] leading-none tabular-nums">
						{rand(order.state === 'done' ? order.due : order.cents)}
					</strong>
					{bill && <p className="tabular-nums">{`Bill ${bill}`}</p>}
					<p className="leading-snug">
						<strong className="block text-xl">{buyer.name}</strong>
						{`${buyer.address}, ${buyer.area}`}
					</p>
					<a
						href={`tel:${buyer.phone}`}
						className="inline-flex min-h-13 items-center justify-center gap-2.5 rounded-xl bg-soil px-5 font-semibold text-white"
					>
						<Phone size={22} aria-hidden="true" />
						Call
					</a>
					{drive && (
						<Link
							href={`/hq/market/drives/${drive.id}`}
							className="inline-flex min-h-11 items-center font-semibold underline underline-offset-4"
						>
							{`Car of ${drive.driver}`}
						</Link>
					)}
					{taken && done && (
						<div className="grid gap-2">
							<p>{`${taken} took it on ${shortDay(done.slice(0, 10))}`}</p>
							{sign && <Signature path={sign} name={taken} />}
						</div>
					)}
					{order.note && <p>{`"${order.note}"`}</p>}
					<p className="text-soil-soft">{`Order ${order.number}, ${order.standing ? 'each week' : `by ${by}`}`}</p>
					{may && order.state === 'booked' && (
						<Button tone="quiet" icon={Trash2} onClick={() => setOpen(true)}>
							Cancel the order
						</Button>
					)}
				</aside>
			</div>
			{open && (
				<Panel title="Cancel this order?" onClose={() => setOpen(false)}>
					<form
						className="grid gap-5"
						onSubmit={(event) => {
							event.preventDefault();
							router.post(
								`/hq/market/orders/${order.id}/cancel`,
								{ why },
								{ onError: setErrors, onSuccess: () => setOpen(false) },
							);
						}}
					>
						<Problem text={errors.work} />
						<Field
							label="Why?"
							value={why}
							onChange={(event) => setWhy(event.target.value)}
							error={errors.why}
							help="Call the buyer too."
						/>
						<Button type="submit" large tone="danger">
							Cancel the order
						</Button>
					</form>
				</Panel>
			)}
		</Office>
	);
}
