import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Check, Send } from 'lucide-react';
import { useState } from 'react';
import type { PictureName } from '@/art/art';
import { BigButton, SpeakButton } from '@/field/parts';
import { type Pack, texts } from '@/lib/texts';
import { Picture } from '@/ui/Picture';

interface Props {
	farmer: boolean;
	done: boolean;
	pack: Pack;
	troubles: Record<string, { name: string; picture: PictureName }>;
}
const faces = [
	['easy', 'glad', 'bg-spinach-soft'],
	['so', 'unsure', 'bg-maize-soft'],
	['hard', 'sad', 'bg-tomato-soft'],
] as const;

/** One question with three faces. Only when it was not easy comes a second one. */
export default function Week({ farmer, done, pack, troubles }: Props) {
	const t = texts(pack);
	const [easy, setEasy] = useState<string | null>(null);
	const [wrong, setWrong] = useState<string[]>([]);
	const [words, setWords] = useState('');
	const [again, setAgain] = useState(false);
	const [busy, setBusy] = useState(false);
	const send = (how: string) =>
		router.post(
			'/my/week',
			{ easy: how, wrong, words: words || null },
			{ onStart: () => setBusy(true), onFinish: () => setBusy(false), onSuccess: () => setAgain(false) },
		);
	const step = done && !again ? 'thanks' : easy === null ? 'face' : 'what';
	const say = { thanks: 'farmer.week.thanks', face: 'farmer.week.say', what: 'farmer.week.what.say' }[step];
	return (
		<main lang={pack.language} className="flex min-h-dvh flex-col bg-white pb-8 font-field text-soil">
			<Head title={t('farmer.week')} />
			<header className="bg-maize px-4 py-5">
				<div className="mx-auto flex max-w-xl items-center gap-2">
					{step === 'what' ? (
						<button
							type="button"
							aria-label={t('farmer.back')}
							onClick={() => setEasy(null)}
							className="grid size-14 flex-none place-items-center rounded-full"
						>
							<ArrowLeft size={34} strokeWidth={2.6} aria-hidden="true" />
						</button>
					) : (
						<Link
							href="/home"
							aria-label={t('farmer.back')}
							className="grid size-14 flex-none place-items-center rounded-full"
						>
							<ArrowLeft size={34} strokeWidth={2.6} aria-hidden="true" />
						</Link>
					)}
					<h1 className="min-w-0 flex-1 text-[27px] leading-tight tracking-normal">
						{t(step === 'what' ? 'farmer.week.what' : 'farmer.week')}
					</h1>
					<SpeakButton pack={pack} say={say} />
				</div>
			</header>
			<div className="mx-auto flex w-full max-w-xl flex-1 flex-col p-5">
				{step === 'thanks' && (
					<div className="flex flex-1 flex-col items-center justify-center gap-6 text-center" role="status">
						<Picture name="glad" size={170} />
						<p className="text-[27px] font-bold leading-snug">{t('farmer.week.thanks')}</p>
						<Link
							href="/home"
							className="flex min-h-18 w-full items-center justify-center rounded-3xl bg-spinach text-[22px] font-bold text-white"
						>
							{t('farmer.back')}
						</Link>
					</div>
				)}
				{step === 'face' && (
					<div className="grid flex-1 gap-4">
						{faces.map(([key, picture, look]) => (
							<button
								key={key}
								type="button"
								disabled={busy}
								onClick={() => (key === 'easy' ? send('easy') : setEasy(key))}
								className={`flex min-h-32 items-center gap-6 rounded-[32px] px-6 text-left text-[28px] font-bold leading-tight active:scale-[.98] ${look}`}
							>
								<Picture name={picture} size={100} />
								{t(`farmer.week.${key}`)}
							</button>
						))}
						<p className="text-center text-lg">{t('farmer.week.nobody')}</p>
					</div>
				)}
				{step === 'what' && (
					<>
						<div className="grid flex-1 grid-cols-2 gap-3">
							{Object.entries(troubles).map(([key, one]) => {
								const on = wrong.includes(key);
								return (
									<button
										key={key}
										type="button"
										aria-pressed={on}
										onClick={() => setWrong(on ? wrong.filter((other) => other !== key) : [...wrong, key])}
										className={`relative flex min-h-36 flex-col items-center justify-center gap-2 rounded-[28px] border-5 px-1 py-3 text-[20px] font-bold leading-tight ${on ? 'border-soil bg-maize' : 'border-transparent bg-mist'}`}
									>
										<Picture name={one.picture} size={76} />
										{t(`farmer.week.${key}`)}
										{on && (
											<span className="absolute top-2 right-2 grid size-9 place-items-center rounded-full bg-soil text-white">
												<Check size={24} strokeWidth={3.2} aria-hidden="true" />
											</span>
										)}
									</button>
								);
							})}
						</div>
						{!farmer && (
							<label className="mt-5 grid gap-1.5 text-lg font-semibold">
								In your words, if you like
								<textarea
									value={words}
									maxLength={300}
									rows={3}
									onChange={(event) => setWords(event.target.value)}
									className="rounded-2xl border-2 border-soil-soft p-3 text-lg font-normal"
								/>
								<span className="font-normal">Your manager reads it, without your name.</span>
							</label>
						)}
						<div className="mt-5">
							<BigButton tone="yes" icon={Send} onClick={() => !busy && send(easy ?? 'so')}>
								{t('farmer.week.send')}
							</BigButton>
						</div>
					</>
				)}
			</div>
		</main>
	);
}
