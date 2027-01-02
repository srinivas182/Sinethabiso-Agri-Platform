import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, ChevronRight, Download, Hand, Pencil, UserX } from 'lucide-react';
import { type ReactNode, useState } from 'react';
import { BigButton, SpeakButton } from '@/field/parts';
import { type Ask, longDay, type Paper } from '@/lib/privacy';
import { type Pack, texts } from '@/lib/texts';
import { Picture } from '@/ui/Picture';

interface Props {
	pack: Pack;
	paper: Paper;
	days: number;
	wait: number;
	asks: Ask[];
	goes: string[];
	stays: { what: string; why: string | null; years: number | null }[];
}

const token = () => decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
/** The file is made at this moment, and a line in our list says that it was taken. */
async function takeAlong() {
	const answer = await fetch('/my/data/file', { method: 'POST', headers: { 'X-XSRF-TOKEN': token() } });
	if (!answer.ok) return;
	const address = URL.createObjectURL(await answer.blob());
	const link = Object.assign(document.createElement('a'), { href: address, download: 'my-data.txt' });
	link.click();
	setTimeout(() => URL.revokeObjectURL(address), 10_000);
}

/** Everything we know, in pictures and plain words, and four buttons. */
export default function Mine({ pack, paper, wait, asks, goes, stays }: Props) {
	const t = texts(pack);
	const [open, setOpen] = useState<'correct' | 'stop' | 'erase' | null>(null);
	const [words, setWords] = useState('');
	const [problem, setProblem] = useState('');
	const [part, setPart] = useState<string | null>(paper.parts[0]?.key ?? null);
	const send = (kind: string) =>
		router.post(
			'/my/data',
			{ kind, words },
			{
				preserveScroll: false,
				onSuccess: () => {
					setOpen(null);
					setWords('');
				},
				onError: (errors) => setProblem(errors.words ?? ''),
			},
		);
	const frame = (title: string, back: (() => void) | null, children: ReactNode, say?: string) => (
		<main lang={pack.language} className="min-h-dvh bg-white pb-10 font-field text-soil">
			<Head title={t('farmer.data')} />
			<div className="bg-water px-4 py-5 text-white">
				<div className="mx-auto flex max-w-xl items-center gap-2">
					{back ? (
						<button
							type="button"
							onClick={back}
							aria-label={t('farmer.back')}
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
					<h1 className="min-w-0 flex-1 text-[27px] tracking-normal">{title}</h1>
					{say && <SpeakButton pack={pack} say={say} look="bg-white text-soil" />}
				</div>
			</div>
			<div className="mx-auto grid max-w-xl grid-cols-1 gap-4 p-5">{children}</div>
		</main>
	);

	if (open === 'erase')
		return frame(
			t('farmer.data.sure'),
			() => setOpen(null),
			<>
				<p className="text-[21px] leading-snug">{t('farmer.data.sure-more', { days: wait })}</p>
				<section className="rounded-[28px] bg-tomato-soft p-5">
					<h2 className="mb-2 text-[23px] tracking-normal">{t('farmer.data.goes')}</h2>
					<ul className="grid gap-1.5 text-[19px] leading-snug">
						{goes.map((one) => (
							<li key={one}>{one}</li>
						))}
					</ul>
				</section>
				<section className="rounded-[28px] bg-mist p-5">
					<h2 className="mb-2 text-[23px] tracking-normal">{t('farmer.data.stays')}</h2>
					<ul className="grid gap-2.5 text-[19px] leading-snug">
						{stays.map((one) => (
							<li key={one.what}>
								<strong>{one.what}</strong>
								{one.why && <span className="block">{one.why}</span>}
							</li>
						))}
					</ul>
				</section>
				<BigButton tone="yes" onClick={() => setOpen(null)}>
					{t('farmer.data.no-stay')}
				</BigButton>
				<BigButton tone="no" icon={UserX} onClick={() => send('erase')}>
					{t('farmer.data.yes-forget')}
				</BigButton>
			</>,
		);
	if (open)
		return frame(
			t(open === 'correct' ? 'farmer.data.what-wrong' : 'farmer.data.what-stop'),
			() => setOpen(null),
			<form
				className="grid gap-4"
				onSubmit={(event) => {
					event.preventDefault();
					send(open);
				}}
			>
				<textarea
					aria-label={t(open === 'correct' ? 'farmer.data.what-wrong' : 'farmer.data.what-stop')}
					rows={4}
					maxLength={500}
					value={words}
					onChange={(event) => setWords(event.target.value)}
					className="w-full rounded-3xl border-3 border-soil p-4 text-[22px]"
				/>
				{problem && (
					<p role="alert" className="text-[20px] font-bold text-tomato-dark">
						{problem}
					</p>
				)}
				<button
					type="submit"
					className="min-h-18 rounded-3xl bg-spinach text-[23px] font-bold text-white active:scale-[.98]"
				>
					{t('farmer.data.send')}
				</button>
			</form>,
		);

	return frame(
		t('farmer.data'),
		null,
		<>
			{asks
				.filter((one) => one.state !== 'done' || one.kind !== 'see')
				.slice(0, 3)
				.map((one) => (
					<section
						key={one.id}
						aria-label={one.number}
						className={`rounded-[28px] p-5 ${one.state === 'done' ? 'bg-spinach-soft' : one.state === 'taken' ? 'bg-mist' : 'bg-maize'}`}
					>
						<h2 className="text-[22px] leading-tight tracking-normal">
							{one.state === 'open'
								? t('farmer.data.asked', { day: longDay(one.due, pack.language) })
								: one.state === 'agreed' && one.eraseOn
									? t('farmer.data.will-go', { day: longDay(one.eraseOn, pack.language) })
									: t(`farmer.data.${one.state}`)}
						</h2>
						<p className="mt-1 text-[19px] leading-snug">
							{one.words ?? t(`farmer.data.${one.kind === 'see' ? 'take' : one.kind}`)}
						</p>
						{one.answer && <p className="mt-2 text-[20px] leading-snug font-bold">{one.answer}</p>}
						{(one.state === 'open' || one.state === 'agreed') && (
							<button
								type="button"
								onClick={() => router.post(`/my/data/${one.id}/back`)}
								className="mt-3 min-h-14 w-full rounded-2xl bg-soil px-4 text-[20px] font-bold text-white"
							>
								{one.kind === 'erase' ? t('farmer.data.no-stay') : t('farmer.no')}
							</button>
						)}
					</section>
				))}
			<ul className="grid gap-3">
				{paper.parts.map((one) => (
					<li key={one.key} className="overflow-hidden rounded-[28px] bg-water-soft">
						<button
							type="button"
							aria-expanded={part === one.key}
							onClick={() => setPart(part === one.key ? null : one.key)}
							className="flex min-h-22 w-full items-center gap-4 p-4 text-left text-[22px] leading-tight font-bold"
						>
							<Picture name={one.picture} size={56} />
							<span className="min-w-0 flex-1">{one.name}</span>
							<ChevronRight
								size={30}
								aria-hidden="true"
								className={`flex-none motion-safe:transition-transform ${part === one.key ? 'rotate-90' : ''}`}
							/>
						</button>
						{part === one.key && (
							<ul className="grid gap-2 px-5 pb-5 text-[19px] leading-snug break-words">
								{one.lines.map((line, n) => (
									// biome-ignore lint/suspicious/noArrayIndexKey: two lines can say the same
									<li key={n} className="rounded-2xl bg-white p-3">
										{line.split(/(?<=\.) (?=[A-Z])/).map((part) => (
											<span key={part} className="block">
												{part}
											</span>
										))}
									</li>
								))}
								{one.more && <li className="font-bold">{t('farmer.data.more')}</li>}
							</ul>
						)}
					</li>
				))}
			</ul>
			<button
				type="button"
				onClick={() => void takeAlong()}
				className="flex min-h-18 items-center justify-center gap-3 rounded-3xl bg-water text-[23px] font-bold text-white active:scale-[.98]"
			>
				<Download size={30} aria-hidden="true" />
				{t('farmer.data.take')}
			</button>
			<BigButton tone="maize" icon={Pencil} onClick={() => setOpen('correct')}>
				{t('farmer.data.correct')}
			</BigButton>
			<BigButton tone="ask" icon={Hand} onClick={() => setOpen('stop')}>
				{t('farmer.data.stop')}
			</BigButton>
			<BigButton tone="soil" icon={UserX} onClick={() => setOpen('erase')}>
				{t('farmer.data.erase')}
			</BigButton>
			<Link
				href="/privacy"
				className="grid min-h-14 place-items-center text-[20px] font-bold underline underline-offset-4"
			>
				{t('farmer.data.who')}
			</Link>
		</>,
		'farmer.data.say',
	);
}
