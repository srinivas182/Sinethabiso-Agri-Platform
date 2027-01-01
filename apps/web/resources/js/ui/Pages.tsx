import { Link } from '@inertiajs/react';

/** Back and more, for lists that are read piece by piece. */
export const Pages = ({ before, next }: { before: string | null; next: string | null }) =>
	!before && !next ? null : (
		<div className="mt-5 flex gap-3">
			{before && (
				<Link
					href={before}
					className="grid min-h-12 place-items-center rounded-xl bg-mist px-5 text-lg font-semibold"
				>
					Back
				</Link>
			)}
			{next && (
				<Link
					href={next}
					className="grid min-h-12 place-items-center rounded-xl bg-mist px-5 text-lg font-semibold"
				>
					More
				</Link>
			)}
		</div>
	);
