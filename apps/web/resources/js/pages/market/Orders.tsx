import { Link } from '@inertiajs/react';
import { ChevronRight, ShoppingBasket } from 'lucide-react';
import { Shop } from '@/layouts/Shop';
import { type OrderData, stand } from '@/lib/market';
import { rand } from '@/lib/money';
import { shortDay } from '@/lib/nursery';
import { Pages } from '@/ui/Pages';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';

export default function Orders({
	orders,
	next,
	before,
	money,
}: {
	orders: OrderData[];
	next: string | null;
	before: string | null;
	money: { owes: number; limit: number; credit: number; late: number };
}) {
	const part = Math.min(100, (money.owes / Math.max(1, money.limit)) * 100);
	return (
		<Shop
			title="My orders"
			lead={
				orders.length === 0
					? 'You did not order yet.'
					: money.late > 0
						? `Please pay ${rand(money.late)} now.`
						: money.owes > 0
							? 'Nothing is late. Thank you.'
							: 'Everything is paid. Thank you.'
			}
		>
			<section aria-label="Your limit" className="mb-8 rounded-[28px] bg-mist p-5">
				<div className="mb-3 flex flex-wrap items-end justify-between gap-3">
					<p className="text-lg">
						Booked or not paid yet
						<strong className="block text-[32px] leading-none tabular-nums">{rand(money.owes)}</strong>
					</p>
					<p className="text-lg sm:text-right">
						You can still order for
						<strong className="block text-[32px] leading-none tabular-nums">
							{rand(Math.max(0, money.limit - money.owes))}
						</strong>
					</p>
				</div>
				<div className="h-5 overflow-hidden rounded-full bg-white">
					<div
						className={`h-full rounded-full ${money.late > 0 ? 'bg-tomato' : 'bg-spinach'}`}
						style={{ width: `${part}%` }}
					/>
				</div>
				{money.credit > 0 && (
					<p className="mt-3 text-lg font-semibold">{`We owe you ${rand(money.credit)}. It goes off your next bill.`}</p>
				)}
			</section>
			{orders.length === 0 && (
				<Link
					href="/shop"
					className="inline-flex min-h-15 items-center gap-2.5 rounded-xl bg-main px-6 text-xl font-semibold text-on-main"
				>
					<ShoppingBasket size={26} aria-hidden="true" />
					See the food
				</Link>
			)}
			<ul aria-label="Orders" className="grid gap-3">
				{orders.map((one) => {
					const [kind, word] = stand(one);
					return (
						<li key={one.id}>
							<Link
								href={`/shop/orders/${one.id}`}
								className="flex flex-wrap items-center gap-x-4 gap-y-2 rounded-[26px] border-2 border-line p-4 hover:border-soil"
							>
								<span className="flex flex-none -space-x-3">
									{one.lines.slice(0, 3).map((line) => (
										<span key={line.id} className="rounded-full bg-mist p-1.5 ring-3 ring-white">
											<Picture name={line.picture} size={38} />
										</span>
									))}
								</span>
								<span className="min-w-0 flex-1 basis-40 text-lg leading-snug">
									<strong className="block text-xl">{shortDay(one.day)}</strong>
									{one.lines.map((line) => line.name).join(', ')}
									{one.standing && ' (each week)'}
								</span>
								<strong className="text-xl tabular-nums">
									{rand(one.state === 'done' ? one.due : one.cents)}
								</strong>
								<Status kind={kind}>{word}</Status>
								<ChevronRight size={24} aria-hidden="true" className="hidden sm:block" />
							</Link>
						</li>
					);
				})}
			</ul>
			<Pages before={before} next={next} />
		</Shop>
	);
}
