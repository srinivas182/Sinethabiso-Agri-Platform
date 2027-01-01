import { Link, router } from '@inertiajs/react';
import { Check, Clock, Phone, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import { Office } from '@/layouts/Office';
import { kindPictures } from '@/lib/farmers';
import { ago, type Small } from '@/lib/wards';
import { AreaLine } from '@/ui/AreaLine';
import { Button } from '@/ui/Button';
import { Face } from '@/ui/Face';
import { JobForm } from '@/ui/JobForm';
import { Picture } from '@/ui/Picture';
import { WardTabs } from '@/ui/WardTabs';

type State = 'help' | 'due' | 'good';
interface Props {
	ward: Small;
	line: Small[];
	many: boolean;
	cells: { x: number; y: number; farmers: number; state: State; farms: string | null }[];
	without: number;
	km: number;
	cell: string | null;
	farmers: {
		id: string;
		name: string;
		face: number;
		photo: string | null;
		phone: string | null;
		state: State;
		last: string | null;
	}[];
	can: { jobs: boolean };
}
const looks = {
	help: { field: 'bg-tomato text-white', icon: TriangleAlert, name: 'Needs help' },
	due: { field: 'bg-maize text-soil', icon: Clock, name: 'Waits for a visit' },
	good: { field: 'bg-spinach text-white', icon: Check, name: 'Good' },
};
const six = [0, 1, 2, 3, 4, 5];

/** The ward from above, as fields. Near farms share a field, and its colour is the one that needs us most. */
export default function WardMap({ ward, line, many, cells, without, km, cell, farmers, can }: Props) {
	const [job, setJob] = useState<Props['farmers'][number] | null>(null);
	const help = cells.filter((one) => one.state === 'help').length;
	const placed = cells.reduce((sum, one) => sum + one.farmers, 0);
	return (
		<Office
			title={ward.name}
			lead={
				placed === 0
					? 'No farm has a place yet.'
					: help > 0
						? `${help === 1 ? 'One field' : `${help} fields`} of the map needs help. Touch it.`
						: 'Touch a field to see who farms there.'
			}
		>
			<AreaLine line={line} />
			<WardTabs at="map" ward={ward} many={many} />
			<div className="grid items-start gap-7 lg:grid-cols-[1fr_360px]">
				<div>
					<div className="relative grid aspect-square w-full grid-cols-6 grid-rows-6 gap-1 rounded-[28px] bg-spinach-soft p-1.5 sm:gap-2 sm:p-3 lg:aspect-[4/3]">
						{[...six].reverse().flatMap((y) =>
							six.map((x) => {
								const one = cells.find((it) => it.x === x && it.y === y);
								if (!one) return <span key={`${x}-${y}`} className="rounded-xl bg-white/45" />;
								const Sign = looks[one.state].icon;
								return (
									<button
										key={`${x}-${y}`}
										type="button"
										aria-pressed={cell === `${x}-${y}`}
										aria-label={`${one.farmers} ${one.farmers === 1 ? 'farm' : 'farms'}. ${looks[one.state].name}`}
										onClick={() =>
											router.get(
												`/hq/wards/${ward.id}/map`,
												{ cell: `${x}-${y}` },
												{ preserveScroll: true, preserveState: true, only: ['cell', 'farmers'] },
											)
										}
										className={`relative flex min-h-10 min-w-10 flex-col items-center justify-center rounded-xl leading-none outline-offset-2 ${looks[one.state].field} ${cell === `${x}-${y}` ? 'outline-4 outline-soil' : ''}`}
									>
										<span className="hidden rounded-full bg-white p-1 sm:block">
											<Picture name={kindPictures[one.farms ?? ''] ?? 'house'} size={30} />
										</span>
										<span className="flex flex-col items-center sm:mt-1 sm:flex-row sm:gap-1.5">
											<strong className="text-lg leading-none tabular-nums sm:text-xl">{one.farmers}</strong>
											<Sign size={15} strokeWidth={3} aria-hidden="true" />
										</span>
									</button>
								);
							}),
						)}
					</div>
					<ul className="mt-4 flex flex-wrap gap-x-6 gap-y-2 text-lg">
						{Object.entries(looks).map(([key, { field, icon: Sign, name }]) => (
							<li key={key} className="flex items-center gap-2">
								<span className={`grid size-8 place-items-center rounded-lg ${field}`}>
									<Sign size={18} strokeWidth={2.8} aria-hidden="true" />
								</span>
								{name}
							</li>
						))}
					</ul>
					<p className="mt-3 text-lg text-soil-soft">
						North is up. {km > 0 && `From one side to the other it is ${km.toLocaleString('en-ZA')} km. `}
						{without > 0 &&
							`${without} ${without === 1 ? 'farm has no place, or the farmer' : 'farms have no place, or the farmers'} said no to it.`}
					</p>
				</div>
				<section aria-live="polite">
					{farmers.length === 0 ? (
						<div className="grid place-items-center gap-3 rounded-3xl bg-mist p-7 text-center">
							<Picture name="plot" size={110} />
							<p className="text-xl font-semibold">Touch a field on the map</p>
						</div>
					) : (
						<ul className="grid gap-2.5">
							{farmers.map((one) => {
								const Sign = looks[one.state].icon;
								return (
									<li key={one.id} className="grid gap-3 rounded-3xl border-2 border-line p-3">
										<Link href={`/hq/farmers/${one.id}`} className="flex items-center gap-3.5">
											<Face face={one.face} photo={one.photo} size={56} />
											<span className="leading-tight">
												<strong className="block text-xl underline underline-offset-4">{one.name}</strong>
												<span className="flex items-center gap-1.5 text-lg">
													<Sign size={18} strokeWidth={2.8} aria-hidden="true" />
													{one.state === 'help'
														? looks.help.name
														: one.last
															? `Last visit ${ago(one.last)}`
															: 'Nobody was there yet'}
												</span>
											</span>
										</Link>
										<span className="flex flex-wrap gap-2">
											{one.phone && (
												<a
													href={`tel:${one.phone}`}
													className="flex min-h-12 items-center gap-2 rounded-xl bg-soil px-4 font-semibold text-white"
												>
													<Phone size={20} aria-hidden="true" />
													Call
												</a>
											)}
											{can.jobs && one.state !== 'good' && (
												<Button className="min-h-12" onClick={() => setJob(one)}>
													Send somebody
												</Button>
											)}
										</span>
									</li>
								);
							})}
						</ul>
					)}
				</section>
			</div>
			{job && <JobForm wards={[ward]} farmer={job} onClose={() => setJob(null)} />}
		</Office>
	);
}
