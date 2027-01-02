import { Head, Link, router, usePage } from '@inertiajs/react';
import {
	CalendarSync,
	LogOut,
	type LucideIcon,
	PackageCheck,
	ShoppingBasket,
	Store,
	UserRound,
} from 'lucide-react';
import { type ReactNode, useEffect, useState } from 'react';
import { Logo } from '@/ui/Logo';

const places: [string, string, LucideIcon][] = [
	['/shop', 'Buy', ShoppingBasket],
	['/shop/orders', 'My orders', PackageCheck],
	['/shop/weeks', 'Each week', CalendarSync],
	['/shop/account', 'Account', Store],
];

/** The market for buyers. Three places, always in the same spot: above on a computer, below on a phone. */
export function Shop({
	title,
	lead,
	children,
	above,
}: {
	title: string;
	lead?: string;
	children: ReactNode;
	above?: ReactNode;
}) {
	const { props, url } = usePage<{ notice: string | null; me: { name: string } | null }>();
	const [notice, setNotice] = useState(props.notice);
	useEffect(() => {
		setNotice(props.notice);
		const timer = setTimeout(() => setNotice(null), 6000);
		return () => clearTimeout(timer);
	}, [props.notice]);
	const path = url.split('?')[0] ?? '';
	const here = (href: string) =>
		href === '/shop'
			? path === href
			: path.startsWith(href) || (href === '/shop/weeks' && path.startsWith('/shop/contracts'));
	return (
		<div className="min-h-dvh bg-white pb-24 md:pb-10 print:pb-0">
			<Head title={title} />
			<a
				href="#content"
				className="sr-only z-50 rounded-xl bg-maize font-semibold focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:px-4 focus:py-3"
			>
				Go to the content
			</a>
			<header className="bg-menu text-white print:hidden">
				<div className="mx-auto flex max-w-6xl items-center gap-4 px-4 py-3 sm:px-6">
					<Logo look="white" size={26} />
					<nav aria-label="Market" className="ml-4 hidden gap-1 md:flex">
						{places.map(([href, name, Icon]) => (
							<Link
								key={href}
								href={href}
								aria-current={here(href) ? 'page' : undefined}
								className={`flex min-h-12 items-center gap-2 rounded-xl px-4 text-lg font-semibold ${here(href) ? 'bg-maize text-soil' : 'hover:bg-white/10'}`}
							>
								<Icon size={22} aria-hidden="true" />
								{name}
							</Link>
						))}
					</nav>
					<Link
						href="/me"
						className="ml-auto flex min-h-11 min-w-11 items-center justify-center rounded-xl px-2 font-semibold underline underline-offset-4"
					>
						<UserRound size={23} aria-hidden="true" className="sm:hidden" />
						<span className="sr-only sm:not-sr-only">{props.me?.name}</span>
					</Link>
					<button
						type="button"
						onClick={() => router.post('/sign-out')}
						aria-label="Sign out"
						title="Sign out"
						className="grid size-11 flex-none place-items-center rounded-xl hover:bg-white/10"
					>
						<LogOut size={21} aria-hidden="true" />
					</button>
				</div>
			</header>
			<div className="bg-maize print:bg-white">
				<div className="mx-auto max-w-6xl px-4 pt-7 pb-6 sm:px-6">
					<h1 className="text-[32px] leading-tight sm:text-[44px]">{title}</h1>
					{lead && <p className="mt-1.5 max-w-2xl text-lg leading-snug sm:text-xl">{lead}</p>}
					{above}
				</div>
			</div>
			<main id="content" className="mx-auto max-w-6xl px-4 py-7 sm:px-6">
				{children}
			</main>
			<nav
				aria-label="Market, below"
				className="fixed inset-x-0 bottom-0 z-20 grid grid-cols-4 border-t-2 border-line bg-white md:hidden print:hidden"
			>
				{places.map(([href, name, Icon]) => (
					<Link
						key={href}
						href={href}
						aria-current={here(href) ? 'page' : undefined}
						className={`flex min-h-17 flex-col items-center justify-center gap-0.5 text-center text-sm leading-tight font-semibold min-[380px]:text-base ${here(href) ? 'bg-maize' : ''}`}
					>
						<Icon size={26} aria-hidden="true" />
						{name}
					</Link>
				))}
			</nav>
			<div role="status" aria-live="polite" className="pointer-events-none fixed inset-x-0 top-20 z-40 px-4">
				{notice && (
					<p className="mx-auto w-fit max-w-full rounded-2xl bg-soil px-5 py-3.5 text-lg font-semibold text-white">
						{notice}
					</p>
				)}
			</div>
		</div>
	);
}
