import { Head, Link } from '@inertiajs/react';
import {
	ArrowLeft,
	ChevronRight,
	Keyboard,
	Mic as MicSign,
	Phone as PhoneSign,
	Send,
	Square,
	ThumbsDown,
	ThumbsUp,
	TriangleAlert,
	Volume2,
} from 'lucide-react';
import { type ReactNode, useState } from 'react';
import type { PictureName } from '@/art/art';
import { Mic } from '@/field/Mic';
import { BigButton, SpeakButton } from '@/field/parts';
import { useAsk } from '@/lib/ask';
import { useEars } from '@/lib/hear';
import { type Asked, has, plain } from '@/lib/helper';
import { type Pack, texts } from '@/lib/texts';
import { useReader } from '@/lib/voice';
import { Picture } from '@/ui/Picture';

interface Props {
	pack: Pack;
	questions: Asked[];
	officer: { name: string; phone: string | null } | null;
	/** Words of danger, so that "Call 112" is there at once and without network. */
	danger: string[];
}
const inDanger: Asked = {
	id: 'danger',
	words: '',
	at: '',
	kind: 'danger',
	state: 'asked',
	sentences: [],
	lines: [],
	href: null,
	topic: null,
	number: null,
	reply: null,
	helped: null,
};
const examples: [PictureName, string][] = [
	['can', 'farmer.ask.example-water'],
	['egg', 'farmer.ask.example-eggs'],
	['money', 'farmer.ask.example-money'],
];

/** One big button. A farmer speaks, and hears a sentence that an expert checked. */
export default function Mine({ pack, questions, officer, danger: alarms }: Props) {
	const t = texts(pack);
	const reader = useReader(pack.language);
	/** All that is read aloud, in the order of the screen. */
	const aloud = (one: Asked) => [
		...(one.reply
			? [{ id: 'reply', text: one.reply.text }]
			: head(one).map((text, n) => ({ id: `h${n}`, text }))),
		...one.lines.map((line, n) => ({ id: `l${n}`, text: t(line.key, line.blanks) })),
		...(one.reply ? [] : one.sentences),
	];
	const head = (one: Asked): string[] => {
		if (one.kind === 'danger') return [t('farmer.ask.danger'), t('farmer.ask.danger-more')];
		if (one.kind === 'again') return [t('farmer.ask.not-heard')];
		if (one.helped === false) return [t('farmer.ask.goes-on')];
		if (one.state === 'nothing') return [t('farmer.ask.full')];
		if (one.kind === 'person') return [t('farmer.ask.person')];
		if (one.kind === 'unknown') return [t('farmer.ask.unknown')];
		if (one.kind === 'own' && one.lines.length === 0) return [t('farmer.ask.nothing')];
		return [];
	};
	const asking = useAsk('/my/ask', (one, voice) => {
		// Who spoke wants to hear. Who wrote can press the button.
		if (voice) reader.read(aloud(one));
	});
	const [words, setWords] = useState('');
	const [write, setWrite] = useState(false);
	const [permit, setPermit] = useState(false);
	const ears = useEars(pack.language, (heard, final) => {
		setWords(heard);
		if (final) void asking.ask(heard, true);
	});
	const again = () => {
		reader.stop();
		ears.forget();
		asking.clear();
		setWords('');
		setWrite(false);
	};
	const press = () => {
		reader.stop();
		if (ears.state === 'listening') return ears.stop();
		if (!ears.yes) return setPermit(true);
		ears.start();
	};
	const alarm = !asking.one && (asking.busy || asking.problem) && has(plain(words), alarms);
	const one: Asked | null = alarm ? { ...inDanger, words } : asking.one;
	const listening = ears.state === 'listening';
	const writing = write || !ears.can || ears.state === 'not-allowed';

	const top = (title: string, back: (() => void) | null, say?: string) => (
		<div className="flex min-h-16 items-center gap-1">
			{back ? (
				<button
					type="button"
					onClick={back}
					aria-label={t('farmer.back')}
					className="-ml-3 grid size-14 flex-none place-items-center rounded-full"
				>
					<ArrowLeft size={34} strokeWidth={2.6} aria-hidden="true" />
				</button>
			) : (
				<Link
					href="/home"
					aria-label={t('farmer.back')}
					className="-ml-3 grid size-14 flex-none place-items-center rounded-full"
				>
					<ArrowLeft size={34} strokeWidth={2.6} aria-hidden="true" />
				</Link>
			)}
			<h1 className="flex-1 text-[28px] tracking-normal">{title}</h1>
			{say && <SpeakButton pack={pack} say={say} />}
		</div>
	);
	const page = (look: string, children: ReactNode) => (
		<main
			lang={pack.language}
			className={`min-h-dvh overflow-x-clip px-5 py-4 pb-10 font-field text-soil ${look}`}
		>
			<Head title={t('farmer.ask')} />
			<div className="mx-auto max-w-xl">{children}</div>
		</main>
	);

	if (permit)
		return page(
			'bg-maize',
			<>
				{top(t('farmer.ask.may-listen'), () => setPermit(false))}
				<div className="mt-4 grid justify-items-center gap-5 rounded-[32px] bg-white p-6 text-center">
					<span className="grid size-28 place-items-center rounded-full bg-beetroot text-white">
						<MicSign size={60} aria-hidden="true" />
					</span>
					<p className="text-[21px] leading-snug">{t('farmer.ask.may-listen-more')}</p>
					<SpeakButton pack={pack} say="farmer.ask.may-listen-more" />
				</div>
				<div className="mt-5 grid gap-3.5">
					<BigButton
						tone="yes"
						onClick={() => {
							ears.allow();
							setPermit(false);
							ears.start();
						}}
					>
						{t('farmer.yes')}
					</BigButton>
					<BigButton
						tone="soil"
						onClick={() => {
							setPermit(false);
							setWrite(true);
						}}
					>
						{t('farmer.no')}
					</BigButton>
				</div>
			</>,
		);

	if (one) {
		const danger = one.kind === 'danger';
		const all = aloud(one);
		const heads = one.reply ? [] : head(one);
		const from = one.sentences[0];
		const waits = one.state === 'asked' || one.state === 'nothing';
		return page(
			danger ? 'bg-tomato text-white' : 'bg-maize',
			<>
				{top(t('farmer.ask'), again)}
				<p className="mt-1 mb-4 rounded-[24px] rounded-br-md bg-soil px-5 py-3.5 text-[21px] leading-snug text-white">
					{one.words}
				</p>
				<section aria-live="polite" aria-label={t('farmer.ask.mine')} className="grid gap-3.5">
					{danger && (
						<div className="grid justify-items-center gap-4 rounded-[32px] bg-white p-6 text-center text-soil">
							<TriangleAlert size={92} className="text-tomato" aria-hidden="true" />
							<h2 className="text-[34px] tracking-normal">{heads[0]}</h2>
							<a
								href="tel:112"
								className="flex min-h-20 w-full items-center justify-center gap-3 rounded-3xl bg-tomato text-[28px] font-bold text-white"
							>
								<PhoneSign size={36} aria-hidden="true" />
								{t('farmer.ask.call-112')}
							</a>
							{one.id !== inDanger.id && <p className="text-[21px] leading-snug">{heads[1]}</p>}
						</div>
					)}
					{one.reply && (
						<div className="rounded-[32px] bg-white p-6">
							<h2 className="text-xl tracking-normal">{t('farmer.ask.replied', { name: one.reply.by })}</h2>
							<p className="mt-2 text-[24px] leading-snug font-bold">{one.reply.text}</p>
						</div>
					)}
					{!danger && heads.length > 0 && (
						<div className="flex items-center gap-4 rounded-[32px] bg-white p-5">
							<Picture name={waits ? 'boots' : one.kind === 'own' ? 'tray' : 'unsure'} size={84} />
							<p className="flex-1 text-[23px] leading-snug font-bold">{heads[0]}</p>
						</div>
					)}
					{!one.reply && one.kind === 'person' && one.sentences.length > 0 && (
						<h2 className="mt-1 text-[22px] tracking-normal">{t('farmer.ask.until')}</h2>
					)}
					{one.lines.map((line, n) => (
						<div
							key={line.key + line.blanks.name}
							className={`flex items-center gap-4 rounded-[32px] bg-white p-5 ${reader.reading === `l${n}` ? 'outline-5 outline-beetroot' : ''}`}
						>
							<Picture name={line.picture as PictureName} size={84} />
							<p className="flex-1 text-[23px] leading-snug font-bold">{t(line.key, line.blanks)}</p>
						</div>
					))}
					{!one.reply &&
						one.sentences.map((sentence) => (
							<div
								key={sentence.id}
								className={`flex items-center gap-4 rounded-[32px] bg-white p-5 ${reader.reading === sentence.id ? 'outline-5 outline-beetroot' : ''}`}
							>
								<Picture name={sentence.picture as PictureName} size={84} />
								<p className="flex-1 text-[23px] leading-snug font-bold">{sentence.text}</p>
							</div>
						))}
					{reader.can(all) && (
						<BigButton
							tone="soil"
							icon={reader.reading ? Square : Volume2}
							onClick={() => (reader.reading ? reader.stop() : reader.read(all))}
						>
							{t(reader.reading ? 'farmer.stop' : 'farmer.listen')}
						</BigButton>
					)}
					{from && !one.reply && (
						<Source t={t} href={from.href}>
							<strong className="block">
								{from.kind === 'advice'
									? t('farmer.ask.from-advice')
									: t(`farmer.ask.from-${from.kind}`, { name: from.from })}
							</strong>
							{from.by && t('farmer.ask.checked', { name: from.by })}
						</Source>
					)}
					{one.kind === 'own' && one.href && one.href !== '/my/ask' && (
						<Source t={t} href={one.href}>
							<strong>{t('farmer.ask.look')}</strong>
						</Source>
					)}
					{(waits || one.topic === 'officer') && officer?.phone && (
						<a
							href={`tel:${officer.phone}`}
							className={`flex min-h-18 items-center justify-center gap-3 rounded-3xl text-[22px] font-bold ${danger ? 'bg-white text-soil' : 'bg-spinach text-white'}`}
						>
							<PhoneSign size={30} aria-hidden="true" />
							{t('farmer.ask.call', { name: officer.name })}
						</a>
					)}
					{one.helped === null && (one.reply || (one.state === 'done' && one.sentences.length > 0)) && (
						<div className="mt-1">
							<h2 className="mb-2.5 text-center text-[22px] tracking-normal">{t('farmer.ask.helped')}</h2>
							<div className="grid grid-cols-2 gap-3.5">
								<BigButton tone="yes" icon={ThumbsUp} onClick={() => void asking.helped(true)}>
									{t('farmer.yes')}
								</BigButton>
								<BigButton tone="no" icon={ThumbsDown} onClick={() => void asking.helped(false)}>
									{t('farmer.no')}
								</BigButton>
							</div>
						</div>
					)}
					{one.helped === true && (
						<p className="flex items-center justify-center gap-2 text-[22px] font-bold">
							<Picture name="glad" size={44} />
							{t('farmer.ask.thanks')}
						</p>
					)}
					<BigButton tone={danger ? 'soil' : 'ask'} icon={MicSign} onClick={again}>
						{t('farmer.ask.another')}
					</BigButton>
				</section>
			</>,
		);
	}

	const problem =
		asking.problem === 'enough'
			? 'farmer.ask.enough'
			: asking.problem === 'offline'
				? 'farmer.ask.offline'
				: ears.state === 'not-heard' || asking.problem
					? 'farmer.ask.not-heard'
					: ears.state === 'no-ears' || ears.state === 'not-allowed' || (!ears.can && !write)
						? 'farmer.ask.no-ears'
						: null;
	return page(
		'bg-maize',
		<>
			{top(t('farmer.ask'), write && ears.can ? () => setWrite(false) : null, 'farmer.ask.say')}
			{asking.busy ? (
				<div role="status" className="mt-8 grid justify-items-center gap-5 text-center">
					<Picture name="lens" size={150} />
					<p className="text-[25px] font-bold">{t('farmer.ask.thinking')}</p>
					<p className="text-[22px]">{words}</p>
				</div>
			) : (
				<>
					{writing ? (
						<form
							className="mt-3 grid gap-3.5"
							onSubmit={(event) => {
								event.preventDefault();
								if (words.trim()) void asking.ask(words.trim());
							}}
						>
							<label className="grid gap-2 text-[23px] font-bold">
								{t('farmer.ask.write')}
								<textarea
									rows={3}
									maxLength={300}
									value={words}
									onChange={(event) => setWords(event.target.value)}
									className="w-full rounded-3xl border-3 border-soil bg-white p-4 text-[22px] font-normal"
								/>
							</label>
							<button
								type="submit"
								className="flex min-h-18 items-center justify-center gap-3 rounded-3xl bg-beetroot text-[24px] font-bold text-white"
							>
								<Send size={30} aria-hidden="true" />
								{t('farmer.ask.send')}
							</button>
						</form>
					) : (
						<div className="mt-7 grid justify-items-center gap-6">
							<Mic
								on={listening}
								label={t(listening ? 'farmer.stop' : 'farmer.speak')}
								onPress={press}
								size={196}
							/>
							<p aria-live="polite" className="min-h-10 text-center text-[27px] leading-tight font-bold">
								{listening ? words || t('farmer.ask.speak-now') : t('farmer.speak')}
							</p>
							{!listening && (
								<button
									type="button"
									onClick={() => setWrite(true)}
									className="flex min-h-14 items-center gap-3 rounded-2xl bg-white px-6 py-2.5 text-[21px] font-bold"
								>
									<Keyboard size={28} aria-hidden="true" />
									{t('farmer.ask.write')}
								</button>
							)}
						</div>
					)}
					{problem && (
						<p
							role="alert"
							className="mt-4 flex items-center gap-3 rounded-3xl bg-white p-4 text-[21px] leading-snug font-bold"
						>
							<TriangleAlert size={34} className="flex-none text-tomato" aria-hidden="true" />
							{t(problem)}
						</p>
					)}
					{!listening && (
						<div className="mt-7 grid gap-3">
							{examples.map(([picture, key]) => (
								<button
									key={key}
									type="button"
									onClick={() => {
										setWords(t(key));
										void asking.ask(t(key));
									}}
									className="flex min-h-20 items-center gap-4 rounded-[26px] bg-maize-soft px-4 text-left text-[21px] leading-tight font-bold active:scale-[.98]"
								>
									<Picture name={picture} size={54} />
									{t(key)}
								</button>
							))}
						</div>
					)}
					{questions.length > 0 && !listening && (
						<section className="mt-8">
							<h2 className="mb-3 text-[24px] tracking-normal">{t('farmer.ask.mine')}</h2>
							<ul className="grid gap-3">
								{questions.map((old) => (
									<li key={old.id}>
										<button
											type="button"
											onClick={() => asking.show(old)}
											className="flex min-h-18 w-full items-center gap-3 rounded-[24px] bg-white p-4 text-left text-[20px] leading-snug"
										>
											<span className="min-w-0 flex-1">
												<strong className="block">{old.words}</strong>
												{old.reply
													? t('farmer.ask.replied', { name: old.reply.by })
													: old.state === 'asked'
														? t('farmer.ask.waits')
														: null}
											</span>
											<ChevronRight size={28} className="flex-none" aria-hidden="true" />
										</button>
									</li>
								))}
							</ul>
						</section>
					)}
				</>
			)}
		</>,
	);
}

/** Every answer says where it comes from. */
const Source = ({
	t,
	href,
	children,
}: {
	t: (key: string) => string;
	href: string | null;
	children: ReactNode;
}) => {
	const inside = (
		<>
			<Picture name="stamp" size={44} />
			<span className="min-w-0 flex-1">{children}</span>
		</>
	);
	const look =
		'flex min-h-18 items-center gap-3 rounded-[24px] bg-spinach-soft px-4 py-3 text-[19px] leading-snug';
	return href ? (
		<Link href={href} aria-description={t('farmer.ask.look')} className={look}>
			{inside}
			<ChevronRight size={28} className="flex-none" aria-hidden="true" />
		</Link>
	) : (
		<div className={look}>{inside}</div>
	);
};
