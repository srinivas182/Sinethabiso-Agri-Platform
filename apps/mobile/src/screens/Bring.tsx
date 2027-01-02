import { number } from '@nursery';
import { Check, ChevronRight, DoorClosed, Minus, Phone, Plus, ScanLine } from 'lucide-react-native';
import { useState } from 'react';
import { Linking, Pressable, View } from 'react-native';
import type { Go } from '@/App';
import {
	type Bring,
	type BringLine,
	type BringStop,
	type BringWork,
	type LessWhy,
	lotCode,
	placesOf,
} from '@/core/bring';
import { canScan, ScanCard } from '@/platform/scan';
import { useField, useStored } from '@/state';
import { Btn, Chip, Field, Head, Picture, Problem, Title, Txt } from '@/ui/parts';
import { SignPad } from '@/ui/SignPad';
import { c } from '@/ui/theme';
import { Frame, Sheet } from './Frame';
import { dayOf, picture, shortDay } from './words';

const digits = (text: string) => text.replace(/\D/g, '');
const much = (n: number, unit: string) => `${number(n)} ${unit}`;

/** One letter on a colour, like on the crate. */
const GradeDot = ({ grade }: { grade: BringLine['grade'] }) => (
	<View
		accessibilityLabel={`Grade ${grade}`}
		style={{
			width: 40,
			height: 40,
			borderRadius: 20,
			alignItems: 'center',
			justifyContent: 'center',
			backgroundColor: grade === 'A' ? c.spinach : grade === 'B' ? c.maize : c.water,
		}}
	>
		<Txt w="bold" size={22} color={grade === 'B' ? c.soil : c.white}>
			{grade}
		</Txt>
	</View>
);

/** The day with food for buyers: first fetch it, then bring it. */
export function Brings({ go }: { go: Go }) {
	const drives = useStored((one) => one.brings());
	if (!drives) return <Frame go={go}>{null}</Frame>;
	return (
		<Frame go={go}>
			<View style={{ gap: 30 }}>
				<Head title="Food for buyers" onBack={() => go({ name: 'home' })} />
				{drives.length === 0 && (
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
							Everybody has the food. Well done.
						</Txt>
					</View>
				)}
				{drives.map((one) => (
					<One key={one.id} drive={one} go={go} />
				))}
			</View>
		</Frame>
	);
}

function One({ drive, go }: { drive: Bring; go: Go }) {
	const { store, sync } = useField();
	const [fewer, setFewer] = useState<string | null>(null);
	const [count, setCount] = useState('');
	const [scan, setScan] = useState(false);
	const [problem, setProblem] = useState('');
	const open = drive.loads.filter((one) => one.has === null);
	const next = drive.stops.find((one) => !one.done);
	const today = drive.day <= dayOf();
	const ready = open.length === 0;
	const load = (offer: string, amount: number) => {
		setFewer(null);
		setProblem('');
		void store.bring({ kind: 'bring.load', data: { drive: drive.id, offer, amount } }).then(sync);
	};
	const line = drive.loads.find((one) => one.number === fewer);
	return (
		<View style={{ gap: 14 }}>
			<View style={{ flexDirection: 'row', alignItems: 'center', gap: 12 }}>
				<Picture name="truck" size={58} />
				<View style={{ flex: 1 }}>
					<Title size={25}>{today ? 'Today' : shortDay(drive.day)}</Title>
					{drive.car && <Txt size={18}>{drive.car}</Txt>}
				</View>
			</View>
			<Title size={23}>{ready ? 'All food is in the car' : '1. Fetch the food'}</Title>
			{placesOf(drive).map(({ place, loads }) => (
				<View
					key={place}
					style={{
						borderRadius: 26,
						backgroundColor: loads.every((one) => one.has !== null) ? c.spinachSoft : c.maizeSoft,
						padding: 14,
						gap: 12,
					}}
				>
					<Title size={21}>{place}</Title>
					{loads.map((one) => (
						<View
							key={one.number}
							style={{ gap: 10, backgroundColor: c.white, borderRadius: 20, padding: 14 }}
						>
							<View style={{ flexDirection: 'row', alignItems: 'center', gap: 12 }}>
								<Picture name={picture(one.picture)} size={56} />
								<View style={{ flex: 1 }}>
									<Txt w="bold" size={25}>
										{much(one.amount, one.unit)}
									</Txt>
									<Txt size={19}>{one.name}</Txt>
									<Txt size={15}>{one.number}</Txt>
								</View>
								{one.has === null ? (
									<GradeDot grade={one.grade} />
								) : (
									<Check size={38} strokeWidth={3.2} color={c.spinach} />
								)}
							</View>
							{one.has !== null && one.has < one.amount && (
								<Chip kind="bad">{`Only ${number(one.has)} were there`}</Chip>
							)}
							{one.has === null && today && (
								<>
									<Btn
										icon={Check}
										label={`All in: ${one.name.toLowerCase()} ${one.number}`}
										onPress={() => load(one.number, one.amount)}
									>
										All in the car
									</Btn>
									<Btn
										small
										tone="quiet"
										label={`Fewer: ${one.name.toLowerCase()} ${one.number}`}
										onPress={() => {
											setCount('');
											setFewer(one.number);
										}}
									>
										There is less
									</Btn>
								</>
							)}
						</View>
					))}
				</View>
			))}
			{canScan && !ready && today && (
				<Btn tone="soil" icon={ScanLine} onPress={() => setScan(true)}>
					Scan a label
				</Btn>
			)}
			{problem !== '' && <Problem>{problem}</Problem>}
			<Title size={23}>{today ? '2. Bring it' : 'Where you go'}</Title>
			{drive.stops.map((stop, n) => {
				const now = today && ready && stop.id === next?.id;
				return (
					<Pressable
						key={stop.id}
						accessibilityRole="button"
						accessibilityLabel={`${stop.buyer}, ${stop.address}`}
						disabled={stop.done || !today || !ready}
						onPress={() => go({ name: 'buyer', drive: drive.id, id: stop.id })}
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
								<Txt w="bold" size={25}>{`${n + 1}`}</Txt>
							)}
						</View>
						<View style={{ flex: 1 }}>
							<Txt w="bold" size={22} color={now ? c.white : c.soil}>
								{stop.buyer}
							</Txt>
							<Txt size={18} color={now ? c.white : c.soil}>
								{stop.done ? 'Done' : `${stop.address}, ${stop.area}`}
							</Txt>
						</View>
						{!stop.done && today && ready && <ChevronRight size={32} color={now ? c.white : c.soil} />}
					</Pressable>
				);
			})}
			<Sheet open={line !== undefined} title="How much is there?" onClose={() => setFewer(null)}>
				{line && (
					<>
						<Field
							label={`${line.name}, in ${line.unit}`}
							keyboardType="number-pad"
							value={count}
							onChangeText={(text) => setCount(digits(text))}
							help={`There should be ${much(line.amount, line.unit)}`}
						/>
						<Btn
							icon={Check}
							onPress={() => count !== '' && load(line.number, Math.min(line.amount, Number(count)))}
						>
							Save
						</Btn>
					</>
				)}
			</Sheet>
			<Sheet open={scan} title="Hold the label here" onClose={() => setScan(false)}>
				{scan && (
					<ScanCard
						read={lotCode}
						onFound={(code) => {
							setScan(false);
							const found = drive.loads.find((one) => one.number === code);
							if (!found) setProblem(`${code} does not go with this car. Leave it there.`);
							else if (found.has === null) load(code, found.amount);
						}}
					/>
				)}
			</Sheet>
		</View>
	);
}

/** One buyer. Count together, sign, and drive on. */
export function BuyerStop({ go, drive: driveId, id }: { go: Go; drive: string; id: string }) {
	const { store, sync } = useField();
	const drives = useStored((one) => one.brings());
	const back = () => go({ name: 'brings' });
	const drive = drives?.find((one) => one.id === driveId);
	const stop = drive?.stops.find((one) => one.id === id);
	if (!drives) return <Frame go={go}>{null}</Frame>;
	if (!drive || !stop || stop.done)
		return (
			<Frame go={go}>
				<Head title="This buyer has it" onBack={back} />
			</Frame>
		);
	return (
		<Frame go={go}>
			<Hand
				key={stop.id}
				drive={drive}
				stop={stop}
				back={back}
				save={(work) => {
					void store.bring(work).then(sync);
					back();
				}}
			/>
		</Frame>
	);
}

const whys: [LessWhy, string, Parameters<typeof Picture>[0]['name']][] = [
	['bad', 'Not good', 'rotten'],
	['missing', 'Too little in the car', 'crate'],
	['other', 'Not wanted', 'hands'],
];

const Step = ({
	icon: Icon,
	label,
	off,
	onPress,
}: {
	icon: typeof Minus;
	label: string;
	off: boolean;
	onPress: () => void;
}) => (
	<Pressable
		accessibilityRole="button"
		accessibilityLabel={label}
		disabled={off}
		onPress={onPress}
		style={{
			width: 64,
			height: 64,
			borderRadius: 20,
			alignItems: 'center',
			justifyContent: 'center',
			backgroundColor: off ? c.line : c.soil,
		}}
	>
		<Icon size={32} strokeWidth={3} color={off ? c.soil : c.white} />
	</Pressable>
);

function Hand({
	drive,
	stop,
	back,
	save,
}: {
	drive: Bring;
	stop: BringStop;
	back: () => void;
	save: (work: BringWork) => void;
}) {
	const [takes, setTakes] = useState<Record<string, { got: number; why: LessWhy }>>({});
	const [name, setName] = useState('');
	const [sign, setSign] = useState('');
	const [sure, setSure] = useState(false);
	const [problem, setProblem] = useState('');
	const of = (line: BringLine) => takes[line.id] ?? { got: line.amount, why: 'bad' as const };
	const round = (line: BringLine, more: number) => {
		const now = of(line);
		const by = line.unit === 'eggs' ? 30 : 1;
		setTakes({
			...takes,
			[line.id]: { ...now, got: Math.max(0, Math.min(line.amount, now.got + more * by)) },
		});
	};
	return (
		<View style={{ gap: 16 }}>
			<Head title={stop.buyer} onBack={back} />
			<Txt size={20}>{`${stop.address}, ${stop.area}`}</Txt>
			{stop.note && <Txt w="bold" size={20}>{`"${stop.note}"`}</Txt>}
			<Txt size={20}>Count it together. Press minus for what does not stay.</Txt>
			{stop.lines.map((line) => {
				const now = of(line);
				const less = now.got < line.amount;
				return (
					<View
						key={line.id}
						style={{
							borderRadius: 26,
							backgroundColor: less ? c.maizeSoft : c.spinachSoft,
							padding: 14,
							gap: 12,
						}}
					>
						<View style={{ flexDirection: 'row', alignItems: 'center', gap: 12 }}>
							<Picture name={picture(line.picture)} size={54} />
							<Txt w="bold" size={23} style={{ flex: 1 }}>
								{line.name}
							</Txt>
							<GradeDot grade={line.grade} />
						</View>
						<View style={{ flexDirection: 'row', alignItems: 'center', gap: 10 }}>
							<Step
								icon={Minus}
								label={`Less ${line.name.toLowerCase()}`}
								off={now.got <= 0}
								onPress={() => round(line, -1)}
							/>
							<View style={{ flex: 1, alignItems: 'center' }}>
								<Txt w="bold" size={30}>
									{much(now.got, line.unit)}
								</Txt>
								{less && <Txt size={17}>{`of ${number(line.amount)}`}</Txt>}
							</View>
							<Step
								icon={Plus}
								label={`More ${line.name.toLowerCase()}`}
								off={!less}
								onPress={() => round(line, 1)}
							/>
						</View>
						{less && (
							<View style={{ flexDirection: 'row', gap: 8 }}>
								{whys.map(([key, text, art]) => (
									<Pressable
										key={key}
										accessibilityRole="button"
										accessibilityLabel={`${line.name}: ${text.toLowerCase()}`}
										accessibilityState={{ selected: now.why === key }}
										onPress={() => setTakes({ ...takes, [line.id]: { ...now, why: key } })}
										style={{
											flex: 1,
											minHeight: 96,
											alignItems: 'center',
											justifyContent: 'center',
											gap: 4,
											borderRadius: 18,
											borderWidth: 3,
											borderColor: now.why === key ? c.spinach : c.white,
											backgroundColor: c.white,
											padding: 4,
										}}
									>
										<Picture name={art} size={36} />
										<Txt w="bold" size={15} center>
											{text}
										</Txt>
									</Pressable>
								))}
							</View>
						)}
					</View>
				);
			})}
			<Field
				label="Who takes it?"
				value={name}
				maxLength={80}
				onChangeText={(text) => {
					setName(text);
					setProblem('');
				}}
			/>
			<SignPad onChange={setSign} />
			{problem !== '' && <Problem>{problem}</Problem>}
			<Btn
				icon={Check}
				onPress={() => {
					if (!name.trim()) return setProblem('Write who takes it.');
					save({
						kind: 'bring.hand',
						data: {
							drive: drive.id,
							order: stop.id,
							lines: stop.lines.map((line) => ({
								id: line.id,
								got: of(line).got,
								why: of(line).got < line.amount ? of(line).why : null,
							})),
							proof: sign === '' ? 'name' : 'sign',
							name: name.trim(),
							sign: sign === '' ? null : sign,
						},
					});
				}}
			>
				Handed over
			</Btn>
			{stop.phone && (
				<Btn tone="quiet" icon={Phone} onPress={() => void Linking.openURL(`tel:${stop.phone}`)}>
					Call
				</Btn>
			)}
			<Btn
				tone={sure ? 'danger' : 'quiet'}
				icon={DoorClosed}
				onPress={() =>
					sure ? save({ kind: 'bring.closed', data: { drive: drive.id, order: stop.id } }) : setSure(true)
				}
			>
				{sure ? 'Yes, nobody was there' : 'Nobody is here'}
			</Btn>
			{sure && <Txt size={18}>Take the food back with you. It goes with another car.</Txt>}
		</View>
	);
}
