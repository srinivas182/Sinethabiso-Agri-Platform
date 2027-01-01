import { Camera, Check, Footprints, Hand, Plus, TriangleAlert } from 'lucide-react-native';
import { type ReactNode, useEffect, useRef, useState } from 'react';
import { Pressable, View } from 'react-native';
import { Circle, Polygon, Polyline, Svg } from 'react-native-svg';
import type { Go } from '@/App';
import { apart, landSize, mustWait, stage } from '@/core/farm';
import type { Corner, Crop, Farmer, FarmWork, Planting } from '@/core/types';
import { newId } from '@/platform/random';
import { takePhoto, walkAround } from '@/platform/things';
import { useField, useStored } from '@/state';
import { Btn, Chip, Field, Head, Picture, Problem, Title, Txt } from '@/ui/parts';
import { c } from '@/ui/theme';
import { Frame, Sheet } from './Frame';
import { care, dayOf, kilos, picture, seen, shortDay } from './words';

/** The plant in a ring that closes until the harvest. */
function Ring({ name, part, look, size = 104 }: { name: string; part: number; look: string; size?: number }) {
	const around = 2 * Math.PI * 44;
	return (
		<View style={{ width: size, height: size, alignItems: 'center', justifyContent: 'center' }}>
			<Svg
				viewBox="0 0 100 100"
				width={size}
				height={size}
				style={{ position: 'absolute', transform: [{ rotate: '-90deg' }] }}
			>
				<Circle cx={50} cy={50} r={44} fill={c.white} stroke={c.line} strokeWidth={9} />
				<Circle
					cx={50}
					cy={50}
					r={44}
					fill="none"
					stroke={look}
					strokeWidth={9}
					strokeLinecap="round"
					strokeDasharray={`${around * part} ${around}`}
				/>
			</Svg>
			<View>
				<Picture name={picture(name)} size={Math.round(size * 0.56)} />
			</View>
		</View>
	);
}

function Tile({
	name,
	text,
	on,
	onPress,
}: {
	name: string;
	text: string;
	on?: boolean;
	onPress: () => void;
}) {
	return (
		<Pressable
			accessibilityRole={on === undefined ? 'button' : 'radio'}
			aria-checked={on}
			accessibilityLabel={text}
			onPress={onPress}
			style={{
				flexGrow: 1,
				flexBasis: '44%',
				maxWidth: '48.5%',
				minHeight: 124,
				borderRadius: 24,
				borderWidth: 4,
				borderColor: on ? c.spinach : c.line,
				backgroundColor: on ? c.spinachSoft : c.white,
				alignItems: 'center',
				justifyContent: 'center',
				gap: 6,
				padding: 8,
			}}
		>
			<Picture name={picture(name)} size={62} />
			<Txt w="bold" center>
				{text}
			</Txt>
		</Pressable>
	);
}
const Tiles = ({ children }: { children: ReactNode }) => (
	<View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 10 }}>{children}</View>
);

/** Today and the days before, because people write things down a little later. */
function Days({
	day,
	onChange,
	back = [0, 1, 2, 3, 7],
}: {
	day: string;
	onChange: (day: string) => void;
	back?: number[];
}) {
	const now = new Date();
	const before = (days: number) => dayOf(new Date(now.getFullYear(), now.getMonth(), now.getDate() - days));
	return (
		<View style={{ gap: 8 }}>
			<Txt w="bold">How long ago?</Txt>
			<View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>
				{back.map((days) => {
					const one = before(days);
					const name =
						days === 0
							? 'Today'
							: days === 1
								? '1 day'
								: days < 7
									? `${days} days`
									: days === 7
										? '1 week'
										: days < 360
											? `${Math.round(days / 7)} weeks`
											: days < 700
												? '1 year'
												: `${Math.round(days / 365)} years`;
					return (
						<Btn
							key={days}
							small
							on={day === one}
							tone={day === one ? 'soil' : 'quiet'}
							style={{ flexGrow: 1, flexBasis: '29%', paddingHorizontal: 4 }}
							onPress={() => onChange(one)}
						>
							{name}
						</Btn>
					);
				})}
			</View>
		</View>
	);
}

const number = (text: string) => text.replace(/\D/g, '');
type Save = (work: FarmWork, photo?: string | null) => void;
type Open =
	{ what: 'plot' } | { what: 'plant' } | { what: 'care' | 'pick' | 'problem' | 'end'; one: Planting };

export function Farm({ go, id }: { go: Go; id: string }) {
	const { store, sync } = useField();
	const farmer = useStored((one) => one.farmer(id), [id]);
	const book = useStored((one) => one.news('crops'));
	const write = useStored(async (one) => JSON.parse((await one.meta('me')) ?? '{}').write !== false) ?? true;
	const [open, setOpen] = useState<Open | null>(null);
	if (!farmer || !book) return <Frame go={go}>{null}</Frame>;
	const crops = book.crops;
	const farm = farmer.farm ?? { plots: [], plantings: [] };
	const today = dayOf();
	const save: Save = (work, photo = null) => {
		setOpen(null);
		void store.farm(work, photo).then(sync);
	};
	const close = () => setOpen(null);
	return (
		<Frame go={go}>
			<View style={{ gap: 14 }}>
				<Head title={`Farm of ${farmer.name}`} onBack={() => go({ name: 'farmer', id })} />
				{write && (
					<View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 10 }}>
						<Btn icon={Plus} style={{ flexGrow: 1 }} onPress={() => setOpen({ what: 'plant' })}>
							Write a planting
						</Btn>
						<Btn icon={Plus} tone="quiet" style={{ flexGrow: 1 }} onPress={() => setOpen({ what: 'plot' })}>
							Add a plot
						</Btn>
					</View>
				)}
				{farm.plantings.length === 0 && (
					<View
						style={{ alignItems: 'center', gap: 10, backgroundColor: c.mist, borderRadius: 28, padding: 26 }}
					>
						<Picture name="seed" size={100} />
						<Txt w="bold" size={20} center>
							Write down what was planted, and we tell you when it is ready.
						</Txt>
					</View>
				)}
				{farm.plantings.map((one) => (
					<PlantingCard
						key={one.id}
						one={one}
						crop={crops.find((row) => row.id === one.crop)}
						plot={farm.plots.find((row) => row.id === one.plot)?.name}
						today={today}
						onOpen={write ? (what) => setOpen({ what, one }) : undefined}
					/>
				))}
				{farm.plots.length > 0 && <Title size={24}>Plots</Title>}
				{farm.plots.map((one) => (
					<View
						key={one.id}
						style={{
							flexDirection: 'row',
							alignItems: 'center',
							gap: 12,
							backgroundColor: c.mist,
							borderRadius: 20,
							padding: 12,
						}}
					>
						<Picture name="plot" size={48} />
						<View style={{ flex: 1 }}>
							<Txt w="bold" size={20}>
								{one.name}
							</Txt>
							<Txt>{one.m2 ? `${one.m2.toLocaleString('en-ZA')} m²` : 'Size not known'}</Txt>
						</View>
						{one.walked && (
							<Footprints size={26} color={c.spinach} accessibilityLabel="Measured by walking" />
						)}
					</View>
				))}
			</View>
			<Sheet open={open?.what === 'plot'} title="New plot" onClose={close}>
				{open?.what === 'plot' && <NewPlot farmer={farmer} save={save} />}
			</Sheet>
			<Sheet open={open?.what === 'plant'} title="What was planted?" onClose={close}>
				{open?.what === 'plant' && <NewPlanting farmer={farmer} crops={crops} save={save} />}
			</Sheet>
			<Sheet open={open?.what === 'care'} title="What was done?" onClose={close}>
				{open?.what === 'care' && (
					<Care farmer={id} one={open.one} sprays={book.sprays} today={today} save={save} />
				)}
			</Sheet>
			<Sheet open={open?.what === 'pick'} title="How many kg?" onClose={close}>
				{open?.what === 'pick' && <Pick farmer={id} one={open.one} today={today} save={save} />}
			</Sheet>
			<Sheet open={open?.what === 'problem'} title="What do you see?" onClose={close}>
				{open?.what === 'problem' && <See farmer={id} one={open.one} save={save} />}
			</Sheet>
			<Sheet open={open?.what === 'end'} title="Why does it end?" onClose={close}>
				{open?.what === 'end' &&
					[
						['finished', 'The harvest is finished'],
						['lost', 'Everything is lost'],
						['mistake', 'It was a mistake'],
					].map(([reason, name]) => (
						<Btn
							key={reason}
							tone="quiet"
							onPress={() =>
								save({
									kind: 'planting.end',
									data: { farmer: id, planting: open.one.id, reason: String(reason) },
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

function PlantingCard({
	one,
	crop,
	plot,
	today,
	onOpen,
}: {
	one: Planting;
	crop?: Crop;
	plot?: string;
	today: string;
	onOpen?: (what: 'care' | 'pick' | 'problem' | 'end') => void;
}) {
	const wait = mustWait(one, today);
	const { part, left, now, over, kg } = stage(crop, one, today);
	const say = wait
		? `Do not pick before ${shortDay(one.safe ?? today)}`
		: now
			? 'Ready to pick'
			: over
				? 'The harvest time is over'
				: left === null
					? 'Growing'
					: left > 13
						? `${Math.round(left / 7)} weeks to go`
						: `${left} days to go`;
	return (
		<View
			accessibilityLabel={crop?.name.en}
			style={{
				gap: 12,
				borderRadius: 30,
				padding: 16,
				backgroundColor: wait ? c.tomatoSoft : now ? c.spinachSoft : c.maizeSoft,
			}}
		>
			<View style={{ flexDirection: 'row', alignItems: 'center', gap: 14 }}>
				<Ring name={crop?.picture ?? 'seed'} part={part} look={wait ? c.tomato : now ? c.spinach : c.maize} />
				<View style={{ flex: 1, gap: 2 }}>
					<Txt w="bold" size={23} accessibilityRole="header">
						{[crop?.name.en ?? 'Planting', one.variety].filter(Boolean).join(', ')}
					</Txt>
					<View style={{ flexDirection: 'row', gap: 6 }}>
						{wait && <Hand size={22} color={c.tomatoDark} style={{ marginTop: 2 }} />}
						<Txt w="bold" size={19} style={{ flex: 1 }}>
							{say}
						</Txt>
					</View>
					{plot && <Txt size={17}>{plot}</Txt>}
					<Txt size={17}>
						{one.kg > 0 || kg === null ? `${kilos(one.kg)} picked` : `About ${kilos(kg)} comes`}
						{one.kg > 0 && kg !== null ? ` of ${kilos(kg)}` : ''}
					</Txt>
				</View>
			</View>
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
					<Picture name={picture(seen[row.kind]?.picture ?? 'call')} size={38} />
					<View style={{ flex: 1 }}>
						<Txt w="bold">{seen[row.kind]?.name ?? 'Problem'}</Txt>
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
					{(
						[
							['pick', 'Picked'],
							['care', 'Care'],
							['problem', 'Problem'],
							['end', 'Finish'],
						] as const
					).map(([what, name]) => (
						<Btn
							key={what}
							small
							tone={what === 'pick' && !wait ? 'main' : 'quiet'}
							style={{ flexGrow: 1 }}
							label={`${name}: ${crop?.name.en ?? 'planting'}`}
							onPress={() => onOpen(what)}
						>
							{name}
						</Btn>
					))}
				</View>
			)}
			{one.diary.slice(0, 4).map((row, n) => (
				<View
					key={`${row.day}${row.kind}${n}`}
					style={{ flexDirection: 'row', alignItems: 'center', gap: 10 }}
				>
					<Picture name={picture(care[row.kind]?.picture ?? 'can')} size={28} />
					<Txt size={17} style={{ flex: 1 }}>
						{row.kind === 'harvest' ? `${kilos(row.kg ?? 0)} picked` : care[row.kind]?.name}
						{row.spray ? `: ${row.spray}` : ''}
						{row.early ? ', too early' : ''}
					</Txt>
					<Txt size={16}>{shortDay(row.day)}</Txt>
				</View>
			))}
		</View>
	);
}

/** The name, and a walk around the land. The satellites work without network. */
function NewPlot({ farmer, save }: { farmer: Farmer; save: Save }) {
	const [name, setName] = useState('');
	const [m2, setM2] = useState('');
	const [corners, setCorners] = useState<Corner[]>([]);
	const [walking, setWalking] = useState(false);
	const [problem, setProblem] = useState('');
	const stop = useRef<(() => void) | null>(null);
	useEffect(() => () => stop.current?.(), []);
	const may = farmer.answers.place;
	const walked = landSize(corners);
	const start = async () => {
		setProblem('');
		setCorners([]);
		setWalking(true);
		stop.current = await walkAround((corner) =>
			setCorners((old) => {
				const last = old.at(-1);
				// Standing still is no corner, and 500 are enough for any field.
				return (last && apart(last, corner) < 3) || old.length >= 500 ? old : [...old, corner];
			}),
		);
		if (!stop.current) {
			setWalking(false);
			setProblem('The place is closed on this phone. Allow it in the settings, or write the size.');
		}
	};
	const end = () => {
		stop.current?.();
		stop.current = null;
		setWalking(false);
		if (walked < 10) {
			setCorners([]);
			setProblem('The walk was too short. Walk around the whole plot.');
		}
	};
	return (
		<>
			<Field
				label="How does the farmer call it?"
				placeholder="By the river"
				value={name}
				onChangeText={(text) => {
					setName(text);
					setProblem('');
				}}
			/>
			{corners.length > 1 && <Walk corners={corners} closed={!walking} />}
			{walked > 0 && (
				<Txt w="bold" size={28} center>
					{walked.toLocaleString('en-ZA')} m²
				</Txt>
			)}
			{may === undefined ? (
				<Txt>To walk around the plot, first ask if we may keep the place.</Txt>
			) : walking ? (
				<>
					<Txt size={19} center>
						{corners.length === 0
							? 'Looking for your place. Stand under the open sky.'
							: 'Walk along the edge until you are back. Then press.'}
					</Txt>
					<Btn icon={Check} onPress={end}>
						I am back
					</Btn>
				</>
			) : (
				<Btn tone="soil" icon={Footprints} onPress={() => void start()}>
					{walked > 0 ? 'Walk again' : 'Walk around to measure'}
				</Btn>
			)}
			{may === false && walked > 0 && (
				<Txt>The farmer said no to keeping the place. We keep only the size.</Txt>
			)}
			{!walking && walked === 0 && (
				<Field
					label="Or write the square metres"
					keyboardType="number-pad"
					value={m2}
					onChangeText={(text) => setM2(number(text))}
				/>
			)}
			{problem !== '' && <Problem>{problem}</Problem>}
			{!walking && (
				<Btn
					icon={Check}
					onPress={() => {
						if (!name.trim()) return setProblem('Write a name for the plot.');
						const shape = walked > 0 && may ? corners : null;
						const size = walked || Number(m2) || null;
						save({
							kind: 'plot.add',
							data: { farmer: farmer.id, id: newId(), name: name.trim(), m2: size, shape },
						});
					}}
				>
					Save the plot
				</Btn>
			)}
		</>
	);
}

/** The walk as a drawing, so that somebody sees if a corner is missing. */
function Walk({ corners, closed }: { corners: Corner[]; closed: boolean }) {
	const north = corners.map(([lat]) => lat);
	const east = corners.map(([, long]) => long);
	const shrink = Math.cos(((north[0] ?? 0) * Math.PI) / 180);
	const wide = (Math.max(...east) - Math.min(...east)) * shrink;
	const high = Math.max(...north) - Math.min(...north);
	const scale = 84 / Math.max(wide, high, 0.00001);
	const points = corners.map(
		([lat, long]) =>
			[
				8 + (long - Math.min(...east)) * shrink * scale + (84 - wide * scale) / 2,
				8 + (Math.max(...north) - lat) * scale + (84 - high * scale) / 2,
			] as const,
	);
	const line = points.map((point) => point.join(',')).join(' ');
	const here = points.at(-1);
	return (
		<View style={{ borderRadius: 26, backgroundColor: c.maizeSoft, alignItems: 'center' }}>
			<Svg viewBox="0 0 100 100" width={210} height={210}>
				{closed ? (
					<Polygon points={line} fill={c.spinach} stroke={c.spinachDark} strokeWidth={2.5} />
				) : (
					<Polyline points={line} fill="none" stroke={c.spinach} strokeWidth={3.5} />
				)}
				{!closed && here && <Circle cx={here[0]} cy={here[1]} r={4.5} fill={c.tomato} />}
			</Svg>
		</View>
	);
}

function NewPlanting({ farmer, crops, save }: { farmer: Farmer; crops: Crop[]; save: Save }) {
	const plots = farmer.farm?.plots ?? [];
	const [crop, setCrop] = useState<Crop | null>(null);
	const [plot, setPlot] = useState(plots.length === 1 ? (plots[0]?.id ?? null) : null);
	const [day, setDay] = useState(dayOf());
	const [rows, setRows] = useState('');
	const [inRow, setInRow] = useState('');
	const [plants, setPlants] = useState('');
	if (!crop)
		return (
			<Tiles>
				{crops.map((one) => (
					<Tile key={one.id} name={one.picture} text={one.name.en ?? ''} onPress={() => setCrop(one)} />
				))}
			</Tiles>
		);
	const tree = crop.kind === 'tree';
	const count = (a: string, b: string) => {
		if (Number(a) && Number(b)) setPlants(String(Number(a) * Number(b)));
	};
	return (
		<>
			<View style={{ flexDirection: 'row', alignItems: 'center', gap: 12 }}>
				<Picture name={picture(crop.picture)} size={58} />
				<Title size={24}>{crop.name.en}</Title>
			</View>
			{plots.length > 0 && (
				<View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>
					{plots.map((one) => (
						<Btn
							key={one.id}
							small
							on={plot === one.id}
							tone={plot === one.id ? 'soil' : 'quiet'}
							onPress={() => setPlot(one.id)}
						>
							{one.name}
						</Btn>
					))}
				</View>
			)}
			<Days
				day={day}
				onChange={setDay}
				back={tree ? [0, 365, 730, 1095, 1825, 2920, 3650] : [0, 1, 7, 14, 28, 42, 56, 84]}
			/>
			{!tree && (
				<View style={{ flexDirection: 'row', gap: 10 }}>
					<View style={{ flex: 1 }}>
						<Field
							label="Rows"
							keyboardType="number-pad"
							value={rows}
							onChangeText={(text) => {
								setRows(number(text));
								count(number(text), inRow);
							}}
						/>
					</View>
					<View style={{ flex: 1 }}>
						<Field
							label="In each row"
							keyboardType="number-pad"
							value={inRow}
							onChangeText={(text) => {
								setInRow(number(text));
								count(rows, number(text));
							}}
						/>
					</View>
				</View>
			)}
			<Field
				label={tree ? 'How many trees?' : 'How many plants?'}
				keyboardType="number-pad"
				value={plants}
				onChangeText={(text) => setPlants(number(text))}
				help="Without a number we cannot say how much comes."
			/>
			<Btn
				icon={Check}
				onPress={() =>
					save({
						kind: 'planting.add',
						data: {
							...{ farmer: farmer.id, id: newId(), crop: crop.id, plot, day },
							...{ plants: Number(plants) || null, variety: null },
						},
					})
				}
			>
				Save
			</Btn>
		</>
	);
}

function Care({
	farmer,
	one,
	sprays,
	today,
	save,
}: {
	farmer: string;
	one: Planting;
	sprays: { name: string; wait: number }[];
	today: string;
	save: Save;
}) {
	const [kind, setKind] = useState('');
	const [day, setDay] = useState(today);
	const [spray, setSpray] = useState('');
	const [wait, setWait] = useState('');
	const [problem, setProblem] = useState('');
	const send = () => {
		if (!kind) return setProblem('Choose a picture.');
		if (kind === 'spray' && !spray.trim()) return setProblem('Write the name on the bottle.');
		if (kind === 'spray' && wait === '') return setProblem('Write the waiting days on the bottle.');
		const bottle =
			kind === 'spray' ? { spray: spray.trim(), wait: Number(wait) } : { spray: null, wait: null };
		save({ kind: 'crop.care', data: { farmer, planting: one.id, kind, day, ...bottle } });
	};
	return (
		<>
			<Tiles>
				{['water', 'feed', 'weed', 'prune', 'spray'].map((key) => (
					<Tile
						key={key}
						name={care[key]?.picture ?? 'can'}
						text={care[key]?.name ?? key}
						on={kind === key}
						onPress={() => {
							setKind(key);
							setProblem('');
						}}
					/>
				))}
			</Tiles>
			{kind === 'spray' && (
				<View style={{ gap: 12, borderRadius: 24, padding: 14, backgroundColor: c.tomatoSoft }}>
					{sprays.length > 0 && (
						<View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>
							{sprays.slice(0, 12).map((row) => (
								<Btn
									key={row.name}
									small
									on={spray === row.name}
									tone={spray === row.name ? 'soil' : 'quiet'}
									onPress={() => {
										setProblem('');
										setSpray(row.name);
										setWait(String(row.wait));
									}}
								>
									{row.name}
								</Btn>
							))}
						</View>
					)}
					<Field
						label="Name on the bottle"
						value={spray}
						onChangeText={(text) => {
							setSpray(text);
							setProblem('');
						}}
					/>
					<Field
						label="Waiting days on the bottle"
						keyboardType="number-pad"
						value={wait}
						onChangeText={(text) => {
							setWait(number(text));
							setProblem('');
						}}
						help="So many days nobody may pick, eat or sell it."
					/>
				</View>
			)}
			<Days day={day} onChange={setDay} />
			{problem !== '' && <Problem>{problem}</Problem>}
			<Btn icon={Check} onPress={send}>
				Save
			</Btn>
		</>
	);
}

function Pick({ farmer, one, today, save }: { farmer: string; one: Planting; today: string; save: Save }) {
	const [kg, setKg] = useState('');
	const [day, setDay] = useState(today);
	const [problem, setProblem] = useState('');
	const early = one.safe !== null && day < one.safe;
	return (
		<>
			{early && one.safe && (
				<View
					accessibilityRole="alert"
					style={{ flexDirection: 'row', gap: 12, borderRadius: 24, padding: 16, backgroundColor: c.tomato }}
				>
					<TriangleAlert size={30} color={c.white} />
					<Txt w="bold" size={19} color={c.white} style={{ flex: 1 }}>
						There is spray on it until {shortDay(one.safe)}. Do not eat or sell it. Write it down if it was
						picked already.
					</Txt>
				</View>
			)}
			<Field
				label="Kg"
				keyboardType="decimal-pad"
				value={kg}
				onChangeText={(text) => {
					setKg(text.replace(/[^\d.,]/g, ''));
					setProblem('');
				}}
				error={problem || null}
				style={{ minHeight: 84, fontSize: 40, textAlign: 'center' }}
			/>
			<View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>
				{['5', '10', '20', '50'].map((more) => (
					<Btn
						key={more}
						small
						tone="quiet"
						style={{ flexGrow: 1 }}
						onPress={() => setKg(String((Number(kg.replace(',', '.')) || 0) + Number(more)))}
					>
						{`+ ${more}`}
					</Btn>
				))}
			</View>
			<Days day={day} onChange={setDay} />
			<Btn
				icon={Check}
				tone={early ? 'danger' : 'main'}
				onPress={() => {
					const amount = Math.round(Number(kg.replace(',', '.')) * 10) / 10;
					if (!(amount > 0)) return setProblem('Write how many kg.');
					save({ kind: 'crop.harvest', data: { farmer, planting: one.id, kg: amount, day } });
				}}
			>
				{early ? 'It was picked too early' : 'Save the harvest'}
			</Btn>
		</>
	);
}

function See({ farmer, one, save }: { farmer: string; one: Planting; save: Save }) {
	const [kind, setKind] = useState('');
	const [note, setNote] = useState('');
	const [photo, setPhoto] = useState<string | null>(null);
	const [problem, setProblem] = useState('');
	return (
		<>
			<Tiles>
				{['worms', 'spots', 'dry', 'weeds', 'animals', 'other'].map((key) => (
					<Tile
						key={key}
						name={seen[key]?.picture ?? 'call'}
						text={seen[key]?.name ?? key}
						on={kind === key}
						onPress={() => {
							setKind(key);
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
				{photo ? 'The photo is ready' : 'Photo of the plant'}
			</Btn>
			<Field label="More words, if you like" value={note} onChangeText={setNote} maxLength={300} />
			{problem !== '' && <Problem>{problem}</Problem>}
			<Btn
				icon={Check}
				onPress={() => {
					if (!kind) return setProblem('Choose a picture.');
					save(
						{
							kind: 'crop.problem',
							data: { farmer, id: newId(), planting: one.id, kind, note: note.trim() || null },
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
