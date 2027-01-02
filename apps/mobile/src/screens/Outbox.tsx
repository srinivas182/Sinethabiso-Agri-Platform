import { CircleCheck, RefreshCw, Trash2, TriangleAlert } from 'lucide-react-native';
import { useState } from 'react';
import { View } from 'react-native';
import type { Go } from '@/App';
import type { BringWork } from '@/core/bring';
import type { PlantWork, TripWork } from '@/core/giving';
import { cleanId } from '@/core/id-number';
import type { PayWork } from '@/core/money';
import type { NurseryWork } from '@/core/nursery';
import type { WorkRow } from '@/core/types';
import { useField, useStored } from '@/state';
import { Btn, Chip, Field, Head, Title, Txt } from '@/ui/parts';
import { c } from '@/ui/theme';
import { Frame, Sheet } from './Frame';
import { care, factNames, factText, jobs, kilos, purposeNames, seen, sick, states, when } from './words';

const nurseryWork: Record<NurseryWork['kind'], string> = {
	'nursery.water': 'Water',
	'nursery.sow': 'Sown',
	'nursery.feed': 'Feed',
	'nursery.spray': 'Spray',
	'nursery.count': 'Plants counted',
	'nursery.move': 'Moved',
	'nursery.step': 'Work on trees',
	'nursery.lose': 'Plants are gone',
	'nursery.check': 'Check of plants',
};
const givingWork: Record<(TripWork | PlantWork | BringWork)['kind'], string> = {
	'bring.load': 'Food in the car',
	'bring.hand': 'Food handed over',
	'bring.closed': 'Nobody was there',
	'trip.load': 'Loaded into the car',
	'trip.give': 'Handed over',
	'trip.stop': 'Stop finished',
	'wish.add': 'Wish for plants',
	'wish.gone': 'Wish taken away',
	'plants.planted': 'Planted',
	'plants.died': 'Plants died',
};
const payWork: Record<PayWork['kind'], string> = {
	'pay.way': 'Where the money goes',
	'pay.say': 'Yes or no to pay back',
	'pay.question': 'Question about a payment',
};
const isPay = (work: WorkRow): work is Extract<WorkRow, PayWork> => work.kind in payWork;
const isGiving = (work: WorkRow): work is Extract<WorkRow, TripWork | PlantWork | BringWork> =>
	work.kind in givingWork;
const isNursery = (work: WorkRow): work is Extract<WorkRow, NurseryWork> => work.kind in nurseryWork;
const what = (work: WorkRow, lessons: Record<string, string>) => {
	if (work.kind === 'training.add') return 'New training day';
	if (work.kind === 'training.done') return 'Training finished';
	if (work.kind === 'training.came')
		return `${work.data.came ? 'Came to' : 'Did not come to'}: ${lessons[work.data.lesson] ?? 'training'}`;
	if (work.kind === 'lesson.done') return `Answers: ${lessons[work.data.lesson] ?? 'lesson'}`;
	if (work.kind === 'plot.add') return `New plot: ${work.data.name}`;
	if (work.kind === 'planting.add') return 'New planting';
	if (work.kind === 'planting.end') return 'Planting finished';
	if (work.kind === 'crop.harvest') return `${kilos(work.data.kg)} picked`;
	if (work.kind === 'crop.care') return `Care: ${care[work.data.kind]?.name}`;
	if (work.kind === 'crop.problem') return `Help: ${seen[work.data.kind]?.name}`;
	if (work.kind === 'cost.add') return 'Cost';
	if (work.kind === 'ask.send') return 'Your question';
	if (work.kind === 'ask.reply') return 'Your answer';
	if (work.kind === 'ask.pass') return 'Question for an expert';
	if (work.kind === 'ask.helped') return 'Did it help';
	if (work.kind === 'yes.say') return work.data.yes ? 'Your yes' : 'Your no';
	if (isPay(work)) return payWork[work.kind];
	if (isGiving(work)) return givingWork[work.kind];
	if (isNursery(work)) return nurseryWork[work.kind];
	if (work.kind === 'weigh.add')
		return `${work.data.crates.length} ${work.data.crates.length === 1 ? 'crate' : 'crates'} weighed. Slip ${work.data.number}`;
	if (work.kind === 'weigh.change') return `Slip ${work.data.number} is wrong`;
	if (work.kind === 'weigh.grade')
		return work.data.grade === 'refused' ? 'Refused' : `Grade ${work.data.grade}`;
	if (work.kind === 'visit.add') return `Visit: ${states[work.data.state].name}`;
	if (work.kind === 'job.done') return 'Job is done';
	if (work.kind === 'privacy.ask') return 'Privacy request';
	if (work.kind === 'photo.ask') return 'Ask the photo AI';
	if (work.kind === 'photo.decide') return 'Answer about a plant';
	if (work.kind === 'animals.add') return `${work.data.number} new animals`;
	if (work.kind === 'animals.end') return 'Animals finished';
	if (work.kind === 'animals.problem') return `Help: ${sick[work.data.kind]?.name}`;
	if (work.kind === 'animals.medicine') return `${jobs[work.data.kind]?.name}: ${work.data.medicine}`;
	if (work.kind === 'animals.day')
		return [jobs[work.data.kind]?.name, work.data.count ?? (work.data.kg && kilos(work.data.kg))]
			.filter(Boolean)
			.join(': ');
	return facts(work);
};
const facts = (work: Extract<WorkRow, { kind: `farmer.${string}` }>) =>
	work.kind === 'farmer.add'
		? 'New farmer'
		: work.kind === 'farmer.answer'
			? `Answer: ${purposeNames[work.data.purpose]}`
			: `Changed: ${Object.keys(work.data.now)
					.map((key) => factNames[key]?.toLowerCase())
					.join(', ')}`;

/** Two people changed the same thing. We show both, and the person in the field decides. */
function Conflict({ work, name }: { work: WorkRow; name: string }) {
	const { store, sync } = useField();
	if (work.kind !== 'farmer.change') return null;
	const choose = (mine: boolean) => void store.choose(work.id, mine).then(sync);
	return (
		<View style={{ borderWidth: 3, borderColor: c.maize, borderRadius: 26, padding: 18, gap: 14 }}>
			<Title size={23}>{name}: which one is right?</Title>
			<Txt>Somebody else changed this too.</Txt>
			{Object.entries(work.here ?? {}).map(([key, theirs]) => (
				<View key={key} style={{ gap: 8 }}>
					<Txt w="bold">{factNames[key]}</Txt>
					<View style={{ flexDirection: 'row', gap: 10 }}>
						{[
							['You wrote', work.data.now[key as keyof typeof work.data.now], c.spinachSoft],
							['They wrote', theirs, c.waterSoft],
						].map(([who, value, back]) => (
							<View
								key={String(who)}
								style={{ flex: 1, backgroundColor: String(back), borderRadius: 18, padding: 14 }}
							>
								<Txt size={16}>{String(who)}</Txt>
								<Txt w="bold" size={23}>
									{factText(value)}
								</Txt>
							</View>
						))}
					</View>
				</View>
			))}
			<Btn onPress={() => choose(true)}>Mine is right</Btn>
			<Btn tone="quiet" onPress={() => choose(false)}>
				Theirs is right
			</Btn>
		</View>
	);
}

function Refused({ work, name, text }: { work: WorkRow; name: string; text: string }) {
	const { store, sync } = useField();
	const add = work.kind === 'farmer.add' ? work : null;
	const [number, setNumber] = useState(add?.data.id_number ?? '');
	const [sure, setSure] = useState(false);
	const withId = !!add?.data.id_number;
	const wrong = number !== '' && !cleanId(number);
	return (
		<View style={{ borderWidth: 3, borderColor: c.tomato, borderRadius: 26, padding: 18, gap: 14 }}>
			<View style={{ flexDirection: 'row', gap: 10 }}>
				<TriangleAlert size={28} color={c.tomato} />
				<View style={{ flex: 1 }}>
					<Title size={23}>{name}</Title>
					<Txt>{text}</Txt>
				</View>
			</View>
			<Txt w="bold" size={20}>
				{work.message}
			</Txt>
			{withId && (
				<Field
					label="ID number"
					value={number}
					onChangeText={setNumber}
					help="Repair it, or leave it empty."
					error={wrong ? 'This number has a mistake.' : null}
				/>
			)}
			<Btn
				icon={RefreshCw}
				onPress={() =>
					!wrong &&
					void store.again(work.id, withId ? { id_number: number ? cleanId(number) : null } : {}).then(sync)
				}
			>
				Send again
			</Btn>
			<Btn tone="quiet" icon={Trash2} onPress={() => setSure(true)}>
				Throw away
			</Btn>
			<Sheet open={sure} title="Throw it away?" onClose={() => setSure(false)}>
				<Txt size={19}>
					{add ? `Everything you wrote about ${name} is gone.` : 'What you wrote here is gone.'}
				</Txt>
				<Btn tone="danger" onPress={() => void store.throwAway(work.id)}>
					Throw away
				</Btn>
				<Btn tone="quiet" onPress={() => setSure(false)}>
					Keep it
				</Btn>
			</Sheet>
		</View>
	);
}

export function Outbox({ go }: { go: Go }) {
	const { store, sync, state } = useField();
	const work = useStored((one) => one.work());
	const photos = useStored((one) => one.photos());
	const names = useStored(
		async (one) =>
			Object.fromEntries(
				await Promise.all(
					[...new Set([...(await one.work()), ...(await one.photos())].map((row) => row.farmer))].map(
						async (id) => [id, (await one.farmer(id))?.name ?? 'A farmer'],
					),
				),
			) as Record<string, string>,
	);
	const lessons = useStored(
		async (one) =>
			Object.fromEntries(
				((await one.news('lessons')) ?? []).map((row) => [row.id, row.title.en ?? '']),
			) as Record<string, string>,
	);
	const days = useStored(
		async (one) =>
			Object.fromEntries(
				(await one.days()).map((day) => [day.id, `${when(day.day)}, ${day.place}`]),
			) as Record<string, string>,
	);
	const plants = useStored(async (one) => {
		const known = await one.news('nursery');
		return Object.fromEntries([
			...(known?.places ?? []).map((row) => [row.id, row.name]),
			...(known?.batches ?? []).map((row) => [row.id, `${row.name}, ${row.code}`]),
		]) as Record<string, string>;
	});
	const drives = useStored(
		async (one) =>
			Object.fromEntries([
				...((await one.news('bring')) ?? []).flatMap((drive) => [
					[drive.id, 'Food for buyers'],
					...drive.stops.map((stop) => [stop.id, stop.buyer]),
				]),
				...((await one.news('trips')) ?? []).flatMap((trip) => [
					[trip.id, 'Your car'],
					...trip.stops.flatMap((stop) => [
						[stop.id, stop.place],
						...stop.people.map((it) => [it.id, it.name]),
					]),
				]),
			]) as Record<string, string>,
	);
	const costs = useStored(
		async (one) =>
			Object.fromEntries(((await one.costs())?.mine ?? []).map((row) => [row.id, row.what])) as Record<
				string,
				string
			>,
	);
	if (!work || !photos || !names) return <Frame go={go}>{null}</Frame>;
	const waiting = work.filter((one) => one.state === 'waiting');
	const name = (id: string) =>
		days?.[id] ??
		plants?.[id] ??
		drives?.[id] ??
		costs?.[id] ??
		(/^\d{6}-/.test(id) ? `Slip ${id}` : (names[id] ?? 'A farmer'));
	const title = (one: WorkRow) =>
		one.kind === 'job.done' || one.kind === 'yes.say'
			? one.data.title
			: one.kind === 'ask.send'
				? one.data.words
				: one.kind === 'ask.reply'
					? one.data.text
					: one.kind.startsWith('ask.')
						? 'A question'
						: name(one.farmer);
	const nothing = work.length + photos.length === 0;
	return (
		<Frame go={go}>
			<View style={{ gap: 16 }}>
				<Head
					title={nothing ? 'Everything is sent' : 'Waiting to send'}
					onBack={() => go({ name: 'home' })}
				/>
				{nothing && (
					<View
						style={{
							backgroundColor: c.spinachSoft,
							borderRadius: 28,
							padding: 28,
							alignItems: 'center',
							gap: 12,
						}}
					>
						<CircleCheck size={78} color={c.spinach} />
						<Txt size={20} center>
							All your work is at the office. You can go on without network at any time.
						</Txt>
					</View>
				)}
				{work.map((one) =>
					one.state === 'conflict' ? (
						<Conflict key={one.id} work={one} name={title(one)} />
					) : one.state === 'refused' ? (
						<Refused key={one.id} work={one} name={title(one)} text={what(one, lessons ?? {})} />
					) : null,
				)}
				{photos
					.filter((one) => one.state !== 'waiting')
					.map((one) => (
						<View
							key={one.id}
							style={{ borderWidth: 3, borderColor: c.tomato, borderRadius: 26, padding: 18, gap: 12 }}
						>
							<Title size={23}>Photo of {name(one.farmer)}</Title>
							<Txt w="bold">{one.message}</Txt>
							<Btn tone="quiet" icon={Trash2} onPress={() => void store.throwPhotoAway(one.id)}>
								Erase the photo
							</Btn>
						</View>
					))}
				{[
					...waiting.map((one) => ({ id: one.id, name: title(one), text: what(one, lessons ?? {}) })),
					...photos
						.filter((one) => one.state === 'waiting')
						.map((one) => ({ id: one.id, name: name(one.farmer), text: 'Photo' })),
				].map((one) => (
					<View
						key={one.id}
						style={{
							flexDirection: 'row',
							alignItems: 'center',
							gap: 12,
							borderBottomWidth: 2,
							borderColor: c.line,
							paddingVertical: 12,
						}}
					>
						<View style={{ flex: 1 }}>
							<Txt w="bold" size={20}>
								{one.name}
							</Txt>
							<Txt>{one.text}</Txt>
						</View>
						<Chip middle kind="wait">
							Safe here
						</Chip>
					</View>
				))}
				<Btn
					icon={RefreshCw}
					tone={nothing ? 'quiet' : 'main'}
					busy={state === 'sending'}
					onPress={() => void sync()}
				>
					{nothing ? 'Look for news' : 'Send now'}
				</Btn>
			</View>
		</Frame>
	);
}
