import { Check, Eye, Minus, TriangleAlert } from 'lucide-react';
import { shortDay } from '@/lib/crops';
import { type LevelPage, much, type PlanLine, shortMonth, type WardState } from '@/lib/wards';
import { Picture } from './Picture';

export const signs = { bad: TriangleAlert, watch: Eye, good: Check, none: Minus };
export const fills: Record<WardState, string> = {
	good: 'bg-spinach',
	watch: 'bg-maize',
	bad: 'bg-tomato',
	none: 'bg-line',
};

/** What was brought, what still comes, and the line that we want to reach. */
export function PlanBar({ plan, dark }: { plan: PlanLine; dark?: boolean }) {
	const whole = Math.max(plan.amount, plan.came + plan.comes, 1);
	const part = (amount: number) => `${(amount / whole) * 100}%`;
	const Sign = signs[plan.blind ? 'none' : plan.state];
	return (
		<li className={`rounded-3xl p-4 ${dark ? 'bg-white/10' : 'border-2 border-line'}`}>
			<div className="flex items-center gap-3">
				<span className="grid size-14 flex-none place-items-center rounded-2xl bg-white">
					<Picture name={plan.picture} size={46} />
				</span>
				<p className="min-w-0 flex-1 leading-tight">
					<strong className="block text-xl">{plan.name}</strong>
					<span>
						{shortMonth(plan.from)} to {shortMonth(plan.to)}
					</span>
				</p>
				<p className="flex items-center gap-2 text-2xl font-bold sm:text-[30px] tabular-nums">
					{!plan.blind && (
						<span
							className={`grid size-8 place-items-center rounded-full ${fills[plan.state]} ${plan.state === 'watch' ? 'text-soil' : 'text-white'}`}
						>
							<Sign size={18} strokeWidth={3} aria-hidden="true" />
						</span>
					)}
					{plan.part}%
				</p>
			</div>
			<div className={`relative mt-4 mb-3 flex h-6 rounded-full ${dark ? 'bg-white/15' : 'bg-mist'}`}>
				<div className="h-6 rounded-l-full bg-spinach" style={{ width: part(plan.came) }} />
				<div
					className="furrows h-6 bg-maize"
					style={{ width: part(plan.comes), opacity: plan.comes > 0 ? 1 : 0 }}
				/>
				<span
					aria-hidden="true"
					className={`absolute -top-1.5 h-9 w-1 rounded ${dark ? 'bg-white' : 'bg-soil'}`}
					style={{ left: `calc(${part(plan.amount)} - 4px)` }}
				/>
			</div>
			<p className="flex flex-wrap gap-x-5 gap-y-1 text-lg">
				<span className="flex items-center gap-2">
					<span className="size-4 rounded bg-spinach" />
					<strong>{much(plan.came, plan.unit)}</strong> came in
				</span>
				<span className="flex items-center gap-2">
					<span className="size-4 rounded bg-maize" />
					<strong>{much(plan.comes, plan.unit)}</strong> still comes
				</span>
				<span>
					The plan is <strong>{much(plan.amount, plan.unit)}</strong>
				</span>
			</p>
			{plan.blind && (
				<p className="mt-1.5">We see 26 weeks ahead, and this plan goes further. So it is not late yet.</p>
			)}
		</li>
	);
}

/** The coming twelve weeks of one product. */
export function WeekBars({
	weeks,
	product,
}: {
	weeks: string[];
	product: LevelPage['ahead']['products'][number];
}) {
	const most = Math.max(1, ...product.weeks);
	const best = product.weeks.indexOf(Math.max(...product.weeks));
	return (
		<figure>
			<div
				role="img"
				aria-label={`${product.name}, ${much(product.sum, product.unit)} in 12 weeks. Most in the week of ${shortDay(weeks[best] ?? '')}: ${much(product.weeks[best] ?? 0, product.unit)}`}
				className="flex h-48 items-end gap-1 rounded-3xl bg-mist p-4 sm:gap-2"
			>
				{product.weeks.map((amount, n) => (
					<span key={weeks[n]} className="flex h-full min-w-0 flex-1 flex-col justify-end">
						<span
							className={`w-full rounded-t-lg ${n === best ? 'bg-maize' : 'bg-spinach'}`}
							style={{ height: `${Math.max(2, (amount / most) * 100)}%` }}
						/>
					</span>
				))}
			</div>
			<figcaption className="mt-2.5 flex flex-wrap justify-between gap-2 text-lg">
				<span>{shortDay(weeks[0] ?? '')}</span>
				<strong>
					Most in the week of {shortDay(weeks[best] ?? '')}: {much(product.weeks[best] ?? 0, product.unit)}
				</strong>
				<span>{shortDay(weeks.at(-1) ?? '')}</span>
			</figcaption>
		</figure>
	);
}

/** One measure as a short line: a sign, the number and the goal. */
export function MeasureLine({
	measure,
	one,
	dark,
}: {
	measure: LevelPage['measures'][number];
	one: LevelPage['values'][number] | undefined;
	dark?: boolean;
}) {
	const state = one?.state ?? 'none';
	const value = one?.value ?? null;
	const moved = value !== null && one?.before !== null && one?.before !== undefined ? value - one.before : 0;
	return (
		<li className={`rounded-3xl p-4 ${dark ? 'bg-white/10' : 'border-2 border-line'}`}>
			<div className="flex items-center gap-3">
				<span className="grid size-12 flex-none place-items-center rounded-xl bg-white">
					<Picture name={measure.picture} size={38} />
				</span>
				<p className="min-w-0 flex-1 text-lg font-semibold leading-tight">{measure.name}</p>
				<p className="text-[28px] font-bold tabular-nums">{value === null ? '–' : `${value}%`}</p>
			</div>
			<div className={`relative mt-3 mb-2 h-4 rounded-full ${dark ? 'bg-white/15' : 'bg-mist'}`}>
				<div className={`h-4 rounded-full ${fills[state]}`} style={{ width: `${value ?? 0}%` }} />
				<span
					aria-hidden="true"
					className={`absolute -top-1 h-6 w-1 rounded ${dark ? 'bg-white' : 'bg-soil'}`}
					style={{ left: `calc(${measure.goal}% - 4px)` }}
				/>
			</div>
			<p>
				{value === null
					? 'Too few to count yet'
					: `The goal is ${measure.goal}%${moved === 0 ? '' : `. ${Math.abs(moved)} ${moved > 0 ? 'better' : 'worse'} than 4 weeks ago`}`}
			</p>
		</li>
	);
}
