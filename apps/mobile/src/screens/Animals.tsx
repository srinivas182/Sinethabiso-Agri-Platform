import { Camera, Check, Hand, Pill, Plus, TriangleAlert } from 'lucide-react-native';
import { useState } from 'react';
import { View } from 'react-native';
import type { Go } from '@/App';
import { groupStage, lastDays } from '@/core/animals';
import type { AnimalKind, AnimalWork, Group, News } from '@/core/types';
import { newId } from '@/platform/random';
import { takePhoto } from '@/platform/things';
import { useField, useStored } from '@/state';
import { Btn, Chip, Field, Head, Picture, Problem, Title, Txt } from '@/ui/parts';
import { c } from '@/ui/theme';
import { Days, Ring, Tile, Tiles } from './FarmParts';
import { Frame, Sheet } from './Frame';
import { dayOf, jobs, kilos, picture, shortDay, sick, waters } from './words';

const number = (text: string) => text.replace(/\D/g, '');
const decimal = (text: string) => Number(text.replace(',', '.')) || null;
const birds = (count: number, kind: AnimalKind) =>
	`${count} ${kind.type === 'fish' ? 'fish' : count === 1 ? 'bird' : 'birds'}`;
const titles = {
	eggs: 'How many eggs?',
	feed: 'Feed',
	dead: 'How many died?',
	sold: 'How many were sold?',
	pond: 'How is the water?',
	medicine: 'What did they get?',
	problem: 'What do you see?',
	end: 'Why does it end?',
};
type What = keyof typeof titles;
type Save = (work: AnimalWork, photo?: string | null) => void;
interface FormProps {
	farmer: string;
	one: Group;
	kind: AnimalKind;
	book: News['animals'];
	save: Save;
}

export function Animals({ go, id }: { go: Go; id: string }) {
	const { store, sync } = useField();
	const farmer = useStored((one) => one.farmer(id), [id]);
	const book = useStored((one) => one.news('animals'));
	const write = useStored(async (one) => JSON.parse((await one.meta('me')) ?? '{}').write !== false) ?? true;
	const [open, setOpen] = useState<{ what: What; one: Group; kind: AnimalKind } | 'add' | null>(null);
	if (!farmer || !book) return <Frame go={go}>{null}</Frame>;
	const groups = farmer.animals ?? [];
	const close = () => setOpen(null);
	const save: Save = (work, photo = null) => {
		close();
		void store.farm(work, photo).then(sync);
	};
	// The flock as it is now, and not as it was when the button was pressed.
	const one = open && open !== 'add' ? (groups.find((row) => row.id === open.one.id) ?? open.one) : null;
	const form = open && open !== 'add' && one ? { farmer: id, one, kind: open.kind, book, save } : null;
	const what = open && open !== 'add' ? open.what : null;
	return (
		<Frame go={go}>
			<View style={{ gap: 14 }}>
				<Head title={`Animals of ${farmer.name}`} onBack={() => go({ name: 'farmer', id })} />
				{write && (
					<Btn icon={Plus} onPress={() => setOpen('add')}>
						Add animals
					</Btn>
				)}
				{groups.length === 0 && (
					<View
						style={{ alignItems: 'center', gap: 10, backgroundColor: c.mist, borderRadius: 28, padding: 26 }}
					>
						<Picture name="hen" size={100} />
						<Txt w="bold" size={20} center>
							Write down which animals there are. Then one touch a day is enough.
						</Txt>
					</View>
				)}
				{groups.map((one) => {
					const kind = book.kinds.find((row) => row.id === one.animals);
					return (
						kind && (
							<GroupCard
								key={one.id}
								one={one}
								kind={kind}
								onOpen={write ? (next) => setOpen({ what: next, one, kind }) : undefined}
							/>
						)
					);
				})}
			</View>
			<Sheet open={open === 'add'} title="Which animals?" onClose={close}>
				{open === 'add' && <Add farmer={id} kinds={book.kinds} save={save} />}
			</Sheet>
			<Sheet open={what !== null} title={what ? titles[what] : ''} onClose={close}>
				{form && (what === 'eggs' || what === 'dead' || what === 'sold') && <Count what={what} {...form} />}
				{form && what === 'feed' && <Feed {...form} />}
				{form && what === 'pond' && <Pond {...form} />}
				{form && what === 'medicine' && <Medicine {...form} />}
				{form && what === 'problem' && <See {...form} />}
				{form &&
					what === 'end' &&
					[
						['finished', 'All are sold or eaten'],
						['lost', 'All are lost'],
						['mistake', 'It was a mistake'],
					].map(([reason, name]) => (
						<Btn
							key={reason}
							tone="quiet"
							onPress={() =>
								save({
									kind: 'animals.end',
									data: { farmer: id, group: form.one.id, reason: String(reason) },
								})
							}
						>
							{String(name)}
						</Btn>
					))}
			</Sheet>
		</Frame>
	);
}

/** Two weeks of eggs. A day that nobody wrote down is a small dot, and never a zero. */
function Bars({ one, today, look }: { one: Group; today: string; look: string }) {
	const most = Math.max(1, ...Object.values(one.eggDays));
	return (
		<View
			accessibilityRole="image"
			accessibilityLabel={`Eggs of the last two weeks: ${Object.values(one.eggDays).join(', ')}`}
			style={{
				flexDirection: 'row',
				alignItems: 'flex-end',
				gap: 4,
				height: 76,
				borderRadius: 18,
				backgroundColor: c.white,
				padding: 10,
			}}
		>
			{lastDays(today).map((day) => {
				const count = one.eggDays[day];
				return (
					<View key={day} style={{ flex: 1, alignItems: 'center' }}>
						<View
							style={
								count === undefined
									? { width: 6, height: 6, borderRadius: 3, backgroundColor: c.line }
									: {
											width: '100%',
											height: Math.max(4, (count / most) * 56),
											borderRadius: 5,
											backgroundColor: look,
										}
							}
						/>
					</View>
				);
			})}
		</View>
	);
}

const told = (row: Group['diary'][number], kind: AnimalKind) => {
	const count = row.count ?? 0;
	if (row.kind === 'eggs') return `${count} eggs${row.early ? ', thrown away' : ''}`;
	if (row.kind === 'dead') return `${birds(count, kind)} died`;
	if (row.kind === 'sold') return `${birds(count, kind)} sold${row.early ? ', too early' : ''}`;
	if (row.kind === 'pond')
		return `Water: ${waters[row.colour ?? '']?.name.toLowerCase()}${row.temperature ? `, ${row.temperature} °C` : ''}`;
	return [jobs[row.kind]?.name, row.medicine ?? (row.kg && kilos(row.kg))].filter(Boolean).join(': ');
};

function Warning({ look, front, text }: { look: string; front: string; text: string }) {
	return (
		<View
			accessibilityRole="alert"
			style={{
				flexDirection: 'row',
				alignItems: 'center',
				gap: 12,
				borderRadius: 20,
				padding: 14,
				backgroundColor: look,
			}}
		>
			<TriangleAlert size={28} color={front} />
			<Txt w="bold" size={19} color={front} style={{ flex: 1 }}>
				{text}
			</Txt>
		</View>
	);
}

function GroupCard({ one, kind, onOpen }: { one: Group; kind: AnimalKind; onOpen?: (what: What) => void }) {
	const today = dayOf();
	const { part, left, now, wait, many, fewer } = groupStage(one, kind, today);
	const eggs = kind.type === 'eggs';
	const bad = wait !== null || many;
	const say = wait
		? `Do not eat or sell ${eggs ? 'the eggs' : 'them'} before ${shortDay(wait)}`
		: eggs && now
			? one.eggDays[today] === undefined
				? 'No eggs yet today'
				: `${one.eggDays[today]} eggs today`
			: now
				? 'Big enough to sell'
				: left === null
					? 'Growing'
					: `${left > 13 ? `${Math.round(left / 7)} weeks` : `${left} days`} ${eggs ? 'until the first eggs' : 'to go'}`;
	const acts: What[] = [
		...(eggs ? (['eggs'] as const) : []),
		'feed',
		...(kind.type === 'fish' ? (['pond'] as const) : []),
		...(['dead', 'sold', 'medicine', 'problem', 'end'] as const),
	];
	const named = { problem: 'Problem', end: 'Finish' } as Record<string, string>;
	return (
		<View
			accessibilityLabel={one.name ?? kind.name.en}
			style={{
				gap: 12,
				borderRadius: 30,
				padding: 16,
				backgroundColor: bad ? c.tomatoSoft : now && !fewer ? c.spinachSoft : c.maizeSoft,
			}}
		>
			<View style={{ flexDirection: 'row', alignItems: 'center', gap: 14 }}>
				<Ring name={kind.picture} part={part} look={bad ? c.tomato : now ? c.spinach : c.maize} />
				<View style={{ flex: 1, gap: 2 }}>
					<Txt w="bold" size={22} accessibilityRole="header">
						{`${one.number} ${kind.name.en?.toLowerCase()}`}
					</Txt>
					<View style={{ flexDirection: 'row', gap: 6 }}>
						{wait && <Hand size={22} color={c.tomatoDark} style={{ marginTop: 2 }} />}
						<Txt w="bold" size={19} style={{ flex: 1 }}>
							{say}
						</Txt>
					</View>
					{one.name && <Txt size={17}>{one.name}</Txt>}
				</View>
			</View>
			{many && (
				<Warning look={c.tomato} front={c.white} text={`${one.deadWeek} died this week. That is too many.`} />
			)}
			{fewer && !many && (
				<Warning
					look={c.maize}
					front={c.soil}
					text="Far fewer eggs than last week. Look at water, feed and health."
				/>
			)}
			{one.due && (
				<View
					style={{
						flexDirection: 'row',
						alignItems: 'center',
						gap: 12,
						borderRadius: 20,
						padding: 14,
						backgroundColor: c.white,
					}}
				>
					<Pill size={26} color={c.beetroot} />
					<Txt w="bold" size={18} style={{ flex: 1 }}>{`Time for the vaccine ${one.due}`}</Txt>
				</View>
			)}
			{eggs && Object.keys(one.eggDays).length > 0 && (
				<Bars one={one} today={today} look={wait ? c.tomato : c.maize} />
			)}
			{one.problems.map((row) => (
				<View
					key={row.id}
					style={{
						flexDirection: 'row',
						alignItems: 'center',
						gap: 10,
						backgroundColor: c.white,
						borderRadius: 18,
						padding: 10,
					}}
				>
					<Picture name={picture(sick[row.kind]?.picture ?? 'call')} size={38} />
					<View style={{ flex: 1 }}>
						<Txt w="bold">{sick[row.kind]?.name ?? 'Problem'}</Txt>
						{row.answer && (
							<Txt>
								{row.by}: {row.answer}
							</Txt>
						)}
					</View>
					{!row.answer && (
						<Chip middle kind={row.open ? 'wait' : 'good'}>
							{row.open ? 'Waiting' : 'Solved'}
						</Chip>
					)}
				</View>
			))}
			{onOpen && (
				<View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>
					{acts.map((what, n) => (
						<Btn
							key={what}
							small
							tone={n === 0 ? 'main' : 'quiet'}
							style={{ flexGrow: 1 }}
							label={`${named[what] ?? jobs[what]?.name}: ${one.name ?? kind.name.en}`}
							onPress={() => onOpen(what)}
						>
							{named[what] ?? jobs[what]?.name ?? what}
						</Btn>
					))}
				</View>
			)}
			{one.diary.slice(0, 4).map((row, n) => (
				<View
					key={`${row.day}${row.kind}${n}`}
					style={{ flexDirection: 'row', alignItems: 'center', gap: 10 }}
				>
					<Picture name={picture(jobs[row.kind]?.picture ?? 'feed')} size={28} />
					<Txt size={17} style={{ flex: 1 }}>
						{told(row, kind)}
					</Txt>
					<Txt size={16}>{shortDay(row.day)}</Txt>
				</View>
			))}
		</View>
	);
}

function Add({ farmer, kinds, save }: { farmer: string; kinds: AnimalKind[]; save: Save }) {
	const [kind, setKind] = useState<AnimalKind | null>(null);
	const [count, setCount] = useState('');
	const [weeks, setWeeks] = useState('');
	const [name, setName] = useState('');
	const [day, setDay] = useState(dayOf());
	const [problem, setProblem] = useState('');
	if (!kind)
		return (
			<Tiles>
				{kinds.map((one) => (
					<Tile key={one.id} name={one.picture} text={one.name.en ?? ''} onPress={() => setKind(one)} />
				))}
			</Tiles>
		);
	return (
		<>
			<View style={{ flexDirection: 'row', alignItems: 'center', gap: 12 }}>
				<Picture name={picture(kind.picture)} size={58} />
				<Title size={24}>{kind.name.en}</Title>
			</View>
			<Field
				label="How many?"
				keyboardType="number-pad"
				value={count}
				onChangeText={(text) => {
					setCount(number(text));
					setProblem('');
				}}
				error={problem || null}
			/>
			<Field
				label="How many weeks old?"
				keyboardType="number-pad"
				value={weeks}
				onChangeText={(text) => setWeeks(number(text))}
				help={
					kind.type === 'fish' ? 'Leave it empty for small fish.' : 'Leave it empty for chicks of one day.'
				}
			/>
			<Days day={day} onChange={setDay} back={[0, 1, 7, 14, 28, 56]} title="When did they come?" />
			<Field
				label={kind.type === 'fish' ? 'Name of the pond' : 'Name of the house'}
				placeholder="It can stay empty"
				value={name}
				onChangeText={setName}
				maxLength={60}
			/>
			<Btn
				icon={Check}
				onPress={() => {
					if (!Number(count)) return setProblem('Write how many.');
					save({
						kind: 'animals.add',
						data: {
							...{ farmer, id: newId(), animals: kind.id, name: name.trim() || null, day },
							...{ number: Number(count), weeks: Number(weeks) || null },
						},
					});
				}}
			>
				Save
			</Btn>
		</>
	);
}

const nothing = { count: null, broken: null, kg: null, temperature: null, colour: null };

function Count({ what, farmer, one, kind, save }: FormProps & { what: 'eggs' | 'dead' | 'sold' }) {
	const [count, setCount] = useState('');
	const [more, setMore] = useState('');
	const [day, setDay] = useState(dayOf());
	const [problem, setProblem] = useState('');
	const eggs = what === 'eggs';
	const safe = eggs ? one.eggsSafe : what === 'sold' ? one.meatSafe : null;
	const early = safe !== null && day < safe;
	const change = (text: string) => {
		setCount(number(text));
		setProblem('');
	};
	return (
		<>
			{early && safe && (
				<Warning
					look={c.tomato}
					front={c.white}
					text={
						eggs
							? `There is medicine in these eggs until ${shortDay(safe)}. Write them down and throw them away.`
							: `There is medicine in them until ${shortDay(safe)}. Nobody may eat or sell them.`
					}
				/>
			)}
			<Field
				label={eggs ? 'Eggs' : kind.type === 'fish' ? 'Fish' : 'Birds'}
				keyboardType="number-pad"
				value={count}
				onChangeText={change}
				error={problem || null}
				help={eggs && Number(count) > one.number ? 'More eggs than hens. Is this right?' : undefined}
				style={{ minHeight: 84, fontSize: 40, textAlign: 'center' }}
			/>
			<View style={{ flexDirection: 'row', gap: 8 }}>
				{(eggs ? [1, 10, 30] : [1, 5, 10]).map((plus) => (
					<Btn
						key={plus}
						small
						tone="quiet"
						style={{ flex: 1 }}
						onPress={() => change(String(Number(count) + plus))}
					>
						{`+ ${plus}`}
					</Btn>
				))}
			</View>
			{what !== 'dead' && (
				<Field
					label={eggs ? 'How many are broken?' : 'How many kg together?'}
					placeholder="It can stay empty"
					keyboardType={eggs ? 'number-pad' : 'decimal-pad'}
					value={more}
					onChangeText={(text) => setMore(eggs ? number(text) : text.replace(/[^\d.,]/g, ''))}
				/>
			)}
			<Days day={day} onChange={setDay} />
			<Btn
				icon={Check}
				tone={early && !eggs ? 'danger' : 'main'}
				onPress={() => {
					const many = Number(count);
					if (!many && (!eggs || count === '')) return setProblem('Write how many.');
					if (!eggs && many > one.number) return setProblem(`There are only ${one.number} now.`);
					if (eggs && many > Math.max(1, one.number) * 7) return setProblem('That is too many eggs.');
					if (eggs && Number(more) > many) return setProblem('More are broken than there are eggs.');
					save({
						kind: 'animals.day',
						data: {
							...{ ...nothing, farmer, group: one.id, kind: what, day, count: many },
							broken: eggs ? Number(more) || null : null,
							kg: eggs ? null : decimal(more),
						},
					});
				}}
			>
				{early ? (eggs ? 'Write and throw away' : 'They were sold too early') : 'Save'}
			</Btn>
		</>
	);
}

function Feed({ farmer, one, save }: FormProps) {
	const [kg, setKg] = useState('');
	const [day, setDay] = useState(dayOf());
	return (
		<>
			<View style={{ alignItems: 'center' }}>
				<Picture name="feed" size={96} />
			</View>
			<Field
				label="How many kg, if you know?"
				keyboardType="decimal-pad"
				value={kg}
				onChangeText={(text) => setKg(text.replace(/[^\d.,]/g, ''))}
			/>
			<Days day={day} onChange={setDay} />
			<Btn
				icon={Check}
				onPress={() =>
					save({
						kind: 'animals.day',
						data: { ...nothing, farmer, group: one.id, kind: 'feed', day, kg: decimal(kg) },
					})
				}
			>
				They got feed
			</Btn>
		</>
	);
}

function Pond({ farmer, one, save }: FormProps) {
	const [colour, setColour] = useState('');
	const [warm, setWarm] = useState('');
	const [problem, setProblem] = useState('');
	return (
		<>
			<Tiles>
				{Object.entries(waters).map(([key, water]) => (
					<Tile
						key={key}
						name={water.picture}
						text={water.name}
						on={colour === key}
						onPress={() => {
							setColour(key);
							setProblem('');
						}}
					/>
				))}
			</Tiles>
			<Field
				label="How warm, in °C?"
				placeholder="It can stay empty"
				keyboardType="decimal-pad"
				value={warm}
				onChangeText={(text) => {
					setWarm(text.replace(/[^\d.,]/g, ''));
					setProblem('');
				}}
			/>
			{problem !== '' && <Problem>{problem}</Problem>}
			<Btn
				icon={Check}
				onPress={() => {
					if (!colour) return setProblem('Choose the colour of the water.');
					if ((decimal(warm) ?? 0) > 45) return setProblem('Water is never so warm. Look again.');
					save({
						kind: 'animals.day',
						data: {
							...{ ...nothing, farmer, group: one.id, kind: 'pond', day: dayOf() },
							...{ colour, temperature: decimal(warm) },
						},
					});
				}}
			>
				Save
			</Btn>
		</>
	);
}

function Medicine({ farmer, one, kind, book, save }: FormProps) {
	const known = (name: string) => book.medicines.find((row) => row.name === name);
	const start = known(one.due ?? '');
	const [what, setWhat] = useState<'medicine' | 'vaccine'>(one.due ? 'vaccine' : 'medicine');
	const [name, setName] = useState(one.due ?? '');
	const [waitEggs, setWaitEggs] = useState(String(start?.waitEggs ?? ''));
	const [waitMeat, setWaitMeat] = useState(String(start?.waitMeat ?? ''));
	const [day, setDay] = useState(dayOf());
	const [problem, setProblem] = useState('');
	const eggs = kind.type === 'eggs';
	return (
		<>
			<View style={{ flexDirection: 'row', gap: 8 }}>
				{(['medicine', 'vaccine'] as const).map((key) => (
					<Btn
						key={key}
						small
						on={what === key}
						tone={what === key ? 'soil' : 'quiet'}
						style={{ flex: 1 }}
						onPress={() => setWhat(key)}
					>
						{jobs[key]?.name ?? key}
					</Btn>
				))}
			</View>
			{book.medicines.length > 0 && (
				<View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>
					{book.medicines.slice(0, 12).map((row) => (
						<Btn
							key={row.name}
							small
							on={name === row.name}
							tone={name === row.name ? 'soil' : 'quiet'}
							onPress={() => {
								setName(row.name);
								setWaitEggs(String(row.waitEggs));
								setWaitMeat(String(row.waitMeat));
								setProblem('');
							}}
						>
							{row.name}
						</Btn>
					))}
				</View>
			)}
			<Field
				label="Name on the label"
				value={name}
				maxLength={80}
				onChangeText={(text) => {
					setName(text);
					setProblem('');
				}}
			/>
			<View style={{ gap: 12, borderRadius: 24, padding: 14, backgroundColor: c.tomatoSoft }}>
				<Txt w="bold">Copy the waiting days from the label. A vet or the shop can help.</Txt>
				{eggs && (
					<Field
						label="Waiting days for eggs"
						keyboardType="number-pad"
						value={waitEggs}
						onChangeText={(text) => {
							setWaitEggs(number(text));
							setProblem('');
						}}
					/>
				)}
				<Field
					label={kind.type === 'fish' ? 'Waiting days for fish' : 'Waiting days for meat'}
					keyboardType="number-pad"
					value={waitMeat}
					onChangeText={(text) => {
						setWaitMeat(number(text));
						setProblem('');
					}}
				/>
			</View>
			<Days day={day} onChange={setDay} />
			{problem !== '' && <Problem>{problem}</Problem>}
			<Btn
				icon={Check}
				onPress={() => {
					if (!name.trim()) return setProblem('Write the name on the label.');
					if ((eggs && waitEggs === '') || waitMeat === '') return setProblem('Write the waiting days.');
					save({
						kind: 'animals.medicine',
						data: {
							...{ farmer, group: one.id, kind: what, day, medicine: name.trim() },
							...{ waitEggs: eggs ? Number(waitEggs) : null, waitMeat: Number(waitMeat) },
						},
					});
				}}
			>
				Save
			</Btn>
		</>
	);
}

function See({ farmer, one, kind, save }: FormProps) {
	const [what, setWhat] = useState('');
	const [note, setNote] = useState('');
	const [photo, setPhoto] = useState<string | null>(null);
	const [problem, setProblem] = useState('');
	const choices =
		kind.type === 'fish'
			? ['gasping', 'fish-spots', 'water', 'other']
			: ['cough', 'droppings', 'tired', ...(kind.type === 'eggs' ? ['few-eggs'] : []), 'animals', 'other'];
	return (
		<>
			<Tiles>
				{choices.map((key) => (
					<Tile
						key={key}
						name={sick[key]?.picture ?? 'call'}
						text={sick[key]?.name ?? key}
						on={what === key}
						onPress={() => {
							setWhat(key);
							setProblem('');
						}}
					/>
				))}
			</Tiles>
			<Btn
				tone="soil"
				icon={photo ? Check : Camera}
				onPress={async () => {
					const taken = await takePhoto('plant');
					if (taken === 'not-allowed')
						setProblem('The camera is closed. Allow it in the settings of your phone.');
					else if (taken) setPhoto(taken);
				}}
			>
				{photo ? 'The photo is ready' : 'Photo of the animals'}
			</Btn>
			<Field label="More words, if you like" value={note} onChangeText={setNote} maxLength={300} />
			{problem !== '' && <Problem>{problem}</Problem>}
			<Btn
				icon={Check}
				onPress={() => {
					if (!what) return setProblem('Choose a picture.');
					save(
						{
							kind: 'animals.problem',
							data: { farmer, id: newId(), group: one.id, kind: what, note: note.trim() || null },
						},
						photo,
					);
				}}
			>
				Ask for help
			</Btn>
		</>
	);
}
