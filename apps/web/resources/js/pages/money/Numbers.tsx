import { Link } from '@inertiajs/react';
import { Office } from '@/layouts/Office';
import { rand } from '@/lib/money';
import { number } from '@/lib/nursery';
import { MoneyTabs } from '@/ui/MoneyTabs';
import { Status } from '@/ui/Status';
import { Flow, type Sum } from './Index';

/** From the ward to the nation: what is paid, on its way, and still owed. */
export default function Numbers({
	area,
	line,
	sum,
	late,
	below,
}: {
	area: { id: string; name: string; level: string };
	line: { id: string; name: string }[];
	sum: Sum;
	late: string;
	below: (Sum & { id: string; name: string })[];
}) {
	return (
		<Office
			title={`Money in ${area.name}`}
			lead={
				sum.owed === 0
					? `Every farmer is paid. In 12 months that is ${rand(sum.year)}.`
					: sum.oldest && sum.oldest < late
						? `Some farmers wait longer than two weeks. Together that is ${rand(sum.owed)}.`
						: `${rand(sum.year)} paid in 12 months. ${number(sum.farmers)} ${sum.farmers === 1 ? 'farmer waits' : 'farmers wait'}.`
			}
		>
			<MoneyTabs at="numbers" />
			{line.length > 1 && (
				<nav aria-label="Areas above" className="mb-5 flex flex-wrap gap-2 text-lg">
					{line.map((one) => (
						<Link
							key={one.id}
							href={`/hq/money/numbers?area=${one.id}`}
							aria-current={one.id === area.id ? 'page' : undefined}
							className={`flex min-h-11 items-center rounded-xl px-4 font-semibold ${one.id === area.id ? 'bg-mist' : 'underline underline-offset-4'}`}
						>
							{one.name}
						</Link>
					))}
				</nav>
			)}
			<Flow sum={sum} />
			{below.length > 0 && <h2 className="mb-4 text-2xl">Who waits the most</h2>}
			<ul className="grid gap-3">
				{below.map((one) => {
					const all = Math.max(1, one.owed + one.on_way + one.year);
					return (
						<li key={one.id}>
							<Link
								href={`/hq/money/numbers?area=${one.id}`}
								className="block rounded-3xl border-2 border-line p-4 hover:border-soil"
							>
								<span className="mb-2 flex flex-wrap items-center justify-between gap-2">
									<strong className="text-xl">{one.name}</strong>
									{one.owed === 0 ? (
										<Status kind="good">All paid</Status>
									) : one.oldest && one.oldest < late ? (
										<Status kind="bad">Longer than two weeks</Status>
									) : (
										<Status kind="wait">{`${number(one.farmers)} wait`}</Status>
									)}
								</span>
								<span className="flex h-8 overflow-hidden rounded-xl bg-mist">
									<span className="bg-spinach" style={{ width: `${(one.year / all) * 100}%` }} />
									<span className="bg-water" style={{ width: `${(one.on_way / all) * 100}%` }} />
									<span className="bg-maize" style={{ width: `${(one.owed / all) * 100}%` }} />
								</span>
								<span className="mt-2 block text-lg leading-snug">
									{`${rand(one.year)} paid in 12 months, ${rand(one.owed)} not yet.`}
									{one.no_way > 0 && ` ${number(one.no_way)} without bank details.`}
								</span>
							</Link>
						</li>
					);
				})}
			</ul>
		</Office>
	);
}
