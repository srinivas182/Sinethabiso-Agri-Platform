import {
	type Batch as BatchOne,
	full,
	grown,
	inDays,
	type Job,
	kinds,
	losses,
	number,
	plants,
	points,
	say,
	states,
	trays,
} from '@nursery';
import { Camera, Check, Clock, Hand, ScanLine, X } from 'lucide-react-native';
import { useState } from 'react';
import { Pressable, View } from 'react-native';
import { Ellipse, G, Path, Svg } from 'react-native-svg';
import type { Go } from '@/App';
import {
	batchCode,
	jobsOf,
	type Nursery as Known,
	type Marks,
	type NurseryWork,
	toCheck,
} from '@/core/nursery';
import { newId } from '@/platform/random';
import { canScan, ScanCard } from '@/platform/scan';
import { takePhoto } from '@/platform/things';
import { useField, useStored } from '@/state';
import { Btn, Chip, Field, Head, Picture, Problem, Title, Txt } from '@/ui/parts';
import { c } from '@/ui/theme';
import { Days, Tile, Tiles } from './FarmParts';
import { Frame, Sheet } from './Frame';
import { dayOf, picture, shortDay } from './words';

type About = 'sow' | 'count' | 'feed' | 'move' | 'spray' | 'step' | 'lose';
const digits = (text: string) => text.replace(/\D/g, '');

/** A tray as it stands on the bench, or trees in bags. The same picture as on the website. */
function Tray({ one, today, width }: { one: BatchOne; today: string; width: number }) {
	const part = grown(one, today);
	const plan = one.state === 'planned';
	const leaf = one.state === 'stopped' ? c.tomato : one.state === 'ready' ? c.spinachDark : c.spinach;
	const label = `${states[one.state].name}, ${Math.round(part * 100)} of 100 on the way to ready`;
	if (one.way.cells === 1) {
		const gone = new Set(Array.from({ length: Math.round((1 - full(one)) * 5) }, (_, n) => (n * 3 + 1) % 5));
		const high = 14 + part * 34;
		return (
			<Svg
				viewBox="0 0 220 112"
				width={width}
				height={width * 0.51}
				accessibilityRole="image"
				accessibilityLabel={label}
			>
				{[0, 1, 2, 3, 4].map((n) => (
					<G key={n} x={30 + n * 40}>
						<Path d="M-15 70h30l-3 36a4 4 0 0 1-4 4H-8a4 4 0 0 1-4-4z" fill={plan ? c.line : c.soil} />
						<Ellipse cx={0} cy={70} rx={15} ry={4} fill={plan ? c.white : c.maizeDark} />
						{!plan && !gone.has(n) && (
							<>
								<Path d={`M-1.6 70V${70 - high}h3.2V70z`} fill={c.maizeDark} />
								{[0.45, 0.72, 1].map((at) => (
									<G key={at} y={70 - high * at} scale={(0.5 + part * 0.5) * (1.15 - at * 0.25)}>
										<Path d="M0 2C-9 3-17-2-19-9-9-11-2-6 0 2z" fill={leaf} />
										<Path d="M0 2C9 3 17-2 19-9 9-11 2-6 0 2z" fill={leaf} />
										{at === 1 && <Path d="M0 2C-6-4-6-14 0-20 6-14 6-4 0 2z" fill={leaf} />}
									</G>
								))}
							</>
						)}
					</G>
				))}
			</Svg>
		);
	}
	const empty = new Set(
		Array.from({ length: Math.round((1 - full(one)) * 27) }, (_, n) => (n * 11 + 4) % 27),
	);
	return (
		<Svg
			viewBox="0 0 220 112"
			width={width}
			height={width * 0.51}
			accessibilityRole="image"
			accessibilityLabel={label}
		>
			<Path d="M26 34h168l20 64a8 8 0 0 1-8 10H14a8 8 0 0 1-8-10z" fill={plan ? c.line : c.beetroot} />
			{Array.from({ length: 27 }, (_, n) => {
				const row = Math.floor(n / 9);
				const x = 110 + ((n % 9) - 4) * (17.6 + row * 1.7);
				const y = 45 + row * 22;
				return (
					<G key={n}>
						<Ellipse cx={x} cy={y} rx={6.6 + row * 0.5} ry={4.4 + row * 0.3} fill={plan ? c.white : c.soil} />
						{!plan && !empty.has(n) && (
							<G x={x} y={y} scale={0.3 + part * 0.9}>
								<Path d="M-1.1 1V-11h2.2V1z" fill={leaf} />
								<Path d="M0-9C-10-9-12-16-12-21-4-21 0-16 0-9z" fill={leaf} />
								<Path d="M0-11C10-11 12-18 12-23 4-23 0-18 0-11z" fill={leaf} />
								{part > 0.55 && <Path d="M0-14C-6-17-6-25 0-32 6-25 6-17 0-14z" fill={leaf} />}
							</G>
						)}
					</G>
				);
			})}
		</Svg>
	);
}

const standing = (one: BatchOne, today: string) =>
	one.state === 'planned'
		? `Sow ${inDays(one.sow, today)}`
		: one.state === 'ready'
			? one.old < today
				? 'Too old to plant'
				: `Plant before ${shortDay(one.old)}`
			: one.state === 'stopped'
				? 'These plants cannot leave'
				: one.ready > today
					? `Ready ${inDays(one.ready, today)}`
					: 'Ready for the check';

/** The jobs of today, or what waits for the check. */
export function Nursery({ go }: { go: Go }) {
	const { store, sync } = useField();
	const known = useStored((one) => one.nursery());
	const [open, setOpen] = useState<Job | null>(null);
	const [scanning, setScanning] = useState(false);
	const [code, setCode] = useState('');
	const [problem, setProblem] = useState('');
	if (!known) return <Frame go={go}>{null}</Frame>;
	const today = dayOf();
	const jobs = known.write ? jobsOf(known.batches, known.places, today) : [];
	const checks = known.release ? toCheck(known.batches, today) : [];
	const batchOf = (id: string | null) => known.batches.find((one) => one.id === id);
	const placeOf = (id: string | null) => known.places.find((one) => one.id === id);
	const save = (work: NurseryWork) => {
		setOpen(null);
		void store.grow(work).then(sync);
	};
	const find = (text: string) => {
		setScanning(false);
		const number = batchCode(text);
		const one = known.batches.find((it) => it.code === number);
		if (one) return go({ name: 'batch', id: one.id });
		setProblem(number ? `${number} is not on this phone.` : 'The number looks like B-4K7M-2QXR.');
	};
	const one = batchOf(open?.batch ?? null);
	return (
		<Frame go={go}>
			<View style={{ gap: 14 }}>
				<Head
					title={known.write ? (known.nurseries[0]?.name ?? 'Nursery') : 'Check plants'}
					onBack={() => go({ name: 'home' })}
				/>
				{known.write && (
					<Txt size={19}>
						{jobs.length === 0
							? 'Everything is done for today.'
							: `${jobs.length} ${jobs.length === 1 ? 'job' : 'jobs'} today. Water first.`}
					</Txt>
				)}
				{known.release && !known.write && (
					<Txt size={19}>
						{checks.length === 0
							? 'Nothing waits for you.'
							: 'Press on plants to look at them. Only strong ones leave.'}
					</Txt>
				)}
				{(known.write ? jobs : checks).length === 0 && (
					<View
						style={{ alignItems: 'center', backgroundColor: c.spinachSoft, borderRadius: 28, padding: 30 }}
					>
						<Picture name="star" size={110} />
					</View>
				)}
				{jobs.map((job) => {
					const words = say(job, batchOf(job.batch), placeOf(job.place));
					const water = job.kind === 'water';
					return (
						<View
							key={`${job.kind}${job.batch ?? job.place}${job.step}`}
							style={{
								borderRadius: 28,
								backgroundColor: water ? c.waterSoft : c.maizeSoft,
								padding: 16,
								gap: 14,
							}}
						>
							<View style={{ flexDirection: 'row', gap: 14, alignItems: 'center' }}>
								<View style={{ backgroundColor: c.white, borderRadius: 20, padding: 10 }}>
									<Picture name={picture(words.picture)} size={60} />
								</View>
								<View style={{ flex: 1, gap: 2 }}>
									<Txt w="bold" size={22}>
										{words.title}
									</Txt>
									<Txt size={17}>{words.text}</Txt>
									{job.late > 0 && (
										<Chip kind="bad">{`${job.late} ${job.late === 1 ? 'day' : 'days'} late`}</Chip>
									)}
								</View>
							</View>
							<Btn
								icon={Check}
								tone={water ? 'soil' : 'main'}
								label={`${words.go}: ${words.title}`}
								onPress={() =>
									water && job.place
										? save({ kind: 'nursery.water', data: { at: job.place, day: today } })
										: setOpen(job)
								}
							>
								{words.go}
							</Btn>
						</View>
					);
				})}
				{!known.write &&
					checks.map((row) => (
						<Row
							key={row.id}
							one={row}
							place={placeOf(row.place)?.name}
							today={today}
							onPress={() => go({ name: 'batch', id: row.id })}
						/>
					))}

				<View style={{ marginTop: 14 }}>
					<Title size={25}>Find a batch</Title>
				</View>
				{canScan && (
					<Btn
						tone="soil"
						icon={ScanLine}
						onPress={() => {
							setProblem('');
							setScanning(true);
						}}
					>
						Scan a label
					</Btn>
				)}
				<Field
					label="Number on the label"
					value={code}
					autoCapitalize="characters"
					autoCorrect={false}
					onChangeText={(text) => {
						setCode(text);
						setProblem('');
						if (batchCode(text)) find(text);
					}}
				/>
				{problem !== '' && <Problem>{problem}</Problem>}

				{known.places.map((place) => {
					const here = known.batches.filter((row) => row.place === place.id);
					if (here.length === 0) return null;
					return (
						<View key={place.id} style={{ gap: 10, marginTop: 10 }}>
							<View style={{ flexDirection: 'row', alignItems: 'center', gap: 12 }}>
								<Picture name={picture(kinds[place.kind].picture)} size={42} />
								<Title size={25}>{place.name}</Title>
							</View>
							{here.map((row) => (
								<Row key={row.id} one={row} today={today} onPress={() => go({ name: 'batch', id: row.id })} />
							))}
						</View>
					);
				})}
			</View>
			<Sheet open={scanning} title="Hold the label here" onClose={() => setScanning(false)}>
				{scanning && <ScanCard read={batchCode} onFound={find} />}
			</Sheet>
			<Sheet
				open={open !== null && one !== undefined}
				title={open && one ? say(open, one, placeOf(one.place)).title : ''}
				onClose={() => setOpen(null)}
			>
				{open && one && open.kind !== 'water' && (
					<Form
						about={open.kind === 'harden' ? 'move' : open.kind}
						step={open.step}
						one={one}
						known={known}
						save={save}
					/>
				)}
			</Sheet>
		</Frame>
	);
}

function Row({
	one,
	place,
	today,
	onPress,
}: {
	one: BatchOne;
	place?: string;
	today: string;
	onPress: () => void;
}) {
	return (
		<Pressable
			accessibilityRole="button"
			accessibilityLabel={`${one.name}, ${standing(one, today)}, ${one.code}`}
			onPress={onPress}
			style={({ pressed }) => ({
				flexDirection: 'row',
				alignItems: 'center',
				gap: 14,
				borderRadius: 26,
				borderWidth: 2,
				borderColor: c.line,
				padding: 12,
				backgroundColor: pressed ? c.mist : c.white,
			})}
		>
			<View
				style={{
					backgroundColor:
						one.state === 'stopped' ? c.tomatoSoft : one.state === 'ready' ? c.spinachSoft : c.maizeSoft,
					borderRadius: 20,
					paddingHorizontal: 8,
					paddingTop: 10,
					paddingBottom: 4,
				}}
			>
				<Tray one={one} today={today} width={104} />
			</View>
			<View style={{ flex: 1 }}>
				<Txt w="bold" size={21}>
					{one.name}
				</Txt>
				<Txt size={17}>{standing(one, today)}</Txt>
				<Txt size={17}>{one.counted ? plants(one.alive) : trays(one.trays, one.way.cells)}</Txt>
				{place && <Txt size={17}>{place}</Txt>}
			</View>
		</Pressable>
	);
}

const actions: [About, string, string][] = [
	['count', 'Count', 'tray'],
	['feed', 'Feed', 'feed'],
	['move', 'Move', 'house'],
	['spray', 'Spray', 'spray'],
	['lose', 'Plants are gone', 'dry'],
];

/** One batch: how it stands, and what can be written down. */
export function Batch({ go, id }: { go: Go; id: string }) {
	const { store, sync } = useField();
	const known = useStored((one) => one.nursery());
	const [open, setOpen] = useState<About | null>(null);
	if (!known) return <Frame go={go}>{null}</Frame>;
	const today = dayOf();
	const one = known.batches.find((row) => row.id === id);
	const back = () => go({ name: 'nursery' });
	if (!one)
		return (
			<Frame go={go}>
				<Head title="This batch is finished" onBack={back} />
			</Frame>
		);
	const save = (work: NurseryWork, photo: string | null = null) => {
		setOpen(null);
		void store.grow(work, photo).then(sync);
		if (work.kind === 'nursery.check') back();
	};
	const waits = toCheck([one], today).length > 0;
	return (
		<Frame go={go}>
			<View style={{ gap: 16 }}>
				<Head title={one.name} onBack={back} />
				<View
					style={{
						borderRadius: 32,
						padding: 18,
						gap: 8,
						backgroundColor:
							one.state === 'stopped' ? c.tomatoSoft : one.state === 'ready' ? c.spinachSoft : c.mist,
					}}
				>
					<View style={{ alignItems: 'center' }}>
						<Tray one={one} today={today} width={270} />
					</View>
					<Title size={30}>{one.counted ? plants(one.alive) : trays(one.trays, one.way.cells)}</Title>
					<Txt size={19}>{standing(one, today)}</Txt>
					<Chip kind={states[one.state].kind}>{states[one.state].name}</Chip>
					<Txt>
						{[
							known.places.find((row) => row.id === one.place)?.name,
							one.variety,
							one.sown && `sown ${shortDay(one.sown)}`,
							one.code,
						]
							.filter(Boolean)
							.join(', ')}
					</Txt>
					{one.safe && (
						<View style={{ flexDirection: 'row', alignItems: 'center', gap: 10 }}>
							<Picture name="spray" size={38} />
							<Txt w="bold" style={{ flex: 1 }}>{`Spray on it until ${shortDay(one.safe)}`}</Txt>
						</View>
					)}
				</View>
				{known.release && waits && <CheckForm one={one} save={save} />}
				{known.write && one.state !== 'planned' && (
					<>
						<Title size={25}>Write down</Title>
						<Tiles>
							{actions.map(([about, name, art]) => (
								<Tile key={about} name={art} text={name} onPress={() => setOpen(about)} />
							))}
						</Tiles>
					</>
				)}
				{known.write && one.state === 'planned' && (
					<Btn icon={Check} onPress={() => setOpen('sow')}>
						Sow now
					</Btn>
				)}
			</View>
			<Sheet
				open={open !== null}
				title={
					open === 'sow'
						? `Sow ${one.name.toLowerCase()}`
						: (actions.find(([about]) => about === open)?.[1] ?? '')
				}
				onClose={() => setOpen(null)}
			>
				{open && <Form key={open} about={open} step={null} one={one} known={known} save={save} />}
			</Sheet>
		</Frame>
	);
}

function Form({
	about,
	step,
	one,
	known,
	save,
}: {
	about: About;
	step: string | null;
	one: BatchOne;
	known: Known;
	save: (work: NurseryWork) => void;
}) {
	const seed = known.lots.filter((row) => row.crop === one.crop && row.nursery === one.nursery && !row.old);
	const places = known.places.filter((row) => row.nursery === one.nursery && row.id !== one.place);
	const [lot, setLot] = useState(seed[0]?.id ?? '');
	const [place, setPlace] = useState(
		about === 'move' ? (places.find((row) => row.kind === 'shade')?.id ?? '') : '',
	);
	const [day, setDay] = useState(dayOf());
	const [amount, setAmount] = useState(about === 'sow' ? String(one.trays) : '');
	const [reason, setReason] = useState('');
	const [spray, setSpray] = useState('');
	const [wait, setWait] = useState('');
	const [problem, setProblem] = useState('');
	const n = Number(amount);
	const counts = about === 'count' || step === 'look';
	const most = about === 'count' ? one.seeds : one.alive;
	const chosen = seed.find((row) => row.id === lot);
	const batch = one.id;
	const press = () => {
		if (about === 'sow') {
			if (!chosen) return setProblem('Choose the seed.');
			if (n < 1) return setProblem('Write how many trays.');
			if (n * one.way.cells > chosen.left)
				return setProblem(
					`Only ${number(chosen.left)} seeds are left. That is enough for ${Math.floor(chosen.left / one.way.cells)}.`,
				);
		}
		if ((about === 'sow' || about === 'move') && !place) return setProblem('Choose a place.');
		if ((counts || about === 'lose') && amount === '') return setProblem('Write how many plants.');
		if (about === 'lose' && n < 1) return setProblem('Write how many plants.');
		if ((counts || about === 'lose') && n > most)
			return setProblem(`There are only ${number(most)}. Count again.`);
		if (about === 'lose' && !reason) return setProblem('Choose why.');
		if (about === 'spray' && !spray.trim()) return setProblem('Write the name on the bottle.');
		if (about === 'spray' && wait === '') return setProblem('Write the waiting days on the bottle.');
		if (about === 'sow') return save({ kind: 'nursery.sow', data: { batch, lot, place, trays: n, day } });
		if (about === 'move') return save({ kind: 'nursery.move', data: { batch, place, day } });
		if (about === 'count') return save({ kind: 'nursery.count', data: { batch, alive: n, day } });
		if (about === 'step')
			return save({
				kind: 'nursery.step',
				data: { batch, step: step ?? '', alive: counts ? n : null, day },
			});
		if (about === 'lose') return save({ kind: 'nursery.lose', data: { batch, plants: n, reason, day } });
		if (about === 'spray')
			return save({
				kind: 'nursery.spray',
				data: { batch, spray: spray.trim(), wait: Number(wait), day },
			});
		save({ kind: 'nursery.feed', data: { batch, day } });
	};
	if (about === 'sow' && seed.length === 0)
		return (
			<Txt
				size={20}
			>{`There is no good seed of ${one.name.toLowerCase()} in the store. Ask the nursery manager.`}</Txt>
		);
	return (
		<>
			{about === 'sow' && (
				<>
					<Txt w="bold">Number on the packet</Txt>
					{seed.map((row) => (
						<Btn key={row.id} tone={row.id === lot ? 'soil' : 'quiet'} onPress={() => setLot(row.id)}>
							{`${row.number}, ${number(row.left)} seeds`}
						</Btn>
					))}
					<Field
						label={one.way.cells === 1 ? 'How many bags?' : 'How many trays?'}
						keyboardType="number-pad"
						value={amount}
						onChangeText={(text) => setAmount(digits(text))}
						help={`${number(n * one.way.cells)} seeds`}
					/>
				</>
			)}
			{(about === 'sow' || about === 'move') && (
				<>
					<Txt w="bold">Where?</Txt>
					<Tiles>
						{places.map((row) => (
							<Tile
								key={row.id}
								name={kinds[row.kind].picture}
								text={row.name}
								on={place === row.id}
								onPress={() => {
									setPlace(row.id);
									setProblem('');
								}}
							/>
						))}
					</Tiles>
				</>
			)}
			{counts && one.way.cells > 1 && (
				<Txt size={19}>{`Count three trays. Take the middle one times ${number(one.trays)}.`}</Txt>
			)}
			{(counts || about === 'lose') && (
				<Field
					label={about === 'lose' ? 'How many plants are gone?' : 'Good plants'}
					keyboardType="number-pad"
					value={amount}
					onChangeText={(text) => {
						setAmount(digits(text));
						setProblem('');
					}}
					help={`Of ${number(most)}`}
				/>
			)}
			{about === 'step' && !counts && <Txt size={20}>{`Is this done for all ${plants(one.alive)}?`}</Txt>}
			{about === 'lose' && (
				<>
					<Txt w="bold">Why?</Txt>
					<Tiles>
						{Object.entries(losses).map(([key, row]) => (
							<Tile
								key={key}
								name={row.picture}
								text={row.name}
								on={reason === key}
								onPress={() => {
									setReason(key);
									setProblem('');
								}}
							/>
						))}
					</Tiles>
				</>
			)}
			{about === 'spray' && (
				<>
					{known.sprays.slice(0, 12).map((row) => (
						<Btn
							key={row.name}
							tone={spray === row.name ? 'soil' : 'quiet'}
							onPress={() => {
								setSpray(row.name);
								setWait(String(row.wait));
							}}
						>
							{row.name}
						</Btn>
					))}
					<Field label="Name on the bottle" value={spray} onChangeText={setSpray} />
					<Field
						label="Waiting days on the label"
						keyboardType="number-pad"
						value={wait}
						onChangeText={(text) => setWait(digits(text))}
						help="They go along with the plants to the farmer."
					/>
				</>
			)}
			<Days day={day} onChange={setDay} back={[0, 1, 2, 3]} title="When?" />
			{problem !== '' && <Problem>{problem}</Problem>}
			<Btn icon={Check} onPress={press}>
				{about === 'step' && !counts ? 'Yes, it is done' : 'Save'}
			</Btn>
		</>
	);
}

/** Five looks at the plants, each good or not good. */
function CheckForm({
	one,
	save,
}: {
	one: BatchOne;
	save: (work: NurseryWork, photo: string | null) => void;
}) {
	const [marks, setMarks] = useState<Partial<Marks>>({});
	const [note, setNote] = useState('');
	const [photo, setPhoto] = useState<string | null>(null);
	const [problem, setProblem] = useState('');
	const all = Object.keys(points).every((key) => key in marks);
	const bad = Object.values(marks).includes(false);
	const send = (result: 'yes' | 'later' | 'no') => {
		if (result === 'yes' && !one.counted)
			return setProblem('Nobody counted these plants yet. Ask a nursery worker.');
		if (result !== 'yes' && !note.trim()) return setProblem('Write what is wrong, in a few words.');
		save(
			{
				kind: 'nursery.check',
				data: { batch: one.id, id: newId(), points: marks as Marks, result, note: note.trim() || null },
			},
			photo,
		);
	};
	return (
		<View style={{ gap: 12 }}>
			{Object.entries(points).map(([key, point]) => (
				<View key={key} style={{ borderRadius: 26, backgroundColor: c.mist, padding: 14, gap: 12 }}>
					<View style={{ flexDirection: 'row', alignItems: 'center', gap: 14 }}>
						<Picture name={picture(point.picture)} size={56} />
						<View style={{ flex: 1 }}>
							<Txt w="bold" size={21}>
								{point.name}
							</Txt>
							<Txt size={17}>{point.ask}</Txt>
						</View>
					</View>
					<View style={{ flexDirection: 'row', gap: 10 }}>
						{([true, false] as const).map((good) => {
							const on = marks[key as keyof Marks] === good;
							const Icon = good ? Check : X;
							return (
								<Pressable
									key={String(good)}
									accessibilityRole="radio"
									aria-checked={on}
									accessibilityLabel={`${point.name}: ${good ? 'good' : 'not good'}`}
									onPress={() => {
										setMarks({ ...marks, [key]: good });
										setProblem('');
									}}
									style={{
										flex: 1,
										minHeight: 62,
										borderRadius: 18,
										borderWidth: 3,
										borderColor: on ? (good ? c.spinach : c.tomato) : c.soilSoft,
										backgroundColor: on ? (good ? c.spinach : c.tomato) : c.white,
										alignItems: 'center',
										justifyContent: 'center',
									}}
								>
									<Icon size={34} strokeWidth={3} color={on ? c.white : c.soil} />
								</Pressable>
							);
						})}
					</View>
				</View>
			))}
			{all && bad && <Field label="What is wrong?" maxLength={300} value={note} onChangeText={setNote} />}
			{all && (
				<Btn
					tone="quiet"
					icon={photo ? Check : Camera}
					onPress={async () => {
						const taken = await takePhoto('plant');
						if (taken === 'not-allowed')
							setProblem('The camera is closed. Allow it in the settings of your phone.');
						else if (taken) setPhoto(taken);
					}}
				>
					{photo ? 'The photo is ready' : 'Photo of the plants'}
				</Btn>
			)}
			{problem !== '' && <Problem>{problem}</Problem>}
			{all && !bad && (
				<Btn icon={Check} onPress={() => send('yes')}>
					They may leave
				</Btn>
			)}
			{all && bad && (
				<>
					<Btn tone="soil" icon={Clock} onPress={() => send('later')}>
						Look again in 3 days
					</Btn>
					<Btn tone="danger" icon={Hand} onPress={() => send('no')}>
						Stop these plants
					</Btn>
				</>
			)}
		</View>
	);
}
