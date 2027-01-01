import { rand } from '@money';
import { Check, Hand, Pencil, Plus, Scale, ScanLine, Search, Share2, X } from 'lucide-react-native';
import { useState } from 'react';
import { Modal, Pressable, ScrollView, TextInput, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import type { Go } from '@/App';
import type { Farmer, Grade, Hold, Product, Slip as SlipData } from '@/core/types';
import { exact, netOf, numberIn, sells, slipNumber } from '@/core/weighing';
import { address } from '@/platform/address';
import { newId, randomHex } from '@/platform/random';
import { canScan, ScanCard } from '@/platform/scan';
import { share } from '@/platform/things';
import { useField, useStored } from '@/state';
import { Code } from '@/ui/Code';
import { Btn, Chip, Face, Field, Head, Picture, Problem, Title, Txt } from '@/ui/parts';
import { c, font } from '@/ui/theme';
import { FarmerRow } from './Farmers';
import { Frame, Sheet } from './Frame';
import { dayOf, picture, shortDay, whyNot } from './words';

const looks = {
	A: [c.spinach, c.white],
	B: [c.maize, c.soil],
	C: [c.water, c.white],
	refused: [c.tomato, c.white],
} as const;
export function GradeMark({ grade, size = 52 }: { grade: Grade; size?: number }) {
	const [back, front] = looks[grade];
	return (
		<View
			accessibilityRole="image"
			accessibilityLabel={grade === 'refused' ? 'Refused' : `Grade ${grade}`}
			style={{
				width: size,
				height: size,
				borderRadius: size / 2,
				backgroundColor: back,
				alignItems: 'center',
				justifyContent: 'center',
			}}
		>
			{grade === 'refused' ? (
				<X size={size * 0.6} strokeWidth={3.6} color={front} />
			) : (
				<Txt w="head" size={size * 0.52} color={front}>
					{grade}
				</Txt>
			)}
		</View>
	);
}

/** Who, what, how much. Then the farmer agrees, and there is a slip. Also without network. */
export function Weigh({ go, farmer: start }: { go: Go; farmer?: string }) {
	const { store, sync } = useField();
	const scale = useStored((one) => one.news('weighing'));
	const [id, setId] = useState<string | null>(start ?? null);
	const farmer = useStored(async (one) => (id ? await one.farmer(id) : null), [id]);
	const [product, setProduct] = useState<Product | null>(null);
	const place = useStored(async (one) => (await one.meta('place')) ?? '');
	const [asking, setAsking] = useState<{ crates: number[]; tare: number; net: number } | null>(null);
	if (!scale) return <Frame go={go}>{null}</Frame>;
	if (!id) return <Who go={go} onChoose={setId} />;
	if (!farmer) return <Frame go={go}>{null}</Frame>;
	const has = sells(farmer, dayOf());
	if (!product)
		return (
			<What
				go={go}
				farmer={farmer}
				products={scale.products}
				has={has}
				onBack={() => (start ? go({ name: 'farmer', id }) : setId(null))}
				onChoose={setProduct}
			/>
		);
	const points = scale.points.filter((one) => one.area === farmer.area);
	const save = () => {
		if (!asking) return;
		const number = slipNumber(dayOf(), randomHex(10));
		const { crates, tare } = asking;
		const point = points.some((one) => one.id === place) ? (place ?? null) : null;
		void store
			.weigh({
				kind: 'weigh.add',
				data: {
					...{ farmer: farmer.id, number, product: product.key, crates, tare, point },
					...{ agreed: true, source: 'hand' },
				},
			})
			.then(() => {
				go({ name: 'slip', farmer: farmer.id, number, fresh: true });
				void sync();
			});
	};
	return (
		<>
			<Much
				go={go}
				farmer={farmer}
				product={product}
				hold={has[product.key] ?? null}
				points={points}
				place={place ?? ''}
				onPlace={(next) => void store.keepPlace(next)}
				onBack={() => setProduct(null)}
				onNext={setAsking}
			/>
			{asking && (
				<Agree farmer={farmer} product={product} net={asking.net} onNo={() => setAsking(null)} onYes={save} />
			)}
		</>
	);
}

function Who({ go, onChoose }: { go: Go; onChoose: (id: string) => void }) {
	const { store } = useField();
	const [search, setSearch] = useState('');
	const [scanning, setScanning] = useState(false);
	const [problem, setProblem] = useState('');
	const farmers = useStored((one) => one.farmers({ search, limit: 20 }), [search]);
	return (
		<Frame go={go}>
			<View style={{ gap: 12 }}>
				<Head title="Who brings food?" onBack={() => go({ name: 'home' })} />
				{canScan && (
					<Btn
						tone="soil"
						icon={ScanLine}
						onPress={() => {
							setProblem('');
							setScanning(true);
						}}
					>
						Scan the farmer card
					</Btn>
				)}
				<View
					style={{
						flexDirection: 'row',
						alignItems: 'center',
						borderWidth: 2,
						borderColor: c.soilSoft,
						borderRadius: 18,
						paddingLeft: 16,
						gap: 10,
					}}
				>
					<Search size={25} color={c.soil} />
					<TextInput
						accessibilityLabel="Name, phone or number"
						placeholder="Name, phone or number"
						placeholderTextColor={c.soilSoft}
						value={search}
						onChangeText={setSearch}
						autoCorrect={false}
						style={{
							flex: 1,
							minWidth: 0,
							minHeight: 62,
							fontFamily: font.text,
							fontSize: 21,
							color: c.soil,
						}}
					/>
				</View>
				{problem !== '' && <Problem>{problem}</Problem>}
				{farmers?.map((one) => (
					<FarmerRow key={one.id} farmer={one} plain onPress={() => onChoose(one.id)} />
				))}
				{farmers?.length === 0 && (
					<View
						style={{ alignItems: 'center', gap: 10, backgroundColor: c.mist, borderRadius: 26, padding: 26 }}
					>
						<Picture name="scale" size={90} />
						<Txt w="bold" size={20} center>
							Nobody found. Try a shorter name.
						</Txt>
					</View>
				)}
			</View>
			<Sheet open={scanning} title="Hold the card here" onClose={() => setScanning(false)}>
				{scanning && (
					<ScanCard
						onFound={(number) =>
							void store.byNumber(number).then((one) => {
								setScanning(false);
								if (one) onChoose(one.id);
								else setProblem(`Farmer ${number} is not on this phone. Search by name.`);
							})
						}
					/>
				)}
			</Sheet>
		</Frame>
	);
}

function What({
	go,
	farmer,
	products,
	has,
	onBack,
	onChoose,
}: {
	go: Go;
	farmer: Farmer;
	products: Product[];
	has: Record<string, Hold>;
	onBack: () => void;
	onChoose: (product: Product) => void;
}) {
	const own = products.filter((one) => one.key in has);
	const [all, setAll] = useState(false);
	const tile = (one: Product) => {
		const hold = has[one.key];
		return (
			<Pressable
				key={one.key}
				accessibilityRole="button"
				accessibilityLabel={`${one.name.en}${hold ? `. Wait until ${shortDay(hold.until)}` : ''}`}
				onPress={() => onChoose(one)}
				style={{
					flexGrow: 1,
					flexBasis: '44%',
					maxWidth: '48.5%',
					minHeight: 138,
					borderRadius: 26,
					borderWidth: 4,
					borderColor: hold ? c.tomato : c.line,
					backgroundColor: hold ? c.tomatoSoft : c.white,
					alignItems: 'center',
					justifyContent: 'center',
					gap: 6,
					padding: 8,
				}}
			>
				<Picture name={picture(one.picture)} size={70} />
				<Txt w="bold" center>
					{one.name.en}
				</Txt>
				{hold && (
					<View style={{ flexDirection: 'row', gap: 5 }}>
						<Hand size={18} color={c.tomatoDark} style={{ marginTop: 2 }} />
						<Txt w="bold" size={15} color={c.tomatoDark}>
							{`Wait until ${shortDay(hold.until)}`}
						</Txt>
					</View>
				)}
			</Pressable>
		);
	};
	const grid = { flexDirection: 'row', flexWrap: 'wrap', gap: 10 } as const;
	return (
		<Frame go={go}>
			<View style={{ gap: 14 }}>
				<Head title="What is it?" onBack={onBack} />
				<View style={{ flexDirection: 'row', alignItems: 'center', gap: 12 }}>
					<Face face={farmer.face} size={56} />
					<Txt w="bold" size={22} style={{ flex: 1 }}>
						{farmer.name}
					</Txt>
				</View>
				{own.length > 0 && <View style={grid}>{own.map(tile)}</View>}
				{own.length > 0 && !all ? (
					<Btn tone="quiet" icon={Plus} onPress={() => setAll(true)}>
						Something else
					</Btn>
				) : (
					<View style={grid}>{products.filter((one) => !own.includes(one)).map(tile)}</View>
				)}
			</View>
		</Frame>
	);
}

function Much({
	go,
	farmer,
	product,
	hold,
	points,
	place,
	onPlace,
	onBack,
	onNext,
}: {
	go: Go;
	farmer: Farmer;
	product: Product;
	hold: Hold;
	points: { id: string; name: string }[];
	place: string;
	onPlace: (id: string) => void;
	onBack: () => void;
	onNext: (all: { crates: number[]; tare: number; net: number }) => void;
}) {
	const eggs = product.unit === 'eggs';
	const [crates, setCrates] = useState<number[]>([]);
	const [now, setNow] = useState('');
	const [tare, setTare] = useState('');
	const [problem, setProblem] = useState('');
	const empty = eggs ? 0 : numberIn(tare);
	const all = [...crates, ...(numberIn(now) > 0 ? [numberIn(now)] : [])];
	const net = Math.max(0, netOf(all, empty, product.unit));
	const check = () => {
		const wrong =
			all.length === 0
				? 'Write the weight.'
				: all.some((one) => one <= empty)
					? 'A full crate must be heavier than an empty one.'
					: '';
		setProblem(eggs && wrong ? 'Write how many.' : wrong);
		return wrong === '';
	};
	return (
		<Frame go={go}>
			<View style={{ gap: 14 }}>
				<Head title={eggs ? 'How many eggs?' : 'How much is it?'} onBack={onBack} />
				<View style={{ flexDirection: 'row', alignItems: 'center', gap: 12 }}>
					<Face face={farmer.face} size={54} />
					<Picture name={picture(product.picture)} size={54} />
					<Txt w="bold" size={20} style={{ flex: 1 }}>
						{farmer.name}
					</Txt>
				</View>
				{hold && (
					<View
						accessibilityRole="alert"
						style={{
							flexDirection: 'row',
							gap: 12,
							borderRadius: 24,
							padding: 16,
							backgroundColor: c.tomato,
						}}
					>
						<Hand size={32} color={c.white} />
						<Txt w="bold" size={19} color={c.white} style={{ flex: 1 }}>
							{`There is ${hold.why} on it until ${shortDay(hold.until)}. Nobody may buy or eat it. Put it apart.`}
						</Txt>
					</View>
				)}
				<Field
					label={
						eggs
							? 'Eggs in this tray'
							: crates.length > 0
								? `Crate ${crates.length + 1}, in kg`
								: 'Kg on the scale'
					}
					keyboardType={eggs ? 'number-pad' : 'decimal-pad'}
					value={now}
					onChangeText={(text) => {
						setNow(text.replace(eggs ? /\D/g : /[^\d.,]/g, ''));
						setProblem('');
					}}
					error={problem || null}
					style={{ minHeight: 92, fontSize: 46, textAlign: 'center' }}
				/>
				<Btn
					small
					tone="quiet"
					icon={Plus}
					onPress={() => {
						if (numberIn(now) <= empty) return void check();
						setCrates(all);
						setNow('');
					}}
				>
					{eggs ? 'One more tray' : 'One more crate'}
				</Btn>
				{crates.length > 0 && (
					<View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>
						{crates.map((one, n) => (
							<Btn
								key={`${n}-${one}`}
								small
								tone="quiet"
								icon={X}
								label={`Take crate ${n + 1} away`}
								onPress={() => setCrates(crates.filter((_, at) => at !== n))}
							>
								{one.toLocaleString('en-ZA')}
							</Btn>
						))}
					</View>
				)}
				{!eggs && (
					<Field
						label="One empty crate, in kg"
						placeholder="0"
						keyboardType="decimal-pad"
						value={tare}
						onChangeText={(text) => {
							setTare(text.replace(/[^\d.,]/g, ''));
							setProblem('');
						}}
					/>
				)}
				{points.length > 0 && (
					<View style={{ gap: 8 }}>
						<Txt w="bold">Where?</Txt>
						<View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>
							{[{ id: '', name: 'At the farm' }, ...points].map((one) => {
								const on = points.some((row) => row.id === place) ? one.id === place : one.id === '';
								return (
									<Btn
										key={one.id}
										small
										on={on}
										tone={on ? 'soil' : 'quiet'}
										onPress={() => onPlace(one.id)}
									>
										{one.name}
									</Btn>
								);
							})}
						</View>
					</View>
				)}
				<View style={{ backgroundColor: c.maize, borderRadius: 28, padding: 18, gap: 12 }}>
					<View>
						<Txt>
							{eggs ? 'Together' : `${all.length} ${all.length === 1 ? 'crate' : 'crates'}, only the food`}
						</Txt>
						<Txt w="bold" size={42}>
							{exact(net, product.unit)}
						</Txt>
					</View>
					<Btn icon={Check} onPress={() => check() && onNext({ crates: all, tare: empty, net })}>
						Show the farmer
					</Btn>
				</View>
			</View>
		</Frame>
	);
}

/** The phone is turned around. The farmer sees the weight, and touches the answer. */
function Agree({
	farmer,
	product,
	net,
	onNo,
	onYes,
}: {
	farmer: Farmer;
	product: Product;
	net: number;
	onNo: () => void;
	onYes: () => void;
}) {
	const safe = useSafeAreaInsets();
	const [done, setDone] = useState(false);
	const button = (name: string, back: string, front: string, Icon: typeof Check, press: () => void) => (
		<Pressable
			accessibilityRole="button"
			accessibilityLabel={name}
			disabled={done}
			onPress={press}
			style={{
				flex: 1,
				minHeight: 124,
				borderRadius: 30,
				backgroundColor: back,
				alignItems: 'center',
				justifyContent: 'center',
				gap: 4,
			}}
		>
			<Icon size={50} strokeWidth={3.4} color={front === c.soil ? c.tomato : front} />
			<Txt w="bold" size={25} color={front}>
				{name}
			</Txt>
		</Pressable>
	);
	return (
		<Modal visible animationType="fade" onRequestClose={onNo}>
			<ScrollView
				style={{ backgroundColor: c.maize }}
				contentContainerStyle={{
					flexGrow: 1,
					alignItems: 'center',
					justifyContent: 'center',
					gap: 18,
					padding: 20,
					paddingTop: safe.top + 20,
					paddingBottom: safe.bottom + 20,
				}}
			>
				<View style={{ flexDirection: 'row', gap: 16 }}>
					<Face face={farmer.face} size={84} />
					<Picture name={picture(product.picture)} size={84} />
				</View>
				<Txt w="bold" size={25} center>
					{farmer.name}
				</Txt>
				<Txt w="bold" size={60} center>
					{exact(net, product.unit)}
				</Txt>
				{product.prices && (
					<View style={{ flexDirection: 'row', gap: 8, width: '100%', maxWidth: 480 }}>
						{(['A', 'B', 'C'] as const).map((one) => (
							<View
								key={one}
								accessible
								accessibilityLabel={`Grade ${one}: ${rand(Math.round(net * (product.prices?.[one] ?? 0)))}`}
								style={{
									flex: 1,
									alignItems: 'center',
									gap: 4,
									borderRadius: 22,
									backgroundColor: c.white,
									paddingVertical: 10,
								}}
							>
								<GradeMark grade={one} size={38} />
								<Txt w="bold" size={18} center>
									{rand(Math.round(net * (product.prices?.[one] ?? 0)))}
								</Txt>
							</View>
						))}
					</View>
				)}
				<Txt w="bold" size={25} center>
					Is this right?
				</Txt>
				<View style={{ flexDirection: 'row', gap: 14, width: '100%', maxWidth: 480 }}>
					{button('No', c.white, c.soil, X, onNo)}
					{button('Yes', c.spinach, c.white, Check, () => {
						// Two quick touches are one slip.
						setDone(true);
						onYes();
					})}
				</View>
				<Txt center>Turn the phone to the farmer. The farmer touches the answer.</Txt>
			</ScrollView>
		</Modal>
	);
}

const stateOf = (one: SlipData) =>
	({
		waiting: ['wait', 'Waits for a grade'],
		good: ['good', `Grade ${one.grade}`],
		refused: ['bad', 'Refused'],
		cancelled: ['none', 'Cancelled'],
	})[one.state] as ['wait' | 'good' | 'bad' | 'none', string];

export function Slip({
	go,
	farmer: id,
	number,
	fresh,
}: {
	go: Go;
	farmer: string;
	number: string;
	fresh?: boolean;
}) {
	const { store, sync } = useField();
	const farmer = useStored((one) => one.farmer(id), [id]);
	const scale = useStored((one) => one.news('weighing'));
	const waiting = useStored(async (one) =>
		(await one.work(undefined, id)).some((row) => row.kind === 'weigh.add' && row.data.number === number),
	);
	const [open, setOpen] = useState(false);
	const [kind, setKind] = useState<'weight' | 'cancel'>('weight');
	const [now, setNow] = useState('');
	const [why, setWhy] = useState('');
	const [problem, setProblem] = useState('');
	const slip = farmer?.slips?.find((one) => one.number === number);
	if (!farmer || !slip) return <Frame go={go}>{null}</Frame>;
	const [look, word] = stateOf(slip);
	const site = address || (typeof window === 'undefined' ? '' : (window.location?.origin ?? ''));
	const link = `${site}/slip/${number}`;
	const line = (name: string, value: string) => (
		<View style={{ flexDirection: 'row', justifyContent: 'space-between', gap: 14, alignSelf: 'stretch' }}>
			<Txt size={17}>{name}</Txt>
			<Txt size={17} w="bold" style={{ flexShrink: 1, textAlign: 'right' }}>
				{value}
			</Txt>
		</View>
	);
	return (
		<Frame go={go} back={c.mist}>
			<View style={{ gap: 14 }}>
				<Head title={fresh ? 'The slip is ready' : 'Slip'} onBack={() => go({ name: 'slips' })} />
				{slip.hold && (
					<View
						accessibilityRole="alert"
						style={{
							flexDirection: 'row',
							gap: 12,
							borderRadius: 24,
							padding: 16,
							backgroundColor: c.tomato,
						}}
					>
						<Hand size={32} color={c.white} />
						<Txt w="bold" size={19} color={c.white} style={{ flex: 1 }}>
							{`Refused: there is ${slip.hold.why} on it until ${shortDay(slip.hold.until)}. Put it apart.`}
						</Txt>
					</View>
				)}
				<View
					style={{ alignItems: 'center', gap: 8, backgroundColor: c.white, borderRadius: 30, padding: 20 }}
				>
					<Picture name={picture(slip.picture)} size={78} />
					<Txt w="bold" size={21} center>
						{slip.name.en}
					</Txt>
					<Txt
						w="bold"
						size={46}
						style={slip.state === 'cancelled' ? { textDecorationLine: 'line-through' } : undefined}
					>
						{exact(slip.net, slip.unit)}
					</Txt>
					{slip.first !== slip.net && (
						<Txt style={{ textDecorationLine: 'line-through' }}>{exact(slip.first, slip.unit)}</Txt>
					)}
					<View style={{ flexDirection: 'row', alignItems: 'center', gap: 10 }}>
						{slip.grade && <GradeMark grade={slip.grade} size={44} />}
						<Chip middle kind={look}>
							{word}
						</Chip>
					</View>
					{slip.reason && <Txt w="bold">{whyNot[slip.reason]?.name}</Txt>}
					<View style={{ alignSelf: 'stretch', height: 2, backgroundColor: c.line, marginVertical: 6 }} />
					{line('Farmer', farmer.name)}
					{farmer.number && line('Number', farmer.number)}
					{line('Day', shortDay(slip.day))}
					{line('Weighed by', slip.by)}
					<Code text={link} label={`Code to check slip ${number}`} />
					<Txt w="bold" size={17}>
						{number}
					</Txt>
					{waiting && (
						<Txt size={16} color={c.soilSoft} center>
							The code can be checked as soon as this phone had network.
						</Txt>
					)}
				</View>
				<Btn icon={Scale} onPress={() => go({ name: 'weigh' })}>
					Weigh the next
				</Btn>
				<Btn
					tone="quiet"
					icon={Share2}
					onPress={() =>
						void share(
							`Tshala slip ${number}: ${exact(slip.net, slip.unit)} ${slip.name.en}, ${shortDay(slip.day)}. Check it: ${link}`,
						)
					}
				>
					Send to the farmer
				</Btn>
				{slip.asked ? (
					<Txt w="bold" center>
						Your ward manager decides about the change.
					</Txt>
				) : (
					scale?.weigh &&
					slip.state !== 'cancelled' &&
					!slip.lot && (
						<Btn tone="quiet" icon={Pencil} onPress={() => setOpen(true)}>
							Something is wrong
						</Btn>
					)
				)}
			</View>
			<Sheet open={open} title="What is wrong?" onClose={() => setOpen(false)}>
				<View style={{ flexDirection: 'row', gap: 8 }}>
					{(
						[
							['weight', 'The weight'],
							['cancel', 'The whole slip'],
						] as const
					).map(([key, name]) => (
						<Btn
							key={key}
							small
							on={kind === key}
							tone={kind === key ? 'soil' : 'quiet'}
							style={{ flex: 1 }}
							onPress={() => setKind(key)}
						>
							{name}
						</Btn>
					))}
				</View>
				{kind === 'weight' && (
					<Field
						label={slip.unit === 'eggs' ? 'How many eggs really?' : 'How many kg really, without crates?'}
						keyboardType="decimal-pad"
						value={now}
						onChangeText={(text) => {
							setNow(text.replace(/[^\d.,]/g, ''));
							setProblem('');
						}}
					/>
				)}
				<Field
					label="Why? In a few words"
					value={why}
					maxLength={300}
					onChangeText={(text) => {
						setWhy(text);
						setProblem('');
					}}
				/>
				<Txt>Another person decides. The old weight stays on the slip.</Txt>
				{problem !== '' && <Problem>{problem}</Problem>}
				<Btn
					icon={Check}
					onPress={() => {
						if (kind === 'weight' && !numberIn(now)) return setProblem('Write the right weight.');
						if (!why.trim()) return setProblem('Write why, in a few words.');
						setOpen(false);
						void store
							.weigh({
								kind: 'weigh.change',
								data: {
									...{ farmer: id, number, id: newId(), kind, why: why.trim() },
									now: kind === 'weight' ? numberIn(now) : null,
								},
							})
							.then(sync);
					}}
				>
					Send
				</Btn>
			</Sheet>
		</Frame>
	);
}

export function Slips({ go }: { go: Go }) {
	const slips = useStored((one) => one.mySlips(dayOf()));
	const kg = (slips ?? [])
		.filter((one) => one.unit === 'kg' && (one.state === 'waiting' || one.state === 'good'))
		.reduce((sum, one) => sum + one.net, 0);
	return (
		<Frame go={go}>
			<View style={{ gap: 12 }}>
				<Head title="My slips today" onBack={() => go({ name: 'home' })} />
				{slips && slips.length > 0 && (
					<View style={{ backgroundColor: c.maize, borderRadius: 28, padding: 18 }}>
						<Txt>{`${slips.length} ${slips.length === 1 ? 'slip' : 'slips'}`}</Txt>
						<Txt w="bold" size={38}>
							{exact(Math.round(kg * 100) / 100, 'kg')}
						</Txt>
					</View>
				)}
				{slips?.length === 0 && (
					<View
						style={{ alignItems: 'center', gap: 10, backgroundColor: c.mist, borderRadius: 28, padding: 26 }}
					>
						<Picture name="slip" size={96} />
						<Title size={22}>Nothing was weighed today</Title>
					</View>
				)}
				{slips?.map((one) => (
					<Pressable
						key={one.number}
						accessibilityRole="button"
						accessibilityLabel={`${one.farmer.name}, ${exact(one.net, one.unit)}`}
						onPress={() => go({ name: 'slip', farmer: one.farmer.id, number: one.number })}
						style={{
							flexDirection: 'row',
							alignItems: 'center',
							gap: 12,
							minHeight: 92,
							borderRadius: 24,
							borderWidth: 2,
							borderColor: c.line,
							padding: 12,
						}}
					>
						<Picture name={picture(one.picture)} size={50} />
						<View style={{ flex: 1 }}>
							<Txt w="bold" size={19}>
								{one.farmer.name}
							</Txt>
							<Txt w="bold" size={22}>
								{exact(one.net, one.unit)}
							</Txt>
						</View>
						{one.grade && one.state !== 'cancelled' ? (
							<GradeMark grade={one.grade} size={44} />
						) : (
							<Chip middle kind={stateOf(one)[0]}>
								{one.state === 'waiting' ? 'Waits' : 'Gone'}
							</Chip>
						)}
					</Pressable>
				))}
				<Btn icon={Scale} onPress={() => go({ name: 'weigh' })}>
					Weigh food
				</Btn>
			</View>
		</Frame>
	);
}
