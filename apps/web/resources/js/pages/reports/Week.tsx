import { Link } from '@inertiajs/react';
import { ArrowLeft, Check, Send, TrendingDown, TrendingUp } from 'lucide-react';
import { useState } from 'react';
import type { PictureName } from '@/art/art';
import { Office } from '@/layouts/Office';
import { shortDay } from '@/lib/crops';
import type { Measure, Small, WardState } from '@/lib/wards';
import { Button } from '@/ui/Button';
import { useSend } from '@/ui/FarmParts';
import { fills, signs } from '@/ui/LevelParts';
import { Picture } from '@/ui/Picture';
import { WardSign } from '@/ui/WardTabs';

interface Sent {
	id: string;
	week: string;
	state: WardState;
	good: string | null;
	need: string | null;
	by: string;
	at: string;
	readBy: string | null;
	answer: string | null;
}
interface Props {
	ward: Small;
	week: string;
	report: Sent | null;
	numbers: Record<string, number>;
	before: Record<string, number>;
	measures: Measure[];
	values: { key: string; value: number | null; state: WardState; before: number | null }[];
	weeks: Sent[];
	can: { send: boolean; read: boolean };
}
const area =
	'mt-1.5 w-full rounded-xl border-2 border-soil-soft bg-white p-4 text-lg font-normal leading-snug';
const facts = [
	['farmers', 'glad', 'Farmers'],
	['new_week', 'seed', 'New farmers'],
	['kg_week', 'scale', 'Kg weighed'],
	['eggs_week', 'egg', 'Eggs'],
	['trainings', 'star', 'Training days ahead'],
	['visited', 'boots', 'Farms visited in 30 days'],
] as const satisfies readonly (readonly [string, PictureName, string])[];

/** The numbers are there already. A person adds what no number can say. */
export default function Week({ ward, week, report, numbers, before, measures, values, weeks, can }: Props) {
	const { errors, busy, send } = useSend(() => undefined);
	const [good, setGood] = useState('');
	const [need, setNeed] = useState('');
	const [answer, setAnswer] = useState('');
	return (
		<Office
			title={`${ward.name}, the week from ${shortDay(week)}`}
			lead={
				can.send
					? 'We counted everything. Add a few words and send it.'
					: report
						? `${report.by} sent it on ${shortDay(report.at.slice(0, 10))}.`
						: 'This week was not sent.'
			}
		>
			<Link
				href="/hq/reports"
				className="-mt-3 mb-5 flex min-h-11 w-fit items-center gap-2 font-semibold underline underline-offset-4"
			>
				<ArrowLeft size={20} aria-hidden="true" />
				All reports
			</Link>
			<div className="grid grid-cols-1 items-start gap-9 lg:grid-cols-[1.1fr_1fr]">
				<section className="min-w-0">
					{report && (
						<p className="mb-4">
							<WardSign state={report.state} big />
						</p>
					)}
					<ul className="grid grid-cols-2 gap-3 sm:grid-cols-3">
						{facts
							.filter(([key]) => numbers[key] !== undefined)
							.map(([key, picture, name]) => {
								const now = Math.round(numbers[key] ?? 0);
								const old = before[key] === undefined ? null : Math.round(before[key]);
								const Way = old !== null && now >= old ? TrendingUp : TrendingDown;
								return (
									<li key={key} className="rounded-3xl bg-mist p-4">
										<Picture name={picture} size={42} />
										<strong className="mt-1 block text-[28px] leading-tight tabular-nums">
											{now.toLocaleString('en-ZA')}
										</strong>
										<span className="leading-tight">{name}</span>
										{old !== null && old !== now && (
											<span className="mt-1 flex items-center gap-1 text-sm font-semibold">
												<Way size={16} aria-hidden="true" />
												{old.toLocaleString('en-ZA')} before
											</span>
										)}
									</li>
								);
							})}
					</ul>
					<h2 className="mt-7 mb-2 text-2xl">How we work</h2>
					<ul className="grid gap-1.5">
						{values.map((one) => {
							const measure = measures.find((it) => it.key === one.key);
							const Sign = signs[one.state];
							return (
								<li key={one.key} className="flex items-center gap-3 border-line border-b-2 py-2 text-lg">
									<span
										className={`grid size-8 flex-none place-items-center rounded-full ${fills[one.state]} ${one.state === 'good' || one.state === 'bad' ? 'text-white' : ''}`}
									>
										<Sign size={18} strokeWidth={3} aria-hidden="true" />
									</span>
									<span className="min-w-0 flex-1 leading-tight">{measure?.name}</span>
									<strong className="tabular-nums">{one.value === null ? '–' : `${one.value}%`}</strong>
								</li>
							);
						})}
					</ul>
				</section>
				<div className="grid min-w-0 gap-6">
					{can.send && (
						<form
							className="grid gap-5 rounded-[28px] bg-maize-soft p-5 sm:p-6"
							onSubmit={(event) => {
								event.preventDefault();
								send(`/hq/reports/week/${ward.id}`, { good: good || null, need: need || null });
							}}
						>
							<label className="text-lg font-semibold">
								What went well?
								<textarea
									rows={3}
									maxLength={500}
									value={good}
									onChange={(event) => setGood(event.target.value)}
									className={area}
								/>
							</label>
							<label className="text-lg font-semibold">
								What do you need?
								<textarea
									rows={3}
									maxLength={500}
									value={need}
									onChange={(event) => setNeed(event.target.value)}
									className={area}
								/>
							</label>
							{Object.values(errors)[0] && (
								<p role="alert" className="font-semibold text-tomato-dark">
									{Object.values(errors)[0]}
								</p>
							)}
							<Button type="submit" large icon={Send} busy={busy}>
								Send the week
							</Button>
							<p>Your name stands under it. The numbers cannot be changed here.</p>
						</form>
					)}
					{report && (
						<section className="grid gap-4 rounded-[28px] border-2 border-line p-5 text-lg sm:p-6">
							<div>
								<h2 className="text-xl">What went well</h2>
								<p>{report.good ?? 'Nothing was written.'}</p>
							</div>
							<div>
								<h2 className="text-xl">What the ward needs</h2>
								<p>{report.need ?? 'Nothing was written.'}</p>
							</div>
							<p className="font-semibold">{report.by}</p>
							{report.readBy && (
								<div className="rounded-2xl bg-spinach-soft p-4">
									<p className="flex items-center gap-2 font-semibold">
										<Check size={21} aria-hidden="true" />
										{report.readBy} read it
									</p>
									{report.answer && <p className="mt-1">“{report.answer}”</p>}
								</div>
							)}
							{can.read && (
								<form
									className="grid gap-4"
									onSubmit={(event) => {
										event.preventDefault();
										send(`/hq/reports/${report.id}/read`, { answer: answer || null });
									}}
								>
									<label className="font-semibold">
										Your answer, if you like
										<textarea
											rows={2}
											maxLength={500}
											value={answer}
											onChange={(event) => setAnswer(event.target.value)}
											className={area}
										/>
									</label>
									<Button type="submit" large icon={Check} busy={busy}>
										I have read it
									</Button>
								</form>
							)}
						</section>
					)}
					{weeks.some((one) => one.week !== week) && (
						<section>
							<h2 className="mb-2 text-xl">Weeks before</h2>
							<ul className="grid">
								{weeks
									.filter((one) => one.week !== week)
									.map((one) => (
										<li key={one.id}>
											<Link
												href={`/hq/reports/week/${ward.id}?week=${one.week}`}
												className="flex min-h-13 items-center justify-between gap-3 border-line border-b-2 text-lg"
											>
												<span className="font-semibold underline underline-offset-4">
													From {shortDay(one.week)}
												</span>
												<WardSign state={one.state} />
											</Link>
										</li>
									))}
							</ul>
						</section>
					)}
				</div>
			</div>
		</Office>
	);
}
