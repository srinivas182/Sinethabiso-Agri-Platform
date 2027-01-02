import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { Office } from '@/layouts/Office';
import { big, type Programme } from '@/lib/funders';
import { longDay } from '@/lib/privacy';
import { Picture } from '@/ui/Picture';

/** The programmes of one funder. */
export default function Mine({ programmes }: { programmes: Programme[] }) {
	return (
		<Office
			title="Results"
			lead={
				programmes.length === 0
					? 'Nobody shared a programme with you yet.'
					: 'Choose a programme. You see numbers, and never a name.'
			}
		>
			<ul aria-label="Programmes" className="grid grid-cols-1 gap-4 lg:grid-cols-2">
				{programmes.map((one) => (
					<li key={one.id}>
						<Link
							href={`/results/programme/${one.id}`}
							className="flex flex-wrap items-center gap-5 rounded-[30px] bg-maize p-6 text-lg leading-snug"
						>
							<Picture name="house" size={72} />
							<span className="min-w-0 flex-1 basis-48">
								<strong className="block text-2xl">{one.name}</strong>
								{`${one.sums?.farmers == null ? 'Few' : big(one.sums.farmers)} farmers, until ${longDay(one.to)}`}
							</span>
							<ChevronRight size={28} aria-hidden="true" />
						</Link>
					</li>
				))}
			</ul>
		</Office>
	);
}
