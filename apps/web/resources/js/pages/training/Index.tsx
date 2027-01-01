import { Deferred, Link, router } from '@inertiajs/react';
import { Check, ChevronRight, MapPin, Users } from 'lucide-react';
import type { PictureName } from '@/art/art';
import { Office } from '@/layouts/Office';
import { type Day, when } from '@/lib/training';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';
import { PlusLink, TrainingTabs } from '@/ui/TrainingParts';

interface Need {
	id: string;
	name: string;
	picture: PictureName;
	now: boolean;
	farmers: number;
}

function WhoNeeds({ need }: { need?: Need[] }) {
	const open = (need ?? []).filter((one) => one.farmers > 0);
	if (open.length === 0)
		return (
			<p className="flex items-center gap-4 rounded-3xl bg-spinach-soft p-6 text-xl font-bold">
				<Check size={36} strokeWidth={3} aria-hidden="true" className="text-spinach" />
				{need?.length ? 'Every farmer heard every lesson.' : 'No lesson is open yet.'}
			</p>
		);
	return (
		<ul className="grid gap-3 sm:grid-cols-2 xl:grid-cols-1 2xl:grid-cols-2">
			{open.map((one) => (
				<li key={one.id}>
					<Link
						href={`/hq/training/need/${one.id}`}
						className={`flex min-h-28 items-center gap-4 rounded-3xl p-4 ${one.now ? 'bg-maize' : 'border-2 border-line hover:bg-mist'}`}
					>
						<span className="grid size-19 flex-none place-items-center rounded-2xl bg-white">
							<Picture name={one.picture} size={58} />
						</span>
						<span className="min-w-0 flex-1">
							<span className="block text-3xl font-bold tabular-nums">
								{one.farmers.toLocaleString('en-ZA')}
							</span>
							<span className="block text-lg leading-tight">{one.name}</span>
							{one.now && <span className="mt-1 block font-semibold">This is the season</span>}
						</span>
						<ChevronRight size={26} aria-hidden="true" className="flex-none" />
					</Link>
				</li>
			))}
		</ul>
	);
}

export default function Index({
	days,
	next,
	past,
	plans,
	need,
}: {
	days: Day[];
	next: string | null;
	past: boolean;
	plans: boolean;
	need?: Need[];
}) {
	const first = days[0];
	return (
		<Office
			title="Training"
			lead={
				past
					? undefined
					: first
						? `Next: ${first.lesson.name}, ${when(first.day)} in ${first.area}.`
						: 'No training day is planned.'
			}
		>
			<TrainingTabs />
			{plans && (
				<div className="mb-8">
					<PlusLink href="/hq/training/days/new">Plan a training day</PlusLink>
				</div>
			)}
			<div className="grid gap-10 xl:grid-cols-2">
				<section>
					<div className="mb-4 flex flex-wrap items-center justify-between gap-3">
						<h2 className="text-2xl">{past ? 'Training days before' : 'Coming training days'}</h2>
						<button
							type="button"
							onClick={() => router.get('/hq/training', past ? {} : { show: 'past' })}
							className="min-h-11 rounded-xl bg-mist px-4 font-semibold hover:bg-line"
						>
							{past ? 'Show coming days' : 'Show days before'}
						</button>
					</div>
					{days.length === 0 && (
						<div className="flex flex-col items-center gap-3 rounded-3xl bg-mist px-6 py-12 text-center">
							<Picture name="shade" size={110} />
							<p className="text-xl font-bold">{past ? 'Nothing yet' : 'Nothing is planned'}</p>
						</div>
					)}
					<ul className="grid gap-3">
						{days.map((one) => (
							<li key={one.id}>
								<Link
									href={`/hq/training/days/${one.id}`}
									className="flex items-center gap-4 rounded-3xl border-2 border-line p-4 hover:bg-mist"
								>
									<span className="grid size-19 flex-none place-items-center rounded-2xl bg-mist">
										<Picture name={one.lesson.picture} size={58} />
									</span>
									<span className="min-w-0 flex-1">
										<span className="block text-xl font-bold leading-tight tracking-tight">
											{when(one.day)}
											{one.time && `, ${one.time}`}
										</span>
										<span className="block text-lg leading-snug">{one.lesson.name}</span>
										<span className="flex items-center gap-1.5 text-soil-soft">
											<MapPin size={17} aria-hidden="true" className="flex-none" />
											{one.place}, {one.area}
										</span>
										{(one.done || one.came > 0) && (
											<span className="mt-1.5 flex flex-wrap items-center gap-2 font-semibold">
												<Users size={18} aria-hidden="true" />
												{one.came} came {one.done && <Status kind="good">Finished</Status>}
											</span>
										)}
									</span>
								</Link>
							</li>
						))}
					</ul>
					{next && (
						<Link
							href={next}
							className="mt-4 inline-flex min-h-13 items-center rounded-xl border-2 border-soil px-7 text-lg font-semibold hover:bg-mist"
						>
							More
						</Link>
					)}
				</section>
				<section>
					<h2 className="mb-4 text-2xl">Farmers who still need a lesson</h2>
					<Deferred
						data="need"
						fallback={
							<p role="status" className="rounded-3xl bg-mist p-6 text-lg">
								We look who still needs what.
							</p>
						}
					>
						<WhoNeeds need={need} />
					</Deferred>
				</section>
			</div>
		</Office>
	);
}
