import { Check, ChevronRight, Phone, ScanLine } from 'lucide-react-native';
import { useState } from 'react';
import { Linking, Pressable, View } from 'react-native';
import type { Go } from '@/App';
import type { Next } from '@/core/round';
import type { Farmer, Job, VisitState } from '@/core/types';
import { newId } from '@/platform/random';
import { canScan, ScanCard } from '@/platform/scan';
import { useField, useStored } from '@/state';
import { Btn, Chip, Face, Field, Head, Picture, Problem, Title, Txt } from '@/ui/parts';
import { c } from '@/ui/theme';
import { Tile, Tiles } from './FarmParts';
import { Frame, Sheet } from './Frame';
import { abouts, ago, dayOf, jobPictures, jobTitle, seen, shortDay, sick, states } from './words';

const why = (farmer: Farmer, next: Next) =>
	({
		help: next.problem
			? (seen[next.problem]?.name ?? sick[next.problem]?.name ?? 'Asked for help')
			: 'Needed help last time',
		promised: `We promised to come ${farmer.visit?.next ? ago(farmer.visit.next) : ''}`.trim(),
		never: 'Nobody was there yet',
		long: `Last visit ${farmer.visit ? ago(farmer.visit.last) : ''}`.trim(),
	})[next.why];

/** First the jobs from the office, then the farms, who needs us most on top. */
export function Round({ go }: { go: Go }) {
	const { store, sync } = useField();
	const [limit, setLimit] = useState(8);
	const round = useStored((one) => one.news('round'));
	const jobs = useStored((one) => one.myJobs());
	const farms = useStored((one) => one.toVisit(dayOf(), limit), [limit]);
	const [done, setDone] = useState<Job | null>(null);
	const [scan, setScan] = useState(false);
	const [problem, setProblem] = useState('');
	const visits = round?.visits === true;
	return (
		<Frame go={go}>
			<View style={{ gap: 14 }}>
				<Head title="My round" onBack={() => go({ name: 'home' })} />
				{jobs?.map((one) => (
					<View
						key={one.id}
						style={{
							borderRadius: 28,
							backgroundColor: one.late ? c.tomatoSoft : c.mist,
							padding: 16,
							gap: 12,
						}}
					>
						<View style={{ flexDirection: 'row', gap: 14 }}>
							<Picture name={jobPictures[one.kind] ?? 'star'} size={62} />
							<View style={{ flex: 1, gap: 2 }}>
								<Txt w="bold" size={22}>
									{jobTitle(one)}
								</Txt>
								{one.farmer && one.words && <Txt>{one.words}</Txt>}
								<Txt>From {one.by}</Txt>
								{one.due < dayOf() ? (
									<Chip kind="bad">{`Late, for ${shortDay(one.due)}`}</Chip>
								) : (
									<Chip kind="wait">{one.due === dayOf() ? 'Today' : `Until ${shortDay(one.due)}`}</Chip>
								)}
							</View>
						</View>
						<View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 10 }}>
							{one.kind === 'visit' && one.farmer && visits ? (
								<Btn
									small
									icon={Check}
									label={`I was at ${one.farmer.name}`}
									onPress={() => one.farmer && go({ name: 'visit', farmer: one.farmer.id })}
								>
									I was there
								</Btn>
							) : (
								<Btn
									small
									icon={Check}
									label={`${one.kind === 'question' ? 'Answer' : 'Done'}: ${jobTitle(one)}`}
									onPress={() => setDone(one)}
								>
									{one.kind === 'question' ? 'Answer' : 'Done'}
								</Btn>
							)}
							{one.farmer?.phone && (
								<Btn
									small
									tone="soil"
									icon={Phone}
									onPress={() => void Linking.openURL(`tel:${one.farmer?.phone}`)}
								>
									Call
								</Btn>
							)}
						</View>
					</View>
				))}
				{jobs?.length === 0 && !visits && (
					<View
						style={{
							alignItems: 'center',
							gap: 10,
							backgroundColor: c.spinachSoft,
							borderRadius: 28,
							padding: 28,
						}}
					>
						<Picture name="glad" size={100} />
						<Txt w="bold" size={21}>
							All jobs are done
						</Txt>
					</View>
				)}
				{visits && farms && (
					<>
						<View style={{ marginTop: 6 }}>
							<Title size={25}>{farms.amount === 0 ? 'Every farm was visited' : 'Whom to visit next'}</Title>
							{farms.amount > 0 && (
								<Txt>
									{farms.amount === 1 ? '1 farm waits' : `${farms.amount} farms wait`}. The first one needs
									you most.
								</Txt>
							)}
						</View>
						{canScan && (
							<Btn tone="quiet" icon={ScanLine} onPress={() => setScan(true)}>
								Scan the card at the farm
							</Btn>
						)}
						{problem !== '' && <Problem>{problem}</Problem>}
						{farms.farms.map(({ farmer, next }) => (
							<Pressable
								key={farmer.id}
								accessibilityRole="button"
								accessibilityLabel={`${farmer.name}. ${why(farmer, next)}`}
								onPress={() => go({ name: 'farmer', id: farmer.id })}
								style={({ pressed }) => ({
									flexDirection: 'row',
									alignItems: 'center',
									gap: 14,
									minHeight: 96,
									borderRadius: 26,
									borderWidth: 3,
									borderColor: next.why === 'help' ? c.tomato : c.line,
									backgroundColor: pressed ? c.mist : c.white,
									padding: 12,
								})}
							>
								<Face face={farmer.face} size={62} />
								<View style={{ flex: 1 }}>
									<Txt w="bold" size={21}>
										{farmer.name}
									</Txt>
									<Txt
										w={next.why === 'help' ? 'bold' : 'text'}
										color={next.why === 'help' ? c.tomatoDark : c.soil}
									>
										{why(farmer, next)}
									</Txt>
								</View>
								<ChevronRight size={28} color={c.soil} />
							</Pressable>
						))}
						{farms.amount > limit && (
							<Btn tone="quiet" onPress={() => setLimit(limit + 20)}>
								Show more
							</Btn>
						)}
					</>
				)}
			</View>
			<Sheet open={done !== null} title={done ? jobTitle(done) : ''} onClose={() => setDone(null)}>
				{done && (
					<Done
						key={done.id}
						question={done.kind === 'question'}
						onDone={(answer) => {
							setDone(null);
							void store
								.jobDone({ kind: 'job.done', data: { task: done.id, title: jobTitle(done), answer } })
								.then(sync);
						}}
					/>
				)}
			</Sheet>
			<Sheet open={scan} title="Scan the card" onClose={() => setScan(false)}>
				{scan && (
					<ScanCard
						onFound={async (number) => {
							setScan(false);
							const farmer = await store.byNumber(number);
							if (farmer) go({ name: 'visit', farmer: farmer.id, card: true });
							else setProblem('This farmer is not on this phone.');
						}}
					/>
				)}
			</Sheet>
		</Frame>
	);
}

function Done({ question, onDone }: { question: boolean; onDone: (answer: string | null) => void }) {
	const [answer, setAnswer] = useState('');
	const [empty, setEmpty] = useState(false);
	return (
		<>
			<Field
				label={question ? 'Your answer' : 'How did it go? If you want'}
				value={answer}
				maxLength={300}
				onChangeText={setAnswer}
				error={empty ? 'Write the answer.' : null}
			/>
			<Btn
				icon={Check}
				onPress={() => (question && !answer.trim() ? setEmpty(true) : onDone(answer.trim() || null))}
			>
				{question ? 'Send the answer' : 'It is done'}
			</Btn>
		</>
	);
}

/** One touch on a face is a whole visit. The rest may stay empty. */
export function Visit({ go, id, card = false }: { go: Go; id: string; card?: boolean }) {
	const { store, sync } = useField();
	const farmer = useStored((one) => one.farmer(id), [id]);
	const [state, setState] = useState<VisitState | null>(null);
	const [about, setAbout] = useState<string[]>([]);
	const [note, setNote] = useState('');
	const [next, setNext] = useState<number | null>(null);
	const [problem, setProblem] = useState<'state' | 'note' | null>(null);
	const [saved, setSaved] = useState(false);
	if (!farmer) return <Frame go={go}>{null}</Frame>;
	const dayIn = (days: number) => {
		const now = new Date();
		return dayOf(new Date(now.getFullYear(), now.getMonth(), now.getDate() + days));
	};
	const save = async () => {
		if (!state) return setProblem('state');
		if (state === 'help' && !note.trim()) return setProblem('note');
		await store.visit({
			kind: 'visit.add',
			data: {
				...{ farmer: id, id: newId(), state, about, note: note.trim() || null, card },
				next: next === null ? null : dayIn(next),
			},
		});
		setSaved(true);
		void sync();
	};
	if (saved && state)
		return (
			<Frame go={go} back={c.spinachSoft}>
				<View style={{ alignItems: 'center', gap: 16, paddingTop: 24 }}>
					<Picture name={states[state].picture} size={130} />
					<Title size={30}>The visit is saved</Title>
					<Txt size={20} center>
						{farmer.name}, {states[state].name.toLowerCase()}.{' '}
						{next === null ? '' : `You come again on ${shortDay(dayIn(next))}.`}
					</Txt>
					<View style={{ alignSelf: 'stretch', gap: 12, marginTop: 10 }}>
						<Btn icon={ChevronRight} onPress={() => go({ name: 'round' })}>
							The next farm
						</Btn>
						<Btn tone="quiet" onPress={() => go({ name: 'farmer', id })}>
							{`Back to ${farmer.name}`}
						</Btn>
					</View>
				</View>
			</Frame>
		);
	return (
		<Frame go={go}>
			<View style={{ gap: 16 }}>
				<Head title="How is the farm?" onBack={() => go({ name: 'farmer', id })} />
				<View style={{ flexDirection: 'row', alignItems: 'center', gap: 12 }}>
					<Face face={farmer.face} size={56} />
					<Txt w="bold" size={21} style={{ flex: 1 }}>
						{farmer.name}
					</Txt>
					{card && (
						<Chip middle kind="good">
							Card seen
						</Chip>
					)}
				</View>
				<View style={{ flexDirection: 'row', gap: 8 }}>
					{(Object.keys(states) as VisitState[]).map((key) => (
						<Pressable
							key={key}
							accessibilityRole="radio"
							aria-checked={state === key}
							accessibilityLabel={states[key].name}
							onPress={() => {
								setState(key);
								setProblem(null);
							}}
							style={{
								flex: 1,
								minHeight: 142,
								borderRadius: 26,
								borderWidth: 4,
								borderColor: state === key ? c.soil : c.line,
								backgroundColor: state === key ? c.mist : c.white,
								alignItems: 'center',
								justifyContent: 'center',
								gap: 6,
								padding: 4,
							}}
						>
							<Picture name={states[key].picture} size={66} />
							<Txt w="bold" size={17} center>
								{states[key].name}
							</Txt>
						</Pressable>
					))}
				</View>
				{problem === 'state' && <Problem>Touch a face.</Problem>}
				<Field
					label={state === 'help' ? 'What is wrong?' : 'A few words, if you want'}
					value={note}
					maxLength={300}
					multiline
					onChangeText={(text) => {
						setNote(text);
						setProblem(null);
					}}
					error={problem === 'note' ? 'Write what is wrong, in a few words.' : null}
				/>
				<Txt w="bold" size={20}>
					What was it about?
				</Txt>
				<Tiles>
					{Object.entries(abouts).map(([key, one]) => (
						<Tile
							key={key}
							name={one.picture}
							text={one.name}
							on={about.includes(key)}
							onPress={() =>
								setAbout(about.includes(key) ? about.filter((it) => it !== key) : [...about, key])
							}
						/>
					))}
				</Tiles>
				<Txt w="bold" size={20}>
					When do you come again?
				</Txt>
				<View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>
					{(
						[
							[null, 'No day yet'],
							[7, 'In a week'],
							[14, 'In 2 weeks'],
							[30, 'In a month'],
						] as const
					).map(([days, name]) => (
						<Btn
							key={name}
							small
							on={next === days}
							tone={next === days ? 'soil' : 'quiet'}
							style={{ flexGrow: 1, flexBasis: '44%' }}
							onPress={() => setNext(days)}
						>
							{name}
						</Btn>
					))}
				</View>
				<Btn icon={Check} onPress={() => void save()}>
					Save the visit
				</Btn>
			</View>
		</Frame>
	);
}
