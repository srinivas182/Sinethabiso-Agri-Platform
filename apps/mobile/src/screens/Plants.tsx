import { deaths, much } from '@giving';
import { Check, Plus, Trash2, TriangleAlert } from 'lucide-react-native';
import { useState } from 'react';
import { Pressable, View } from 'react-native';
import type { Go } from '@/App';
import { addDays } from '@/core/farm';
import type { Plants as Got, PlantWork, Thing } from '@/core/giving';
import { newId } from '@/platform/random';
import { useField, useStored } from '@/state';
import { Btn, Chip, Field, Head, Picture, Problem, Title, Txt } from '@/ui/parts';
import { c } from '@/ui/theme';
import { Tile, Tiles } from './FarmParts';
import { Frame, Sheet } from './Frame';
import { dayOf, picture, shortDay } from './words';

const digits = (text: string) => text.replace(/\D/g, '');
/** The Monday of this week. */
const monday = () => {
	const today = dayOf();
	return addDays(today, -((new Date(`${today}T12:00:00Z`).getUTCDay() + 6) % 7));
};

/** What a farmer wishes for, what comes, and what became of it. */
export function Plants({ go, id }: { go: Go; id: string }) {
	const { store, sync } = useField();
	const farmer = useStored((one) => one.farmer(id), [id]);
	const things = useStored((one) => one.news('things')) ?? [];
	const [wish, setWish] = useState(false);
	const [died, setDied] = useState<Got | null>(null);
	if (!farmer) return <Frame go={go}>{null}</Frame>;
	const { wishes, plants } = farmer.plants ?? { wishes: [], plants: [] };
	const thing = (key: string) => things.find((one) => one.key === key);
	const save = (work: PlantWork) => {
		setWish(false);
		setDied(null);
		void store.plants(work).then(sync);
	};
	const before = Object.fromEntries(
		(farmer.farm?.plantings ?? []).map((one) => [`crop:${one.crop}`, one.plants]),
	);
	return (
		<Frame go={go}>
			<View style={{ gap: 14 }}>
				<Head title={`Plants for ${farmer.name}`} onBack={() => go({ name: 'farmer', id })} />
				{things.length > 0 && (
					<Btn icon={Plus} onPress={() => setWish(true)}>
						Write down a wish
					</Btn>
				)}
				{plants.map((one) => {
					const mine = one.state === 'given';
					return (
						<View
							key={one.id}
							style={{
								borderRadius: 28,
								padding: 16,
								gap: 12,
								backgroundColor: one.stopped ? c.tomatoSoft : mine ? c.spinachSoft : c.maizeSoft,
							}}
						>
							<View style={{ flexDirection: 'row', alignItems: 'center', gap: 14 }}>
								<Picture name={picture(one.picture)} size={68} />
								<View style={{ flex: 1 }}>
									<Txt w="bold" size={24}>
										{much(one.amount, one.unit)}
									</Txt>
									<Txt size={19}>{one.name}</Txt>
									<Txt size={18}>
										{mine
											? `Since ${shortDay(one.day ?? dayOf())}`
											: one.day
												? [`Comes ${shortDay(one.day)}`, one.time, one.place].filter(Boolean).join(', ')
												: 'Waits for a car'}
									</Txt>
								</View>
							</View>
							{one.stopped && (
								<View style={{ flexDirection: 'row', gap: 10 }}>
									<TriangleAlert size={28} color={c.tomatoDark} />
									<Txt w="bold" color={c.tomatoDark} style={{ flex: 1 }}>
										The nursery stopped these plants. They must not be planted or given away.
									</Txt>
								</View>
							)}
							{one.planted && <Chip kind="good">{`Planted ${shortDay(one.planted)}`}</Chip>}
							{one.died !== null && (
								<Chip kind={one.died * 5 > one.amount ? 'bad' : 'good'}>{`${one.died} died`}</Chip>
							)}
							{mine && one.plant && !one.planted && !one.stopped && (
								<Btn
									icon={Check}
									label={`Planted today: ${one.name.toLowerCase()}`}
									onPress={() =>
										save({
											kind: 'plants.planted',
											data: { farmer: id, allotment: one.id, day: dayOf(), planting: newId() },
										})
									}
								>
									Planted today
								</Btn>
							)}
							{mine && one.plant && (
								<Btn
									tone="quiet"
									label={`How many died: ${one.name.toLowerCase()}`}
									onPress={() => setDied(one)}
								>
									How many died?
								</Btn>
							)}
						</View>
					);
				})}
				{wishes.length > 0 && <Title size={24}>Wishes</Title>}
				{wishes.map((one) => (
					<View
						key={one.id}
						style={{
							flexDirection: 'row',
							alignItems: 'center',
							gap: 14,
							borderRadius: 26,
							borderWidth: 2,
							borderColor: c.line,
							padding: 14,
						}}
					>
						<Picture name={picture(thing(one.thing)?.picture ?? 'crate')} size={54} />
						<View style={{ flex: 1 }}>
							<Txt w="bold" size={21}>
								{`${one.asked} ${thing(one.thing)?.name.toLowerCase() ?? ''}`}
							</Txt>
							<Txt size={18}>{`Week of ${shortDay(one.week)}`}</Txt>
						</View>
						<Pressable
							accessibilityRole="button"
							accessibilityLabel={`Take the wish for ${thing(one.thing)?.name.toLowerCase()} away`}
							onPress={() => save({ kind: 'wish.gone', data: { farmer: id, wish: one.id } })}
							style={{ width: 56, height: 56, alignItems: 'center', justifyContent: 'center' }}
						>
							<Trash2 size={27} color={c.soil} />
						</Pressable>
					</View>
				))}
				{wishes.length + plants.length === 0 && (
					<View style={{ alignItems: 'center', backgroundColor: c.mist, borderRadius: 28, padding: 30 }}>
						<Picture name="tray" size={110} />
						<Txt size={20} center>
							Nothing yet. Ask what this farmer wants to plant in the next weeks.
						</Txt>
					</View>
				)}
			</View>
			<Sheet open={wish} title="Which plants?" onClose={() => setWish(false)}>
				{wish && (
					<WishForm
						things={things}
						before={before}
						save={(data) => save({ kind: 'wish.add', data: { farmer: id, id: newId(), ...data } })}
					/>
				)}
			</Sheet>
			<Sheet open={died !== null} title="How many died?" onClose={() => setDied(null)}>
				{died && (
					<DiedForm
						one={died}
						save={(data) => save({ kind: 'plants.died', data: { farmer: id, allotment: died.id, ...data } })}
					/>
				)}
			</Sheet>
		</Frame>
	);
}

function WishForm({
	things,
	before,
	save,
}: {
	things: Thing[];
	before: Record<string, number | null>;
	save: (data: { thing: string; week: string; asked: number }) => void;
}) {
	const [thing, setThing] = useState('');
	const [weeks, setWeeks] = useState(4);
	const [asked, setAsked] = useState('');
	const [problem, setProblem] = useState('');
	const week = addDays(monday(), weeks * 7);
	const one = things.find((it) => it.key === thing);
	const wrong = one?.months?.length && !one.months.includes(Number(week.slice(5, 7)));
	return (
		<>
			<Tiles>
				{things.map((it) => (
					<Tile
						key={it.key}
						name={it.picture}
						text={it.name}
						on={thing === it.key}
						onPress={() => {
							setThing(it.key);
							setProblem('');
							const last = before[it.key];
							if (last) setAsked(String(last));
						}}
					/>
				))}
			</Tiles>
			<Field
				label="How many?"
				keyboardType="number-pad"
				value={asked}
				onChangeText={(text) => {
					setAsked(digits(text));
					setProblem('');
				}}
				help={before[thing] ? `The last time it was ${before[thing]}.` : undefined}
			/>
			<Txt w="bold">When?</Txt>
			<View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>
				{(
					[
						[1, 'Next week'],
						[4, 'In 4 weeks'],
						[6, 'In 6 weeks'],
						[8, 'In 2 months'],
						[13, 'In 3 months'],
					] as const
				).map(([n, text]) => (
					<Btn
						key={n}
						small
						on={weeks === n}
						tone={weeks === n ? 'soil' : 'quiet'}
						onPress={() => setWeeks(n)}
						style={{ flexGrow: 1 }}
					>
						{text}
					</Btn>
				))}
			</View>
			{!!wrong && <Chip kind="wait">{`Not a good month for ${one?.name.toLowerCase()}`}</Chip>}
			{problem !== '' && <Problem>{problem}</Problem>}
			<Btn
				icon={Check}
				onPress={() => {
					if (!thing) return setProblem('Choose a picture.');
					if (Number(asked) < 1) return setProblem('Write how many.');
					save({ thing, week, asked: Number(asked) });
				}}
			>
				Save the wish
			</Btn>
		</>
	);
}

function DiedForm({ one, save }: { one: Got; save: (data: { plants: number; why: string | null }) => void }) {
	const [plants, setPlants] = useState('');
	const [why, setWhy] = useState('');
	const [problem, setProblem] = useState('');
	return (
		<>
			<Btn tone="quiet" onPress={() => save({ plants: 0, why: null })}>
				None, all live
			</Btn>
			<Field
				label="Dead plants"
				keyboardType="number-pad"
				value={plants}
				onChangeText={(text) => {
					setPlants(digits(text));
					setProblem('');
				}}
				help={`Of ${one.amount}`}
			/>
			<Txt w="bold">Why?</Txt>
			<Tiles>
				{Object.entries(deaths).map(([key, it]) => (
					<Tile
						key={key}
						name={it.picture}
						text={it.name}
						on={why === key}
						onPress={() => {
							setWhy(key);
							setProblem('');
						}}
					/>
				))}
			</Tiles>
			{problem !== '' && <Problem>{problem}</Problem>}
			<Btn
				icon={Check}
				onPress={() => {
					if (plants === '') return setProblem('Write how many.');
					if (Number(plants) > one.amount) return setProblem(`There were only ${one.amount}.`);
					if (Number(plants) > 0 && !why) return setProblem('Choose why.');
					save({ plants: Number(plants), why: why || null });
				}}
			>
				Save
			</Btn>
		</>
	);
}

/** Farmers with plants that the nursery stopped. The officer goes there first. */
export function BadPlants({ go }: { go: Go }) {
	const farmers = useStored((one) => one.badPlants()) ?? [];
	return (
		<Frame go={go}>
			<View style={{ gap: 14 }}>
				<Head title="Go there first" onBack={() => go({ name: 'home' })} />
				<Txt size={19}>
					The nursery stopped the plants of these farmers. They should not plant them or give them away.
				</Txt>
				{farmers.map((one) => (
					<Pressable
						key={one.id}
						accessibilityRole="button"
						accessibilityLabel={one.name}
						onPress={() => go({ name: 'plants', id: one.id })}
						style={{
							minHeight: 84,
							borderRadius: 26,
							backgroundColor: c.tomatoSoft,
							padding: 18,
							justifyContent: 'center',
						}}
					>
						<Txt w="bold" size={22}>
							{one.name}
						</Txt>
						{one.phone && <Txt size={18}>{one.phone}</Txt>}
					</Pressable>
				))}
			</View>
		</Frame>
	);
}
