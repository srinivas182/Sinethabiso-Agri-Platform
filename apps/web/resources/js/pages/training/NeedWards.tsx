import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import type { PictureName } from '@/art/art';
import { Office } from '@/layouts/Office';
import { Picture } from '@/ui/Picture';

/** For a manager of many wards: where to send a trainer first. */
export default function NeedWards({
	lesson,
	farmers,
	wards,
}: {
	lesson: { id: string; name: string; picture: PictureName };
	farmers: number;
	wards: { id: string; name: string; region: string; farmers: number }[];
}) {
	const most = wards[0]?.farmers ?? 1;
	return (
		<Office
			title={lesson.name}
			lead={
				farmers === 0
					? 'Everybody heard this lesson.'
					: `${farmers.toLocaleString('en-ZA')} farmers still need it. Start with ${wards[0]?.name ?? 'the first ward'}.`
			}
		>
			<div className="mb-6 grid size-32 place-items-center rounded-full bg-maize">
				<Picture name={farmers === 0 ? 'star' : lesson.picture} size={88} />
			</div>
			<ol className="grid max-w-3xl gap-2.5">
				{wards.map((one) => (
					<li key={one.id}>
						<Link
							href={`/hq/training/need/${lesson.id}?ward=${one.id}`}
							className="flex min-h-18 items-center gap-4 rounded-2xl border-2 border-line px-4 py-3 hover:bg-mist"
						>
							<span className="min-w-0 flex-1">
								<span className="block text-xl font-bold leading-tight">{one.name}</span>
								<span className="block text-soil-soft">{one.region}</span>
								<span aria-hidden="true" className="mt-2 block h-3 rounded-full bg-mist">
									<span
										className="block h-3 rounded-full bg-maize"
										style={{ width: `${Math.max(4, (one.farmers / most) * 100)}%` }}
									/>
								</span>
							</span>
							<span className="text-2xl font-bold tabular-nums">{one.farmers.toLocaleString('en-ZA')}</span>
							<ChevronRight size={24} aria-hidden="true" className="flex-none" />
						</Link>
					</li>
				))}
			</ol>
			{wards.length === 60 && <p className="mt-4 text-lg">These are the 60 wards where most farmers wait.</p>}
		</Office>
	);
}
