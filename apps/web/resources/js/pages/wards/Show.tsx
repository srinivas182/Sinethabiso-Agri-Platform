import { Link } from '@inertiajs/react';
import { ChevronRight, Footprints, Phone, TrendingDown, TrendingUp, UserPlus } from 'lucide-react';
import { useState } from 'react';
import type { PictureName } from '@/art/art';
import { Office } from '@/layouts/Office';
import { type Measure, type Small, type ToVisit, type WardState, whyVisit } from '@/lib/wards';
import { AreaLine } from '@/ui/AreaLine';
import { Face } from '@/ui/Face';
import { JobForm } from '@/ui/JobForm';
import { Initial } from '@/ui/Person';
import { Picture } from '@/ui/Picture';
import { WardSign, WardTabs } from '@/ui/WardTabs';

interface Props {
	ward: Small;
	line: Small[];
	state: WardState;
	many: boolean;
	lead: string;
	waiting: {
		key: string;
		picture: PictureName;
		tone: 'bad' | 'wait' | 'good';
		title: string;
		text: string;
		href: string | null;
	}[];
	more: number;
	toVisit: ToVisit[];
	every: number;
	numbers: Record<string, number>;
	measures: Measure[];
	values: { key: string; value: number | null; state: WardState; before: number | null }[];
	why: string[];
	team:
		| {
				id: string;
				name: string;
				phone: string | null;
				roles: string[];
				visits: number;
				open: number;
				late: number;
		  }[]
		| null;
	can: { jobs: boolean; farmers: boolean; farms: boolean };
}
const tones = { bad: 'bg-tomato text-white', wait: 'bg-maize', good: 'bg-mist' };
const number = (value: number) => Math.round(value).toLocaleString('en-ZA');

/** One part of a hundred, with a mark where the goal is. */
function Bar({ measure, one }: { measure: Measure; one: Props['values'][number] }) {
	const colour = { good: 'bg-spinach', watch: 'bg-maize', bad: 'bg-tomato', none: 'bg-line' }[one.state];
	const up = one.before !== null && one.value !== null ? one.value - one.before : 0;
	const Way = up > 0 ? TrendingUp : TrendingDown;
	return (
		<li className="rounded-3xl border-2 border-line p-4">
			<div className="flex items-center gap-3">
				<Picture name={measure.picture} size={42} />
				<p className="min-w-0 flex-1 text-lg font-semibold leading-tight">{measure.name}</p>
				<p className="text-[28px] font-bold tabular-nums">{one.value === null ? '–' : `${one.value}%`}</p>
			</div>
			<div className="relative mt-3 mb-2 h-4 rounded-full bg-mist">
				<div className={`h-4 rounded-full ${colour}`} style={{ width: `${one.value ?? 0}%` }} />
				<span
					aria-hidden="true"
					className="absolute -top-1 h-6 w-1 rounded bg-soil"
					style={{ left: `${measure.goal}%` }}
				/>
			</div>
			<p className="flex flex-wrap items-center gap-x-3 text-soil-soft">
				{one.value === null ? 'Too few to count yet' : `The goal is ${measure.goal}%`}
				{up !== 0 && (
					<span
						className={`inline-flex items-center gap-1 font-semibold ${up > 0 ? 'text-spinach-dark' : 'text-tomato-dark'}`}
					>
						<Way size={18} aria-hidden="true" />
						{Math.abs(up)} {up > 0 ? 'better' : 'worse'} than 4 weeks ago
					</span>
				)}
			</p>
			{(one.state === 'bad' || one.state === 'watch') && <p className="mt-1.5 text-lg">{measure.tip}</p>}
		</li>
	);
}

export default function Show(props: Props) {
	const { ward, state, lead, waiting, more, toVisit, numbers, measures, values, team, can } = props;
	const [job, setJob] = useState<ToVisit | true | null>(null);
	const [all, setAll] = useState(false);
	const tiles = (
		[
			['harvest_week', 'plot', 'kg of harvest this week', '/hq/crops', 'bg-spinach-soft'],
			['eggs_week', 'egg', 'eggs this week', '/hq/animals', 'bg-maize-soft'],
			['kg_week', 'scale', 'kg weighed in 7 days', '/hq/weighing?days=7', 'bg-beetroot-soft'],
			['trainings', 'star', 'training days ahead', '/hq/training', 'bg-water-soft'],
			['new_week', 'glad', 'new farmers in 7 days', '/hq/farmers', 'bg-mist'],
		] as const
	).filter(([key]) => numbers[key] !== undefined);
	return (
		<Office title={ward.name} lead={lead}>
			<AreaLine line={props.line} />
			<WardTabs at="today" ward={ward} many={props.many} map={can.farmers} farms={can.farms} />
			{waiting.length > 0 && (
				<section className="mb-9">
					<h2 className="mb-3 text-2xl">What waits</h2>
					<ul className="grid gap-3 md:grid-cols-2">
						{waiting.map((one, n) => {
							const inside = (
								<>
									<span className="grid size-13 flex-none place-items-center rounded-2xl bg-white sm:size-16">
										<Picture name={one.picture} size={42} />
									</span>
									<span className="min-w-0 flex-1 leading-tight">
										<strong className="block text-xl">{one.title}</strong>
										<span className="text-lg">{one.text}</span>
									</span>
								</>
							);
							const look = `flex min-h-20 items-center gap-3.5 rounded-3xl p-3.5 ${tones[one.tone]}`;
							return (
								<li key={one.key} className={n > 2 && !all ? 'hidden md:block' : ''}>
									{one.href ? (
										<Link href={one.href} className={look}>
											{inside}
											<ChevronRight size={28} aria-hidden="true" className="flex-none" />
										</Link>
									) : (
										<div className={look}>{inside}</div>
									)}
								</li>
							);
						})}
					</ul>
					{waiting.length > 3 && !all && (
						<button
							type="button"
							onClick={() => setAll(true)}
							className="mt-3 min-h-13 w-full rounded-xl border-2 border-soil text-lg font-semibold md:hidden"
						>
							Show {waiting.length - 3} more
						</button>
					)}
					{more > 0 && (
						<p className={`mt-3 text-lg font-semibold ${all ? '' : 'hidden md:block'}`}>And {more} more.</p>
					)}
				</section>
			)}
			{toVisit.length > 0 && (
				<section className="mb-9">
					<h2 className="mb-3 text-2xl">Whom to visit next</h2>
					<ul className="grid gap-2.5 md:grid-cols-2">
						{toVisit.map((one) => (
							<li
								key={one.id}
								className="flex flex-wrap items-center gap-3 rounded-3xl border-2 border-line p-3"
							>
								<Link
									href={`/hq/farmers/${one.id}`}
									className="flex min-w-0 flex-1 basis-48 items-center gap-3.5"
								>
									<Face face={one.face} photo={one.photo} size={58} />
									<span className="min-w-0 leading-tight">
										<strong className="block text-xl underline underline-offset-4">{one.name}</strong>
										<span className={`text-lg ${one.why === 'help' ? 'font-semibold text-tomato-dark' : ''}`}>
											{whyVisit(one)}
										</span>
									</span>
								</Link>
								<span className="flex gap-2">
									{one.phone && (
										<a
											href={`tel:${one.phone}`}
											aria-label={`Call ${one.name}`}
											className="grid size-13 place-items-center rounded-xl bg-soil text-white"
										>
											<Phone size={22} aria-hidden="true" />
										</a>
									)}
									{one.goes && (
										<span className="flex min-h-13 items-center gap-2 rounded-xl bg-spinach-soft px-4 font-semibold text-spinach-dark">
											<Footprints size={20} aria-hidden="true" />
											{one.goes} goes
										</span>
									)}
									{can.jobs && !one.goes && (
										<button
											type="button"
											aria-label={`Send somebody to ${one.name}`}
											onClick={() => setJob(one)}
											className="flex min-h-13 items-center gap-2 rounded-xl bg-spinach px-4 font-semibold text-white"
										>
											<UserPlus size={22} aria-hidden="true" />
											Send
										</button>
									)}
								</span>
							</li>
						))}
					</ul>
				</section>
			)}
			<section className="mb-9">
				<h2 className="mb-3 text-2xl">This week</h2>
				<ul className="grid grid-cols-2 gap-3 lg:grid-cols-5">
					{tiles.map(([key, picture, name, href, look]) => {
						const inside = (
							<>
								<Picture name={picture} size={46} />
								<strong className="mt-2 block text-[30px] leading-none tabular-nums">
									{number(numbers[key] ?? 0)}
								</strong>
								<span className="text-lg leading-tight">{name}</span>
							</>
						);
						return (
							<li key={key}>
								{can.farmers ? (
									<Link href={href} className={`block h-full rounded-3xl p-4 ${look}`}>
										{inside}
									</Link>
								) : (
									<div className={`h-full rounded-3xl p-4 ${look}`}>{inside}</div>
								)}
							</li>
						);
					})}
				</ul>
			</section>
			<section className="mb-9">
				<div className="mb-3 flex flex-wrap items-center justify-between gap-3">
					<h2 className="text-2xl">How the ward does</h2>
					<WardSign state={state} />
				</div>
				<ul className="grid gap-3 md:grid-cols-2 lg:grid-cols-3">
					{measures.map((measure) => {
						const one = values.find((value) => value.key === measure.key);
						return one && <Bar key={measure.key} measure={measure} one={one} />;
					})}
				</ul>
			</section>
			{team && (
				<section>
					<div className="mb-3 flex flex-wrap items-center justify-between gap-3">
						<h2 className="text-2xl">The team</h2>
						{can.jobs && (
							<button
								type="button"
								onClick={() => setJob(true)}
								className="min-h-12 rounded-xl bg-spinach px-5 text-lg font-semibold text-white"
							>
								Give a job
							</button>
						)}
					</div>
					<ul className="grid gap-2.5 md:grid-cols-2">
						{team.map((one) => (
							<li key={one.id} className="flex items-center gap-3.5 rounded-3xl border-2 border-line p-3">
								<Initial name={one.name} size={52} />
								<span className="min-w-0 flex-1 leading-tight">
									<strong className="block text-xl">{one.name}</strong>
									<span className="block">{one.roles.join(', ')}</span>
									<span className="block font-semibold">
										{one.visits} {one.visits === 1 ? 'visit' : 'visits'} this week, {one.open} open{' '}
										{one.open === 1 ? 'job' : 'jobs'}
										{one.late > 0 && <span className="text-tomato-dark">, {one.late} late</span>}
									</span>
								</span>
								{one.phone && (
									<a
										href={`tel:${one.phone}`}
										aria-label={`Call ${one.name}`}
										className="grid size-13 flex-none place-items-center rounded-xl bg-soil text-white"
									>
										<Phone size={22} aria-hidden="true" />
									</a>
								)}
							</li>
						))}
					</ul>
				</section>
			)}
			{job && <JobForm wards={[ward]} farmer={job === true ? undefined : job} onClose={() => setJob(null)} />}
		</Office>
	);
}
