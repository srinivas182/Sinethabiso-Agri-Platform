import { Head, Link, usePage } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import type { PictureName } from '@/art/art';
import { shortDay } from '@/lib/crops';
import { below, type LevelPage, monthName, much, wardStates } from '@/lib/wards';
import { Button } from '@/ui/Button';
import { fills, signs } from '@/ui/LevelParts';
import { Logo } from '@/ui/Logo';
import { Picture } from '@/ui/Picture';

const day = new Intl.DateTimeFormat('en-ZA', { day: 'numeric', month: 'long', year: 'numeric' });

/** One sheet of A4. The browser prints it or keeps it as a PDF. */
interface Kept {
	kept?: { every: 'month' | 'quarter'; from: string; to: string };
	/** What was brought in this time. Only in a report that is kept. */
	came?: { name: string; picture: PictureName; unit: 'kg' | 'eggs'; amount: number }[];
}

export default function Report(props: LevelPage & { made: string } & Kept) {
	const {
		area,
		line,
		lead,
		numbers,
		children,
		plans,
		ahead,
		measures,
		values,
		points,
		made,
		kept,
		came = [],
	} = props;
	const { me } = usePage<{ me: { name: string } }>().props;
	return (
		<div className="min-h-dvh bg-mist px-3 py-5 sm:px-6 print:min-h-0 print:bg-white print:p-0">
			<Head title={`${area.name}, one page`} />
			<div className="mx-auto mb-5 flex max-w-[820px] flex-wrap items-center justify-between gap-3 print:hidden">
				<Link
					href={kept ? '/hq/reports' : `/hq/today/${area.id}`}
					className="flex min-h-12 items-center gap-2 text-lg font-semibold underline underline-offset-4"
				>
					<ArrowLeft size={21} aria-hidden="true" />
					Back to {kept ? 'the reports' : area.name}
				</Link>
				<Button icon={Printer} className="min-h-13 text-lg" onClick={() => window.print()}>
					Print or save as PDF
				</Button>
			</div>
			<main className="sheet mx-auto max-w-[820px] rounded-3xl bg-white p-6 sm:p-10 print:max-w-none print:rounded-none print:p-0">
				<header className="flex flex-wrap items-start justify-between gap-4 border-soil border-b-4 pb-4">
					<div>
						<h1 className="text-[34px]">{area.name}</h1>
						<p className="text-lg">
							{kept
								? kept.every === 'month'
									? monthName(kept.from)
									: `${monthName(kept.from)} to ${monthName(kept.to)}`
								: [...line.map((one) => one.name).reverse(), day.format(new Date(made))].join(', ')}
						</p>
					</div>
					<Logo size={26} />
				</header>
				<p className="mt-5 text-2xl font-bold leading-snug">{lead}</p>
				{points.length > 1 && (
					<ul className="mt-2 grid gap-1 text-lg">
						{points.slice(1, 4).map((one) => (
							<li key={one.key} className="flex items-center gap-2.5">
								<Picture name={one.picture} size={26} />
								<span>
									<strong>{one.title}</strong> {one.text}
								</span>
							</li>
						))}
					</ul>
				)}
				<dl className="mt-5 grid grid-cols-2 gap-2.5 sm:grid-cols-4 print:grid-cols-4">
					{(
						[
							['Farmers', numbers.farmers],
							['New in 7 days', numbers.new_week],
							['Field officers', numbers.officers],
							['Wards', numbers.wards],
						] as const
					).map(([name, value]) => (
						<div key={name} className="rounded-2xl bg-mist p-3">
							<dt>{name}</dt>
							<dd className="text-2xl font-bold tabular-nums">
								{value === undefined ? '–' : Math.round(value).toLocaleString('en-ZA')}
							</dd>
						</div>
					))}
				</dl>
				{came.length > 0 && (
					<section className="mt-6">
						<h2 className="mb-2 text-xl">What was brought</h2>
						<ul className="flex flex-wrap gap-2.5">
							{came.map((one) => (
								<li key={one.name} className="flex items-center gap-2 rounded-xl bg-mist px-3 py-2">
									<Picture name={one.picture} size={26} />
									{one.name} <strong>{much(one.amount, one.unit)}</strong>
								</li>
							))}
						</ul>
					</section>
				)}
				{plans.length > 0 && (
					<section className="mt-6">
						<h2 className="mb-2 text-xl">The plan</h2>
						<ul className="grid gap-2">
							{plans.slice(0, 5).map((one) => {
								const whole = Math.max(one.amount, one.came + one.comes, 1);
								return (
									<li key={one.id} className="grid grid-cols-[30px_1fr_auto] items-center gap-x-3">
										<Picture name={one.picture} size={30} />
										<div>
											<p className="leading-tight">
												<strong>{one.name}</strong>, until {monthName(one.to)}. {much(one.came, one.unit)}{' '}
												came, {much(one.comes, one.unit)} comes, the plan is {much(one.amount, one.unit)}
											</p>
											<div className="mt-1 flex h-2.5 overflow-hidden rounded-full bg-mist">
												<span className="bg-spinach" style={{ width: `${(one.came / whole) * 100}%` }} />
												<span className="bg-maize" style={{ width: `${(one.comes / whole) * 100}%` }} />
											</div>
										</div>
										<strong className="text-xl tabular-nums">{one.part}%</strong>
									</li>
								);
							})}
						</ul>
					</section>
				)}
				<section className="mt-6">
					<h2 className="mb-2 text-xl">How we work</h2>
					<ul className="grid gap-x-8 gap-y-2 sm:grid-cols-2 print:grid-cols-2">
						{measures.map((one) => {
							const value = values.find((it) => it.key === one.key);
							const Sign = signs[value?.state ?? 'none'];
							return (
								<li key={one.key} className="flex items-center gap-2.5 border-line border-b pb-1.5">
									<span
										className={`grid size-6 flex-none place-items-center rounded-full ${fills[value?.state ?? 'none']} ${value?.state === 'good' || value?.state === 'bad' ? 'text-white' : ''}`}
									>
										<Sign size={14} strokeWidth={3} aria-hidden="true" />
									</span>
									<span className="flex-1">{one.name}</span>
									<strong className="tabular-nums">
										{value?.value === null || value === undefined ? '–' : `${value.value}%`}
									</strong>
									<span className="text-soil-soft">of {one.goal}%</span>
								</li>
							);
						})}
					</ul>
				</section>
				{children.length > 0 && (
					<section className="mt-6">
						<h2 className="mb-2 text-xl">The {below[area.level]}, who needs help first</h2>
						<table className="w-full text-left">
							<thead>
								<tr className="border-soil border-b-2">
									<th className="py-1.5 pr-2">Name</th>
									<th className="py-1.5 pr-2 text-right">Farmers</th>
									<th className="py-1.5 pl-3">State</th>
									<th className="hidden py-1.5 pl-3 sm:table-cell print:table-cell">Why</th>
								</tr>
							</thead>
							<tbody>
								{children.slice(0, 10).map((one) => {
									const Sign = signs[one.state];
									const first = measures.find((it) => it.key === one.why[0]);
									return (
										<tr key={one.id} className="border-line border-b">
											<td className="py-1.5 pr-2 font-semibold">{one.name}</td>
											<td className="py-1.5 pr-2 text-right tabular-nums">
												{one.farmers.toLocaleString('en-ZA')}
											</td>
											<td className="py-1.5 pl-3">
												<span className="inline-flex items-center gap-1.5">
													<Sign size={16} strokeWidth={2.8} aria-hidden="true" />
													{wardStates[one.state].name}
												</span>
											</td>
											<td className="hidden py-1.5 pl-3 sm:table-cell print:table-cell">
												{first ? `${first.name}: ${one.measures[first.key]?.[0]}%` : ''}
											</td>
										</tr>
									);
								})}
							</tbody>
						</table>
						{children.length > 10 && <p className="mt-1.5">And {children.length - 10} more.</p>}
					</section>
				)}
				{ahead.products.length > 0 && (
					<p className="mt-6">
						<strong>Comes until {shortDay(ahead.weeks.at(-1) ?? '')}:</strong>{' '}
						{ahead.products
							.slice(0, 6)
							.map((one) => `${one.name.toLowerCase()} ${much(one.sum, one.unit)}`)
							.join(', ')}
						. This is an estimate.
					</p>
				)}
				<footer className="mt-6 border-line border-t pt-3 text-soil-soft">
					{kept ? 'Kept since' : `Made for ${me.name} on`} {day.format(new Date(made))}. Added up from the
					wards. No farmer is named here.
				</footer>
			</main>
		</div>
	);
}
