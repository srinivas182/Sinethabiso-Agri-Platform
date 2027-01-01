import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Camera, Check, Hand, Minus, Plus, TriangleAlert, X } from 'lucide-react';
import { useState } from 'react';
import { SpeakButton } from '@/field/parts';
import { type Group, jobs, jobsOf, type Kind, problems, seenIn, stage, waters } from '@/lib/animals';
import { shortDay } from '@/lib/crops';
import { type Pack, texts } from '@/lib/texts';
import { EggBars } from '@/ui/EggBars';
import { GrowRing } from '@/ui/GrowRing';
import { Picture } from '@/ui/Picture';

type Mine = Group & { kind: Kind; called: string };
type What = 'eggs' | 'dead' | 'pond' | 'help';
const picturesOf = { eggs: 'egg', dead: 'gone', pond: 'pond', help: 'call' } as const;

export default function MyAnimals({
	pack,
	groups,
	alarms,
	said,
	today,
}: {
	pack: Pack;
	groups: Mine[];
	/** birds or fish: many of them die on other farms of the ward. */
	alarms: string[];
	said: string | null;
	today: string;
}) {
	const t = texts(pack);
	const [open, setOpen] = useState<{ what: What; one: Mine } | null>(null);
	const [done, setDone] = useState<string | null>(null);
	const near = alarms.some((about) =>
		groups.some((one) => (one.kind.type === 'fish' ? 'fish' : 'birds') === about),
	);
	const say = (one: Mine) => {
		const { left, now, wait } = stage(one, one.kind, today);
		const eggs = one.kind.type === 'eggs';
		if (wait)
			return t(eggs ? 'farmer.animals.wait-eggs' : 'farmer.animals.wait', {
				day: shortDay(wait, pack.language),
			});
		if (eggs && now)
			return one.eggDays[today] === undefined
				? t('farmer.animals.no-eggs-yet')
				: t('farmer.animals.eggs-today', { n: one.eggDays[today] ?? 0 });
		if (now) return t('farmer.animals.big');
		if (left === null) return '';
		return left > 13
			? t('farmer.farm.weeks', { n: Math.round(left / 7) })
			: t('farmer.farm.days', { n: left });
	};
	const fed = (one: Mine) => one.diary.some((row) => row.kind === 'feed' && row.day === today);
	if (open)
		return (
			<Tell
				pack={pack}
				{...open}
				onClose={(words) => {
					setDone(words);
					setOpen(null);
				}}
			/>
		);
	return (
		<main lang={pack.language} className="min-h-dvh bg-white pb-10 font-field">
			<Head title={t('farmer.animals')} />
			<div className="bg-beetroot px-4 py-5 text-white">
				<div className="mx-auto flex max-w-2xl items-center gap-2">
					<Link
						href="/home"
						aria-label={t('farmer.back')}
						className="grid size-14 flex-none place-items-center rounded-full"
					>
						<ArrowLeft size={34} strokeWidth={2.6} aria-hidden="true" />
					</Link>
					<h1 className="flex-1 text-[27px] tracking-normal">{t('farmer.animals')}</h1>
					<SpeakButton pack={pack} say="farmer.animals.say" look="bg-white text-soil" />
				</div>
			</div>
			<div className="mx-auto grid max-w-2xl gap-5 p-5">
				{near && (
					<div role="alert" className="flex items-center gap-4 rounded-[28px] bg-tomato p-5 text-white">
						<TriangleAlert size={42} aria-hidden="true" className="flex-none" />
						<p className="flex-1 text-xl font-bold leading-snug">{t('farmer.animals.alarm')}</p>
						<SpeakButton pack={pack} say="farmer.animals.alarm" look="bg-white text-soil" />
					</div>
				)}
				{done && (
					<p
						role="status"
						className={`flex items-center gap-4 rounded-[28px] p-5 text-xl font-bold leading-snug ${said ? 'bg-tomato text-white' : 'bg-spinach-soft'}`}
					>
						{said ? (
							<TriangleAlert size={38} aria-hidden="true" className="flex-none" />
						) : (
							<Check size={38} strokeWidth={3.2} aria-hidden="true" className="flex-none text-spinach" />
						)}
						{t(said ? `farmer.animals.said.${said}` : done)}
					</p>
				)}
				{groups.length === 0 && (
					<div className="grid place-items-center gap-4 rounded-[30px] bg-mist p-8 text-center">
						<Picture name="hen" size={130} />
						<p className="text-2xl font-bold">{t('farmer.animals.none')}</p>
					</div>
				)}
				{groups.map((one) => {
					const { part, now, wait, many } = stage(one, one.kind, today);
					const answer = one.problems.find((row) => row.answer);
					const bad = wait !== null || many;
					return (
						<section
							key={one.id}
							aria-label={one.called}
							className={`rounded-[34px] p-5 ${bad ? 'bg-tomato-soft' : now ? 'bg-spinach-soft' : 'bg-maize-soft'}`}
						>
							<div className="flex items-center gap-4">
								<GrowRing
									picture={one.kind.picture}
									part={part}
									look={bad ? 'wait' : now ? 'ready' : 'grows'}
									size={118}
								/>
								<div className="min-w-0 flex-1">
									<h2 className="text-[26px] leading-tight tracking-normal">
										{one.number} {one.called}
									</h2>
									<p className="flex items-start gap-1.5 text-xl font-bold leading-snug">
										{wait && <Hand size={25} aria-hidden="true" className="mt-0.5 flex-none text-tomato" />}
										{say(one)}
									</p>
								</div>
								{wait && <SpeakButton pack={pack} say="farmer.animals.wait.say" />}
							</div>
							{one.kind.type === 'eggs' && Object.keys(one.eggDays).length > 1 && (
								<div className="mt-4">
									<EggBars
										days={one.eggDays}
										today={today}
										look={wait ? 'bg-tomato' : 'bg-maize'}
										label={Object.values(one.eggDays).join(', ')}
									/>
								</div>
							)}
							{answer && (
								<div className="mt-4 rounded-3xl bg-white p-4">
									<p className="text-lg">{t('farmer.farm.answer')}</p>
									<p className="text-xl font-bold leading-snug">{answer.answer}</p>
								</div>
							)}
							<div className="mt-4 grid grid-cols-2 gap-3">
								{[...jobsOf(one.kind.type), 'help'].map((job) => {
									const isFed = job === 'feed' && fed(one);
									return (
										<button
											key={job}
											type="button"
											aria-pressed={job === 'feed' ? isFed : undefined}
											disabled={isFed}
											onClick={() => {
												setDone(null);
												if (job !== 'feed') return setOpen({ what: job as What, one });
												router.post(`/my/animals/${one.id}/day`, { kind: 'feed' }, { preserveScroll: true });
											}}
											className={`flex min-h-32 flex-col items-center justify-center gap-1 rounded-[28px] p-3 text-center text-xl font-bold leading-tight ${job === 'eggs' ? 'bg-maize' : isFed ? 'bg-spinach text-white' : 'bg-white'}`}
										>
											{isFed ? (
												<Check size={58} strokeWidth={3.4} aria-hidden="true" />
											) : (
												<Picture
													name={
														job === 'help'
															? 'call'
															: job === 'dead' && one.kind.type === 'fish'
																? 'fish-gone'
																: (jobs[job]?.picture ?? 'feed')
													}
													size={62}
												/>
											)}
											{t(`farmer.animals.${isFed ? 'fed' : job}`)}
										</button>
									);
								})}
							</div>
						</section>
					);
				})}
			</div>
		</main>
	);
}

function Tell({
	pack,
	what,
	one,
	onClose,
}: {
	pack: Pack;
	what: What;
	one: Mine;
	onClose: (words: string | null) => void;
}) {
	const t = texts(pack);
	const [count, setCount] = useState(what === 'dead' ? 1 : 0);
	const [choice, setChoice] = useState<string | null>(null);
	const [photo, setPhoto] = useState<File | null>(null);
	const [problem, setProblem] = useState('');
	const [busy, setBusy] = useState(false);
	const help = what === 'help';
	const counts = what === 'eggs' || what === 'dead';
	const title = `farmer.animals.${what}.ask`;
	const send = () => {
		setBusy(true);
		router.post(
			`/my/animals/${one.id}/${help ? 'problem' : 'day'}`,
			help
				? { kind: choice, ...(photo ? { photo } : {}) }
				: counts
					? { kind: what, count }
					: { kind: what, colour: choice },
			{
				forceFormData: help,
				preserveState: true,
				onSuccess: () => onClose(help ? 'farmer.farm.sent' : 'farmer.farm.thanks'),
				onError: (errors) => setProblem(Object.values(errors)[0] ?? ''),
				onFinish: () => setBusy(false),
			},
		);
	};
	const choices = help
		? seenIn(one.kind.type).map(
				(key) => [key, problems[key]?.picture ?? 'call', t(`farmer.see.${key}`)] as const,
			)
		: Object.entries(waters).map(([key, water]) => [key, water.picture, t(`farmer.water.${key}`)] as const);
	const round = 'grid size-20 flex-none place-items-center rounded-full bg-white disabled:opacity-40';
	return (
		<main
			lang={pack.language}
			className={`flex min-h-dvh flex-col font-field ${{ eggs: 'bg-maize-soft', dead: 'bg-mist', pond: 'bg-water-soft', help: 'bg-beetroot-soft' }[what]}`}
		>
			<Head title={t(title)} />
			<div className="mx-auto flex w-full max-w-lg flex-1 flex-col gap-5 p-5">
				<div className="flex items-center gap-3">
					<span className="grid size-16 flex-none place-items-center rounded-full bg-white">
						<Picture name={picturesOf[what]} size={44} />
					</span>
					<h1 className="flex-1 text-[27px] tracking-normal">{t(title)}</h1>
					<SpeakButton pack={pack} say={title} />
				</div>
				{counts ? (
					<div className="flex flex-1 flex-col items-center justify-center gap-6">
						<div className="flex items-center gap-3">
							<button
								type="button"
								aria-label="−"
								disabled={count <= (what === 'dead' ? 1 : 0)}
								onClick={() => setCount(count - 1)}
								className={round}
							>
								<Minus size={42} strokeWidth={3} aria-hidden="true" />
							</button>
							<output className="min-w-24 text-center text-[68px] font-bold leading-none tabular-nums">
								{count}
							</output>
							<button type="button" aria-label="+" onClick={() => setCount(count + 1)} className={round}>
								<Plus size={42} strokeWidth={3} aria-hidden="true" />
							</button>
						</div>
						{what === 'eggs' && (
							<div className="grid w-full grid-cols-2 gap-3">
								{[10, 30].map((more) => (
									<button
										key={more}
										type="button"
										aria-label={`+ ${more}`}
										onClick={() => setCount(count + more)}
										className="flex min-h-22 items-center justify-center gap-2 rounded-[28px] bg-maize text-[28px] font-bold"
									>
										+{more}
										<Picture name="egg" size={more === 30 ? 52 : 36} />
									</button>
								))}
							</div>
						)}
					</div>
				) : (
					<>
						<div className="grid grid-cols-2 gap-3">
							{choices.map(([key, picture, name]) => (
								<button
									key={key}
									type="button"
									aria-pressed={choice === key}
									onClick={() => setChoice(key)}
									className={`flex min-h-34 flex-col items-center justify-center gap-1.5 rounded-[28px] border-4 bg-white p-3 text-lg font-bold leading-tight ${choice === key ? (help ? 'border-beetroot' : 'border-water') : 'border-white'}`}
								>
									<Picture name={picture} size={76} />
									{name}
								</button>
							))}
						</div>
						{help && (
							<label className="flex min-h-18 cursor-pointer items-center justify-center gap-3 rounded-3xl bg-soil px-4 text-center text-xl font-bold text-white has-focus-visible:outline-3 has-focus-visible:outline-water">
								{photo ? (
									<Check size={30} strokeWidth={3} aria-hidden="true" className="text-maize" />
								) : (
									<Camera size={30} aria-hidden="true" />
								)}
								{t('farmer.animals.photo')}
								<input
									type="file"
									accept="image/*"
									capture="environment"
									className="sr-only"
									onChange={(event) => setPhoto(event.target.files?.[0] ?? null)}
								/>
							</label>
						)}
					</>
				)}
				{problem && (
					<p role="alert" className="rounded-2xl bg-white p-4 text-lg font-bold text-tomato-dark">
						{problem}
					</p>
				)}
				<div className="mt-auto grid grid-cols-[88px_1fr] gap-3">
					<button
						type="button"
						aria-label={t('farmer.back')}
						onClick={() => onClose(null)}
						className="grid min-h-18 place-items-center rounded-3xl bg-white"
					>
						<X size={34} strokeWidth={2.8} aria-hidden="true" />
					</button>
					<button
						type="button"
						disabled={busy || (counts ? count < 1 : !choice)}
						onClick={send}
						className="flex min-h-18 items-center justify-center gap-3 rounded-3xl bg-spinach px-4 text-[22px] font-bold text-white disabled:bg-white disabled:text-soil-soft"
					>
						<Check size={32} strokeWidth={2.8} aria-hidden="true" />
						{t('farmer.farm.send')}
					</button>
				</div>
			</div>
		</main>
	);
}
