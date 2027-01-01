import { Link, router } from '@inertiajs/react';
import { Check, ChevronRight, TriangleAlert } from 'lucide-react';
import type { PictureName } from '@/art/art';
import { Office } from '@/layouts/Office';
import { kilos, shortDay } from '@/lib/crops';
import { HarvestTabs } from '@/ui/HarvestTabs';
import { Picture } from '@/ui/Picture';

export default function Harvest({
	weeks,
	crops,
	crop,
	wards,
	problems,
}: {
	weeks: { week: string; kg: number }[];
	crops: { id: string; name: string; picture: PictureName; kg: number }[];
	crop: string | null;
	wards: { id: string; name: string; kg: number }[];
	problems: number;
}) {
	const all = weeks.reduce((sum, one) => sum + one.kg, 0);
	const most = Math.max(1, ...weeks.map((one) => one.kg));
	const best = weeks.find((one) => one.kg === most);
	const name = crops.find((one) => one.id === crop)?.name;
	const choose = (id: string | null) =>
		router.get('/hq/crops', id ? { crop: id } : {}, { preserveState: true, preserveScroll: true });
	return (
		<Office
			title="Harvest that comes"
			lead={
				all === 0
					? 'We expect no harvest in the next 8 weeks. Is every planting written down with its number of plants?'
					: `${kilos(all)}${name ? ` of ${name.toLowerCase()}` : ''} in 8 weeks. Most comes in the week of ${best ? shortDay(best.week) : ''}.`
			}
		>
			<HarvestTabs at="crops" />
			<Link
				href="/hq/crops/problems"
				className={`mb-7 flex min-h-20 items-center gap-4 rounded-3xl p-5 text-xl font-bold ${problems > 0 ? 'bg-tomato text-white' : 'bg-spinach-soft'}`}
			>
				{problems > 0 ? (
					<TriangleAlert size={36} aria-hidden="true" className="flex-none" />
				) : (
					<Check size={36} strokeWidth={3} aria-hidden="true" className="flex-none text-spinach" />
				)}
				<span className="flex-1">
					{problems === 0
						? 'No farmer waits for help with a plant'
						: `${problems >= 100 ? '100 or more' : problems} ${problems === 1 ? 'farmer waits' : 'farmers wait'} for help with a plant`}
				</span>
				<ChevronRight size={28} aria-hidden="true" className="flex-none" />
			</Link>

			{crops.length > 0 && (
				<div className="mb-6 flex flex-wrap gap-2.5">
					<button
						type="button"
						aria-pressed={crop === null}
						onClick={() => choose(null)}
						className={`min-h-15 rounded-2xl px-5 text-lg font-semibold ${crop === null ? 'bg-soil text-white' : 'bg-mist'}`}
					>
						Everything
					</button>
					{crops.map((one) => (
						<button
							key={one.id}
							type="button"
							aria-pressed={crop === one.id}
							onClick={() => choose(one.id)}
							className={`flex min-h-15 items-center gap-2.5 rounded-2xl border-3 px-3.5 text-left leading-tight ${crop === one.id ? 'border-soil bg-maize' : 'border-line bg-white'}`}
						>
							<Picture name={one.picture} size={38} />
							<span>
								<span className="block font-semibold">{one.name}</span>
								<span className="block">{kilos(one.kg)}</span>
							</span>
						</button>
					))}
				</div>
			)}

			<div className="grid gap-9 xl:grid-cols-[3fr_2fr]">
				<section>
					<h2 className="mb-4 text-2xl">By week</h2>
					<ol className="grid gap-2.5">
						{weeks.map((one, n) => (
							<li key={one.week} className="grid grid-cols-[92px_1fr] items-center gap-3">
								<span className="leading-tight">{n === 0 ? 'This week' : shortDay(one.week)}</span>
								<span className="flex items-center gap-3">
									<span
										aria-hidden="true"
										className={`h-11 rounded-r-xl ${one === best && all > 0 ? 'bg-maize' : 'bg-spinach'}`}
										style={{ width: `${(one.kg / most) * 68}%`, minWidth: 4 }}
									/>
									<span className="whitespace-nowrap text-lg font-bold tabular-nums">{kilos(one.kg)}</span>
								</span>
							</li>
						))}
					</ol>
				</section>
				<section>
					<h2 className="mb-4 text-2xl">By ward</h2>
					{wards.length === 0 && <p className="rounded-3xl bg-mist p-6 text-lg">Nothing to show yet.</p>}
					<ol className="grid gap-2">
						{wards.map((one) => (
							<li
								key={one.id}
								className="flex min-h-14 items-center justify-between gap-4 rounded-2xl border-2 border-line px-4 text-lg"
							>
								<span className="font-semibold">{one.name}</span>
								<span className="font-bold tabular-nums">{kilos(one.kg)}</span>
							</li>
						))}
					</ol>
				</section>
			</div>
			<p className="mt-8 max-w-3xl text-lg text-soil-soft">
				This is an estimate: plants, times what one plant gives, less what was lost and what was picked.
			</p>
		</Office>
	);
}
