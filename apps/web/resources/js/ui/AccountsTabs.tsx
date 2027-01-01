import { Link, usePage } from '@inertiajs/react';

const tabs = [
	['pots', '/hq/accounts', 'Pots', ['payments.see']],
	['bank', '/hq/accounts/bank', 'Bank', ['payments.see']],
	['income', '/hq/accounts/income', 'Income', ['payments.see']],
	['report', '/hq/accounts/report', 'By area', ['reports.see', 'payments.see']],
	['months', '/hq/accounts/months', 'Months', ['payments.see']],
] as const;

export function AccountsTabs({ at }: { at: (typeof tabs)[number][0] }) {
	const may = usePage<{ may: string[] }>().props.may;
	const shown = tabs.filter(([, , , rights]) => rights.some((one) => may.includes(one)));
	if (shown.length < 2) return null;
	return (
		<nav aria-label="Accounts" className="mb-7 flex flex-wrap gap-2">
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
