import { Link, usePage } from '@inertiajs/react';
import { Egg, Wheat } from 'lucide-react';

/** Plants and animals are two building blocks. With both on, one touch goes from one to the other. */
export function HarvestTabs({ at }: { at: 'crops' | 'livestock' }) {
	const { modulesOn } = usePage<{ modulesOn: string[] }>().props;
	if (!modulesOn.includes('crops') || !modulesOn.includes('livestock')) return null;
	return (
		<nav aria-label="What comes" className="mb-6 flex flex-wrap gap-2.5">
			{(
				[
					['crops', '/hq/crops', 'Plants', Wheat],
					['livestock', '/hq/animals', 'Eggs, birds and fish', Egg],
				] as const
			).map(([key, href, name, Icon]) => (
				<Link
					key={key}
					href={href}
					aria-current={at === key ? 'page' : undefined}
					className={`flex min-h-13 items-center gap-2.5 rounded-xl px-5 text-lg font-semibold ${at === key ? 'bg-soil text-white' : 'bg-mist'}`}
				>
					<Icon size={22} aria-hidden="true" />
					{name}
				</Link>
			))}
		</nav>
	);
}
