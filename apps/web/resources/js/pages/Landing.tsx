import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { Check, CirclePlay, Globe, Pause, Play, TriangleAlert, WifiOff } from 'lucide-react';
import { type FormEvent, useEffect, useRef, useState } from 'react';
import type { PictureName } from '@/art/art';
import { FarmerPhone } from '@/field/FarmerPhone';
import { type Pack, texts } from '@/lib/texts';
import { Button } from '@/ui/Button';
import { Field } from '@/ui/Field';
import { Logo } from '@/ui/Logo';
import { Picture, Thandi } from '@/ui/Picture';
import { RegionMap } from '@/ui/RegionMap';

interface Props {
	site: Pack;
	farmer: Pack;
	choices: Record<string, string>;
	sizes: string[];
	sent: boolean;
}

type T = ReturnType<typeof texts>;
const wrap = 'mx-auto w-full max-w-[1280px] px-5 sm:px-8';
const big = 'text-[38px] leading-[1.04] tracking-[-.028em] sm:text-5xl lg:text-[58px]';
const dark =
	'inline-flex min-h-14 items-center justify-center gap-2 rounded-2xl px-5 text-[17px] font-semibold sm:px-6 sm:text-lg';

const greens = ['#0E6E3F', '#1C9457', '#0B5C34', '#23A263', '#12804A'];
const lightGreens = ['#1FA35F', '#12804A', '#2BB06B', '#167F4B', '#0E6E3F'];

function Hills() {
	return (
		<svg
			viewBox="0 0 1440 420"
			preserveAspectRatio="xMidYMax slice"
			aria-hidden="true"
			className="absolute inset-x-0 bottom-0 h-64 w-full sm:h-80 lg:h-[420px]"
		>
			<ellipse cx="260" cy="560" rx="760" ry="400" fill="#0B5C34" />
			<g transform="translate(1010 640) scale(1 .62)">
				{[900, 816, 732, 648, 564, 480, 396, 312, 228, 144].map((r, n) => (
					<circle key={r} r={r} fill={greens[n % 5]} />
				))}
			</g>
			<g transform="translate(150 610) scale(1 .62)">
				{[640, 560, 480, 400, 320, 240, 160, 80].map((r, n) => (
					<circle key={r} r={r} fill={lightGreens[n % 5]} />
				))}
			</g>
		</svg>
	);
}

function Chip({ picture, small, children }: { picture: PictureName; small: string; children: string }) {
	return (
		<div className="flex w-fit items-center gap-3 rounded-2xl bg-white py-2.5 pr-5 pl-3 leading-tight shadow-[0_18px_40px_#0b3b2933]">
			<Picture name={picture} size={48} />
			<p>
				{small}
				<span className="block text-xl font-bold tracking-tight sm:text-2xl">{children}</span>
			</p>
		</div>
	);
}

const chapters: { picture: PictureName; ring: string; line: string }[] = [
	{ picture: 'tray', ring: 'border-beetroot', line: 'bg-beetroot' },
	{ picture: 'spinach', ring: 'border-spinach', line: 'bg-spinach' },
	{ picture: 'scale', ring: 'border-soil', line: 'bg-soil' },
	{ picture: 'truck', ring: 'border-water', line: 'bg-water' },
	{ picture: 'money', ring: 'border-tomato', line: 'bg-tomato' },
];

/** Thandi's harvest in five pictures. Play walks through them; a finger or the keyboard can choose one. */
function Story({
	t,
	step,
	setStep,
	playing,
	setPlaying,
	play,
}: {
	t: T;
	step: number;
	setStep: (step: number) => void;
	playing: boolean;
	setPlaying: (on: boolean) => void;
	play: () => void;
}) {
	useEffect(() => {
		if (!playing) return;
		const timer = setTimeout(
			() => (step < chapters.length - 1 ? setStep(step + 1) : setPlaying(false)),
			3200,
		);
		return () => clearTimeout(timer);
	}, [playing, step, setStep, setPlaying]);

	return (
		<section id="how" className="scroll-mt-4 py-20 lg:py-26">
			<div className={wrap}>
				<div className="flex flex-wrap items-end justify-between gap-6">
					<h2 className={`max-w-3xl ${big}`}>{t('site.story.title')}</h2>
					<Button
						large
						tone="strong"
						icon={playing ? Pause : Play}
						onClick={() => (playing ? setPlaying(false) : play())}
					>
						{t(playing ? 'site.story.pause' : 'site.story.play')}
					</Button>
				</div>
				<ol className="mt-12 grid gap-0 lg:grid-cols-5 lg:gap-5">
					{chapters.map(({ picture, ring, line }, n) => {
						const here = n === step;
						const done = n < step;
						return (
							<li key={picture} className="relative">
								{n < chapters.length - 1 && (
									<span
										aria-hidden="true"
										className="absolute top-24 bottom-0 left-[46px] w-2 bg-[repeating-linear-gradient(0deg,#DCE6E0_0_18px,transparent_18px_30px)] lg:top-[72px] lg:-right-5 lg:bottom-auto lg:left-36 lg:h-2 lg:w-auto lg:bg-[repeating-linear-gradient(90deg,#DCE6E0_0_18px,transparent_18px_30px)]"
									>
										<span
											className={`block size-full origin-top-left motion-safe:transition-transform motion-safe:duration-700 ${line} ${done ? 'scale-100' : 'scale-y-0 lg:scale-x-0 lg:scale-y-100'}`}
										/>
									</span>
								)}
								<button
									type="button"
									aria-current={here ? 'step' : undefined}
									onClick={() => {
										setPlaying(false);
										setStep(n);
									}}
									className="grid w-full grid-cols-[100px_1fr] items-center gap-5 pb-9 text-left lg:block lg:pb-0"
								>
									<span
										className={`relative grid size-25 place-items-center rounded-full border-[7px] bg-white motion-safe:transition-transform motion-safe:duration-300 lg:size-37 lg:border-[9px] ${ring} ${here ? 'scale-108' : ''}`}
									>
										<span className="lg:scale-140">
											<Picture name={picture} size={62} />
										</span>
									</span>
									<span className="block">
										<span className="mt-0 block text-2xl font-bold tracking-tight lg:mt-6 lg:text-[27px]">
											{t(`site.story.${n + 1}.name`)}
										</span>
										<span className="mt-1 block text-lg leading-snug">{t(`site.story.${n + 1}.text`)}</span>
									</span>
								</button>
							</li>
						);
					})}
				</ol>
			</div>
		</section>
	);
}

const products: { key: string; picture: PictureName; look: string }[] = [
	{ key: 'field', picture: 'spinach', look: 'bg-spinach text-white' },
	{ key: 'nursery', picture: 'tray', look: 'bg-beetroot text-white' },
	{ key: 'market', picture: 'truck', look: 'bg-maize text-soil' },
	{ key: 'finance', picture: 'money', look: 'bg-tomato text-white' },
	{ key: 'control', picture: 'maize', look: 'bg-water text-white' },
];

const eleven = [
	'isiZulu',
	'isiXhosa',
	'Sepedi',
	'Setswana',
	'Sesotho',
	'Xitsonga',
	'siSwati',
	'Tshivenḓa',
	'isiNdebele',
	'Afrikaans',
	'English',
];

function DemoForm({ t, sizes, sent }: { t: T; sizes: string[]; sent: boolean }) {
	const form = useForm({ name: '', organisation: '', contact: '', size: '', website: '' });
	const ref = useRef<HTMLFormElement>(null);
	const thanks = useRef<HTMLDivElement>(null);
	const problem = (name: 'name' | 'organisation' | 'contact' | 'size') =>
		form.errors[name] ? t(form.errors[name]) : undefined;
	useEffect(() => {
		if (sent) thanks.current?.focus();
	}, [sent]);

	if (sent) {
		return (
			<div
				ref={thanks}
				tabIndex={-1}
				className="flex min-h-96 flex-col justify-center rounded-[32px] bg-white p-8 outline-none sm:p-12"
			>
				<span className="grid size-20 place-items-center rounded-full bg-spinach text-white">
					<Check size={46} strokeWidth={3} aria-hidden="true" />
				</span>
				<h3 className="mt-6 text-4xl">{t('site.form.sent')}</h3>
				<p className="mt-3 text-xl">{t('site.form.sent.text')}</p>
			</div>
		);
	}
	const send = (event: FormEvent) => {
		event.preventDefault();
		form.post('/demo', {
			preserveScroll: true,
			onError: () =>
				setTimeout(() => ref.current?.querySelector<HTMLElement>('[aria-invalid="true"]')?.focus(), 0),
		});
	};
	return (
		<form ref={ref} onSubmit={send} noValidate className="grid gap-5 rounded-[32px] bg-white p-6 sm:p-9">
			<Field
				label={t('site.form.name')}
				autoComplete="name"
				value={form.data.name}
				onChange={(event) => form.setData('name', event.target.value)}
				error={problem('name')}
			/>
			<Field
				label={t('site.form.organisation')}
				autoComplete="organization"
				value={form.data.organisation}
				onChange={(event) => form.setData('organisation', event.target.value)}
				error={problem('organisation')}
			/>
			<Field
				label={t('site.form.contact')}
				value={form.data.contact}
				onChange={(event) => form.setData('contact', event.target.value)}
				error={problem('contact')}
			/>
			<fieldset aria-describedby="size-problem">
				<legend className="mb-2 text-lg font-semibold">{t('site.form.size')}</legend>
				<div className="grid grid-cols-2 gap-2.5">
					{sizes.map((size) => (
						<label
							key={size}
							className="relative grid min-h-14 cursor-pointer place-items-center rounded-xl border-2 border-soil-soft px-1 text-center font-semibold whitespace-nowrap has-checked:border-soil has-checked:bg-soil has-checked:text-white has-focus-visible:outline-3 has-focus-visible:outline-water has-focus-visible:outline-offset-3"
						>
							<input
								type="radio"
								name="size"
								value={size}
								checked={form.data.size === size}
								onChange={() => form.setData('size', size)}
								aria-invalid={form.errors.size ? true : undefined}
								className="absolute inset-0 cursor-pointer opacity-0"
							/>
							{t(`site.form.size.${size}`)}
						</label>
					))}
				</div>
				<div id="size-problem">
					{form.errors.size && (
						<p role="alert" className="mt-2 flex gap-2 font-semibold text-tomato-dark">
							<TriangleAlert size={20} aria-hidden="true" className="mt-0.5 flex-none" />
							{problem('size')}
						</p>
					)}
				</div>
			</fieldset>
			<div aria-hidden="true" className="absolute -left-[9999px]">
				<input
					tabIndex={-1}
					autoComplete="off"
					name="website"
					value={form.data.website}
					onChange={(event) => form.setData('website', event.target.value)}
				/>
			</div>
			<Button type="submit" large busy={form.processing}>
				{t(form.processing ? 'site.form.busy' : 'site.form.send')}
			</Button>
			<p className="text-soil-soft">{t('site.form.privacy')}</p>
		</form>
	);
}

export default function Landing({ site, farmer, choices, sizes, sent }: Props) {
	const { doors } = usePage<{ doors: { privacy: boolean } }>().props;
	const t = texts(site);
	const [playing, setPlaying] = useState(false);
	const [step, setStep] = useState(0);
	const play = () => {
		if (step === chapters.length - 1) setStep(0);
		setPlaying(true);
	};
	const calm = () => window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
	const follow = () => {
		document.getElementById('how')?.scrollIntoView({ behavior: calm() ? 'auto' : 'smooth' });
		setStep(0);
		setPlaying(true);
	};

	return (
		<div className="overflow-x-clip bg-white">
			<Head title={t('site.hero.title')} />
			<a
				href="#content"
				className="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 z-50 focus:rounded-xl bg-soil focus:px-4 focus:py-3 font-semibold text-white"
			>
				{t('site.skip')}
			</a>
			<div className="relative overflow-hidden bg-maize">
				<header className={`${wrap} relative z-10 flex items-center justify-between gap-4 pt-5 lg:pt-7`}>
					<Logo look="soil" size={30} />
					<nav aria-label="Tshala" className="hidden gap-2 text-[17px] font-semibold lg:flex">
						{[
							['#how', 'site.nav.how'],
							['#products', 'site.nav.products'],
							['#office', 'site.nav.office'],
						].map(([href, key]) => (
							<a
								key={href}
								href={href}
								className="flex min-h-11 items-center rounded-xl px-4 hover:bg-white/40"
							>
								{t(key as string)}
							</a>
						))}
					</nav>
					<div className="flex items-center gap-2 font-semibold">
						{Object.keys(choices).length > 1 && (
							<label className="flex min-h-11 items-center gap-1.5 rounded-xl px-2">
								<Globe size={21} aria-hidden="true" />
								<span className="sr-only">{t('site.nav.language')}</span>
								<select
									value={site.language}
									onChange={(event) =>
										router.post('/language', { language: event.target.value }, { preserveScroll: true })
									}
									className="min-h-11 bg-transparent"
								>
									{Object.entries(choices).map(([code, name]) => (
										<option key={code} value={code}>
											{name}
										</option>
									))}
								</select>
							</label>
						)}
						<Link
							href="/sign-in"
							className="flex min-h-11 items-center rounded-xl px-4 text-[17px] hover:bg-white/40"
						>
							{t('site.sign-in')}
						</Link>
						<a
							href="#demo"
							className="hidden min-h-12 items-center rounded-xl bg-soil px-5 text-[17px] text-white hover:bg-deep sm:flex"
						>
							{t('site.demo')}
						</a>
					</div>
				</header>
				<main
					id="content"
					className={`${wrap} relative pt-10 pb-[310px] sm:pb-[490px] lg:min-h-[740px] lg:pt-16 lg:pb-0`}
				>
					<div className="relative z-10">
						<h1 className="max-w-[800px] text-[44px] leading-none tracking-[-.032em] sm:text-7xl lg:text-[84px] lg:leading-[.98]">
							{t('site.hero.title')}
						</h1>
						<p className="mt-5 max-w-[560px] text-xl leading-snug lg:text-[23px]">{t('site.hero.text')}</p>
						<div className="mt-7 flex flex-wrap gap-3">
							<a href="#demo" className={`${dark} bg-soil text-white hover:bg-deep`}>
								{t('site.demo')}
							</a>
							<button type="button" onClick={follow} className={`${dark} bg-white hover:bg-mist`}>
								<CirclePlay size={24} strokeWidth={2.2} aria-hidden="true" />
								{t('site.hero.story')}
							</button>
						</div>
					</div>
				</main>
				<Hills />
				<div
					className={`${wrap} pointer-events-none absolute inset-x-0 bottom-0 h-[330px] sm:h-[470px] lg:h-[600px]`}
				>
					<Thandi className="absolute -bottom-3 left-1/2 h-full -translate-x-1/2 lg:right-16 lg:left-auto lg:translate-x-0" />
					<div className="absolute bottom-5 left-4 lg:right-[390px] lg:bottom-28 lg:left-auto">
						<Chip picture="scale" small={t('site.hero.weighed')}>
							50.0 kg
						</Chip>
					</div>
					<div className="absolute top-6 right-4 hidden sm:block lg:-top-2 lg:right-2">
						<Chip picture="money" small={t('site.hero.paid')}>
							R850
						</Chip>
					</div>
				</div>
			</div>

			<Story {...{ t, step, setStep, playing, setPlaying, play }} />

			<section className="bg-spinach py-16 text-white lg:py-20">
				<div
					className={`${wrap} grid grid-cols-[minmax(0,1fr)] items-center gap-12 lg:grid-cols-[420px_minmax(0,1fr)] lg:gap-20`}
				>
					<div className="order-2 lg:order-1">
						<FarmerPhone pack={farmer} label={t('site.farmer.try')} />
					</div>
					<div className="order-1 lg:order-2">
						<h2 className={big}>{t('site.farmer.title')}</h2>
						<p className="mt-5 max-w-2xl text-xl leading-relaxed">{t('site.farmer.text')}</p>
						<p className="mt-7 w-fit rounded-2xl bg-maize px-5 py-3.5 text-xl font-bold text-soil">
							{t('site.farmer.try')}
						</p>
						<h3 className="mt-10 mb-4 text-2xl">{t('site.farmer.languages')}</h3>
						<ul className="flex flex-wrap gap-2 font-field text-lg font-bold text-soil">
							{eleven.map((name) => (
								<li key={name} className="rounded-xl bg-white px-4 py-2">
									{name}
								</li>
							))}
						</ul>
						<p className="mt-8 flex items-center gap-3 text-xl font-semibold">
							<WifiOff size={27} strokeWidth={2.4} aria-hidden="true" className="flex-none text-maize" />
							{t('site.farmer.offline')}
						</p>
					</div>
				</div>
			</section>

			<section id="office" className="scroll-mt-4 py-20 lg:py-26">
				<div className={wrap}>
					<div className="mb-10 flex flex-wrap items-end justify-between gap-6">
						<h2 className={`max-w-[700px] ${big}`}>{t('site.office.title')}</h2>
						<p className="max-w-md text-xl leading-snug">{t('site.office.text')}</p>
					</div>
					<RegionMap t={t} />
					<p className="mt-4 text-soil-soft">{t('site.office.example')}</p>
				</div>
			</section>

			<section id="products" className="scroll-mt-4 sm:grid sm:grid-cols-2 lg:grid-cols-5">
				{products.map(({ key, picture, look }) => (
					<div
						key={key}
						className={`flex items-center gap-5 p-5 last:sm:col-span-2 sm:min-h-52 sm:flex-col sm:items-start sm:justify-between sm:p-7 lg:min-h-[400px] last:lg:col-span-1 ${look}`}
					>
						<span className="grid size-22 flex-none place-items-center rounded-3xl bg-white lg:size-27">
							<Picture name={picture} size={66} />
						</span>
						<div>
							<h3 className="text-2xl lg:text-[27px]">{t(`site.product.${key}.name`)}</h3>
							<p className="mt-1.5 text-lg leading-snug">{t(`site.product.${key}.text`)}</p>
						</div>
					</div>
				))}
			</section>

			<section className="py-20 lg:py-26">
				<div className={wrap}>
					<h2 className={big}>{t('site.trust.title')}</h2>
					<div className="mt-10 grid gap-9 lg:grid-cols-3 lg:gap-11">
						{[1, 2, 3].map((n) => (
							<div key={n} className="border-soil border-t-4 pt-5">
								<h3 className="text-2xl lg:text-[26px]">{t(`site.trust.${n}.name`)}</h3>
								<p className="mt-2 text-lg leading-relaxed">{t(`site.trust.${n}.text`)}</p>
							</div>
						))}
					</div>
				</div>
			</section>

			<section id="demo" className="relative scroll-mt-0 overflow-hidden bg-maize py-16 lg:py-22">
				<svg
					viewBox="0 0 800 400"
					aria-hidden="true"
					className="absolute bottom-0 -left-24 hidden w-[760px] lg:block"
				>
					{[90, 165, 240, 315, 390].map((r) => (
						<circle key={r} cx="400" cy="410" r={r} stroke="#12804A" strokeWidth="42" fill="none" />
					))}
					<circle cx="400" cy="396" r="36" fill="#CE3A20" />
				</svg>
				<div className={`${wrap} relative grid grid-cols-[minmax(0,1fr)] gap-9 lg:grid-cols-2 lg:gap-16`}>
					<div>
						<h2 className={`${big} lg:text-[70px]`}>{t('site.form.title')}</h2>
						<p className="mt-4 max-w-md text-xl leading-snug">{t('site.form.text')}</p>
					</div>
					<DemoForm t={t} sizes={sizes} sent={sent} />
				</div>
			</section>
			<footer className="bg-soil py-7 text-white">
				<div className={`${wrap} flex flex-wrap items-center justify-between gap-4`}>
					<Logo look="white" size={27} />
					<Link href="/sign-in" className="flex min-h-11 items-center px-3 font-semibold">
						{t('site.sign-in')}
					</Link>
					{doors.privacy && (
						<Link href="/privacy" className="flex min-h-11 items-center px-3 font-semibold">
							{t('site.privacy')}
						</Link>
					)}
				</div>
			</footer>
		</div>
	);
}
