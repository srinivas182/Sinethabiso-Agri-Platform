import { Link } from '@inertiajs/react';
import type { PictureName } from '@/art/art';
import { Office } from '@/layouts/Office';
import { nearly, rand } from '@/lib/money';
import { exact } from '@/lib/weighing';
import { AreaLinks } from '@/ui/AreaLinks';
import { MarketTabs } from '@/ui/MarketParts';
import { Picture } from '@/ui/Picture';

interface Money {
	cents: number;
	cost: number;
}
interface Product extends Money {
	name: string;
	picture: PictureName;
	unit: 'kg' | 'eggs';
	offered: number;
	sold: number;
	refused: number;
	given: number;
	thrown: number;
}
const share = (one: Money) => (one.cents > 0 ? Math.round((one.cost / one.cents) * 100) : 0);

/** What buyers paid, what farmers got of it, and what nobody ate. */
export default function Numbers({
	area,
	line,
	months,
	products,
	below,
}: {
	area: { id: string; name: string };
	line: { id: string; name: string }[];
	months: (Money & { month: string })[];
	products: Product[];
	below: (Money & { id: string; name: string })[];
}) {
	const all = months.reduce((sum, one) => ({ cents: sum.cents + one.cents, cost: sum.cost + one.cost }), {
		cents: 0,
		cost: 0,
	});
	const top = Math.max(1, ...months.map((one) => Math.max(one.cents, one.cost)));
	const name = (month: string, long = false) =>
		new Date(`${month}T12:00:00Z`).toLocaleDateString('en-ZA', {
			month: long ? 'long' : 'short',
			timeZone: 'UTC',
		});
	const part = share(all);
	return (
		<Office
			title={`Sales from ${area.name}`}
			lead={
				all.cents === 0
					? 'Nothing was sold from here in 6 months.'
					: `Of each rand from a buyer, the farmer gets ${part} cents.`
			}
		>
			<MarketTabs at="numbers" />
			<AreaLinks line={line} at={area.id} href="/hq/market/numbers" />
			{all.cents > 0 && (
				<section aria-label="One rand" className="mb-9 rounded-[32px] bg-mist p-5 sm:p-7">
					<div className="flex h-24 overflow-hidden rounded-3xl text-xl font-bold sm:h-28 sm:text-3xl">
						<span
							className="flex items-center gap-3 bg-spinach px-4 text-white sm:px-6"
							style={{ width: `${Math.min(100, part)}%` }}
						>
							<Picture name="hands" size={52} />
							{`${part}c`}
						</span>
						<span className="flex flex-1 items-center gap-2 bg-maize px-3 sm:px-6">
							{part < 100 && `${100 - part}c`}
						</span>
					</div>
					<dl className="mt-4 grid gap-3 text-lg sm:grid-cols-3">
						<div>
							<dt>Buyers, in 6 months</dt>
							<dd className="text-[28px] leading-tight font-bold tabular-nums">{rand(all.cents)}</dd>
						</div>
						<div>
							<dt>To the farmers</dt>
							<dd className="text-[28px] leading-tight font-bold tabular-nums">{rand(all.cost)}</dd>
						</div>
						<div>
							<dt>For cars, work and losses</dt>
							<dd className="text-[28px] leading-tight font-bold tabular-nums">
								{rand(all.cents - all.cost)}
							</dd>
						</div>
					</dl>
				</section>
			)}
			<section aria-labelledby="months" className="mb-10">
				<h2 id="months" className="mb-4 text-2xl">
					Month by month
				</h2>
				<ol className="grid grid-cols-6 items-end gap-1.5 sm:gap-4">
					{months.map((one) => (
						<li key={one.month} className="min-w-0 text-center">
							<span className="sr-only">{`${name(one.month, true)}: buyers ${rand(one.cents)}, farmers ${rand(one.cost)}`}</span>
							<span aria-hidden="true">
								<span className="block text-sm font-bold tabular-nums sm:text-lg">
									{one.cents > 0 ? nearly(one.cents) : ''}
								</span>
								<span className="flex h-44 items-end overflow-hidden rounded-2xl bg-mist">
									<span
										className="flex w-full items-end rounded-t-xl bg-maize"
										style={{ height: `${(one.cents / top) * 100}%` }}
									>
										<span
											className="w-full bg-spinach"
											style={{ height: `${Math.min(100, (one.cost / Math.max(1, one.cents)) * 100)}%` }}
										/>
									</span>
								</span>
								<span className="mt-1 block text-lg font-semibold">{name(one.month)}</span>
							</span>
						</li>
					))}
				</ol>
				<p className="mt-3 flex flex-wrap gap-x-6 gap-y-1 text-lg">
					<span className="flex items-center gap-2">
						<span className="size-5 rounded bg-spinach" aria-hidden="true" />
						For the farmers
					</span>
					<span className="flex items-center gap-2">
						<span className="size-5 rounded bg-maize" aria-hidden="true" />
						For cars, work and losses
					</span>
				</p>
			</section>
			{products.length > 0 && (
				<section aria-labelledby="eaten" className="mb-10">
					<h2 id="eaten" className="mb-4 text-2xl">
						What happened with the food
					</h2>
					<ul className="grid grid-cols-1 gap-3 lg:grid-cols-2">
						{products.map((one) => {
							const lost = one.thrown + one.refused;
							const whole = Math.max(1, one.offered, one.sold + one.given + lost);
							return (
								<li key={one.name} className="flex items-center gap-4 rounded-3xl border-2 border-line p-4">
									<Picture name={one.picture} size={52} />
									<div className="min-w-0 flex-1 text-lg leading-snug">
										<strong className="block text-xl">{one.name}</strong>
										<span className="my-1.5 flex h-6 overflow-hidden rounded-lg bg-mist" aria-hidden="true">
											<span className="bg-spinach" style={{ width: `${(one.sold / whole) * 100}%` }} />
											<span className="bg-water" style={{ width: `${(one.given / whole) * 100}%` }} />
											<span className="bg-tomato" style={{ width: `${(lost / whole) * 100}%` }} />
										</span>
										{[
											`${exact(one.sold, one.unit)} sold`,
											one.given > 0 && `${exact(one.given, one.unit)} given away`,
											lost > 0 && `${exact(lost, one.unit)} lost`,
										]
											.filter(Boolean)
											.join(', ')}
									</div>
								</li>
							);
						})}
					</ul>
				</section>
			)}
			{below.length > 0 && (
				<section aria-labelledby="below">
					<h2 id="below" className="mb-4 text-2xl">
						Who sold the most
					</h2>
					<ul className="grid grid-cols-1 gap-3 md:grid-cols-2">
						{below.map((one) => (
							<li key={one.id}>
								<Link
									href={`/hq/market/numbers?area=${one.id}`}
									className="flex min-h-18 items-center gap-4 rounded-3xl border-2 border-line p-4 text-lg hover:border-soil"
								>
									<strong className="min-w-0 flex-1 text-xl">{one.name}</strong>
									<span className="text-right leading-snug">
										<strong className="block text-xl tabular-nums">{rand(one.cents)}</strong>
										{`farmers ${share(one)}%`}
									</span>
								</Link>
							</li>
						))}
					</ul>
				</section>
			)}
		</Office>
	);
}
