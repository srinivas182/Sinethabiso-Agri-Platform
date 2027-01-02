import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Check, Clock, Hand, Phone, X } from 'lucide-react';
import { useState } from 'react';
import { SpeakButton } from '@/field/parts';
import { shortDay } from '@/lib/crops';
import { type Pack, texts } from '@/lib/texts';
import { reasons, type Slip } from '@/lib/weighing';
import { GradeMark } from '@/ui/GradeMark';
import { Picture } from '@/ui/Picture';

type Mine = Slip & {
	called: string;
	photo: string | null;
	code: string;
	went: { kind: string; place: string } | null;
	asked: { open: boolean; answer: string | null } | null;
};

export default function MySlips({ pack, slips }: { pack: Pack; slips: Mine[] }) {
	const t = texts(pack);
	const [number, setNumber] = useState<string | null>(null);
	const [problem, setProblem] = useState('');
	const open = slips.find((one) => one.number === number);
	const much = (one: Mine) =>
		one.unit === 'eggs'
			? t('farmer.slips.eggs', { n: one.net })
			: `${one.net.toLocaleString('en-ZA', { maximumFractionDigits: 2 })} kg`;
	const state = (one: Mine) =>
		one.hold
			? t(`farmer.slips.${one.hold.why}`, { day: shortDay(one.hold.until, pack.language) })
			: t(`farmer.slips.${one.state}`);
	if (open)
		return (
			<main lang={pack.language} className="min-h-dvh bg-spinach-soft font-field">
				<Head title={t('farmer.slips.one')} />
				<div className="mx-auto grid max-w-lg gap-5 p-5">
					<div className="flex items-center gap-2">
						<button
							type="button"
							aria-label={t('farmer.back')}
							onClick={() => setNumber(null)}
							className="grid size-14 flex-none place-items-center rounded-full"
						>
							<ArrowLeft size={34} strokeWidth={2.6} aria-hidden="true" />
						</button>
						<h1 className="flex-1 text-[27px] tracking-normal">{t('farmer.slips.one')}</h1>
					</div>
					<section
						className="grid justify-items-center gap-2 rounded-[34px] bg-white p-6 text-center"
						aria-label={open.called}
					>
						<Picture name={open.picture} size={110} />
						<p className="text-[24px] font-bold leading-tight">{open.called}</p>
						<p className="text-[56px] font-bold leading-none tabular-nums">{much(open)}</p>
						{open.first !== open.net && (
							<p className="text-xl">
								<s>{open.first.toLocaleString('en-ZA')}</s>
							</p>
						)}
						{open.grade && <GradeMark grade={open.grade} size={76} />}
						<p className="text-xl font-bold leading-snug">{state(open)}</p>
						{open.reason && open.reason in reasons && !open.hold && (
							<p className="flex items-center gap-3 rounded-2xl bg-mist px-4 py-2 text-xl font-bold">
								<Picture name={reasons[open.reason]?.picture ?? 'call'} size={44} />
								{t(`farmer.reason.${open.reason}`)}
							</p>
						)}
						{open.went && (
							<p className="flex items-center gap-3 rounded-2xl bg-maize px-4 py-3 text-left text-xl font-bold leading-snug">
								<Picture name="truck" size={48} />
								{t('farmer.slips.went', {
									who: t(`farmer.slips.to.${open.went.kind}`),
									place: open.went.place,
								})}
							</p>
						)}
						{open.photo && (
							<img src={open.photo} alt="" className="h-48 w-full rounded-3xl bg-mist object-cover" />
						)}
						<p className="text-lg">{shortDay(open.day, pack.language)}</p>
						<img src={open.code} alt={open.number} className="mt-2 size-40" />
						<p className="text-lg font-bold tabular-nums">{open.number}</p>
					</section>
					{open.asked ? (
						<div className="rounded-[28px] bg-white p-5 text-xl font-bold leading-snug">
							{open.asked.answer ?? t('farmer.slips.asked')}
						</div>
					) : (
						open.state !== 'cancelled' && (
							<button
								type="button"
								onClick={() =>
									router.post(
										`/my/slips/${open.number}/question`,
										{},
										{ preserveState: true, onError: (errors) => setProblem(errors.slip ?? '') },
									)
								}
								className="flex min-h-18 items-center justify-center gap-3 rounded-3xl bg-beetroot px-4 text-[21px] font-bold text-white"
							>
								<Phone size={28} aria-hidden="true" className="flex-none" />
								{t('farmer.slips.wrong')}
							</button>
						)
					)}
					{problem && (
						<p role="alert" className="rounded-2xl bg-white p-4 text-lg font-bold text-tomato-dark">
							{problem}
						</p>
					)}
				</div>
			</main>
		);
	const signs = { good: Check, waiting: Clock, refused: X, cancelled: X };
	return (
		<main lang={pack.language} className="min-h-dvh bg-white pb-10 font-field">
			<Head title={t('farmer.slips')} />
			<div className="bg-maize px-4 py-5">
				<div className="mx-auto flex max-w-2xl items-center gap-2">
					<Link
						href="/home"
						aria-label={t('farmer.back')}
						className="grid size-14 flex-none place-items-center rounded-full"
					>
						<ArrowLeft size={34} strokeWidth={2.6} aria-hidden="true" />
					</Link>
					<h1 className="flex-1 text-[27px] tracking-normal">{t('farmer.slips')}</h1>
					<SpeakButton pack={pack} say="farmer.slips.say" />
				</div>
			</div>
			<div className="mx-auto grid max-w-2xl gap-3.5 p-5">
				{slips.length === 0 && (
					<div className="grid place-items-center gap-4 rounded-[30px] bg-mist p-8 text-center">
						<Picture name="scale" size={130} />
						<p className="text-2xl font-bold">{t('farmer.slips.none')}</p>
					</div>
				)}
				{slips.map((one) => {
					const Sign = one.hold ? Hand : signs[one.state];
					return (
						<button
							key={one.number}
							type="button"
							onClick={() => setNumber(one.number)}
							className={`flex min-h-30 w-full min-w-0 items-center gap-3 rounded-[30px] p-3.5 text-left min-[400px]:gap-4 ${one.state === 'refused' ? 'bg-tomato-soft' : one.state === 'good' ? 'bg-spinach-soft' : 'bg-mist'}`}
						>
							<span className="grid size-16 flex-none place-items-center rounded-full bg-white">
								<Picture name={one.picture} size={48} />
							</span>
							<span className="min-w-0 flex-1 leading-tight">
								<strong
									className={`block whitespace-nowrap text-[27px] tabular-nums ${one.state === 'cancelled' ? 'line-through' : ''}`}
								>
									{much(one)}
								</strong>
								<span className="flex items-start gap-1.5 text-lg font-bold">
									<Sign size={22} strokeWidth={3} aria-hidden="true" className="mt-0.5 flex-none" />
									{state(one)}
								</span>
								<span className="text-lg">{shortDay(one.day, pack.language)}</span>
							</span>
							{one.grade && <GradeMark grade={one.grade} size={46} />}
						</button>
					);
				})}
			</div>
		</main>
	);
}
