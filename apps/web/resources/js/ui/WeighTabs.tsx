import { Link } from '@inertiajs/react';

/** Today, each slip, and what leaves. */
export const WeighTabs = ({ at }: { at: 'today' | 'slips' | 'loads' }) => (
	<nav aria-label="Weighing" className="mb-6 flex flex-wrap gap-2.5">
		{(
			[
				['today', '/hq/weighing', 'Totals'],
				['slips', '/hq/weighing/slips', 'Slips'],
				['loads', '/hq/weighing/loads', 'Loads'],
			] as const
		).map(([key, href, name]) => (
			<Link
				key={key}
				href={href}
				aria-current={at === key ? 'page' : undefined}
				className={`flex min-h-13 items-center rounded-xl px-5 text-lg font-semibold ${at === key ? 'bg-soil text-white' : 'bg-mist'}`}
			>
				{name}
			</Link>
		))}
	</nav>
);
