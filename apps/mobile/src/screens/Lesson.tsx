import { ArrowLeft, Check, Download, Hand, Play, RotateCcw, X } from 'lucide-react-native';
import { useEffect, useState } from 'react';
import { ActivityIndicator, BackHandler, Pressable, ScrollView, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import type { Go } from '@/App';
import type { LessonFile, Lesson as LessonInfo } from '@/core/types';
import { address } from '@/platform/address';
import { films } from '@/platform/films';
import { useField, useStored } from '@/state';
import { Btn, Picture, Problem, Speaker, Title, Txt } from '@/ui/parts';
import { c } from '@/ui/theme';
import { Film } from './Film';
import { picture } from './words';

/** Each step has its own colour, so that somebody who cannot read still sees that it moved on. */
const grounds = [c.maize, c.spinachSoft, c.waterSoft, c.beetrootSoft, c.maizeSoft];
const size = (bytes: number) => `${Math.max(1, Math.round(bytes / 1_000_000))} MB`;

/** With a farmer the answers are saved. Without one, a trainer shows it to everybody. */
export function Lesson({ go, back, id, farmer }: { go: Go; back: () => void; id: string; farmer?: string }) {
	const { store } = useField();
	const lessons = useStored((one) => one.news('lessons'), []);
	const who = useStored(async () => (farmer ? await store.farmer(farmer) : null), [farmer]);
	const lesson = lessons?.find((one) => one.id === id);
	if (lessons === undefined || who === undefined)
		return <View style={{ flex: 1, backgroundColor: c.maize }} />;
	if (!lesson)
		return (
			<View style={{ flex: 1, justifyContent: 'center', padding: 24, gap: 18 }}>
				<Title>This lesson is not used any more</Title>
				<Btn onPress={() => go({ name: 'home' })}>Home</Btn>
			</View>
		);
	return <Player lesson={lesson} back={back} who={who} />;
}

function Player({
	lesson,
	back,
	who,
}: {
	lesson: LessonInfo;
	back: () => void;
	who: { id: string; name: string; language: string } | null;
}) {
	const safe = useSafeAreaInsets();
	const { store, sync, t, languages } = useField();
	const [language, setLanguage] = useState(who?.language ?? 'en');
	const [at, setAt] = useState(-1);
	const [first, setFirst] = useState<number[]>([]);
	const [chosen, setChosen] = useState<number | null>(null);
	const spoken = lesson.languages.includes(language) ? language : 'en';
	const say = (words: Record<string, string>) => words[spoken] ?? words.en ?? '';
	const own = (key: string, blanks?: Record<string, string>) => t(key, spoken, blanks);
	const recording = (part: string) =>
		lesson.files.find((one) => one.kind === 'sound' && one.part === part && one.language === spoken);

	const steps = lesson.steps.length;
	const total = steps + lesson.questions.length;
	const step = lesson.steps[at];
	const question = lesson.questions[at - steps];
	const go = (next: number) => {
		setChosen(null);
		setAt(next);
	};
	useEffect(() => {
		const button = BackHandler.addEventListener('hardwareBackPress', () => {
			if (at < 0 || at >= total) back();
			else setAt(at - 1);
			setChosen(null);
			return true;
		});
		return () => button.remove();
	}, [at, total, back]);

	const right = lesson.questions.filter((one, n) => first[n] === one.right).length;
	const passed = right * 3 >= lesson.questions.length * 2;
	const next = () => {
		if (at + 1 === total && who) void store.learned(who.id, lesson.id, first, passed).then(sync);
		go(at + 1);
	};
	const choose = (n: number) => {
		// The first answer counts. After that everybody finds the right one, because this is for learning.
		if (first[at - steps] === undefined) setFirst([...first.slice(0, at - steps), n]);
		setChosen(n);
	};
	const title = at === -1 || step ? say(lesson.title) : own('farmer.quiz.title');
	const now = at === -1 ? 'title' : ((step ?? question)?.id ?? '');
	const open = Object.entries(languages).filter(([code]) => lesson.languages.includes(code));

	return (
		<View
			style={{
				flex: 1,
				backgroundColor: step ? grounds[at % grounds.length] : c.white,
				paddingTop: safe.top + 12,
				paddingBottom: safe.bottom + 18,
			}}
		>
			<View
				style={{ width: '100%', maxWidth: 640, flex: 1, alignSelf: 'center', paddingHorizontal: 18, gap: 10 }}
			>
				{at >= 0 && at < total && (
					<View
						accessibilityRole="image"
						accessibilityLabel={`${at + 1} / ${total}`}
						style={{ flexDirection: 'row', gap: 5 }}
					>
						{[...lesson.steps, ...lesson.questions].map((one, n) => (
							<View
								key={one.id}
								style={{
									flex: 1,
									height: 10,
									borderRadius: 5,
									backgroundColor: n <= at ? c.soil : 'rgba(20,40,30,.2)',
								}}
							/>
						))}
					</View>
				)}
				{at < total && (
					<View style={{ flexDirection: 'row', alignItems: 'center', minHeight: 64 }}>
						<Pressable
							accessibilityRole="button"
							accessibilityLabel={own('farmer.back')}
							onPress={() => (at < 0 ? back() : go(at - 1))}
							style={{
								width: 54,
								height: 56,
								marginLeft: -10,
								alignItems: 'center',
								justifyContent: 'center',
							}}
						>
							<ArrowLeft size={34} strokeWidth={2.6} color={c.soil} />
						</Pressable>
						<Txt w="bold" size={24} accessibilityRole="header" style={{ flex: 1 }}>
							{title}
						</Txt>
						<Speaker
							text={at === -1 ? say(lesson.title) : say((step ?? question)?.text ?? {})}
							language={spoken}
							recording={recording(now)}
						/>
					</View>
				)}

				{at === -1 && (
					<ScrollView contentContainerStyle={{ flexGrow: 1, gap: 12 }}>
						<View
							style={{
								flexGrow: 1,
								minHeight: 220,
								borderRadius: 34,
								backgroundColor: c.maize,
								alignItems: 'center',
								justifyContent: 'center',
								padding: 18,
							}}
						>
							<Round name={lesson.picture} width={190} />
						</View>
						{who && (
							<Txt w="bold" size={20} center>
								{who.name}
							</Txt>
						)}
						{!who && open.length > 1 && (
							<View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>
								{open.map(([code, name]) => (
									<Btn
										key={code}
										small
										on={code === spoken}
										tone={code === spoken ? 'maize' : 'quiet'}
										onPress={() => setLanguage(code)}
									>
										{name}
									</Btn>
								))}
							</View>
						)}
						<Films
							files={lesson.files.filter(
								(one) => one.kind === 'sign' || (one.kind === 'video' && one.language === spoken),
							)}
							name={(kind) => own(kind === 'sign' ? 'farmer.lesson.sign' : 'farmer.lesson.film')}
						/>
					</ScrollView>
				)}
				{step && (
					<ScrollView
						contentContainerStyle={{ flexGrow: 1, alignItems: 'center', justifyContent: 'center', gap: 22 }}
					>
						<Round name={step.picture} width={230} />
						<Txt w="bold" size={26} center>
							{say(step.text)}
						</Txt>
					</ScrollView>
				)}
				{question && (
					<ScrollView contentContainerStyle={{ flexGrow: 1, justifyContent: 'center', gap: 14 }}>
						<Txt w="bold" size={25} center>
							{say(question.text)}
						</Txt>
						<View
							accessibilityRole="radiogroup"
							style={{
								flexDirection: question.options.length === 3 ? 'column' : 'row',
								flexWrap: 'wrap',
								gap: 10,
							}}
						>
							{question.options.map((option, n) => (
								<Answer
									key={n}
									name={option.picture}
									text={say(option.text)}
									wide={question.options.length === 3}
									state={chosen !== n ? null : n === question.right}
									onPress={() => choose(n)}
								/>
							))}
						</View>
						<View accessibilityLiveRegion="polite" style={{ minHeight: 30 }}>
							{chosen !== null && (
								<Txt
									w="bold"
									size={21}
									center
									color={chosen === question.right ? c.spinachDark : c.tomatoDark}
								>
									{own(chosen === question.right ? 'farmer.quiz.right' : 'farmer.quiz.wrong')}
								</Txt>
							)}
						</View>
					</ScrollView>
				)}
				{at < total && (!question || chosen === question.right) && (
					<Btn onPress={next}>{own(at === -1 ? 'farmer.lesson.start' : 'farmer.signin.next')}</Btn>
				)}
				{question && chosen !== question.right && <View style={{ height: 68 }} />}

				{at >= total && (
					<>
						<View
							style={{
								flex: 1,
								borderRadius: 34,
								backgroundColor: passed ? c.maize : c.waterSoft,
								alignItems: 'center',
								justifyContent: 'center',
								padding: 20,
								gap: 14,
							}}
						>
							<Round name={passed ? 'star' : lesson.picture} width={180} />
							<Txt w="bold" size={29} center>
								{own(passed ? 'farmer.quiz.done' : 'farmer.quiz.almost')}
							</Txt>
							<Txt size={22} center>
								{own('farmer.quiz.score', { right: String(right), of: String(lesson.questions.length) })}
							</Txt>
							{who && passed && (
								<Txt w="bold" size={20} center>
									{who.name} gets a certificate. The office can print it.
								</Txt>
							)}
						</View>
						<Btn
							tone="quiet"
							icon={RotateCcw}
							onPress={() => {
								setFirst([]);
								go(0);
							}}
						>
							{own('farmer.quiz.again')}
						</Btn>
						<Btn icon={Check} onPress={back}>
							{own('farmer.ok')}
						</Btn>
					</>
				)}
			</View>
		</View>
	);
}

const Round = ({ name, width }: { name: string; width: number }) => (
	<View
		style={{
			width,
			height: width,
			borderRadius: width / 2,
			backgroundColor: c.white,
			alignItems: 'center',
			justifyContent: 'center',
		}}
	>
		<Picture name={picture(name)} size={Math.round(width * 0.66)} />
	</View>
);

function Answer({
	name,
	text,
	wide,
	state,
	onPress,
}: {
	name: string;
	text: string;
	wide: boolean;
	state: boolean | null;
	onPress: () => void;
}) {
	const Sign = state ? Check : X;
	return (
		<Pressable
			accessibilityRole="radio"
			aria-checked={state !== null}
			accessibilityLabel={text}
			onPress={onPress}
			style={{
				flex: wide ? undefined : 1,
				minHeight: wide ? 92 : 190,
				flexDirection: wide ? 'row' : 'column',
				alignItems: 'center',
				justifyContent: wide ? 'flex-start' : 'center',
				gap: 12,
				padding: 12,
				borderRadius: 26,
				borderWidth: 4,
				borderColor: state === null ? c.line : state ? c.spinach : c.tomato,
				backgroundColor: state === null ? c.white : state ? c.spinachSoft : c.tomatoSoft,
			}}
		>
			<Picture name={picture(name)} size={wide ? 62 : 90} />
			<Txt w="bold" size={19} center={!wide} style={wide ? { flex: 1 } : undefined}>
				{text}
			</Txt>
			{state !== null && (
				<View
					style={{
						position: 'absolute',
						top: 8,
						right: 8,
						width: 38,
						height: 38,
						borderRadius: 19,
						backgroundColor: state ? c.spinach : c.tomato,
						alignItems: 'center',
						justifyContent: 'center',
					}}
				>
					<Sign size={24} strokeWidth={3.4} color={c.white} />
				</View>
			)}
		</Pressable>
	);
}

/** A video is only loaded when somebody asks, with its size: data costs money. After that it works without network. */
function Films({ files, name }: { files: LessonFile[]; name: (kind: string) => string }) {
	const [kept, setKept] = useState<Record<string, boolean>>({});
	const [busy, setBusy] = useState<string | null>(null);
	const [open, setOpen] = useState<string | null>(null);
	const [problem, setProblem] = useState(false);
	const ids = files.map((one) => one.id).join();
	useEffect(() => {
		let here = true;
		void Promise.all(files.map(async (one) => [one.id, await films.has(one)] as const)).then(
			(all) => here && setKept(Object.fromEntries(all)),
		);
		return () => {
			here = false;
		};
	}, [ids]);
	const press = async (file: LessonFile) => {
		setProblem(false);
		if (!kept[file.id]) {
			setBusy(file.id);
			try {
				await films.keep(file, address);
				setKept((old) => ({ ...old, [file.id]: true }));
			} catch {
				return setProblem(true);
			} finally {
				setBusy(null);
			}
		}
		setOpen(await films.source(file, address));
	};
	if (files.length === 0) return null;
	return (
		<View style={{ gap: 10 }}>
			{files.map((file) => {
				const Icon = !kept[file.id] ? Download : file.kind === 'sign' ? Hand : Play;
				return (
					<Pressable
						key={file.id}
						accessibilityRole="button"
						accessibilityLabel={name(file.kind)}
						onPress={() => void press(file)}
						style={{
							minHeight: 66,
							borderRadius: 24,
							paddingHorizontal: 18,
							flexDirection: 'row',
							alignItems: 'center',
							gap: 12,
							backgroundColor: file.kind === 'sign' ? c.water : c.beetroot,
						}}
					>
						{busy === file.id ? (
							<ActivityIndicator accessibilityLabel="One moment" color={c.white} />
						) : (
							<Icon size={28} strokeWidth={2.6} color={c.white} />
						)}
						<Txt w="bold" size={20} color={c.white} style={{ flex: 1 }}>
							{name(file.kind)}
						</Txt>
						{!kept[file.id] && <Txt color={c.white}>{size(file.size)}</Txt>}
					</Pressable>
				);
			})}
			{problem && <Problem>The video needs network this one time.</Problem>}
			{open && <Film uri={open} onClose={() => setOpen(null)} />}
		</View>
	);
}
