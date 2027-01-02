import { Head, Link, router, usePage } from '@inertiajs/react';
import {
	Activity,
	BadgeCheck,
	Banknote,
	Bell,
	Blocks,
	BookOpen,
	Building2,
	CircleCheck,
	CircleCheckBig,
	DatabaseBackup,
	Egg,
	FileText,
	FlaskConical,
	Flower2,
	Footprints,
	Gauge,
	GraduationCap,
	HandCoins,
	HandHeart,
	History,
	House,
	IdCard,
	Inbox,
	Landmark,
	Languages,
	LayoutDashboard,
	LifeBuoy,
	ListChecks,
	LockKeyhole,
	LogOut,
	type LucideIcon,
	MapPinned,
	Menu,
	MessageCircle,
	MessageCircleQuestion,
	Mic,
	Palette,
	Plug,
	ReceiptText,
	Rocket,
	Scale,
	ScanEye,
	ScanSearch,
	Shapes,
	Sparkles,
	Sprout,
	Store,
	Tag,
	Target,
	Truck,
	UserRound,
	Users,
	Wheat,
	X,
} from 'lucide-react';
import { type ReactNode, useEffect, useState } from 'react';
import { Logo } from '@/ui/Logo';

interface Shared {
	customer: string;
	me: { name: string } | null;
	modulesOn: string[];
	may: string[];
	notice: string | null;
	/** New alerts. Null: the module is off. */
	bell?: number | null;
	/** What waits for a yes. Null: the module is off. */
	yes?: number | null;
	[key: string]: unknown;
}

interface Item {
	href: string;
	name: string;
	icon: LucideIcon;
	tile: string;
	module?: string;
	/** Not in the installation that has this module. */
	without?: string;
	/** Pages under this address belong here too. */
	also?: string;
	/** Only for a person who may do this. */
	may?: string | string[];
	unless?: string;
}

const groups: { name: string; items: Item[] }[] = [
	{
		name: '',
		items: [
			{
				href: '/hq',
				name: 'Overview',
				icon: House,
				tile: 'bg-maize text-soil',
				may: 'modules.manage',
				without: 'platform-hq',
			},
			{
				href: '/hq/customers',
				name: 'Customers',
				icon: Building2,
				tile: 'bg-spinach text-white',
				module: 'platform-hq',
				may: 'modules.manage',
			},
			{
				href: '/hq/releases',
				name: 'Releases',
				icon: Rocket,
				tile: 'bg-tomato text-white',
				module: 'platform-hq',
				may: 'modules.manage',
			},
			{ href: '/home', name: 'Home', icon: House, tile: 'bg-maize text-soil', unless: 'modules.manage' },
			{
				href: '/hq/today',
				also: '/hq/wards',
				name: 'My area today',
				icon: LayoutDashboard,
				tile: 'bg-spinach text-white',
				module: 'dashboards',
				may: 'reports.see',
			},
			{
				href: '/hq/ask',
				name: 'Ask',
				icon: Mic,
				tile: 'bg-beetroot text-white',
				module: 'ai-helper',
				may: ['reports.see', 'payments.see', 'farmers.write', 'lessons.manage', 'training.write'],
			},
			{
				href: '/hq/alerts',
				name: 'Alerts',
				icon: Bell,
				tile: 'bg-tomato text-white',
				module: 'alerts',
			},
			{
				href: '/hq/yes',
				name: 'Waits for you',
				icon: CircleCheckBig,
				tile: 'bg-spinach text-white',
				module: 'approvals',
				may: [
					'costs.agree',
					'payments.approve',
					'jobs.give',
					'messages.write',
					'weights.correct',
					'people.manage',
					'payments.prepare',
					'farmers.write',
					'market.write',
				],
			},
			{
				href: '/hq/reports',
				name: 'Reports',
				icon: FileText,
				tile: 'bg-water text-white',
				module: 'alerts',
				may: 'reports.see',
			},
			{
				href: '/hq/goals',
				name: 'Goals and plans',
				icon: Target,
				tile: 'bg-tomato text-white',
				module: 'dashboards',
				may: 'goals.manage',
			},
			{
				href: '/hq/pilot',
				name: 'Pilot',
				icon: FlaskConical,
				tile: 'bg-water text-white',
				module: 'pilot',
				may: ['goals.manage', 'jobs.give'],
			},
			{
				href: '/hq/funders',
				name: 'Funders',
				icon: HandCoins,
				tile: 'bg-beetroot text-white',
				module: 'funders',
				may: 'goals.manage',
			},
			{
				href: '/results',
				name: 'Results',
				icon: HandCoins,
				tile: 'bg-water text-white',
				module: 'funders',
				may: 'results.see',
			},
			{
				href: '/hq/demo-requests',
				name: 'Demo requests',
				icon: Inbox,
				tile: 'bg-spinach text-white',
				module: 'landing',
				may: 'requests.manage',
			},
		],
	},
	{
		name: 'People',
		items: [
			{
				href: '/hq/questions',
				name: 'Questions of farmers',
				icon: MessageCircleQuestion,
				tile: 'bg-beetroot text-white',
				module: 'ai-helper',
				may: ['farmers.write', 'lessons.manage'],
			},
			{
				href: '/hq/jobs',
				name: 'Jobs',
				icon: ListChecks,
				tile: 'bg-water text-white',
				module: 'visits',
			},
			{
				href: '/hq/visits',
				name: 'Visits',
				icon: Footprints,
				tile: 'bg-beetroot text-white',
				module: 'visits',
				may: 'farmers.see',
			},
			{
				href: '/hq/farmers',
				name: 'Farmers',
				icon: Sprout,
				tile: 'bg-maize text-soil',
				module: 'farmers',
				may: 'farmers.see',
			},
			{
				href: '/hq/messages',
				name: 'Messages',
				icon: MessageCircle,
				tile: 'bg-spinach text-white',
				module: 'messages',
				may: 'messages.write',
			},
			{
				href: '/hq/messages/setup',
				name: 'SMS setup',
				icon: MessageCircle,
				tile: 'bg-spinach text-white',
				module: 'messages',
				may: 'integrations.manage',
				unless: 'messages.write',
			},
			{
				href: '/hq/training',
				name: 'Training',
				icon: GraduationCap,
				tile: 'bg-water text-white',
				module: 'training',
				may: ['farmers.see', 'training.write'],
			},
			{
				href: '/hq/training/lessons',
				name: 'Lessons',
				icon: GraduationCap,
				tile: 'bg-water text-white',
				module: 'training',
				may: 'lessons.manage',
			},
			{
				href: '/hq/crops',
				name: 'Harvest',
				icon: Wheat,
				tile: 'bg-spinach text-white',
				module: 'crops',
				may: 'farmers.see',
			},
			{
				href: '/hq/crops/list',
				name: 'Crops and sprays',
				icon: Wheat,
				tile: 'bg-spinach text-white',
				module: 'crops',
				may: 'crops.manage',
			},
			{
				href: '/guides',
				name: 'Guides to print',
				icon: BookOpen,
				tile: 'bg-maize text-soil',
				module: 'support',
			},
			{
				href: '/hq/support',
				name: 'Help people',
				icon: LifeBuoy,
				tile: 'bg-beetroot text-white',
				module: 'support',
				may: 'support.help',
			},
			{
				href: '/hq/photo-ai',
				name: 'Photo AI',
				icon: ScanEye,
				tile: 'bg-water text-white',
				module: 'photo-ai',
				may: ['crops.manage', 'integrations.manage'],
			},
			{
				href: '/hq/animals',
				name: 'Eggs, birds and fish',
				icon: Egg,
				tile: 'bg-maize text-soil',
				module: 'livestock',
				may: 'farmers.see',
			},
			{
				href: '/hq/animals/list',
				name: 'Animals and medicines',
				icon: Egg,
				tile: 'bg-maize text-soil',
				module: 'livestock',
				may: 'animals.manage',
			},
			{
				href: '/hq/weighing',
				name: 'Weighing',
				icon: Scale,
				tile: 'bg-beetroot text-white',
				module: 'weighing',
				may: ['farmers.see', 'weights.write', 'weights.correct'],
			},
			{
				href: '/hq/weighing/grade',
				name: 'Quality',
				icon: BadgeCheck,
				tile: 'bg-spinach text-white',
				module: 'weighing',
				may: 'weights.grade',
			},
			{
				href: '/hq/nursery',
				name: 'Nursery',
				icon: Flower2,
				tile: 'bg-beetroot text-white',
				module: 'nursery',
				may: ['nursery.write', 'nursery.plan'],
			},
			{
				href: '/hq/nursery/check',
				name: 'Check plants',
				icon: BadgeCheck,
				tile: 'bg-spinach text-white',
				module: 'nursery',
				may: 'nursery.release',
			},
			{
				href: '/hq/nursery/stock',
				name: 'Seedlings',
				icon: Sprout,
				tile: 'bg-beetroot text-white',
				module: 'nursery',
				may: ['reports.see', 'nursery.plan', 'nursery.release'],
			},
			{
				href: '/hq/giving',
				name: 'Share out',
				icon: Truck,
				tile: 'bg-maize text-soil',
				module: 'distribution',
				may: 'nursery.plan',
			},
			{
				href: '/hq/giving/wishes',
				name: 'Wishes',
				icon: HandHeart,
				tile: 'bg-beetroot text-white',
				module: 'distribution',
				may: 'farmers.see',
			},
			{
				href: '/hq/giving/numbers',
				name: 'What came',
				icon: Truck,
				tile: 'bg-maize text-soil',
				module: 'distribution',
				may: 'reports.see',
			},
			{
				href: '/hq/money',
				name: 'Payments',
				icon: Banknote,
				tile: 'bg-spinach text-white',
				module: 'payments',
				may: 'payments.see',
			},
			{
				href: '/hq/money/prices',
				name: 'Prices',
				icon: Tag,
				tile: 'bg-maize text-soil',
				module: 'payments',
				may: ['payments.see', 'market.write'],
			},
			{
				href: '/hq/money/ways',
				name: 'Bank details',
				icon: Landmark,
				tile: 'bg-beetroot text-white',
				module: 'payments',
				may: ['jobs.give', 'payments.prepare'],
			},
			{
				href: '/hq/money/numbers',
				name: 'Money by area',
				icon: Banknote,
				tile: 'bg-spinach text-white',
				module: 'payments',
				may: 'reports.see',
			},
			{
				href: '/hq/market',
				name: 'Market',
				icon: Store,
				tile: 'bg-tomato text-white',
				module: 'market',
				may: ['market.write', 'payments.see'],
			},
			{
				href: '/hq/market/numbers',
				name: 'Sales',
				icon: Store,
				tile: 'bg-tomato text-white',
				module: 'market',
				may: 'reports.see',
				unless: 'market.write',
			},
			{
				href: '/hq/costs',
				name: 'Costs',
				icon: ReceiptText,
				tile: 'bg-tomato text-white',
				module: 'budgets',
				may: ['costs.write', 'costs.agree', 'payments.see'],
			},
			{
				href: '/hq/budgets',
				name: 'Budgets',
				icon: Gauge,
				tile: 'bg-maize text-soil',
				module: 'budgets',
				may: ['reports.see', 'payments.see'],
			},
			{
				href: '/hq/accounts',
				name: 'Accounts',
				icon: Scale,
				tile: 'bg-water text-white',
				module: 'budgets',
				may: 'payments.see',
			},
			{ href: '/hq/people', name: 'People', icon: Users, tile: 'bg-spinach text-white', may: 'people.see' },
			{
				href: '/hq/areas',
				name: 'Areas',
				icon: MapPinned,
				tile: 'bg-beetroot text-white',
				may: 'areas.manage',
			},
			{ href: '/hq/roles', name: 'Roles', icon: IdCard, tile: 'bg-tomato text-white', may: 'roles.manage' },
		],
	},
	{
		name: 'Set up',
		items: [
			{
				href: '/hq/start',
				name: 'Start',
				icon: Rocket,
				tile: 'bg-maize text-soil',
				may: 'modules.manage',
				without: 'platform-hq',
			},
			{
				href: '/hq/modules',
				name: 'Modules',
				icon: Blocks,
				tile: 'bg-spinach text-white',
				may: 'modules.manage',
			},
			{
				href: '/hq/integrations',
				name: 'Integrations',
				icon: Plug,
				tile: 'bg-beetroot text-white',
				may: 'integrations.manage',
			},
			{ href: '/hq/brand', name: 'Brand', icon: Palette, tile: 'bg-maize text-soil', may: 'brand.manage' },
			{
				href: '/hq/languages',
				name: 'Languages',
				icon: Languages,
				tile: 'bg-water text-white',
				may: 'languages.manage',
			},
			{
				href: '/hq/look',
				name: 'Building blocks',
				icon: Shapes,
				tile: 'bg-tomato text-white',
				may: 'languages.manage',
			},
		],
	},
	{
		name: 'Control',
		items: [
			{
				href: '/hq/care',
				name: 'Updates and backups',
				icon: DatabaseBackup,
				tile: 'bg-spinach text-white',
				may: 'health.see',
			},
			{
				href: '/hq/health',
				also: '/hq/bad-days',
				name: 'Health',
				icon: Activity,
				tile: 'bg-tomato text-white',
				may: 'health.see',
			},
			{
				href: '/hq/privacy',
				name: 'Privacy',
				icon: LockKeyhole,
				tile: 'bg-water text-white',
				module: 'privacy',
				may: ['privacy.manage', 'farmers.write'],
			},
			{
				href: '/hq/audit',
				name: 'Audit',
				icon: ScanSearch,
				tile: 'bg-beetroot text-white',
				module: 'approvals',
				may: ['audit.write', 'audit.see'],
			},
			{
				href: '/hq/questions/use',
				name: 'The AI helper',
				icon: Sparkles,
				tile: 'bg-maize text-soil',
				module: 'ai-helper',
				may: ['history.see', 'integrations.manage'],
			},
			{
				href: '/hq/history',
				name: 'Change history',
				icon: History,
				tile: 'bg-water text-white',
				module: 'change-history',
				may: 'history.see',
			},
		],
	},
];

function Navigation({
	url,
	modulesOn,
	may,
	badges,
}: {
	url: string;
	modulesOn: string[];
	may: string[];
	badges: Record<string, number>;
}) {
	const shown = groups
		.map((group) => ({
			...group,
			items: group.items.filter(
				(item) =>
					(!item.module || modulesOn.includes(item.module)) &&
					(!item.without || !modulesOn.includes(item.without)) &&
					(!item.may || [item.may].flat().some((one) => may.includes(one))) &&
					!(item.unless && may.includes(item.unless)),
			),
		}))
		.filter((group) => group.items.length > 0);
	const path = url.split('?')[0] ?? '';
	/** Only one is "here": /hq/money/prices is Prices, and not Payments as well. */
	const fits = (href: string, also?: string) =>
		path === href || (href !== '/hq' && path.startsWith(`${href}/`))
			? href.length
			: also !== undefined && path.startsWith(also)
				? also.length
				: 0;
	const best = Math.max(...shown.flatMap((group) => group.items.map((one) => fits(one.href, one.also))));
	return (
		<nav aria-label="Main menu" className="flex flex-col gap-1">
			{shown.map((group) => (
				<div key={group.name} className="flex flex-col gap-1">
					{group.name && <p className="px-3 pt-4 pb-1 text-white/75">{group.name}</p>}
					{group.items.map(({ href, also, name, icon: Icon, tile }) => {
						const fresh = badges[href] ?? 0;
						const here = best > 0 && fits(href, also) === best;
						return (
							<Link
								key={href}
								href={href}
								aria-current={here ? 'page' : undefined}
								className={`flex min-h-11 items-center gap-3 rounded-xl px-3 text-[17px] font-medium ${here ? 'bg-white text-soil' : 'text-white hover:bg-white/10'}`}
							>
								<span className={`grid size-8 flex-none place-items-center rounded-lg ${tile}`}>
									<Icon size={18} strokeWidth={2.2} aria-hidden="true" />
								</span>
								{name}
								{fresh > 0 && (
									<span className="ml-auto grid min-w-8 place-items-center rounded-full bg-maize px-2 py-0.5 font-bold text-soil tabular-nums">
										{fresh > 99 ? '99+' : fresh}
										<span className="sr-only"> new</span>
									</span>
								)}
							</Link>
						);
					})}
				</div>
			))}
		</nav>
	);
}

export function Office({ title, lead, children }: { title: string; lead?: string; children: ReactNode }) {
	const { props, url } = usePage<Shared>();
	const [open, setOpen] = useState(false);
	const bell = props.bell ?? 0;
	const yes = props.yes ?? 0;
	const badges = { '/hq/alerts': bell, '/hq/yes': yes };
	const [notice, setNotice] = useState(props.notice);

	useEffect(() => {
		setNotice(props.notice);
		const timer = setTimeout(() => setNotice(null), 6000);
		return () => clearTimeout(timer);
	}, [props.notice]);

	const person = (
		<div className="mt-auto flex items-center justify-between gap-2 px-3 pt-6 text-white">
			<Link
				href="/me"
				className="-ml-3 flex min-h-12 min-w-0 flex-1 items-center gap-3 rounded-xl px-3 leading-tight hover:bg-white/10"
			>
				<UserRound size={24} aria-hidden="true" className="flex-none" />
				<span className="min-w-0">
					<span className="block truncate font-semibold">{props.me?.name}</span>
					<span className="block truncate text-white/75">My account</span>
				</span>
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
	);

	return (
		<div className="min-h-dvh lg:grid lg:grid-cols-[256px_1fr] print:block">
			<Head title={title} />
			<a
				href="#content"
				className="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 z-50 focus:rounded-xl bg-maize focus:px-4 focus:py-3 font-semibold"
			>
				Go to the content
			</a>
			<aside className="sticky top-0 hidden h-dvh flex-col overflow-y-auto bg-menu px-3.5 py-6 lg:flex print:hidden">
				<div className="px-3 pb-5">
					<Logo look="white" size={27} />
				</div>
				<Navigation url={url} modulesOn={props.modulesOn} may={props.may} badges={badges} />
				{person}
			</aside>

			<header className="sticky top-0 z-20 flex h-16 items-center justify-between bg-menu px-4 lg:hidden print:hidden">
				<Logo look="white" size={24} />
				<div className="flex items-center gap-2">
					{bell > 0 && (
						<Link
							href="/hq/alerts"
							className="flex min-h-11 items-center gap-1 rounded-xl bg-maize px-2.5 font-bold text-soil"
						>
							<Bell size={21} aria-hidden="true" />
							{bell > 99 ? '99+' : bell}
							<span className="sr-only">new alerts</span>
						</Link>
					)}
					<button
						type="button"
						onClick={() => setOpen(true)}
						aria-expanded={open}
						className="flex min-h-11 items-center gap-1.5 rounded-xl bg-white/12 px-3 font-semibold text-white sm:px-4"
					>
						<Menu size={22} aria-hidden="true" />
						Menu
					</button>
				</div>
			</header>
			{open && (
				<div className="fixed inset-0 z-30 flex flex-col overflow-y-auto bg-menu p-4 lg:hidden">
					<div className="mb-4 flex h-8 items-center justify-between">
						<Logo look="white" size={24} />
						<button
							type="button"
							onClick={() => setOpen(false)}
							aria-label="Close the menu"
							className="grid size-11 place-items-center rounded-xl text-white"
						>
							<X size={26} aria-hidden="true" />
						</button>
					</div>
					<Navigation url={url} modulesOn={props.modulesOn} may={props.may} badges={badges} />
					{person}
				</div>
			)}

			<main id="content" className="min-w-0 px-4 pt-7 pb-24 sm:px-8 lg:px-10 lg:pt-10">
				<div className="mx-auto max-w-6xl">
					<h1 className="text-[32px] sm:text-[38px] print:hidden">{title}</h1>
					{lead && <p className="mt-2 max-w-2xl text-lg print:hidden">{lead}</p>}
					<div className="mt-7">{children}</div>
				</div>
			</main>
			<div
				aria-live="polite"
				className="pointer-events-none fixed inset-x-4 bottom-5 z-40 flex justify-center"
			>
				{notice && (
					<p className="flex items-center gap-3 rounded-2xl bg-soil px-5 py-4 text-lg font-semibold text-white shadow-xl">
						<CircleCheck size={24} className="flex-none text-maize" aria-hidden="true" />
						{notice}
					</p>
				)}
			</div>
		</div>
	);
}
