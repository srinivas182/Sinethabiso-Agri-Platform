import { Link } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import { useState } from 'react';
import type { PictureName } from '@/art/art';
import { Office } from '@/layouts/Office';
import { number, shortDay } from '@/lib/nursery';
import { NurseryTabs } from '@/ui/NurseryParts';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';

interface One {
	crop: string;
	name: string;
	picture: PictureName;
	needed: number;
	missing: number;
	spare: number;
	ready: number;
	grows: number;
	planned: number;
}
interface Region {
	id: string;
	name: string;
	crops: One[];
}

interface Help {
	crop: string;
	from: string;
	to: string;
	week: string;
	plants: number;
}

export default function Stock({
	area,
	line,
	regions,
	helps,
}: {
	area: { id: string; name: string; level: string };
	line: { id: string; name: string }[];
	regions: Region[];
	helps: Help[];
}) {
	const crops = new Map<string, One>();
	for (const region of regions)
		for (const one of region.crops) {
			const so = crops.get(one.crop);
			crops.set(
				one.crop,
				so
					? {
							...so,
							needed: so.needed + one.needed,
							missing: so.missing + one.missing,
							spare: so.spare + one.spare,
							ready: so.ready + one.ready,
							grows: so.grows + one.grows,
							planned: so.planned + one.planned,
						}
					: one,
			);
		}
	const all = [...crops.values()].sort((a, b) => b.missing - a.missing || b.needed - a.needed);
	const [crop, setCrop] = useState(all[0]?.crop ?? '');
	const shown = all.find((one) => one.crop === crop) ?? all[0];
	const missing = all.reduce((sum, one) => sum + one.missing, 0);
	const rows = shown
		? regions
				.map((one) => ({ ...one, of: one.crops.find((it) => it.crop === shown.crop) }))
				.sort((a, b) => (b.of?.missing ?? 0) - (a.of?.missing ?? 0))
		: [];
	const most = Math.max(
		1,
		...rows.map((one) =>
			Math.max(one.of?.needed ?? 0, (one.of?.ready ?? 0) + (one.of?.grows ?? 0) + (one.of?.planned ?? 0)),
		),
	);
	const moves = helps.filter((one) => one.crop === shown?.crop);
	return (
		<Office
			title="Seedlings"
			lead={
				all.length === 0
					? 'Nobody wrote down what is needed yet.'
					: missing > 0
						? `${number(missing)} plants are missing for the next 16 weeks.`
						: 'There are enough plants for the next 16 weeks.'
			}
		>
			<NurseryTabs at="stock" />
			{line.length > 1 && (
				<nav aria-label="Areas above" className="mb-5 flex flex-wrap gap-2 text-lg">
					{line.map((one) => (
						<Link
							key={one.id}
							href={`/hq/nursery/stock?area=${one.id}`}
							aria-current={one.id === area.id ? 'page' : undefined}
							className={`flex min-h-11 items-center rounded-xl px-4 font-semibold ${one.id === area.id ? 'bg-mist' : 'underline underline-offset-4'}`}
						>
							{one.name}
						</Link>
					))}
				</nav>
			)}
			<div className="mb-8 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
				{all.map((one) => (
					<button
						key={one.crop}
						type="button"
						aria-pressed={one.crop === shown?.crop}
						onClick={() => setCrop(one.crop)}
						className={`flex min-h-24 items-center gap-4 rounded-3xl border-3 p-4 text-left leading-tight ${one.crop === shown?.crop ? 'border-soil' : 'border-line'} ${one.missing > 0 ? 'bg-tomato-soft' : 'bg-spinach-soft'}`}
					>
						<Picture name={one.picture} size={58} />
						<span>
							<strong className="block text-xl">{one.name}</strong>
							<span className="text-lg">{one.missing > 0 ? `${number(one.missing)} missing` : 'Enough'}</span>
						</span>
					</button>
				))}
			</div>
			{shown && (
				<>
					{moves.length > 0 && (
						<section className="mb-9">
							<h2 className="mb-3 text-2xl">Who can help</h2>
							<ul className="grid gap-2.5">
								{moves.slice(0, 5).map((one) => (
									<li
										key={one.from + one.to + one.week}
										className="flex flex-wrap items-center gap-x-4 gap-y-1 rounded-3xl bg-maize p-4 text-xl"
									>
										<strong>{one.from}</strong>
										<ArrowRight size={28} strokeWidth={2.8} aria-label="to" />
										<strong>{one.to}</strong>
										<span>{`${number(one.plants)} ${shown.name.toLowerCase()} plants, good in the week of ${shortDay(one.week)}`}</span>
									</li>
								))}
							</ul>
						</section>
					)}
					<section>
						<h2 className="text-2xl">{shown.name} in each region</h2>
						<p className="mt-1 mb-4 flex flex-wrap gap-x-5 gap-y-1 text-lg">
							{(
								[
									['bg-spinach', 'May leave'],
									['bg-maize', 'Growing'],
									['bg-beetroot-soft', 'In the plan'],
								] as const
							).map(([look, name]) => (
								<span key={name} className="flex items-center gap-2">
									<span className={`size-5 rounded-md ${look}`} />
									{name}
								</span>
							))}
							<span className="flex items-center gap-2">
								<span className="h-6 w-1.5 rounded bg-soil" />
								Needed
							</span>
						</p>
						<ul className="grid gap-3">
							{rows.map((one) => {
								const width = (n: number) => `${(n / most) * 100}%`;
								return (
									<li key={one.id} className="rounded-3xl border-2 border-line p-4">
										<div className="mb-2.5 flex flex-wrap items-center justify-between gap-2">
											<h3 className="text-xl">{one.name}</h3>
											{!one.of ? (
												<Status kind="none">Nothing needed</Status>
											) : one.of.missing > 0 ? (
												<Status kind="bad">{`${number(one.of.missing)} missing`}</Status>
											) : (
												<Status kind="good">Enough</Status>
											)}
										</div>
										{one.of && (
											<>
												<div className="relative flex h-9 overflow-hidden rounded-xl bg-mist">
													<span className="bg-spinach" style={{ width: width(one.of.ready) }} />
													<span className="bg-maize" style={{ width: width(one.of.grows) }} />
													<span className="bg-beetroot-soft" style={{ width: width(one.of.planned) }} />
													{one.of.needed > 0 && (
														<span
															className="absolute inset-y-0 w-1.5 -translate-x-full bg-soil"
															style={{ left: width(one.of.needed) }}
														/>
													)}
												</div>
												<p className="mt-2 text-lg leading-snug">
													{`${number(one.of.needed)} needed. ${number(one.of.ready)} may leave, ${number(one.of.grows)} grow, ${number(one.of.planned)} in the plan.`}
													{one.of.missing > 0 &&
														one.of.ready + one.of.grows + one.of.planned >= one.of.needed &&
														' Some are ready in the wrong week.'}
												</p>
											</>
										)}
									</li>
								);
							})}
						</ul>
					</section>
				</>
			)}
		</Office>
	);
}
