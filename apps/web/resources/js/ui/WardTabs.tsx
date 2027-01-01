import { Link } from '@inertiajs/react';
import { Check, Eye, Minus, TriangleAlert } from 'lucide-react';
import { type WardState, wardStates } from '@/lib/wards';

const signs = { bad: TriangleAlert, watch: Eye, good: Check, none: Minus };

/** The state of a ward: a colour, a sign and a word. */
export function WardSign({ state, big }: { state: WardState; big?: boolean }) {
	const Sign = signs[state];
	return (
		<span
			className={`inline-flex items-center gap-1.5 rounded-lg font-semibold leading-tight ${wardStates[state].soft} ${big ? 'px-4 py-2 text-xl' : 'px-2.5 py-1'}`}
		>
			<Sign size={big ? 22 : 17} strokeWidth={2.8} aria-hidden="true" className="flex-none" />
			{wardStates[state].name}
		</span>
	);
}

export const WardTabs = ({
	at,
	ward,
	many,
	map = true,
}: {
	at: 'today' | 'map';
	ward: { id: string; name: string };
	many: boolean;
	map?: boolean;
}) => (
	<nav aria-label={ward.name} className="mb-6 flex flex-wrap gap-2.5">
		{(
			[
				['today', `/hq/wards/${ward.id}`, 'Today'],
				...(map ? ([['map', `/hq/wards/${ward.id}/map`, 'Map']] as const) : []),
				...(many ? ([['all', '/hq/wards', 'All wards']] as const) : []),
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
