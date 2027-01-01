import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Camera, Check, Hand, Minus, Plus, TriangleAlert, X } from 'lucide-react';
import { useState } from 'react';
import type { PictureName } from '@/art/art';
import { BigButton, SpeakButton } from '@/field/parts';
import { type Planting, problems, shortDay, stage } from '@/lib/crops';
import { type Pack, texts } from '@/lib/texts';
import { GrowRing } from '@/ui/GrowRing';
import { Picture } from '@/ui/Picture';

type Mine = Planting & { picture: PictureName; name: string; tree: boolean };
type Open = { what: 'pick' | 'help'; one: Mine } | null;

export default function Farm({
	pack,
	plantings,
	kinds,
	today,
}: {
	pack: Pack;
	plantings: Mine[];
	kinds: string[];
	today: string;
}) {
	const t = texts(pack);
	const [open, setOpen] = useState<Open>(null);
	const [done, setDone] = useState<string | null>(null);
	const say = (one: Mine) => {
		const { left, now, over } = stage(one, today);
		if (one.safe) return t('farmer.farm.wait', { day: shortDay(one.safe, pack.language) });
		if (now) return t('farmer.farm.ready');
		if (over) return t('farmer.farm.over');
		if (left === null) return '';
		return left > 13
			? t('farmer.farm.weeks', { n: Math.round(left / 7) })
			: t('farmer.farm.days', { n: left });
	};
	if (open)
		return (
			<Tell
				key={open.one.id}
				pack={pack}
				open={open}
				kinds={kinds}
				onClose={(said) => {
					setDone(said);
					setOpen(null);
				}}
			/>
		);
	return (
		<main lang={pack.language} className="min-h-dvh bg-white pb-10 font-field">
			<Head title={t('farmer.farm')} />
			<div className="bg-spinach px-4 py-5 text-white">
				<div className="mx-auto flex max-w-2xl items-center gap-2">
					<Link
						href="/home"
						aria-label={t('farmer.back')}
						className="grid size-14 flex-none place-items-center rounded-full"
					>
						<ArrowLeft size={34} strokeWidth={2.6} aria-hidden="true" />
					</Link>
					<h1 className="flex-1 text-[27px] tracking-normal">{t('farmer.farm')}</h1>
					<SpeakButton pack={pack} say="farmer.farm.say" look="bg-white text-soil" />
				</div>
			</div>
			<div className="mx-auto grid max-w-2xl gap-5 p-5">
				{done && (
					<p
						role="status"
						className="flex items-center gap-4 rounded-[28px] bg-spinach-soft p-5 text-xl font-bold"
					>
						<Check size={38} strokeWidth={3.2} aria-hidden="true" className="flex-none text-spinach" />
						{t(done)}
					</p>
				)}
				{plantings.length === 0 && (
					<div className="grid place-items-center gap-4 rounded-[30px] bg-mist p-8 text-center">
						<Picture name="seed" size={130} />
						<p className="text-2xl font-bold">{t('farmer.farm.none')}</p>
					</div>
				)}
				{plantings.map((one) => {
					const { part, now } = stage(one, today);
					const answer = one.problems.find((row) => row.answer);
					return (
						<section
							key={one.id}
							aria-label={one.name}
							className={`rounded-[34px] p-5 ${one.safe ? 'bg-tomato-soft' : now ? 'bg-spinach-soft' : 'bg-maize-soft'}`}
						>
							<div className="flex items-center gap-4">
								<GrowRing
									picture={one.picture}
									part={part}
									look={one.safe ? 'wait' : now ? 'ready' : 'grows'}
									size={118}
								/>
								<div className="min-w-0 flex-1">
									<h2 className="text-[26px] leading-tight tracking-normal">{one.name}</h2>
									<p className="flex items-start gap-1.5 text-xl font-bold leading-snug">
										{one.safe && (
											<Hand size={25} aria-hidden="true" className="mt-0.5 flex-none text-tomato" />
										)}
										{say(one)}
									</p>
									{one.kg > 0 && <p className="text-lg">{one.kg} kg</p>}
								</div>
								{one.safe && <SpeakButton pack={pack} say="farmer.farm.wait.say" />}
							</div>
							{answer && (
								<div className="mt-4 rounded-3xl bg-white p-4">
									<p className="text-lg">{t('farmer.farm.answer')}</p>
									<p className="text-xl font-bold leading-snug">{answer.answer}</p>
								</div>
							)}
							<div className="mt-4 grid gap-3 min-[420px]:grid-cols-2">
								<BigButton tone="yes" onClick={() => setOpen({ what: 'pick', one })}>
									{t('farmer.farm.picked')}
								</BigButton>
								<BigButton tone="ask" onClick={() => setOpen({ what: 'help', one })}>
									{t('farmer.farm.help')}
								</BigButton>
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
	open: { what, one },
	kinds,
	onClose,
}: {
	pack: Pack;
	open: { what: 'pick' | 'help'; one: Mine };
	kinds: string[];
	onClose: (said: string | null) => void;
}) {
	const t = texts(pack);
	const [kg, setKg] = useState(one.tree ? 10 : 5);
	const [kind, setKind] = useState<string | null>(null);
	const [photo, setPhoto] = useState<File | null>(null);
	const [problem, setProblem] = useState('');
	const [busy, setBusy] = useState(false);
	const pick = what === 'pick';
	const title = pick ? 'farmer.farm.how-much' : 'farmer.farm.what';
	const send = () => {
		setBusy(true);
		router.post(
			`/my/farm/${one.id}/${pick ? 'harvest' : 'problem'}`,
			pick ? { kg } : { kind, ...(photo ? { photo } : {}) },
			{
				forceFormData: !pick,
				preserveState: true,
				onSuccess: () => onClose(pick ? 'farmer.farm.thanks' : 'farmer.farm.sent'),
				onError: (errors) => setProblem(Object.values(errors)[0] ?? ''),
				onFinish: () => setBusy(false),
			},
		);
	};
	return (
		<main
			lang={pack.language}
			className={`flex min-h-dvh flex-col font-field ${pick ? 'bg-spinach-soft' : 'bg-beetroot-soft'}`}
		>
			<Head title={t(title)} />
			<div className="mx-auto flex w-full max-w-lg flex-1 flex-col gap-5 p-5">
				<div className="flex items-center gap-3">
					<span className="grid size-16 flex-none place-items-center rounded-full bg-white">
						<Picture name={one.picture} size={44} />
					</span>
					<h1 className="flex-1 text-[27px] tracking-normal">{t(title)}</h1>
					<SpeakButton pack={pack} say={title} />
				</div>
				{pick ? (
					<>
						{one.safe && (
							<p className="flex gap-3 rounded-3xl bg-tomato p-5 text-xl font-bold text-white">
								<TriangleAlert size={32} aria-hidden="true" className="flex-none" />
								{t('farmer.farm.wait', { day: shortDay(one.safe, pack.language) })}.{' '}
								{t('farmer.farm.wait.say')}
							</p>
						)}
						<div className="flex flex-1 items-center justify-center gap-4">
							<button
								type="button"
								aria-label="−"
								onClick={() => setKg(Math.max(1, kg - (kg > 20 ? 5 : 1)))}
								className="grid size-20 place-items-center rounded-full bg-white"
							>
								<Minus size={42} strokeWidth={3} aria-hidden="true" />
							</button>
							<output className="min-w-28 text-center text-[76px] font-bold leading-none tabular-nums">
								{kg}
							</output>
							<button
								type="button"
								aria-label="+"
								onClick={() => setKg(kg + (kg >= 20 ? 5 : 1))}
								className="grid size-20 place-items-center rounded-full bg-white"
							>
								<Plus size={42} strokeWidth={3} aria-hidden="true" />
							</button>
						</div>
					</>
				) : (
					<>
						<div className="grid grid-cols-2 gap-3">
							{kinds.map((key) => (
								<button
									key={key}
									type="button"
									aria-pressed={kind === key}
									onClick={() => setKind(key)}
									className={`flex min-h-34 flex-col items-center justify-center gap-1.5 rounded-[28px] border-4 bg-white p-3 text-lg font-bold leading-tight ${kind === key ? 'border-beetroot' : 'border-white'}`}
								>
									<Picture name={problems[key]?.picture ?? 'call'} size={72} />
									{t(`farmer.see.${key}`)}
								</button>
							))}
						</div>
						<label className="flex min-h-18 cursor-pointer items-center justify-center gap-3 rounded-3xl bg-soil px-4 text-center text-xl font-bold text-white has-focus-visible:outline-3 has-focus-visible:outline-water">
							{photo ? (
								<Check size={30} strokeWidth={3} aria-hidden="true" className="text-maize" />
							) : (
								<Camera size={30} aria-hidden="true" />
							)}
							{t('farmer.farm.photo')}
							<input
								type="file"
								accept="image/*"
								capture="environment"
								className="sr-only"
								onChange={(event) => setPhoto(event.target.files?.[0] ?? null)}
							/>
						</label>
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
						disabled={busy || (!pick && !kind)}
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
