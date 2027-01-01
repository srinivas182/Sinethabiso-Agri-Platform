import { Link } from '@inertiajs/react';
import { ArrowLeft, ChevronRight } from 'lucide-react';
import type { Small } from '@/lib/wards';

/** The way back up, as far as this person may look. */
export const AreaLine = ({ line, to = '/hq/today/' }: { line: Small[]; to?: string }) =>
	line.length === 0 ? null : (
		<nav aria-label="The areas above" className="-mt-3 mb-5 flex flex-wrap items-center gap-x-1.5 text-lg">
			<ArrowLeft size={20} aria-hidden="true" className="mr-1" />
			{line.map((one, n) => (
				<span key={one.id} className="flex items-center gap-1.5">
					{n > 0 && <ChevronRight size={18} aria-hidden="true" className="text-soil-soft" />}
					<Link
						href={`${to}${one.id}`}
						className="flex min-h-11 min-w-11 items-center font-semibold underline underline-offset-4"
					>
						{one.name}
					</Link>
				</span>
			))}
		</nav>
	);
