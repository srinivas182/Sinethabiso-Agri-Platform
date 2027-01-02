import { type Asked, Finder, type ToAnswer } from '@helper';
import {
	Check,
	GraduationCap,
	Keyboard,
	Mic,
	Phone,
	Send,
	Square,
	ThumbsDown,
	TriangleAlert,
} from 'lucide-react-native';
import { useEffect, useMemo, useRef, useState } from 'react';
import { Linking, Pressable, View } from 'react-native';
import type { Go } from '@/App';
import { type AskWork, passagesOf } from '@/core/ask';
import { canListen, type Ears, listen } from '@/platform/ears';
import { newId } from '@/platform/random';
import { hush, say, voiceFor } from '@/platform/things';
import { useField, useStored } from '@/state';
import { Btn, Chip, Field, Head, Picture, Problem, Speaker, Title, Txt } from '@/ui/parts';
import { c } from '@/ui/theme';
import { Frame, Sheet } from './Frame';
import { picture } from './words';

interface Found {
	words: string;
	kind: 'danger' | 'person' | 'lesson' | 'unknown';
	sentences: { id: string; text: string; picture: string; from: string; by: string | null }[];
	sent: boolean;
}

/** The phone answers with its own lessons, also without network. A person answers the rest. */
export function Ask({ go }: { go: Go }) {
	const { store, sync, online } = useField();
	const questions = useStored((one) => one.questions());
	const known = useStored(async (one) => ({
		helper: await one.news('helper'),
		lessons: (await one.news('lessons')) ?? [],
		advice: (await one.news('advice')) ?? [],
	}));
	const all = useMemo(
		() =>
			known?.helper
				? passagesOf(known.lessons, known.advice, known.helper.passages, new Date().getMonth() + 1)
				: [],
		[known],
	);
	const finder = useMemo(() => (known?.helper ? new Finder(known.helper.book, all) : null), [known, all]);
	const [words, setWords] = useState('');
	const [ears, setEars] = useState<Ears>('quiet');
	const [write, setWrite] = useState(() => !canListen());
	const [permit, setPermit] = useState(false);
	const [found, setFound] = useState<Found | null>(null);
	const [answer, setAnswer] = useState<ToAnswer | null>(null);
	const stop = useRef<() => void>(() => {});
	useEffect(
		() => () => {
			stop.current();
			hush();
		},
		[],
	);
	// The office thinks for some seconds, so we look again.
	const thinking = questions?.mine.some((one) => one.state === 'thinking') ?? false;
	useEffect(() => {
		if (!thinking || !online) return;
		const again = setInterval(() => void sync(), 5000);
		return () => clearInterval(again);
	}, [thinking, online, sync]);

	const send = (work: AskWork) => void store.ask(work).then(sync);
	const ask = (asked: string, voice: boolean) => {
		const text = asked.trim();
		if (!text || !finder) return;
		const first = finder.find(text);
		const sentences = first.passages.flatMap((id) => {
			const one = all.find((passage) => passage.id === id);
			return one
				? [
						{
							id,
							text: one.text.en ?? '',
							picture: one.picture,
							from: one.title.en ?? '',
							by: one.by,
						},
					]
				: [];
		});
		const kind = first.kind === 'own' ? 'unknown' : first.kind;
		const sent = kind !== 'lesson';
		if (sent) send({ kind: 'ask.send', data: { id: newId(), words: text, voice } });
		setFound({ words: text, kind, sentences, sent });
		setWords('');
		if (voice && sentences[0])
			void voiceFor('en').then(
				(one) => one && say(sentences.map((it) => it.text).join(' '), 'en', one, () => {}),
			);
	};
	const start = async () => {
		hush();
		setFound(null);
		setWords('');
		setEars('listening');
		stop.current = await listen('en', setWords, (heard, how) => {
			setEars(how);
			if (how === 'no-ears' || how === 'not-allowed') setWrite(true);
			if (heard) ask(heard, true);
		});
	};
	const press = async () => {
		if (ears === 'listening') return stop.current();
		if ((await store.meta('may-listen')) !== 'yes') return setPermit(true);
		void start();
	};
	const on = ears === 'listening';
	return (
		<Frame go={go} top={found}>
			<View style={{ gap: 16 }}>
				<Head title="Ask" onBack={() => go({ name: 'home' })} />
				{/* The answer stands on top, where the eyes are. */}
				{found && (
					<Answer
						found={found}
						ask={() => {
							send({ kind: 'ask.send', data: { id: newId(), words: found.words, voice: false } });
							setFound({ ...found, sent: true });
						}}
					/>
				)}
				{write ? (
					<View style={{ gap: 12 }}>
						<Field
							label="Your question"
							value={words}
							onChangeText={setWords}
							maxLength={300}
							multiline
							onSubmitEditing={() => ask(words, false)}
						/>
						<Btn icon={Send} onPress={() => ask(words, false)}>
							Ask this
						</Btn>
						{(ears === 'no-ears' || ears === 'not-allowed') && (
							<Problem>This phone cannot listen. Write your question.</Problem>
						)}
					</View>
				) : (
					<View style={{ alignItems: 'center', gap: 14, paddingVertical: 8 }}>
						<Pressable
							accessibilityRole="button"
							accessibilityLabel={on ? 'Stop' : 'Press and speak'}
							onPress={() => void press()}
							style={({ pressed }) => ({
								width: 164,
								height: 164,
								borderRadius: 82,
								alignItems: 'center',
								justifyContent: 'center',
								backgroundColor: on ? c.tomato : c.beetroot,
								borderWidth: on ? 10 : 0,
								borderColor: c.tomatoSoft,
								transform: [{ scale: pressed ? 0.96 : 1 }],
							})}
						>
							{on ? (
								<Square size={56} color={c.white} fill={c.white} />
							) : (
								<Mic size={82} color={c.white} strokeWidth={2.1} />
							)}
						</Pressable>
						<Txt w="bold" size={23} center accessibilityLiveRegion="polite">
							{on ? words || 'Speak now' : 'Press and speak'}
						</Txt>
						{ears === 'not-heard' && <Problem>I did not hear you. Try again.</Problem>}
						{!on && (
							<Btn icon={Keyboard} tone="quiet" onPress={() => setWrite(true)}>
								Write it
							</Btn>
						)}
					</View>
				)}
				{!!questions?.open.length && (
					<View style={{ gap: 12 }}>
						<Title size={26}>Farmers ask you</Title>
						{questions.open.map((one) => (
							<Pressable
								key={one.id}
								accessibilityRole="button"
								accessibilityLabel={`${one.name} asks: ${one.words}`}
								onPress={() => setAnswer(one)}
								style={{
									borderRadius: 26,
									padding: 16,
									gap: 6,
									backgroundColor: one.kind === 'danger' ? c.tomatoSoft : c.beetrootSoft,
								}}
							>
								<Txt size={18}>{`${one.name}, ${one.ward}`}</Txt>
								<Txt w="bold" size={22}>
									{one.words}
								</Txt>
								{one.kind === 'danger' ? (
									<Chip kind="bad">Danger. Call now</Chip>
								) : (
									<Chip kind="wait">Waits for your answer</Chip>
								)}
							</Pressable>
						))}
					</View>
				)}
				{!!questions?.mine.length && (
					<View style={{ gap: 12 }}>
						<Title size={26}>My questions</Title>
						{questions.mine.map((one) => (
							<Mine key={one.id} one={one} />
						))}
					</View>
				)}
			</View>
			<Sheet open={permit} title="May this phone listen?" onClose={() => setPermit(false)}>
				<View style={{ gap: 14 }}>
					<Txt size={20}>
						Your phone turns your voice into words. The company that made this speech service may hear it. We
						keep no recording.
					</Txt>
					<Btn
						icon={Check}
						onPress={() => {
							setPermit(false);
							void store.setMeta('may-listen', 'yes').then(start);
						}}
					>
						Yes, listen
					</Btn>
					<Btn
						tone="quiet"
						icon={Keyboard}
						onPress={() => {
							setPermit(false);
							setWrite(true);
						}}
					>
						No, I write
					</Btn>
				</View>
			</Sheet>
			<Sheet open={answer !== null} title={answer?.name ?? ''} onClose={() => setAnswer(null)}>
				{answer && (
					<Reply
						key={answer.id}
						one={answer}
						send={(work) => {
							setAnswer(null);
							send(work);
						}}
					/>
				)}
			</Sheet>
		</Frame>
	);
}

function Answer({ found, ask }: { found: Found; ask: () => void }) {
	const first = found.sentences[0];
	const head =
		found.kind === 'person'
			? 'Nobody may guess about this. An expert gets your question.'
			: found.kind === 'unknown'
				? 'The lessons do not say this. An expert gets your question.'
				: null;
	if (found.kind === 'danger')
		return (
			<View
				accessibilityRole="alert"
				style={{ borderRadius: 28, backgroundColor: c.tomato, padding: 20, gap: 14, alignItems: 'center' }}
			>
				<TriangleAlert size={64} color={c.white} />
				<Txt w="bold" size={30} color={c.white} center>
					Call 112 now.
				</Txt>
				<Btn icon={Phone} tone="quiet" onPress={() => void Linking.openURL('tel:112')}>
					Call 112
				</Btn>
			</View>
		);
	return (
		<View style={{ borderRadius: 28, backgroundColor: c.maize, padding: 16, gap: 12 }}>
			<Txt size={19}>{found.words}</Txt>
			{head && (
				<View style={{ backgroundColor: c.white, borderRadius: 22, padding: 16 }}>
					<Txt w="bold" size={21}>
						{head}
					</Txt>
				</View>
			)}
			{head && first && (
				<Txt w="bold" size={20}>
					Until then
				</Txt>
			)}
			{found.sentences.map((one) => (
				<View
					key={one.id}
					style={{
						flexDirection: 'row',
						alignItems: 'center',
						gap: 14,
						backgroundColor: c.white,
						borderRadius: 22,
						padding: 14,
					}}
				>
					<Picture name={picture(one.picture)} size={60} />
					<Txt w="bold" size={21} style={{ flex: 1 }}>
						{one.text}
					</Txt>
				</View>
			))}
			{first && (
				<View style={{ flexDirection: 'row', alignItems: 'center', gap: 12 }}>
					<Txt size={18} style={{ flex: 1 }}>
						{`From: ${first.from}.${first.by ? ` Checked by ${first.by}.` : ''}`}
					</Txt>
					<Speaker text={found.sentences.map((one) => one.text).join(' ')} language="en" />
				</View>
			)}
			{found.kind === 'lesson' &&
				(found.sent ? (
					<Txt w="bold" size={19}>
						An expert gets your question.
					</Txt>
				) : (
					<Btn tone="quiet" icon={ThumbsDown} onPress={ask}>
						This does not help
					</Btn>
				))}
		</View>
	);
}

const Mine = ({ one }: { one: Asked }) => (
	<View accessible style={{ borderRadius: 26, padding: 16, gap: 6, backgroundColor: c.mist }}>
		<Txt size={19}>{one.words}</Txt>
		{one.reply && <Txt w="bold" size={21}>{`${one.reply.by}: ${one.reply.text}`}</Txt>}
		{!one.reply &&
			one.sentences.map((sentence) => (
				<Txt key={sentence.id} w="bold" size={21}>
					{sentence.text}
				</Txt>
			))}
		{one.state === 'thinking' && <Chip kind="wait">On its way</Chip>}
		{one.state === 'asked' && <Chip kind="wait">An expert has it</Chip>}
		{one.state === 'nothing' && <Chip kind="none">No answer. Ask in other words</Chip>}
		{one.reply && <Chip kind="good">Answered</Chip>}
	</View>
);

function Reply({ one, send }: { one: ToAnswer; send: (work: AskWork) => void }) {
	const [text, setText] = useState('');
	const [problem, setProblem] = useState('');
	return (
		<View style={{ gap: 14 }}>
			<Txt w="bold" size={23}>
				{one.words}
			</Txt>
			{one.sentences.length > 0 && (
				<View style={{ backgroundColor: c.mist, borderRadius: 20, padding: 14, gap: 4 }}>
					<Txt w="bold">The farmer heard already</Txt>
					{one.sentences.map((sentence) => (
						<Txt key={sentence.id} size={18}>
							{sentence.text}
						</Txt>
					))}
				</View>
			)}
			{one.phone && (
				<Btn
					tone={one.kind === 'danger' ? 'danger' : 'quiet'}
					icon={Phone}
					onPress={() => void Linking.openURL(`tel:${one.phone}`)}
				>
					{`Call ${one.name.split(' ')[0]}`}
				</Btn>
			)}
			<Field
				label="Your answer"
				help="One to three short sentences."
				value={text}
				onChangeText={(words) => {
					setText(words);
					setProblem('');
				}}
				maxLength={600}
				multiline
				error={problem || null}
			/>
			<Btn
				icon={Check}
				onPress={() =>
					text.trim().length < 2
						? setProblem('Write your answer.')
						: send({ kind: 'ask.reply', data: { id: one.id, text: text.trim() } })
				}
			>
				Answer
			</Btn>
			{!one.expert && (
				<Btn
					tone="quiet"
					icon={GraduationCap}
					onPress={() => send({ kind: 'ask.pass', data: { id: one.id } })}
				>
					Ask an expert
				</Btn>
			)}
		</View>
	);
}
