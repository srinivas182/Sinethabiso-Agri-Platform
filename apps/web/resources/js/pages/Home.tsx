import { Link, router, usePage } from '@inertiajs/react';
import { Check, ChevronRight, LifeBuoy, LockKeyhole, LogOut, Mic, ShieldCheck } from 'lucide-react';
import type { PictureName } from '@/art/art';
import { SpeakButton } from '@/field/parts';
import { Office } from '@/layouts/Office';
import { products } from '@/lib/products';
import { type Role, roleIcons } from '@/lib/roles';
import { type Pack, texts } from '@/lib/texts';
import { Initial } from '@/ui/Person';
import { Picture } from '@/ui/Picture';

interface Mine {
	id: string;
	role: Role | null;
	area: string;
	level: string;
	until: string | null;
}
interface Props {
	roles: Mine[];
	words: Record<string, string>;
	pack: Pack;
}
const day = new Intl.DateTimeFormat('en-ZA', { day: 'numeric', month: 'long', year: 'numeric' });

/** What farmers look for most stands first. All of it is seen without moving the page much, also on a very small phone. */
const tiles: { module: string; href: string; picture: PictureName; text: string }[] = [
	{ module: 'payments', href: '/my/money', picture: 'money', text: 'farmer.money' },
	{ module: 'weighing', href: '/my/slips', picture: 'slip', text: 'farmer.slips' },
	{ module: 'crops', href: '/my/farm', picture: 'plot', text: 'farmer.farm' },
	{ module: 'livestock', href: '/my/animals', picture: 'hen', text: 'farmer.animals' },
	{ module: 'distribution', href: '/my/seedlings', picture: 'tray', text: 'farmer.plants' },
	{ module: 'training', href: '/my/lessons', picture: 'star', text: 'farmer.lessons' },
];
const small =
	'flex min-h-14 items-center justify-center gap-2.5 rounded-2xl border-3 border-soil px-2 text-center leading-tight';

/** A farmer sees no office: pictures, a voice and the way out. */
function FarmerHome({ name, area, pack }: { name: string; area: string; pack: Pack }) {
	const t = texts(pack);
	const { modulesOn, asksWeek } = usePage<{ modulesOn: string[]; asksWeek?: boolean }>().props;
	return (
		<main lang={pack.language} className="flex min-h-dvh flex-col bg-maize px-5 py-6 font-field">
			<div className="mx-auto flex w-full max-w-md flex-1 flex-col">
				<div className="flex items-center gap-4">
					<Initial name={name} size={60} look={2} />
					<div className="flex-1 leading-tight">
						<h1 className="text-[28px] tracking-normal">{t('farmer.hello', { name })}</h1>
						<p className="text-lg">{area}</p>
					</div>
					<SpeakButton pack={pack} say={modulesOn.includes('weighing') ? 'farmer.home.all' : 'farmer.soon'} />
				</div>
				{asksWeek && (
					<Link
						href="/my/week"
						className="mt-6 flex min-h-24 items-center gap-5 rounded-[32px] bg-white px-5 text-[25px] font-bold leading-tight active:scale-[.98]"
					>
						<Picture name="glad" size={64} />
						{t('farmer.week')}
					</Link>
				)}
				{modulesOn.includes('ai-helper') && (
					<Link
						href="/my/ask"
						className="mt-6 flex min-h-28 items-center gap-5 rounded-[32px] bg-beetroot px-5 text-[30px] font-bold text-white active:scale-[.98]"
					>
						<span className="grid size-20 flex-none place-items-center rounded-full bg-white text-beetroot">
							<Mic size={50} strokeWidth={2.3} aria-hidden="true" />
						</span>
						{t('farmer.ask')}
					</Link>
				)}
				<nav aria-label={t('farmer.hello', { name })} className="my-5 grid flex-1 content-start gap-3">
					<ul className="grid grid-cols-2 gap-3">
						{tiles
							.filter((one) => modulesOn.includes(one.module))
							.map((one) => (
								<li key={one.href}>
									<Link
										href={one.href}
										className="flex min-h-36 flex-col items-center justify-center gap-2 rounded-[30px] bg-white px-2 py-3.5 text-center text-[21px] font-bold leading-tight active:scale-[.97]"
									>
										<Picture name={one.picture} size={78} />
										{t(one.text)}
									</Link>
								</li>
							))}
					</ul>
					{tiles.every((one) => !modulesOn.includes(one.module)) && (
						<div className="grid place-items-center gap-6 rounded-[32px] bg-white p-6 text-center">
							<Picture name="tray" size={150} />
							<p className="text-[25px] font-bold leading-snug">{t('farmer.soon')}</p>
						</div>
					)}
					{modulesOn.includes('support') && (
						<Link
							href="/help"
							className="flex min-h-18 items-center justify-center gap-3 rounded-3xl bg-spinach text-[22px] font-bold text-white"
						>
							<LifeBuoy size={32} aria-hidden="true" />
							{t('farmer.help')}
						</Link>
					)}
				</nav>
				<div className="grid grid-cols-2 gap-2.5 text-lg font-bold">
					{modulesOn.includes('privacy') && (
						<Link href="/my/data" className={small}>
							<LockKeyhole size={25} aria-hidden="true" className="flex-none" />
							{t('farmer.data')}
						</Link>
					)}
					{modulesOn.includes('farmers') && (
						<Link href="/my/answers" className={small}>
							<ShieldCheck size={25} aria-hidden="true" className="flex-none" />
							{t('farmer.consent.mine')}
						</Link>
					)}
					<button type="button" onClick={() => router.post('/sign-out')} className={`col-span-2 ${small}`}>
						<LogOut size={25} aria-hidden="true" className="flex-none" />
						{t('farmer.signout')}
					</button>
				</div>
			</div>
		</main>
	);
}

const Door = ({
	href,
	picture,
	look,
	title,
	text,
}: {
	href: string;
	picture: PictureName;
	look: string;
	title: string;
	text: string;
}) => (
	<Link
		href={href}
		className={`flex min-h-28 items-center gap-4 rounded-[28px] p-5 min-[380px]:gap-5 ${look}`}
	>
		<Picture name={picture} size={72} />
		<span className="min-w-0 flex-1 leading-tight">
			<strong className="block text-[28px]">{title}</strong>
			<span className="text-lg">{text}</span>
		</span>
		<ChevronRight size={30} aria-hidden="true" className="flex-none" />
	</Link>
);

export default function Home({ roles, words, pack }: Props) {
	const { me, modulesOn, may, yes, asksWeek } = usePage<{
		me: { name: string };
		modulesOn: string[];
		may: string[];
		yes?: number | null;
		asksWeek?: boolean;
	}>().props;
	const first = roles[0];
	if (roles.length > 0 && roles.every((one) => one.role?.key === 'farmer') && first) {
		return <FarmerHome name={me.name} area={first.area} pack={pack} />;
	}
	return (
		<Office title={`Hello, ${me.name}`} lead={roles.length === 0 ? undefined : 'This is your work here.'}>
			{roles.length === 0 && (
				<div className="rounded-3xl bg-maize p-7">
					<h2 className="text-2xl">You have no role yet</h2>
					<p className="mt-2 text-lg">Ask your manager or the programme administrator to give you one.</p>
				</div>
			)}
			<div className="mb-6 grid grid-cols-1 gap-4 empty:hidden sm:grid-cols-2">
				{!!yes && (
					<Door
						href="/hq/yes"
						picture="stamp"
						look="bg-beetroot-soft"
						title={yes === 1 ? '1 thing waits for you' : `${yes > 99 ? '99+' : yes} things wait for you`}
						text="Look, and say yes or no"
					/>
				)}
				{asksWeek && (
					<Door
						href="/my/week"
						picture="glad"
						look="bg-spinach-soft"
						title="How was this week?"
						text="Two touches, without your name"
					/>
				)}
				{modulesOn.includes('dashboards') && may.includes('reports.see') && (
					<Door
						href="/hq/today"
						picture="sun"
						look="bg-maize"
						title="Today"
						text="What waits, and whom to visit"
					/>
				)}
				{modulesOn.includes('ai-helper') &&
					may.some((one) => ['farmers.write', 'lessons.manage'].includes(one)) && (
						<Door
							href="/hq/questions"
							picture="mic"
							look="bg-beetroot-soft"
							title="Questions"
							text="What farmers ask you"
						/>
					)}
				{modulesOn.includes('visits') && roles.length > 0 && (
					<Door
						href="/hq/jobs"
						picture="boots"
						look="bg-water-soft"
						title="Jobs"
						text="Who does what until when"
					/>
				)}
				{modulesOn.includes('support') && roles.length > 0 && (
					<Door
						href="/guides"
						picture="star"
						look="bg-mist"
						title="My guide"
						text="One page with pictures, to print"
					/>
				)}
			</div>
			<div className="grid gap-6 lg:grid-cols-2">
				{roles.map(({ id, role, area, until }) => {
					if (!role) return null;
					const Icon = roleIcons[role.key];
					return (
						<section key={id} className={`rounded-[28px] p-7 ${products[role.product].tile}`}>
							{Icon && <Icon size={46} strokeWidth={1.9} aria-hidden="true" />}
							<h2 className="mt-4 text-[32px]">{role.name}</h2>
							<p className="text-2xl font-semibold">{area}</p>
							<p className="mt-2 text-lg">{role.sentence}</p>
							{until && <p className="mt-1 text-lg font-semibold">Until {day.format(new Date(until))}</p>}
							<div className="mt-6 rounded-2xl bg-white p-5 text-soil">
								<h3 className="text-lg">You may</h3>
								<ul className="mt-2 grid gap-2">
									{role.abilities.map((ability) => (
										<li key={ability} className="flex gap-2.5 text-lg leading-snug">
											<Check
												size={22}
												strokeWidth={3}
												aria-hidden="true"
												className="mt-0.5 flex-none text-spinach"
											/>
											{words[ability]}
										</li>
									))}
								</ul>
							</div>
						</section>
					);
				})}
			</div>
		</Office>
	);
}
