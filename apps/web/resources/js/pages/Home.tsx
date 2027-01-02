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

/** A farmer sees no office: pictures, a voice and the way out. The work itself arrives with the field app. */
function FarmerHome({ name, area, pack }: { name: string; area: string; pack: Pack }) {
	const t = texts(pack);
	const { modulesOn } = usePage<{ modulesOn: string[] }>().props;
	return (
		<main lang={pack.language} className="flex min-h-dvh flex-col bg-maize px-5 py-6 font-field">
			<div className="mx-auto flex w-full max-w-md flex-1 flex-col">
				<div className="flex items-center gap-4">
					<Initial name={name} size={60} look={2} />
					<div className="flex-1 leading-tight">
						<h1 className="text-[28px] tracking-normal">{t('farmer.hello', { name })}</h1>
						<p className="text-lg">{area}</p>
					</div>
					<SpeakButton
						pack={pack}
						say={modulesOn.includes('training') ? 'farmer.lessons.say' : 'farmer.soon'}
					/>
				</div>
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
				{modulesOn.includes('training') ? (
					<Link
						href="/my/lessons"
						className="my-6 flex flex-1 flex-col items-center justify-center gap-5 rounded-[32px] bg-white p-6 text-center text-[30px] font-bold leading-tight active:scale-[.98]"
					>
						<Picture name="star" size={170} />
						{t('farmer.lessons')}
					</Link>
				) : (
					<div className="my-6 flex flex-1 flex-col items-center justify-center gap-6 rounded-[32px] bg-white p-6 text-center">
						<Picture name="tray" size={150} />
						<p className="text-[25px] font-bold leading-snug">{t('farmer.soon')}</p>
					</div>
				)}
				{modulesOn.includes('payments') && (
					<Link
						href="/my/money"
						className="mb-3 flex min-h-24 items-center gap-5 rounded-[32px] bg-soil px-5 text-[26px] font-bold text-white active:scale-[.98]"
					>
						<span className="grid size-18 flex-none place-items-center rounded-full bg-white">
							<Picture name="money" size={52} />
						</span>
						{t('farmer.money')}
					</Link>
				)}
				{modulesOn.includes('crops') && (
					<Link
						href="/my/farm"
						className="mb-3 flex min-h-24 items-center gap-5 rounded-[32px] bg-spinach px-5 text-[26px] font-bold text-white active:scale-[.98]"
					>
						<span className="grid size-18 flex-none place-items-center rounded-full bg-white">
							<Picture name="plot" size={52} />
						</span>
						{t('farmer.farm')}
					</Link>
				)}
				{modulesOn.includes('distribution') && (
					<Link
						href="/my/seedlings"
						className="mb-3 flex min-h-24 items-center gap-5 rounded-[32px] bg-water px-5 text-[26px] font-bold text-white active:scale-[.98]"
					>
						<span className="grid size-18 flex-none place-items-center rounded-full bg-white">
							<Picture name="tray" size={52} />
						</span>
						{t('farmer.plants')}
					</Link>
				)}
				{modulesOn.includes('livestock') && (
					<Link
						href="/my/animals"
						className="mb-3 flex min-h-24 items-center gap-5 rounded-[32px] bg-beetroot px-5 text-[26px] font-bold text-white active:scale-[.98]"
					>
						<span className="grid size-18 flex-none place-items-center rounded-full bg-white">
							<Picture name="hen" size={52} />
						</span>
						{t('farmer.animals')}
					</Link>
				)}
				{modulesOn.includes('weighing') && (
					<Link
						href="/my/slips"
						className="mb-3 flex min-h-24 items-center gap-5 rounded-[32px] bg-maize px-5 text-[26px] font-bold active:scale-[.98]"
					>
						<span className="grid size-18 flex-none place-items-center rounded-full bg-white">
							<Picture name="slip" size={52} />
						</span>
						{t('farmer.slips')}
					</Link>
				)}
				{modulesOn.includes('privacy') && (
					<Link
						href="/my/data"
						className="mb-3 flex min-h-18 items-center justify-center gap-3 rounded-3xl bg-water text-xl font-bold text-white"
					>
						<LockKeyhole size={29} aria-hidden="true" />
						{t('farmer.data')}
					</Link>
				)}
				{modulesOn.includes('support') && (
					<Link
						href="/help"
						className="mb-3 flex min-h-18 items-center justify-center gap-3 rounded-3xl bg-spinach text-xl font-bold text-white"
					>
						<LifeBuoy size={29} aria-hidden="true" />
						{t('farmer.help')}
					</Link>
				)}
				{modulesOn.includes('farmers') && (
					<Link
						href="/my/answers"
						className="mb-3 flex min-h-18 items-center justify-center gap-3 rounded-3xl bg-beetroot text-xl font-bold text-white"
					>
						<ShieldCheck size={29} aria-hidden="true" />
						{t('farmer.consent.mine')}
					</Link>
				)}
				<button
					type="button"
					onClick={() => router.post('/sign-out')}
					className="flex min-h-16 items-center justify-center gap-3 rounded-3xl bg-soil text-xl font-bold text-white"
				>
					<LogOut size={27} aria-hidden="true" />
					{t('farmer.signout')}
				</button>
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
	const { me, modulesOn, may, yes } = usePage<{
		me: { name: string };
		modulesOn: string[];
		may: string[];
		yes?: number | null;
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
