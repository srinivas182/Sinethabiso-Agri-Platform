import { Link, router } from '@inertiajs/react';
import type { PictureName } from '@/art/art';
import { Office } from '@/layouts/Office';
import { kindNames, kindPictures, type SmallFarmer } from '@/lib/farmers';
import { Face } from '@/ui/Face';
import { Picture } from '@/ui/Picture';
import { PlusLink } from '@/ui/TrainingParts';

export default function Need({
	lesson,
	farmers,
	next,
	previous,
	wards,
	ward,
	plans,
}: {
	lesson: { id: string; name: string; picture: PictureName };
	farmers: SmallFarmer[];
	next: string | null;
	previous: string | null;
	wards: { id: string; name: string }[];
	ward: string | null;
	plans: boolean;
}) {
	return (
		<Office
			title={lesson.name}
			lead={
				farmers.length === 0
					? 'Everybody here heard this lesson.'
					: 'These farmers did not hear this lesson yet.'
			}
		>
			<div className="mb-6 flex flex-wrap items-center gap-3">
				{plans && farmers.length > 0 && (
					<PlusLink href={`/hq/training/days/new?lesson=${lesson.id}${ward ? `&ward=${ward}` : ''}`}>
						Plan a day for them
					</PlusLink>
				)}
				{wards.length > 1 && (
					<select
						aria-label="Ward"
						value={ward ?? ''}
						onChange={(event) =>
							router.get(
								`/hq/training/need/${lesson.id}`,
								event.target.value ? { ward: event.target.value } : {},
							)
						}
						className="min-h-16 rounded-2xl border-2 border-soil-soft bg-white px-4 text-lg"
					>
						<option value="">Every ward</option>
						{wards.map((one) => (
							<option key={one.id} value={one.id}>
								{one.name}
							</option>
						))}
					</select>
				)}
			</div>
			{farmers.length === 0 && (
				<div className="flex flex-col items-center gap-3 rounded-3xl bg-spinach-soft px-6 py-12">
					<Picture name="star" size={120} />
				</div>
			)}
			<ul className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
				{farmers.map((one) => (
					<li key={one.id}>
						<Link
							href={`/hq/farmers/${one.id}`}
							className="flex items-center gap-4 rounded-3xl border-2 border-line p-4 hover:bg-mist"
						>
							<Face face={one.face} photo={one.photo} size={64} />
							<span className="min-w-0 flex-1">
								<span className="block text-xl font-bold leading-tight">{one.name}</span>
								<span className="block text-soil-soft">{one.area}</span>
								<span className="mt-1 flex gap-1">
									{one.farms.slice(0, 5).map((kind) => (
										<Picture
											key={kind}
											name={kindPictures[kind] ?? 'spinach'}
											size={26}
											label={kindNames[kind]}
										/>
									))}
								</span>
							</span>
						</Link>
					</li>
				))}
			</ul>
			<nav aria-label="Pages" className="mt-6 flex justify-between gap-3">
				{[
					[previous, 'Back'],
					[next, 'More'],
				].map(([href, name]) =>
					href ? (
						<Link
							key={name}
							href={href}
							className="inline-flex min-h-13 items-center rounded-xl border-2 border-soil px-7 text-lg font-semibold hover:bg-mist"
						>
							{name}
						</Link>
					) : (
						<span key={name} />
					),
				)}
			</nav>
		</Office>
	);
}
