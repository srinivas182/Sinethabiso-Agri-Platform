import { Link, usePage } from '@inertiajs/react';

type Tab = readonly [string, string, string, string | null];
const yes: Tab[] = [
	['yes', '/hq/yes', 'Waiting', null],
	['away', '/hq/yes/away', 'Away', null],
	['rules', '/hq/yes/rules', 'Rules', null],
];
const audit: Tab[] = [
	['audit', '/hq/audit', 'Audits', null],
	['odd', '/hq/audit/odd', 'Not usual', 'audit.write'],
	['history', '/hq/history', 'History', 'history.see'],
];

export function YesTabs({ at }: { at: string }) {
	const may = usePage<{ may: string[] }>().props.may;
	const room = audit.some(([key]) => key === at);
	const shown = (room ? audit : yes).filter(([, , , right]) => right === null || may.includes(right));
	if (shown.length < 2) return null;
	return (
		<nav aria-label={room ? 'Audit' : 'Yes'} className="mb-7 flex flex-wrap gap-2 print:hidden">
			{shown.map(([key, href, name]) => (
				<Link
					key={key}
					href={href}
					aria-current={at === key ? 'page' : undefined}
					className={`flex min-h-12 items-center rounded-xl px-4 text-lg font-semibold ${at === key ? 'bg-soil text-white' : 'bg-mist'}`}
				>
					{name}
				</Link>
			))}
		</nav>
	);
}
