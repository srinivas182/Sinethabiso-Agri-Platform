import { Link } from '@inertiajs/react';

const tabs = [
	['asks', '/hq/privacy', 'Requests'],
	['outside', '/hq/privacy/outside', 'Who gets what'],
	['breaches', '/hq/privacy/breaches', 'Leaks'],
] as const;

export const PrivacyTabs = ({ at, all }: { at: (typeof tabs)[number][0]; all: boolean }) =>
	!all ? null : (
		<nav aria-label="Privacy" className="mb-7 flex flex-wrap gap-2 print:hidden">
			{tabs.map(([key, href, name]) => (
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
