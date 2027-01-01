import { Link, usePage } from '@inertiajs/react';

const tabs = [
	['lists', '/hq/money', 'Payments', ['payments.see']],
	['prices', '/hq/money/prices', 'Prices', ['payments.see', 'market.write']],
	['ways', '/hq/money/ways', 'Bank details', ['jobs.give', 'payments.prepare']],
	['questions', '/hq/money/questions', 'Questions', ['payments.see']],
	['numbers', '/hq/money/numbers', 'By area', ['reports.see', 'payments.see']],
] as const;

export function MoneyTabs({ at }: { at: (typeof tabs)[number][0] }) {
	const may = usePage<{ may: string[] }>().props.may;
	const shown = tabs.filter(([, , , rights]) => rights.some((one) => may.includes(one)));
	if (shown.length < 2) return null;
	return (
		<nav aria-label="Money" className="mb-7 flex flex-wrap gap-2">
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
