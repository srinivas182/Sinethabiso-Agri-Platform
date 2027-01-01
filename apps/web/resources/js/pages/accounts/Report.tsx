import { Link } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import { Office } from '@/layouts/Office';
import { costKinds } from '@/lib/accounts';
import { rand } from '@/lib/money';
import { AccountsTabs } from '@/ui/AccountsTabs';
import { AreaLinks } from '@/ui/AreaLinks';
import { Button } from '@/ui/Button';
import { Picture } from '@/ui/Picture';

const month = (day: string) =>
	new Date(`${day}T12:00:00Z`).toLocaleDateString('en-ZA', { month: 'short', timeZone: 'UTC' });

/** Half a year of one area: what farmers got, and what the work cost beside it. */
export default function Report({
	area,
	line,
	months,
	kinds,
	below,
}: {
	area: { id: string; name: string; level: string };
	line: { id: string; name: string }[];
	months: { month: string; food: number; costs: number; income: number }[];
	kinds: { kind: string; cents: number }[];
	below: { id: string; name: string; food: number; costs: number }[];
}) {
	const food = months.reduce((all, one) => all + one.food, 0);
	const costs = months.reduce((all, one) => all + one.costs, 0);
	const income = months.reduce((all, one) => all + one.income, 0);
	const most = Math.max(1, ...months.flatMap((one) => [one.food, one.costs]));
	const top = Math.max(1, ...kinds.map((one) => one.cents));
	const each = food > 0 ? Math.round((costs / food) * 100) : null;
	return (
		<Office
			title={`Money in ${area.name}`}
			lead={
				each === null
					? `${rand(costs)} was spent in six months.`
					: `For each 100 rand that farmers got, the work cost ${each} rand.`
			}
		>
			<div className="print:hidden">
				<AccountsTabs at="report" />
				<AreaLinks line={line} at={area.id} href="/hq/accounts/report" />
			</div>
			<h2 className="mb-4 hidden text-3xl print:block">{`Money in ${area.name}, six months`}</h2>
			<ul className="mb-8 grid grid-cols-1 gap-3 sm:grid-cols-3">
				{(
					[
						['Farmers got', food, 'bg-spinach text-white'],
						['The work cost', costs, 'bg-maize'],
						['Came in', income, 'bg-water text-white'],
					] as const
				).map(([name, cents, look]) => (
					<li key={name} className={`rounded-[28px] p-5 ${look}`}>
						<span className="block text-lg">{name}</span>
						<strong className="text-[28px] whitespace-nowrap tabular-nums">{rand(cents)}</strong>
					</li>
				))}
			</ul>
			<section className="mb-9">
				<h2 className="mb-2 text-2xl">Month by month</h2>
				<p className="mb-4 flex flex-wrap gap-5 text-lg">
					<span className="flex items-center gap-2">
						<span aria-hidden="true" className="size-5 rounded bg-spinach" /> Farmers
					</span>
					<span className="flex items-center gap-2">
						<span aria-hidden="true" className="size-5 rounded bg-maize" /> Costs
					</span>
				</p>
				<ol className="grid grid-cols-6 items-end gap-2 sm:gap-5">
					{months.map((one) => (
						<li key={one.month} className="min-w-0">
							<span className="sr-only">{`${month(one.month)}: farmers ${rand(one.food)}, costs ${rand(one.costs)}`}</span>
							<span aria-hidden="true" className="flex h-44 items-end gap-1 border-b-3 border-soil">
								<span
									className="flex-1 rounded-t-lg bg-spinach"
									style={{ height: `${(one.food / most) * 100}%` }}
								/>
								<span
									className="flex-1 rounded-t-lg bg-maize"
									style={{ height: `${(one.costs / most) * 100}%` }}
								/>
							</span>
							<span aria-hidden="true" className="mt-1 block text-center text-lg font-semibold">
								{month(one.month)}
							</span>
						</li>
					))}
				</ol>
			</section>
			{kinds.length > 0 && (
				<section className="mb-9">
					<h2 className="mb-4 text-2xl">What the money went to</h2>
					<ul className="grid grid-cols-1 gap-3">
						{kinds.map((one) => (
							<li key={one.kind} className="flex items-center gap-3 text-lg">
								<Picture name={costKinds[one.kind]?.picture ?? 'receipt'} size={42} />
								<span className="min-w-0 flex-1">
									<span className="flex justify-between gap-3">
										<strong>{costKinds[one.kind]?.name}</strong>
										<span className="whitespace-nowrap tabular-nums">{rand(one.cents)}</span>
									</span>
									<span className="mt-1 block h-4 rounded-full bg-mist">
										<span
											className="block h-full rounded-full bg-maize"
											style={{ width: `${Math.max(2, (one.cents / top) * 100)}%` }}
										/>
									</span>
								</span>
							</li>
						))}
					</ul>
				</section>
			)}
			{below.length > 0 && (
				<section className="mb-8">
					<h2 className="mb-4 text-2xl">Below it</h2>
					<ul className="grid grid-cols-1 gap-3 md:grid-cols-2">
						{below.map((one) => (
							<li key={one.id}>
								<Link
									href={`/hq/accounts/report?area=${one.id}`}
									className="block rounded-3xl border-2 border-line p-4 text-lg hover:border-soil"
								>
									<strong className="block text-xl">{one.name}</strong>
									{`Farmers ${rand(one.food)}, costs ${rand(one.costs)}`}
								</Link>
							</li>
						))}
					</ul>
				</section>
			)}
			<div className="print:hidden">
				<Button large tone="quiet" icon={Printer} onClick={() => window.print()}>
					Print
				</Button>
			</div>
		</Office>
	);
}
