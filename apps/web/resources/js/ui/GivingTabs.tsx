import { Link, router, usePage } from '@inertiajs/react';

const tabs = [
	['share', '/hq/giving', 'Share out', ['nursery.plan']],
	['trips', '/hq/giving/trips', 'Cars', ['nursery.plan']],
	['wishes', '/hq/giving/wishes', 'Wishes', ['farmers.see']],
	['numbers', '/hq/giving/numbers', 'What came', ['reports.see', 'nursery.plan']],
] as const;

export function GivingTabs({
	at,
	nurseries = [],
	nursery,
}: {
	at: (typeof tabs)[number][0];
	nurseries?: { id: string; name: string }[];
	nursery?: string | null;
}) {
	const may = usePage<{ may: string[] }>().props.may;
	const shown = tabs.filter(([, , , rights]) => rights.some((one) => may.includes(one)));
	const query = nurseries.length > 1 && nursery ? `?nursery=${nursery}` : '';
	return (
		<div className="mb-7 grid gap-4">
			{shown.length > 1 && (
				<nav aria-label="Giving" className="flex flex-wrap gap-2">
					{shown.map(([key, href, name]) => (
						<Link
							key={key}
							href={key === 'share' || key === 'trips' ? href + query : href}
							aria-current={at === key ? 'page' : undefined}
							className={`flex min-h-12 items-center rounded-xl px-4 text-lg font-semibold ${at === key ? 'bg-soil text-white' : 'bg-mist'}`}
						>
							{name}
						</Link>
					))}
				</nav>
			)}
			{nurseries.length > 1 && (
				<label className="flex flex-wrap items-center gap-3 text-lg font-semibold">
					Nursery
					<select
						value={nursery ?? ''}
						onChange={(event) => router.get(window.location.pathname, { nursery: event.target.value })}
						className="min-h-12 min-w-0 rounded-xl border-2 border-soil-soft bg-white px-3 font-normal"
					>
						{nurseries.map((one) => (
							<option key={one.id} value={one.id}>
								{one.name}
							</option>
						))}
					</select>
				</label>
			)}
		</div>
	);
}
