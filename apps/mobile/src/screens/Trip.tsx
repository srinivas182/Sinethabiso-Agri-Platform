import { much } from '@giving';
import { number } from '@nursery';
import { Check, ChevronRight, PenLine, Phone, ScanLine, Truck, UserRound } from 'lucide-react-native';
import { useState } from 'react';
import { Linking, Pressable, View } from 'react-native';
import type { Go } from '@/App';
import { loadsOf, type Proof, peopleOf, type Trip, type TripWork } from '@/core/giving';
import { batchCode } from '@/core/nursery';
import { cardNumber } from '@/core/weighing';
import { canScan, ScanCard } from '@/platform/scan';
import { useField, useStored } from '@/state';
import { Btn, Chip, Face, Field, Head, Picture, Problem, Title, Txt } from '@/ui/parts';
import { SignPad } from '@/ui/SignPad';
import { c } from '@/ui/theme';
import { Frame, Sheet } from './Frame';
import { dayOf, picture, shortDay } from './words';

const digits = (text: string) => text.replace(/\D/g, '');

/** The day of a driver: first the car, then one place after the other. */
export function Trips({ go }: { go: Go }) {
	const trips = useStored((one) => one.trips());
	if (!trips) return <Frame go={go}>{null}</Frame>;
	return (
		<Frame go={go}>
			<View style={{ gap: 30 }}>
				<Head title="Your car" onBack={() => go({ name: 'home' })} />
				{trips.length === 0 && (
					<View
						style={{
							alignItems: 'center',
							gap: 12,
							backgroundColor: c.spinachSoft,
							borderRadius: 28,
							padding: 30,
						}}
					>
						<Picture name="star" size={110} />
						<Txt w="bold" size={21} center>
							No car for you now. Rest a little.
						</Txt>
					</View>
				)}
				{trips.map((trip) => (
					<One key={trip.id} trip={trip} go={go} />
				))}
			</View>
		</Frame>
	);
}

function One({ trip, go }: { trip: Trip; go: Go }) {
	const { store, sync } = useField();
	const [fewer, setFewer] = useState<string | null>(null);
	const [count, setCount] = useState('');
	const [scan, setScan] = useState(false);
	const [problem, setProblem] = useState('');
	const loads = loadsOf(trip);
	const open = loads.filter((one) => one.has === null);
	const next = trip.stops.find((one) => !one.done);
	const today = trip.day <= dayOf();
	const load = (thing: string, amount: number) => {
		setFewer(null);
		setProblem('');
		void store.drive([{ kind: 'trip.load', data: { trip: trip.id, thing, amount } }]).then(sync);
	};
	const line = loads.find((one) => one.load === fewer);
	return (
		<View style={{ gap: 14 }}>
			<View style={{ flexDirection: 'row', alignItems: 'center', gap: 12 }}>
				<Picture name="truck" size={58} />
				<View style={{ flex: 1 }}>
					<Title size={25}>{today ? 'Today' : shortDay(trip.day)}</Title>
					<Txt size={18}>{[trip.from, trip.car].filter(Boolean).join(', ')}</Txt>
				</View>
			</View>
			{today && (
				<>
					<Title size={23}>{open.length > 0 ? '1. Fill the car' : 'The car is full'}</Title>
					{loads.map((one) => (
						<View
							key={one.load}
							style={{
								borderRadius: 26,
								backgroundColor: one.has === null ? c.maizeSoft : c.spinachSoft,
								padding: 16,
								gap: 12,
							}}
						>
							<View style={{ flexDirection: 'row', alignItems: 'center', gap: 14 }}>
								<Picture name={picture(one.picture)} size={60} />
								<View style={{ flex: 1 }}>
									<Txt w="bold" size={24}>
										{much(one.amount, one.unit)}
									</Txt>
									<Txt size={18}>
										{[
											one.what,
											one.cells &&
												one.cells > 1 &&
												`about ${number(Math.ceil(one.amount / one.cells))} trays`,
										]
											.filter(Boolean)
											.join(', ')}
									</Txt>
									{one.load.startsWith('B-') && (
										<Txt size={18} w="bold">
											{one.load}
										</Txt>
									)}
								</View>
								{one.has !== null && <Check size={38} strokeWidth={3.2} color={c.spinach} />}
							</View>
							{one.has === null ? (
								<View style={{ gap: 10 }}>
									<Btn
										icon={Check}
										label={`All in: ${one.what.toLowerCase()} ${one.load}`}
										onPress={() => load(one.load, one.amount)}
									>
										All in the car
									</Btn>
									<Btn
										small
										tone="quiet"
										label={`Fewer: ${one.what.toLowerCase()} ${one.load}`}
										onPress={() => {
											setCount('');
											setFewer(one.load);
										}}
									>
										Fewer
									</Btn>
								</View>
							) : (
								one.has < one.amount && <Chip kind="bad">{`Only ${number(one.has)} are in`}</Chip>
							)}
						</View>
					))}
					{canScan && open.length > 0 && (
						<Btn tone="soil" icon={ScanLine} onPress={() => setScan(true)}>
							Scan a label
						</Btn>
					)}
					{problem !== '' && <Problem>{problem}</Problem>}
				</>
			)}
			<Title size={23}>{today ? '2. Drive' : 'Where you go'}</Title>
			{trip.stops.map((stop, n) => {
				const people = peopleOf(stop);
				const left = people.filter((one) => !one.done).length;
				const now = today && stop.id === next?.id;
				return (
					<Pressable
						key={stop.id}
						accessibilityRole="button"
						accessibilityLabel={`${stop.place}, ${stop.ward}`}
						disabled={stop.done || !today}
						onPress={() => go({ name: 'stop', trip: trip.id, id: stop.id })}
						style={{
							flexDirection: 'row',
							alignItems: 'center',
							gap: 14,
							minHeight: 104,
							borderRadius: 26,
							padding: 16,
							backgroundColor: now ? c.spinach : c.mist,
						}}
					>
						<View
							style={{
								width: 56,
								height: 56,
								borderRadius: 28,
								alignItems: 'center',
								justifyContent: 'center',
								backgroundColor: stop.done ? c.spinach : now ? c.maize : c.white,
							}}
						>
							{stop.done ? (
								<Check size={32} strokeWidth={3.4} color={c.white} />
							) : (
								<Txt w="bold" size={25}>
									{`${n + 1}`}
								</Txt>
							)}
						</View>
						<View style={{ flex: 1 }}>
							<Txt w="bold" size={22} color={now ? c.white : c.soil}>
								{stop.place}
							</Txt>
							<Txt size={18} color={now ? c.white : c.soil}>
								{[stop.time, stop.ward].filter(Boolean).join(', ')}
							</Txt>
							<Txt size={18} color={now ? c.white : c.soil}>
								{stop.done
									? 'Done'
									: left === people.length
										? `${people.length} ${people.length === 1 ? 'person' : 'people'}`
										: `${left} still to come`}
							</Txt>
						</View>
						{!stop.done && today && <ChevronRight size={32} color={now ? c.white : c.soil} />}
					</Pressable>
				);
			})}
			<Sheet open={line !== undefined} title="How many are in the car?" onClose={() => setFewer(null)}>
				{line && (
					<>
						<Field
							label={line.what}
							keyboardType="number-pad"
							value={count}
							onChangeText={(text) => setCount(digits(text))}
							help={`There should be ${much(line.amount, line.unit)}`}
						/>
						<Btn
							icon={Check}
							onPress={() => count !== '' && load(line.load, Math.min(line.amount, Number(count)))}
						>
							Save
						</Btn>
					</>
				)}
			</Sheet>
			<Sheet open={scan} title="Hold the label here" onClose={() => setScan(false)}>
				{scan && (
					<ScanCard
						read={batchCode}
						onFound={(code) => {
							setScan(false);
							const found = loads.find((one) => one.load === code);
							if (!found) setProblem(`${code} does not go with this car. Leave it here.`);
							else if (found.has === null) load(code, found.amount);
						}}
					/>
				)}
			</Sheet>
		</View>
	);
}

/** One place. The car stands, and the farmers come. */
export function Stop({ go, trip: tripId, id }: { go: Go; trip: string; id: string }) {
	const { store, sync } = useField();
	const trips = useStored((one) => one.trips());
	const [open, setOpen] = useState<{ key: string; card: boolean } | null>(null);
	const [scan, setScan] = useState(false);
	const [sure, setSure] = useState(false);
	const [problem, setProblem] = useState('');
	const back = () => go({ name: 'trips' });
	const stop = trips?.find((one) => one.id === tripId)?.stops.find((one) => one.id === id);
	if (!trips) return <Frame go={go}>{null}</Frame>;
	if (!stop || stop.done)
		return (
			<Frame go={go}>
				<Head title="This stop is done" onBack={back} />
			</Frame>
		);
	const people = peopleOf(stop);
	const left = people.filter((one) => !one.done);
	const person = people.find((one) => one.key === open?.key);
	return (
		<Frame go={go}>
			<View style={{ gap: 14 }}>
				<Head title={stop.place} onBack={back} />
				<Txt size={19}>
					{left.length === 0
						? 'Everybody was here.'
						: `${left.length} of ${people.length} still to come. Press on who stands in front of you.`}
				</Txt>
				{canScan && left.length > 0 && (
					<Btn
						tone="soil"
						icon={ScanLine}
						onPress={() => {
							setProblem('');
							setScan(true);
						}}
					>
						Scan a farmer card
					</Btn>
				)}
				{problem !== '' && <Problem>{problem}</Problem>}
				{people.map((one) => (
					<Pressable
						key={one.key}
						accessibilityRole="button"
						accessibilityLabel={`${one.name}${one.done ? ', has it' : ''}`}
						disabled={one.done}
						onPress={() => setOpen({ key: one.key, card: false })}
						style={{
							flexDirection: 'row',
							alignItems: 'center',
							gap: 14,
							minHeight: 100,
							borderRadius: 26,
							borderWidth: 2,
							borderColor: one.done ? c.spinachSoft : c.line,
							backgroundColor: one.done ? c.spinachSoft : c.white,
							padding: 14,
						}}
					>
						{one.nursery ? <Picture name="tray" size={60} /> : <Face face={one.face} size={60} />}
						<View style={{ flex: 1 }}>
							<Txt w="bold" size={21}>
								{one.name}
							</Txt>
							{one.parcels.map((it) => (
								<View key={it.id} style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
									<Picture name={picture(it.picture)} size={28} />
									<Txt size={18} style={{ flex: 1 }}>
										{it.stopped
											? `${it.what}: stopped, do not give it`
											: `${much(it.got ?? it.amount, it.unit)}, ${it.what.toLowerCase()}`}
									</Txt>
								</View>
							))}
						</View>
						{one.done && <Check size={38} strokeWidth={3.4} color={c.spinach} />}
					</Pressable>
				))}
				<Btn
					tone={left.length === 0 ? 'main' : sure ? 'danger' : 'quiet'}
					icon={Truck}
					onPress={() => {
						if (left.length > 0 && !sure) return setSure(true);
						void store.drive([{ kind: 'trip.stop', data: { trip: tripId, stop: id } }]).then(sync);
						back();
					}}
				>
					{left.length === 0
						? 'Drive on'
						: sure
							? `Yes, ${left.length} did not come`
							: 'Drive on without them'}
				</Btn>
				{sure && left.length > 0 && (
					<Txt size={18}>Bring their plants back to the nursery. They keep their place for the next car.</Txt>
				)}
			</View>
			<Sheet open={scan} title="Hold the card here" onClose={() => setScan(false)}>
				{scan && (
					<ScanCard
						read={cardNumber}
						onFound={(found) => {
							setScan(false);
							const one = people.find((it) => it.number === found);
							if (!one) setProblem(`${found} gets nothing at this place. Call the nursery.`);
							else if (one.done) setProblem(`${one.name} has it already.`);
							else setOpen({ key: one.key, card: true });
						}}
					/>
				)}
			</Sheet>
			<Sheet open={person !== undefined} title={person?.name ?? ''} onClose={() => setOpen(null)}>
				{person && open && (
					<Hand
						key={person.key + String(open.card)}
						person={person}
						trip={tripId}
						card={open.card}
						save={(works) => {
							setOpen(null);
							void store.drive(works).then(sync);
						}}
					/>
				)}
			</Sheet>
		</Frame>
	);
}

/** What she gets, and how we know that it was her. */
function Hand({
	person,
	trip,
	card,
	save,
}: {
	person: ReturnType<typeof peopleOf>[number];
	trip: string;
	card: boolean;
	save: (works: TripWork[]) => void;
}) {
	const parcels = person.parcels.filter((one) => one.got === null && !one.stopped);
	const [proof, setProof] = useState<Proof | null>(card ? 'card' : person.nursery ? 'other' : null);
	const [scan, setScan] = useState(false);
	const [number, setNumber] = useState('');
	const [sign, setSign] = useState('');
	const [name, setName] = useState('');
	const [counts, setCounts] = useState<Record<string, { got: string; broken: string }> | null>(null);
	const [problem, setProblem] = useState('');
	const seen = card || cardNumber(number) === person.number;
	const way = (key: Proof, text: string, Icon: typeof PenLine) => (
		<Btn
			key={key}
			on={proof === key}
			tone={proof === key ? 'soil' : 'quiet'}
			icon={Icon}
			onPress={() => {
				setProof(key);
				setProblem('');
			}}
		>
			{text}
		</Btn>
	);
	const done = () => {
		if (!proof) return setProblem('Look at the card, or ask for a signature.');
		if (proof === 'card' && !seen) return setProblem('Scan the card, or write its number.');
		if (proof === 'sign' && sign === '') return setProblem('Sign with a finger, or make a cross.');
		if (proof === 'other' && !name.trim()) return setProblem('Write who takes it.');
		const works: TripWork[] = [];
		for (const one of parcels) {
			const got = counts ? Number(counts[one.id]?.got ?? one.amount) : one.amount;
			const broken = counts ? Number(counts[one.id]?.broken ?? 0) : 0;
			if (got + broken > one.amount)
				return setProblem(`There are only ${one.amount} for this person: ${one.what.toLowerCase()}.`);
			works.push({
				kind: 'trip.give',
				data: {
					trip,
					allotment: one.id,
					got,
					broken,
					proof,
					name: proof === 'other' ? name.trim() : null,
					sign: proof === 'sign' ? sign : null,
				},
			});
		}
		save(works);
	};
	return (
		<>
			{parcels.map((one) => (
				<View key={one.id} style={{ borderRadius: 26, backgroundColor: c.maizeSoft, padding: 16, gap: 12 }}>
					<View style={{ flexDirection: 'row', alignItems: 'center', gap: 16 }}>
						<Picture name={picture(one.picture)} size={72} />
						<View style={{ flex: 1 }}>
							<Txt w="bold" size={34}>
								{`${one.amount}`}
							</Txt>
							<Txt size={19}>{one.what}</Txt>
						</View>
					</View>
					{counts && (
						<View style={{ flexDirection: 'row', gap: 10 }}>
							{(['got', 'broken'] as const).map((key) => (
								<View key={key} style={{ flex: 1 }}>
									<Field
										label={key === 'got' ? 'Takes' : 'Broken'}
										keyboardType="number-pad"
										value={counts[one.id]?.[key] ?? ''}
										onChangeText={(text) =>
											setCounts({
												...counts,
												[one.id]: {
													...(counts[one.id] ?? { got: '0', broken: '0' }),
													[key]: digits(text),
												},
											})
										}
									/>
								</View>
							))}
						</View>
					)}
				</View>
			))}
			{!counts && (
				<Btn
					small
					tone="quiet"
					onPress={() =>
						setCounts(
							Object.fromEntries(parcels.map((one) => [one.id, { got: String(one.amount), broken: '0' }])),
						)
					}
				>
					Some are missing or broken
				</Btn>
			)}
			{!card && !person.nursery && (
				<View style={{ gap: 10 }}>
					<Txt w="bold" size={21}>
						Is it the right person?
					</Txt>
					{way('card', 'Has the card', ScanLine)}
					{way('sign', 'Signs here', PenLine)}
					{way('other', 'Somebody else takes it', UserRound)}
				</View>
			)}
			{proof === 'card' && seen && <Chip kind="good">The card is right</Chip>}
			{proof === 'card' && !seen && (
				<>
					{canScan && !scan && (
						<Btn tone="soil" icon={ScanLine} onPress={() => setScan(true)}>
							Scan the card
						</Btn>
					)}
					{scan && (
						<ScanCard
							read={cardNumber}
							onFound={(found) => {
								setScan(false);
								setNumber(found);
								if (found !== person.number) setProblem('This is the card of somebody else.');
							}}
						/>
					)}
					<Field
						label="Number on the card"
						value={number}
						autoCapitalize="characters"
						autoCorrect={false}
						onChangeText={(text) => {
							setNumber(text);
							setProblem('');
						}}
						help="Like T-4K7M-2QXR"
					/>
				</>
			)}
			{proof === 'sign' && <SignPad onChange={setSign} />}
			{proof === 'other' && (
				<Field
					label={person.nursery ? 'Who takes it there?' : 'Who takes it?'}
					value={name}
					maxLength={80}
					onChangeText={(text) => {
						setName(text);
						setProblem('');
					}}
				/>
			)}
			{problem !== '' && <Problem>{problem}</Problem>}
			<Btn icon={Check} onPress={done}>
				Handed over
			</Btn>
			{person.phone && (
				<Btn tone="quiet" icon={Phone} onPress={() => void Linking.openURL(`tel:${person.phone}`)}>
					Call
				</Btn>
			)}
		</>
	);
}
