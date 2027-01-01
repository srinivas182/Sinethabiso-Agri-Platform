import { Link } from '@inertiajs/react';

/** The way up from a ward to the nation. */
export const AreaLinks = ({
	line,
	at,
	href,
}: {
	line: { id: string; name: string }[];
	at: string;
	href: string;
}) =>
	line.length < 2 ? null : (
		<nav aria-label="Areas above" className="mb-5 flex flex-wrap gap-2 text-lg">
			{line.map((one) => (
				<Link
					key={one.id}
					href={`${href}${href.includes('?') ? '&' : '?'}area=${one.id}`}
					aria-current={one.id === at ? 'page' : undefined}
					className={`flex min-h-11 items-center rounded-xl px-4 font-semibold ${one.id === at ? 'bg-mist' : 'underline underline-offset-4'}`}
				>
					{one.name}
				</Link>
			))}
		</nav>
	);
