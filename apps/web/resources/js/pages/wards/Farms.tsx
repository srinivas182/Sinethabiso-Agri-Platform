import { Link, router } from '@inertiajs/react';
import { ChevronRight, Search } from 'lucide-react';
import { useState } from 'react';
import { Office } from '@/layouts/Office';
import { shortDay } from '@/lib/crops';
import { kindNames, kindPictures } from '@/lib/farmers';
import type { Small } from '@/lib/wards';
import { AreaLine } from '@/ui/AreaLine';
import { Button } from '@/ui/Button';
import { Field } from '@/ui/Field';
import { Picture } from '@/ui/Picture';

interface Props {
	ward: Small;
	line: Small[];
	search: string;
	farms: { id: string; number: string; farms: string[]; since: string; last: string }[];
	next: string | null;
	previous: string | null;
}

/** Farms by their number. Who leads a nation needs the facts, and not the name. */
export default function Farms({ ward, line, search, farms, next, previous }: Props) {
	const [words, setWords] = useState(search);
	return (
		<Office
			title={`Farms in ${ward.name}`}
			lead="Each farm has a number. Open one to see all that was written down."
		>
			<AreaLine line={[...line, ward]} />
			<form
				className="mb-6 flex max-w-xl flex-wrap items-end gap-3"
				onSubmit={(event) => {
					event.preventDefault();
					router.get(`/hq/wards/${ward.id}/farms`, words ? { search: words } : {});
				}}
			>
				<div className="min-w-0 flex-1 basis-52">
					<Field
						label="Number of the farm"
						value={words}
						onChange={(event) => setWords(event.target.value)}
					/>
				</div>
				<Button type="submit" icon={Search} className="min-h-14 text-lg">
					Find
				</Button>
			</form>
			{farms.length === 0 && <p className="rounded-3xl bg-mist p-6 text-lg">No farm was found.</p>}
			<ul className="grid gap-3 md:grid-cols-2">
				{farms.map((one) => (
					<li key={one.id}>
						<Link
							href={`/hq/farms/${one.id}`}
							className="flex min-h-22 items-center gap-4 rounded-3xl border-2 border-line p-4"
						>
							<span className="min-w-0 flex-1">
								<strong className="block text-xl tabular-nums">{one.number}</strong>
								<span>Last news {shortDay(one.last)}</span>
							</span>
							<span className="flex flex-wrap justify-end gap-1">
								{one.farms.slice(0, 4).map((kind) => (
									<Picture
										key={kind}
										name={kindPictures[kind] ?? 'spinach'}
										size={34}
										label={kindNames[kind]}
									/>
								))}
							</span>
							<ChevronRight size={26} aria-hidden="true" className="flex-none" />
						</Link>
					</li>
				))}
			</ul>
			<div className="mt-5 flex gap-3">
				{previous && (
					<Link
						href={previous}
						className="inline-flex min-h-13 items-center rounded-xl border-2 border-soil px-6 text-lg font-semibold"
					>
						Back
					</Link>
				)}
				{next && (
					<Link
						href={next}
						className="inline-flex min-h-13 items-center rounded-xl border-2 border-soil px-6 text-lg font-semibold"
					>
						More
					</Link>
				)}
			</div>
		</Office>
	);
}
