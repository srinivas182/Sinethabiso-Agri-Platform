import { Link } from '@inertiajs/react';
import { ArrowRight, ChevronRight, MessageCircleQuestionMark, Monitor, Phone, Printer } from 'lucide-react';
import { useRef, useState } from 'react';
import { Office } from '@/layouts/Office';
import { below, type Child, type LevelPage, type Measure, much, wardStates } from '@/lib/wards';
import { AreaLine } from '@/ui/AreaLine';
import { Button } from '@/ui/Button';
import { JobForm } from '@/ui/JobForm';
import { MeasureLine, PlanBar, signs, WeekBars } from '@/ui/LevelParts';
import { Picture } from '@/ui/Picture';
import { WardSign } from '@/ui/WardTabs';

const count = (n: number, one: string, more: string) =>
	`${n.toLocaleString('en-ZA')} ${n === 1 ? one : more}`;
const tones = { bad: 'bg-tomato text-white', wait: 'bg-maize' };

function Why({
	area,
	measures,
	onAsk,
}: {
	area: Child;
	measures: Measure[];
	onAsk: ((words: string) => void) | null;
}) {
	const reasons = area.why.slice(0, 3).flatMap((key) => measures.find((one) => one.key === key) ?? []);
	const first = reasons[0];
	return (
		<section aria-live="polite" className="rounded-[28px] bg-soil p-6 text-white">
			<h3 className="text-[30px]">{area.name}</h3>
			<p className="mt-2">
				<WardSign state={area.state} />
			</p>
			<p className="mt-3 text-lg">
				{count(area.farmers, 'farmer', 'farmers')}
				{area.level !== 'ward' && ` in ${count(area.wards, 'ward', 'wards')}`}.
				{area.badWards > 0 &&
					area.level !== 'ward' &&
					` ${area.badWards === 1 ? 'One ward needs' : `${area.badWards} wards need`} help.`}
			</p>
			{(reasons.length > 0 || area.alarms > 0) && (
				<ul className="mt-4 grid gap-2.5 text-lg leading-snug">
					{area.alarms > 0 && (
						<li className="flex items-center gap-3">
							<span className="grid size-12 flex-none place-items-center rounded-xl bg-white">
								<Picture name="gone" size={36} />
							</span>
							Many animals die {area.level === 'ward' ? 'here' : `in ${count(area.alarms, 'ward', 'wards')}`}
						</li>
					)}
					{reasons.map((one) => (
						<li key={one.key} className="flex items-center gap-3">
							<span className="grid size-12 flex-none place-items-center rounded-xl bg-white">
								<Picture name={one.picture} size={36} />
							</span>
							<span>
								{one.name}: <strong>{area.measures[one.key]?.[0]}%</strong>, the goal is {one.goal}%
							</span>
						</li>
					))}
				</ul>
			)}
			<div className="mt-6 grid gap-2.5">
				<Link
					href={area.level === 'ward' ? `/hq/wards/${area.id}` : `/hq/today/${area.id}`}
					className="flex min-h-14 items-center justify-center gap-2.5 rounded-xl bg-maize px-5 text-lg font-bold text-soil"
				>
					Open {area.name}
					<ArrowRight size={22} aria-hidden="true" />
				</Link>
				{onAsk && (
					<Button
						tone="quiet"
						icon={MessageCircleQuestionMark}
						className="min-h-14 text-lg"
						onClick={() => onAsk(first ? `${first.name}: ${area.measures[first.key]?.[0]}%. Why?` : '')}
					>
						Ask {area.manager?.name ?? 'why'}
					</Button>
				)}
				{area.manager?.phone && (
					<a
						href={`tel:${area.manager.phone}`}
						className="flex min-h-14 items-center justify-center gap-2.5 rounded-xl border-2 border-white px-5 text-lg font-semibold"
					>
						<Phone size={22} aria-hidden="true" />
						Call {area.manager.name}
					</a>
				)}
				{!area.manager && <p className="text-lg">Nobody leads this area yet.</p>}
			</div>
		</section>
	);
}

export default function Today(props: LevelPage) {
	const { area, line, lead, numbers, children, plans, ahead, measures, values, points, wards, can } = props;
	const [chosen, setChosen] = useState<string | null>(null);
	const [product, setProduct] = useState(ahead.products[0]?.key);
	const [ask, setAsk] = useState<{ area: Child; words: string } | null>(null);
	const why = useRef<HTMLDivElement>(null);
	const child = children.find((one) => one.id === chosen) ?? children[0];
	const shown = ahead.products.find((one) => one.key === product) ?? ahead.products[0];
	const choose = (id: string) => {
		setChosen(id);
		if (why.current && why.current.getBoundingClientRect().top < 0)
			why.current.scrollIntoView({ block: 'start' });
	};
	return (
		<Office title={area.name} lead={lead}>
			<AreaLine line={line} />
			<div className="mb-8 flex flex-wrap gap-2.5">
				<Link
					href={`/hq/today/${area.id}/report`}
					className="flex min-h-13 items-center gap-2.5 rounded-xl border-2 border-soil px-5 text-lg font-semibold"
				>
					<Printer size={22} aria-hidden="true" />
					One page to print
				</Link>
				<Link
					href={`/hq/today/${area.id}/wall`}
					className="flex min-h-13 items-center gap-2.5 rounded-xl border-2 border-soil px-5 text-lg font-semibold"
				>
					<Monitor size={22} aria-hidden="true" />
					For the meeting
				</Link>
			</div>

			{points.length > 0 && (
				<section className="mb-10">
					<h2 className="mb-3 text-2xl">Look at this first</h2>
					<ul className="grid grid-cols-1 gap-3 md:grid-cols-2">
						{points.map((one) => (
							<li key={one.key}>
								<Link
									href={one.href}
									className={`flex min-h-24 items-center gap-4 rounded-3xl p-3.5 ${tones[one.tone]}`}
								>
									<span className="grid size-16 flex-none place-items-center rounded-2xl bg-white">
										<Picture name={one.picture} size={48} />
									</span>
									<span className="min-w-0 flex-1 leading-tight">
										<strong className="block text-xl">{one.title}</strong>
										<span className="text-lg">{one.text}</span>
									</span>
									<ChevronRight size={28} aria-hidden="true" className="flex-none" />
								</Link>
							</li>
						))}
					</ul>
				</section>
			)}

			<section className="mb-10 scroll-mt-20" id="plan">
				<div className="mb-3 flex flex-wrap items-center justify-between gap-3">
					<h2 className="text-2xl">Will we reach the plan?</h2>
					{can.goals && (
						<Link
							href={`/hq/goals?area=${area.id}`}
							className="flex min-h-11 items-center font-semibold underline underline-offset-4"
						>
							Set the plan
						</Link>
					)}
				</div>
				{plans.length === 0 ? (
					<p className="rounded-3xl bg-mist p-6 text-lg">
						{area.name} has no plan for these months yet. A plan says how much of each food you want, until
						when.
					</p>
				) : (
					<ul className="grid grid-cols-1 gap-3 lg:grid-cols-2">
						{plans.map((one) => (
							<PlanBar key={one.id} plan={one} />
						))}
					</ul>
				)}
			</section>

			{child && (
				<section className="mb-10">
					<h2 className="mb-1 text-2xl">The {below[area.level]}</h2>
					<p className="mb-4 flex flex-wrap gap-x-4 text-lg">
						{(['bad', 'watch', 'good', 'none'] as const)
							.filter((one) => wards[one])
							.map((one) => (
								<span key={one}>
									<strong>{count(wards[one] ?? 0, 'ward', 'wards')}</strong>{' '}
									{wardStates[one].name.toLowerCase()}
								</span>
							))}
					</p>
					<div className="grid items-start gap-6 lg:grid-cols-[1fr_370px]">
						<ol className="grid grid-cols-2 gap-2.5 sm:grid-cols-3">
							{children.map((one) => {
								const Sign = signs[one.state];
								return (
									<li key={one.id}>
										<button
											type="button"
											aria-pressed={child.id === one.id}
											onClick={() => choose(one.id)}
											className={`furrows flex h-full min-h-36 w-full flex-col items-start rounded-3xl p-4 text-left leading-snug outline-offset-3 ${wardStates[one.state].field} ${child.id === one.id ? 'outline-4 outline-soil' : ''}`}
										>
											<strong className="text-xl">{one.name}</strong>
											<span>{count(one.farmers, 'farmer', 'farmers')}</span>
											<span className="mt-auto flex items-center gap-2 pt-3 text-lg font-semibold">
												<Sign size={20} strokeWidth={2.8} aria-hidden="true" className="flex-none" />
												{one.farmers === 0 ? 'Nobody yet' : wardStates[one.state].name}
											</span>
										</button>
									</li>
								);
							})}
						</ol>
						<div ref={why} className="order-first scroll-mt-20 lg:sticky lg:top-6 lg:order-last">
							<Why
								key={child.id}
								area={child}
								measures={measures}
								onAsk={can.jobs ? (words) => setAsk({ area: child, words }) : null}
							/>
						</div>
					</div>
				</section>
			)}

			{shown && (
				<section className="mb-10">
					<h2 className="mb-3 text-2xl">What comes in 12 weeks</h2>
					<div className="mb-4 flex flex-wrap gap-2.5">
						{ahead.products.map((one) => (
							<button
								key={one.key}
								type="button"
								aria-pressed={one.key === shown.key}
								onClick={() => setProduct(one.key)}
								className={`flex min-h-15 items-center gap-2.5 rounded-2xl border-3 px-3.5 text-left leading-tight ${one.key === shown.key ? 'border-soil bg-maize' : 'border-line bg-white'}`}
							>
								<Picture name={one.picture} size={38} />
								<span>
									<span className="block font-semibold">{one.name}</span>
									<span className="block">{much(one.sum, one.unit)}</span>
								</span>
							</button>
						))}
					</div>
					<WeekBars weeks={ahead.weeks} product={shown} />
				</section>
			)}

			<section>
				<h2 className="mb-3 text-2xl">How we work</h2>
				<ul className="grid grid-cols-1 gap-3 md:grid-cols-2 lg:grid-cols-3">
					{measures.map((one) => (
						<MeasureLine key={one.key} measure={one} one={values.find((it) => it.key === one.key)} />
					))}
				</ul>
				<p className="mt-5 max-w-2xl text-lg text-soil-soft">
					{count(numbers.farmers ?? 0, 'farmer', 'farmers')},{' '}
					{count(numbers.officers ?? 0, 'field officer', 'field officers')},{' '}
					{count(numbers.wards ?? 0, 'ward', 'wards')}. Added up from the wards, which are counted once an
					hour.
				</p>
			</section>
			{ask && (
				<JobForm
					wards={[ask.area]}
					kind="question"
					title={`Ask ${ask.area.name}`}
					words={ask.words}
					onClose={() => setAsk(null)}
				/>
			)}
		</Office>
	);
}
