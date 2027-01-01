import { Award, Check, Hand, Play, RotateCcw, WifiOff, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { type Pack, texts } from '@/lib/texts';
import { type Lesson, lessonPack } from '@/lib/training';
import { Picture } from '@/ui/Picture';
import { BigButton, ScreenHead, SpeakButton } from './parts';

export interface Learned {
	right: number;
	of: number;
	passed: boolean;
	certificate: string | null;
}

/** Each step has its own colour, so that somebody who cannot read still sees that it moved on. */
const grounds = ['bg-maize', 'bg-spinach-soft', 'bg-water-soft', 'bg-beetroot-soft', 'bg-maize-soft'];

/** One picture and one sentence on a screen. Then the questions, also with pictures. */
export function LessonPlayer({
	lesson,
	farmer,
	onDone,
	onLeave,
	certificateUrl,
}: {
	lesson: Lesson;
	farmer: Pack;
	/** Counts the answers. Without it (in the office) nothing is saved. */
	onDone?: (answers: number[]) => Promise<Learned | null>;
	onLeave?: () => void;
	certificateUrl?: string;
}) {
	const pack = lessonPack(lesson, farmer.language, farmer);
	const t = texts(pack);
	const own = texts(farmer);
	const [at, setAt] = useState(-1);
	const [film, setFilm] = useState<string | null>(null);
	const [first, setFirst] = useState<number[]>([]);
	const [chosen, setChosen] = useState<number | null>(null);
	const [result, setResult] = useState<Learned | 'sending' | 'lost' | null>(null);
	const ref = useRef<HTMLDivElement>(null);
	const moved = useRef(false);
	const steps = lesson.steps.length;
	const step = lesson.steps[at];
	const question = lesson.questions[at - steps];
	const go = (next: number) => {
		moved.current = true;
		setChosen(null);
		setAt(next);
	};
	// The keyboard and the screen reader follow to the new screen.
	// biome-ignore lint/correctness/useExhaustiveDependencies: it must run when the screen changes
	useEffect(() => {
		if (moved.current) ref.current?.focus({ preventScroll: true });
	}, [at, result]);

	const count = (answers: number[]): Learned => {
		const right = lesson.questions.filter((one, n) => answers[n] === one.right).length;
		const of = lesson.questions.length;
		return { right, of, passed: right * 3 >= of * 2, certificate: null };
	};
	const finish = async () => {
		go(steps + lesson.questions.length);
		setResult('sending');
		if (!onDone) return setResult(count(first));
		setResult((await onDone(first).catch(() => null)) ?? 'lost');
	};
	const choose = (n: number) => {
		if (!question) return;
		const place = at - steps;
		// The first answer counts. After that everybody finds the right one, because this is for learning.
		if (first[place] === undefined) setFirst([...first.slice(0, place), n]);
		setChosen(n);
	};
	const again = () => {
		setFirst([]);
		setResult(null);
		go(0);
	};
	const films = [
		['film', Play, lesson.files.find((one) => one.kind === 'video' && one.language === pack.language)],
		['sign', Hand, lesson.files.find((one) => one.kind === 'sign')],
	] as const;

	return (
		<div
			ref={ref}
			tabIndex={-1}
			lang={pack.language}
			className={`flex h-full min-h-0 flex-1 flex-col pt-4 pb-5 font-field text-soil outline-none motion-safe:transition-colors ${step ? grounds[at % grounds.length] : 'bg-white'}`}
		>
			{at === -1 && (
				<>
					{onLeave ? (
						<ScreenHead pack={pack} title={t('title')} say="title" onBack={onLeave} />
					) : (
						<div className="flex items-center gap-3 px-5">
							<h3 className="flex-1 text-[25px] font-bold leading-tight tracking-normal">{t('title')}</h3>
							<SpeakButton pack={pack} say="title" />
						</div>
					)}
					{film ? (
						// biome-ignore lint/a11y/useMediaCaption: the words of the lesson are the next screens, and one of the two films is in sign language
						<video
							src={film}
							controls
							autoPlay
							playsInline
							className="mx-5 my-4 min-h-0 flex-1 rounded-[28px] bg-soil"
						/>
					) : (
						<div className="furrows mx-5 my-4 grid min-h-52 flex-1 place-items-center rounded-[34px] bg-maize">
							<div className="grid size-48 place-items-center rounded-full bg-white">
								<Picture name={lesson.picture} size={128} />
							</div>
						</div>
					)}
					<div className="grid gap-3 px-5">
						{films.some(([, , file]) => file) && (
							<div className="grid auto-cols-fr grid-flow-col gap-3">
								{films.map(
									([name, Icon, file]) =>
										file && (
											<button
												key={name}
												type="button"
												aria-pressed={film === file.url}
												onClick={() => setFilm(film === file.url ? null : file.url)}
												className={`flex min-h-16 items-center justify-center gap-2.5 rounded-3xl px-3 text-lg font-bold leading-tight ${name === 'sign' ? 'bg-water text-white' : 'bg-beetroot text-white'}`}
											>
												<Icon size={27} strokeWidth={2.6} aria-hidden="true" className="flex-none" />
												{own(`farmer.lesson.${name}`)}
											</button>
										),
								)}
							</div>
						)}
						<BigButton tone="yes" onClick={() => go(0)}>
							{own('farmer.lesson.start')}
						</BigButton>
					</div>
				</>
			)}

			{(step || question) && (
				<>
					<div
						role="img"
						aria-label={`${at + 1} / ${steps + lesson.questions.length}`}
						className="flex gap-1.5 px-5 pb-2"
					>
						{[...lesson.steps, ...lesson.questions].map((one, n) => (
							<span
								key={one.id}
								className={`h-2.5 flex-1 rounded-full ${n <= at ? 'bg-soil' : 'bg-soil/20'}`}
							/>
						))}
					</div>
					<ScreenHead
						pack={pack}
						title={question ? own('farmer.quiz.title') : t('title')}
						say={(step ?? question)?.id ?? ''}
						onBack={() => go(at - 1)}
					/>
				</>
			)}
			{step && (
				<>
					<div
						key={step.id}
						className="flex min-h-0 flex-1 flex-col items-center justify-center gap-6 px-6 text-center"
					>
						<div className="grid aspect-square w-full max-w-60 place-items-center rounded-full bg-white motion-safe:animate-[arrive_.35s_ease-out]">
							<Picture name={step.picture} size={158} />
						</div>
						<p className="text-[26px] font-bold leading-snug">{t(step.id)}</p>
					</div>
					<div className="px-5 pt-4">
						<BigButton tone="yes" onClick={() => go(at + 1)}>
							{own('farmer.signin.next')}
						</BigButton>
					</div>
				</>
			)}
			{question && (
				<>
					<p className="px-6 pt-2 text-center text-[26px] font-bold leading-snug">{t(question.id)}</p>
					<div
						className={`grid min-h-0 flex-1 content-center gap-3 px-5 py-4 ${question.options.length === 3 ? 'grid-cols-1' : 'grid-cols-2'}`}
					>
						{question.options.map((option, n) => {
							const right = chosen !== null && n === question.right && chosen === n;
							const wrong = chosen === n && n !== question.right;
							const Sign = right ? Check : X;
							return (
								<button
									// biome-ignore lint/suspicious/noArrayIndexKey: the place of an answer is its name
									key={n}
									type="button"
									aria-pressed={chosen === n}
									onClick={() => choose(n)}
									className={`relative flex items-center justify-center gap-4 rounded-[28px] border-4 p-4 text-xl font-bold leading-tight ${question.options.length === 3 ? 'min-h-24 justify-start text-left' : 'min-h-48 flex-col text-center'} ${right ? 'border-spinach bg-spinach-soft' : wrong ? 'border-tomato bg-tomato-soft motion-safe:animate-[shake_.3s]' : 'border-line bg-white'}`}
								>
									<Picture name={option.picture} size={question.options.length === 3 ? 66 : 96} />
									{t(`${question.id}.${n}`)}
									{(right || wrong) && (
										<span
											className={`absolute top-2.5 right-2.5 grid size-10 place-items-center rounded-full text-white ${right ? 'bg-spinach' : 'bg-tomato'}`}
										>
											<Sign size={25} strokeWidth={3.4} aria-hidden="true" />
										</span>
									)}
								</button>
							);
						})}
					</div>
					<p
						aria-live="polite"
						className={`min-h-9 px-5 pb-2 text-center text-xl font-bold ${chosen === question.right ? 'text-spinach-dark' : 'text-tomato-dark'}`}
					>
						{chosen !== null && own(chosen === question.right ? 'farmer.quiz.right' : 'farmer.quiz.wrong')}
					</p>
					<div className={`px-5 ${chosen === question.right ? '' : 'invisible'}`}>
						<BigButton
							tone="yes"
							onClick={() => (at + 1 === steps + lesson.questions.length ? void finish() : go(at + 1))}
						>
							{own('farmer.signin.next')}
						</BigButton>
					</div>
				</>
			)}

			{result === 'sending' && (
				<p aria-busy="true" className="m-auto text-2xl font-bold">
					{own('farmer.signin.busy')}
				</p>
			)}
			{result === 'lost' && (
				<div className="flex flex-1 flex-col items-center justify-center gap-6 px-6 text-center">
					<WifiOff size={90} aria-hidden="true" />
					<p className="text-2xl font-bold">{own('farmer.quiz.saved')}</p>
					<BigButton tone="yes" icon={RotateCcw} onClick={() => void finish()}>
						{own('farmer.signin.next')}
					</BigButton>
				</div>
			)}
			{result !== null && typeof result === 'object' && (
				<div className="flex min-h-0 flex-1 flex-col gap-3 px-5">
					<div
						className={`flex flex-1 flex-col items-center justify-center gap-4 rounded-[34px] p-6 text-center ${result.passed ? 'furrows bg-maize' : 'bg-water-soft'}`}
					>
						<span className="grid size-48 place-items-center rounded-full bg-white">
							<Picture name={result.passed ? 'star' : lesson.picture} size={138} />
						</span>
						<p className="text-[29px] font-bold leading-tight">
							{own(result.passed ? 'farmer.quiz.done' : 'farmer.quiz.almost')}
						</p>
						<p className="text-2xl">{own('farmer.quiz.score', { right: result.right, of: result.of })}</p>
					</div>
					{result.passed && certificateUrl && (
						<a
							href={certificateUrl}
							className="flex min-h-18 items-center justify-center gap-3 rounded-3xl bg-beetroot px-4 text-[22px] font-bold text-white"
						>
							<Award size={32} aria-hidden="true" />
							{own('farmer.certificate')}
						</a>
					)}
					{result.passed && onLeave ? (
						<BigButton tone="yes" icon={Check} onClick={onLeave}>
							{own('farmer.ok')}
						</BigButton>
					) : (
						<BigButton tone="yes" icon={RotateCcw} onClick={again}>
							{own('farmer.quiz.again')}
						</BigButton>
					)}
				</div>
			)}
		</div>
	);
}
