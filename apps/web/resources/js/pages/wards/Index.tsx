import { Link, router } from '@inertiajs/react';
import {
	ArrowRight,
	Check,
	Eye,
	Minus,
	Phone,
	Search,
	TrendingDown,
	TrendingUp,
	TriangleAlert,
} from 'lucide-react';
import { useRef, useState } from 'react';
import { Office } from '@/layouts/Office';
import { type Measure, type WardState, wardStates } from '@/lib/wards';
import { Button } from '@/ui/Button';
import { JobForm } from '@/ui/JobForm';
import { Picture } from '@/ui/Picture';
import { WardSign } from '@/ui/WardTabs';

interface Ward {
	id: string;
	name: string;
	state: WardState;
	score: number;
	change: number | null;
	farmers: number;
	officers: number;
	alarms: number;
	measures: Record<string, [number | null, WardState]>;
	why: string[];
	manager: { name: string; phone: string | null } | null;
}
interface Props {
	in: { id: string; name: string } | null;
	wards: Ward[];
	states: Partial<Record<WardState, number>>;
	measures: Measure[];
	by: string | null;
	search: string;
	many: boolean;
	counted: string | null;
	jobs: boolean;
}
const signs = { bad: TriangleAlert, watch: Eye, good: Check, none: Minus };
const many = (n: number, one: string, more: string) => `${n.toLocaleString('en-ZA')} ${n === 1 ? one : more}`;

const Round = ({ name }: { name: Measure['picture'] }) => (
	<span className="grid size-12 flex-none place-items-center rounded-xl bg-white">
		<Picture name={name} size={36} />
	</span>
);

/** The reasons, and what to do about the first one. */
function Why({
	ward,
	measures,
	jobs,
	onJob,
}: {
	ward: Ward;
	measures: Measure[];
	jobs: boolean;
	onJob: () => void;
}) {
	const reasons = ward.why.slice(0, 3).map((key) => measures.find((one) => one.key === key));
	const first = reasons[0];
	const Way = (ward.change ?? 0) >= 0 ? TrendingUp : TrendingDown;
	return (
		<section aria-live="polite" className="rounded-[28px] bg-soil p-6 text-white">
			<h2 className="text-[32px]">{ward.name}</h2>
			<p className="mt-2">
				<WardSign state={ward.state} />
			</p>
			{ward.change !== null && Math.abs(ward.change) >= 1 && (
				<p className="mt-3 flex items-center gap-2 text-lg font-semibold">
					<Way size={22} aria-hidden="true" className="text-maize" />
					{ward.change > 0 ? 'Better' : 'Worse'} than 4 weeks ago
				</p>
			)}
			{(reasons.length > 0 || ward.alarms > 0) && <h3 className="mt-6 text-xl text-maize">Why?</h3>}
			<ul className="mt-2 grid gap-2.5 text-lg leading-snug">
				{ward.alarms > 0 && (
					<li className="flex items-center gap-3">
						<Round name="gone" />
						Many animals die on several farms
					</li>
				)}
				{reasons.map(
					(one) =>
						one && (
							<li key={one.key} className="flex items-center gap-3">
								<Round name={one.picture} />
								<span>
									{one.name}: <strong>{ward.measures[one.key]?.[0]}%</strong>, the goal is {one.goal}%
								</span>
							</li>
						),
				)}
			</ul>
			{first && (
				<>
					<h3 className="mt-6 text-xl text-maize">What helps</h3>
					<p className="mt-1 text-lg">{first.tip}</p>
				</>
			)}
			<p className="mt-6 text-lg">
				{many(ward.farmers, 'farmer', 'farmers')},{' '}
				{ward.officers === 0
					? 'and nobody who visits them'
					: many(ward.officers, 'field officer', 'field officers')}
				.
				{ward.officers > 0 &&
					ward.farmers / ward.officers > 150 &&
					` One officer has ${Math.round(ward.farmers / ward.officers).toLocaleString('en-ZA')} farmers. That is too many.`}
			</p>
			<div className="mt-6 grid gap-2.5">
				<Link
					href={`/hq/wards/${ward.id}`}
					className="flex min-h-14 items-center justify-center gap-2.5 rounded-xl bg-maize px-5 text-lg font-bold text-soil"
				>
					Open {ward.name}
					<ArrowRight size={22} aria-hidden="true" />
				</Link>
				{ward.manager?.phone && (
					<a
						href={`tel:${ward.manager.phone}`}
						className="flex min-h-14 items-center justify-center gap-2.5 rounded-xl border-2 border-white px-5 text-lg font-semibold"
					>
						<Phone size={22} aria-hidden="true" />
						Call {ward.manager.name}
					</a>
				)}
				{!ward.manager && <p className="text-lg">This ward has no manager.</p>}
				{jobs && (
					<Button tone="quiet" className="min-h-14 text-lg" onClick={onJob}>
						Give a job here
					</Button>
				)}
			</div>
		</section>
	);
}

export default function Index({
	wards,
	states,
	measures,
	by,
	search,
	many: cut,
	counted,
	jobs,
	in: area,
}: Props) {
	const [chosen, setChosen] = useState<string | null>(null);
	const [words, setWords] = useState(search);
	const [job, setJob] = useState(false);
	const why = useRef<HTMLDivElement>(null);
	const choose = (id: string) => {
		setChosen(id);
		// On a phone the reasons stand above the wards.
		if (why.current && why.current.getBoundingClientRect().top < 0)
			why.current.scrollIntoView({ block: 'start' });
	};
	const ward = wards.find((one) => one.id === chosen) ?? wards[0];
	const measure = measures.find((one) => one.key === by);
	const bad = states.bad ?? 0;
	const go = (more: Record<string, string | null>) =>
		router.get(
			'/hq/wards',
			Object.fromEntries(
				Object.entries({ by, search: words, in: area?.id ?? null, ...more }).filter(([, one]) => one),
			) as never,
			{ preserveState: true, preserveScroll: true },
		);
	return (
		<Office
			title={area ? `Wards of ${area.name}` : 'Wards'}
			lead={
				wards.length === 0
					? search
						? 'No ward has this name.'
						: 'The wards are counted for the first time. Come back in a few minutes.'
					: bad > 0
						? `${bad === 1 ? 'One ward needs' : `${bad} wards need`} help. ${wards[0]?.name} first.`
						: 'No ward needs help today.'
			}
		>
			<ul className="mb-6 flex flex-wrap gap-2.5">
				{(['bad', 'watch', 'good', 'none'] as const)
					.filter((one) => states[one])
					.map((one) => {
						const Sign = signs[one];
						return (
							<li
								key={one}
								className={`flex items-center gap-2 rounded-2xl px-4 py-2.5 text-lg font-semibold ${wardStates[one].soft}`}
							>
								<Sign size={20} strokeWidth={2.8} aria-hidden="true" />
								<strong className="text-2xl tabular-nums">{states[one]}</strong>
								{wardStates[one].name}
							</li>
						);
					})}
			</ul>
			<form
				className="mb-4 flex max-w-xl gap-2.5"
				onSubmit={(event) => {
					event.preventDefault();
					go({});
				}}
			>
				<input
					type="search"
					aria-label="Name of the ward"
					placeholder="Name of the ward"
					value={words}
					onChange={(event) => setWords(event.target.value)}
					className="min-h-14 w-full min-w-0 rounded-xl border-2 border-soil-soft px-4 text-lg"
				/>
				<Button type="submit" tone="strong" icon={Search} className="min-h-14">
					Find
				</Button>
			</form>
			<fieldset className="mb-6">
				<legend className="mb-2 text-lg font-semibold">What do you want to compare?</legend>
				<select
					aria-label="What do you want to compare?"
					value={by ?? ''}
					onChange={(event) => go({ by: event.target.value })}
					className="min-h-14 w-full min-w-0 rounded-xl border-2 border-soil-soft bg-white px-3 text-lg sm:hidden"
				>
					{[{ key: '', name: 'Everything' }, ...measures].map((one) => (
						<option key={one.key} value={one.key}>
							{one.name}
						</option>
					))}
				</select>
				<div className="hidden flex-wrap gap-2 sm:flex">
					{[{ key: '', name: 'Everything' }, ...measures].map((one) => (
						<button
							key={one.key}
							type="button"
							aria-pressed={(by ?? '') === one.key}
							onClick={() => go({ by: one.key })}
							className={`min-h-12 rounded-xl px-4 text-left font-semibold leading-tight ${(by ?? '') === one.key ? 'bg-soil text-white' : 'bg-mist'}`}
						>
							{one.name}
						</button>
					))}
				</div>
			</fieldset>
			{ward && (
				<div className="grid items-start gap-6 lg:grid-cols-[1fr_370px]">
					<ol className="grid grid-cols-2 gap-2.5 sm:grid-cols-3">
						{wards.map((one) => {
							const state = measure ? (one.measures[measure.key]?.[1] ?? 'none') : one.state;
							const Sign = signs[state];
							const value = measure ? one.measures[measure.key]?.[0] : null;
							return (
								<li key={one.id}>
									<button
										type="button"
										aria-pressed={ward.id === one.id}
										onClick={() => choose(one.id)}
										className={`furrows flex h-full min-h-36 w-full flex-col items-start rounded-3xl p-4 text-left leading-snug outline-offset-3 ${wardStates[state].field} ${ward.id === one.id ? 'outline-4 outline-soil' : ''}`}
									>
										<strong className="text-xl">{one.name}</strong>
										<span>{many(one.farmers, 'farmer', 'farmers')}</span>
										<span className="mt-auto flex items-center gap-2 pt-3 text-lg font-semibold">
											<Sign size={20} strokeWidth={2.8} aria-hidden="true" className="flex-none" />
											{measure
												? value === null || value === undefined
													? 'Nothing to count'
													: `${value}%`
												: wardStates[state].name}
										</span>
									</button>
								</li>
							);
						})}
					</ol>
					<div ref={why} className="order-first scroll-mt-20 lg:sticky lg:top-6 lg:order-last">
						<Why key={ward.id} ward={ward} measures={measures} jobs={jobs} onJob={() => setJob(true)} />
					</div>
				</div>
			)}
			{cut && (
				<p className="mt-5 text-lg">
					These are the 60 that need help most. Write a name to find another one.
				</p>
			)}
			<p className="mt-6 max-w-2xl text-lg text-soil-soft">
				Wards are compared in parts of a hundred and never in totals, so that a small ward has the same
				chance.
				{counted &&
					` Counted at ${new Date(counted).toLocaleTimeString('en-ZA', { hour: '2-digit', minute: '2-digit' })}.`}
			</p>
			{job && ward && <JobForm wards={[ward]} kind="other" onClose={() => setJob(false)} />}
		</Office>
	);
}
