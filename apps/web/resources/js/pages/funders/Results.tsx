import { Head, Link } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import { big, type GoalKinds, type Programme, withUnit } from '@/lib/funders';
import { longDay } from '@/lib/privacy';
import { Button } from '@/ui/Button';
import { Logo } from '@/ui/Logo';
import { Picture } from '@/ui/Picture';

const monthName = (month: string) =>
	new Date(`${month}-15T12:00:00Z`).toLocaleDateString('en-ZA', { month: 'short', timeZone: 'UTC' });

/** The results of one programme: one page on a screen, and the same on paper. */
export default function Results({
	programme,
	goalKinds,
	until,
	home,
}: {
	programme: Programme;
	goalKinds: GoalKinds;
	until: string | null;
	home: boolean;
}) {
	return (
		<main className="min-h-dvh pb-14 print:pb-0">
			<Head title={programme.name} />
			<header className="bg-deep px-5 py-7 text-white print:bg-white print:px-0 print:text-soil">
				<div className="mx-auto max-w-5xl">
					<div className="flex flex-wrap items-center justify-between gap-4">
						<span className="print:hidden">
							<Logo look="white" />
						</span>
						<span className="hidden print:block">
							<Logo />
						</span>
						<div className="flex flex-wrap gap-3 print:hidden">
							{home && (
								<Link
									href="/home"
									className="grid min-h-12 place-items-center rounded-xl border-2 border-white px-5 text-lg font-semibold"
								>
									Home
								</Link>
							)}
							<Button icon={Printer} className="min-h-12 text-lg" onClick={() => window.print()}>
								Print
							</Button>
						</div>
					</div>
					<h1 className="mt-8 text-[clamp(34px,7vw,64px)]">{programme.name}</h1>
					<p className="mt-2 text-xl">{`${programme.funder}. ${longDay(programme.from)} to ${longDay(programme.to)}.`}</p>
					{programme.about && <p className="mt-2 max-w-3xl text-xl leading-snug">{programme.about}</p>}
				</div>
			</header>
			<div className="mx-auto max-w-5xl px-5 pt-8 print:px-0">
				<ResultsBody programme={programme} goalKinds={goalKinds} />
				<p className="mt-9 text-lg leading-snug">
					{`Numbers below ${programme.smallest} people are not shown, so that nobody can be found.`}
					{programme.counted && ` Counted on ${longDay(programme.counted)}.`}
					{until && ` This address works until ${longDay(until)}.`}
				</p>
			</div>
		</main>
	);
}

export function ResultsBody({ programme, goalKinds }: { programme: Programme; goalKinds: GoalKinds }) {
	const { sums, goals } = programme;
	if (!sums)
		return (
			<p className="rounded-3xl bg-mist p-6 text-xl">The numbers are being counted. Come back in a minute.</p>
		);
	const tallest = Math.max(1, ...sums.months.map((one) => one.kg));
	const most = Math.max(1, ...sums.regions.map((one) => one.farmers ?? 0));
	const shown = Object.entries(goalKinds).filter(([key]) => key !== 'farmers');
	const value = (key: string) => (sums as unknown as Record<string, number | null>)[key] ?? null;
	const why = (key: string) =>
		(key === 'women' || key === 'young') && sums.asked[key] < 100
			? `We know it of ${sums.asked[key]} in 100`
			: null;
	return (
		<>
			<section className="flex flex-wrap items-center gap-x-10 gap-y-4 rounded-[34px] bg-maize p-7 break-inside-avoid">
				<Picture name="house" size={120} />
				<div className="min-w-0 flex-1 basis-60">
					<p className="text-[clamp(56px,13vw,120px)] leading-[.9] font-bold tabular-nums">
						{sums.farmers === null ? `< ${programme.smallest}` : big(sums.farmers)}
					</p>
					<p className="mt-2 text-2xl leading-snug font-semibold">
						{`farmers${sums.people ? `, and ${big(sums.people)} people in their homes` : ''}`}
					</p>
					{goals.farmers !== undefined && sums.farmers !== null && (
						<Goal value={sums.farmers} goal={goals.farmers} unit="" />
					)}
				</div>
			</section>
			<ul aria-label="Results" className="mt-5 grid grid-cols-1 gap-4 min-[420px]:grid-cols-2 lg:grid-cols-5">
				{shown.map(([key, [name, unit, picture]]) => {
					const n = value(key);
					return (
						<li key={key} className="rounded-[28px] bg-mist p-5 break-inside-avoid">
							<Picture name={picture} size={54} />
							<p className="mt-2 text-[34px] leading-none lg:text-[28px] font-bold whitespace-nowrap tabular-nums">
								{n === null ? '–' : withUnit(n, unit)}
							</p>
							<p className="mt-1.5 text-lg leading-snug font-semibold">{name}</p>
							{n === null ? (
								<p className="text-base">Too few to show</p>
							) : (
								why(key) && <p className="text-base">{why(key)}</p>
							)}
							{goals[key] !== undefined && n !== null && <Goal value={n} goal={goals[key]} unit={unit} />}
						</li>
					);
				})}
			</ul>
			{sums.months.length > 0 && (
				<section className="mt-9 break-inside-avoid">
					<h2 className="mb-4 text-3xl">Food, month by month</h2>
					<div
						role="img"
						aria-label={sums.months.map((one) => `${monthName(one.month)}: ${big(one.kg)} kg`).join(', ')}
						className="flex h-60 items-end gap-1.5"
					>
						{sums.months.slice(-12).map((one) => (
							<div key={one.month} className="flex h-full min-w-0 flex-1 flex-col justify-end text-center">
								<span className="hidden text-base font-semibold tabular-nums sm:block">{big(one.kg)}</span>
								<span
									className="mt-1 rounded-t-xl bg-spinach"
									style={{ height: `${Math.max(2, (one.kg / tallest) * 78)}%` }}
								/>
								<span className="mt-1 text-base">{monthName(one.month)}</span>
							</div>
						))}
					</div>
					<p className="mt-1 text-lg">{`Kilos. The most in one month: ${big(tallest)} kg.`}</p>
				</section>
			)}
			{sums.regions.length > 1 && (
				<section className="mt-9 break-inside-avoid">
					<h2 className="mb-4 text-3xl">Where</h2>
					<ul aria-label="Where" className="grid gap-2.5">
						{sums.regions.map((one) => (
							<li key={one.name} className="grid grid-cols-[minmax(0,1fr)_auto] gap-x-4 text-lg">
								<span className="font-semibold">{one.name}</span>
								<strong className="tabular-nums">
									{one.farmers === null ? 'Too few to show' : big(one.farmers)}
								</strong>
								<span className="col-span-2 mt-1 h-4 overflow-hidden rounded-full bg-mist" aria-hidden="true">
									<span
										className="block h-full rounded-full bg-water"
										style={{ width: `${((one.farmers ?? 0) / most) * 100}%` }}
									/>
								</span>
							</li>
						))}
					</ul>
				</section>
			)}
		</>
	);
}

const Goal = ({ value, goal, unit }: { value: number; goal: number; unit: string }) => (
	<div className="mt-3">
		<div className="h-3.5 overflow-hidden rounded-full bg-white" aria-hidden="true">
			<div
				className={`h-full rounded-full ${value >= goal ? 'bg-spinach' : 'bg-soil'}`}
				style={{ width: `${Math.min(100, (value / Math.max(1, goal)) * 100)}%` }}
			/>
		</div>
		<p className="mt-1 text-base font-semibold">
			{value >= goal ? `Reached. The goal was ${withUnit(goal, unit)}` : `Goal: ${withUnit(goal, unit)}`}
		</p>
	</div>
);
