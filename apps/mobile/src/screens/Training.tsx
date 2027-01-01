import { Check, ChevronRight, CircleCheck, MapPin, Plus } from 'lucide-react-native';
import { useState } from 'react';
import { FlatList, Pressable, TextInput, View } from 'react-native';
import type { Go } from '@/App';
import type { Day, Lesson } from '@/core/types';
import { newId } from '@/platform/random';
import { useField, useStored } from '@/state';
import { Btn, Chip, Face, Field, Head, Picture, Problem, Title, Txt } from '@/ui/parts';
import { c, font } from '@/ui/theme';
import { FarmerRow } from './Farmers';
import { Frame } from './Frame';
import { dayOf, inSeason, picture, when } from './words';

const title = (lesson?: Lesson) => lesson?.title.en ?? 'Training';

function LessonCard({
	lesson,
	text,
	onPress,
	on,
}: {
	lesson: Lesson;
	text?: string;
	onPress: () => void;
	on?: boolean;
}) {
	return (
		<Pressable
			accessibilityRole={on === undefined ? 'button' : 'radio'}
			aria-checked={on}
			accessibilityLabel={`${title(lesson)}${text ? `. ${text}` : ''}`}
			onPress={onPress}
			style={({ pressed }) => ({
				flexDirection: 'row',
				alignItems: 'center',
				gap: 14,
				minHeight: 92,
				padding: 12,
				borderRadius: 24,
				borderWidth: on === undefined ? 2 : 4,
				borderColor: on ? c.spinach : c.line,
				backgroundColor: on ? c.spinachSoft : pressed ? c.mist : c.white,
			})}
		>
			<Picture name={picture(lesson.picture)} size={62} />
			<View style={{ flex: 1 }}>
				<Txt w="bold" size={20}>
					{title(lesson)}
				</Txt>
				{text && <Txt size={17}>{text}</Txt>}
			</View>
			{on ? (
				<Check size={28} strokeWidth={3.2} color={c.spinach} />
			) : (
				on === undefined && <ChevronRight size={26} color={c.soil} />
			)}
		</Pressable>
	);
}

export function Training({ go }: { go: Go }) {
	const lessons = useStored((one) => one.news('lessons')) ?? [];
	const days = useStored((one) => one.days()) ?? [];
	const need = useStored(async (one) => {
		const all = (await one.news('lessons')) ?? [];
		const counted = [];
		for (const lesson of all) counted.push({ lesson, farmers: (await one.stillNeed(lesson)).length });
		return counted
			.filter((row) => row.farmers > 0)
			.sort((a, b) => Number(inSeason(b.lesson)) - Number(inSeason(a.lesson)) || b.farmers - a.farmers);
	}, []);
	const [all, setAll] = useState(false);
	const today = dayOf();
	const coming = days.filter((one) => one.day >= today || !one.done);
	const before = days.filter((one) => !coming.includes(one)).reverse();
	const row = (day: Day) => {
		const lesson = lessons.find((one) => one.id === day.lesson);
		const now = day.day === today && !day.done;
		return (
			<Pressable
				key={day.id}
				accessibilityRole="button"
				accessibilityLabel={`${title(lesson)}, ${when(day.day)}, ${day.place}`}
				onPress={() => go({ name: 'day', id: day.id })}
				style={{
					flexDirection: 'row',
					alignItems: 'center',
					gap: 14,
					padding: 14,
					borderRadius: 26,
					borderWidth: 2,
					borderColor: now ? c.maize : c.line,
					backgroundColor: now ? c.maize : c.white,
				}}
			>
				<View style={{ padding: 8, borderRadius: 18, backgroundColor: now ? c.white : c.mist }}>
					<Picture name={picture(lesson?.picture ?? 'star')} size={54} />
				</View>
				<View style={{ flex: 1, gap: 2 }}>
					<Txt w="bold" size={21}>
						{when(day.day)}
						{day.time ? `, ${day.time}` : ''}
					</Txt>
					<Txt size={18}>{title(lesson)}</Txt>
					<View style={{ flexDirection: 'row', alignItems: 'center', gap: 5 }}>
						<MapPin size={17} color={c.soil} />
						<Txt size={17} style={{ flex: 1 }}>
							{day.place}
						</Txt>
					</View>
					{(day.done || day.guests.length > 0) && (
						<Chip kind={day.done ? 'good' : 'wait'}>{`${day.guests.length} came`}</Chip>
					)}
				</View>
			</Pressable>
		);
	};
	return (
		<Frame go={go}>
			<View style={{ gap: 14 }}>
				<Head title="Training" onBack={() => go({ name: 'home' })} />
				<Btn icon={Plus} onPress={() => go({ name: 'plan' })}>
					Plan a training day
				</Btn>
				{coming.length === 0 && (
					<View
						style={{ borderRadius: 26, backgroundColor: c.mist, padding: 24, alignItems: 'center', gap: 8 }}
					>
						<Picture name="shade" size={90} />
						<Txt w="bold" size={20} center>
							No training day is planned
						</Txt>
					</View>
				)}
				{coming.map(row)}
				{before.length > 0 && (
					<Btn small tone="quiet" onPress={() => setAll(!all)}>
						{all ? 'Hide days before' : 'Show days before'}
					</Btn>
				)}
				{all && before.map(row)}
				{!!need?.length && <Title size={25}>Who still needs a lesson</Title>}
				{need?.map(({ lesson, farmers }) => (
					<LessonCard
						key={lesson.id}
						lesson={lesson}
						text={`${farmers} ${farmers === 1 ? 'farmer' : 'farmers'}${inSeason(lesson) ? '. This is the season' : ''}`}
						onPress={() => go({ name: 'need', id: lesson.id })}
					/>
				))}
				<Btn tone="soil" onPress={() => go({ name: 'lessons' })}>
					All lessons
				</Btn>
			</View>
		</Frame>
	);
}

export function Lessons({ go }: { go: Go }) {
	const lessons = useStored((one) => one.news('lessons'));
	return (
		<Frame go={go}>
			<View style={{ gap: 12 }}>
				<Head title="Lessons" onBack={() => go({ name: 'training' })} />
				{lessons?.length === 0 && <Txt size={20}>No lesson is open yet. Ask the office.</Txt>}
				{[...(lessons ?? [])]
					.sort((a, b) => Number(inSeason(b)) - Number(inSeason(a)))
					.map((one) => (
						<LessonCard
							key={one.id}
							lesson={one}
							text={`${one.minutes} minutes${inSeason(one) ? '. This is the season' : ''}`}
							onPress={() => go({ name: 'lesson', id: one.id })}
						/>
					))}
			</View>
		</Frame>
	);
}

export function Need({ go, id }: { go: Go; id: string }) {
	const lesson = useStored(async (one) => (await one.news('lessons'))?.find((row) => row.id === id), [id]);
	const farmers = useStored(async (one) => (lesson ? one.stillNeed(lesson) : []), [lesson]);
	return (
		<Frame go={go} scroll={false}>
			<FlatList
				data={farmers ?? []}
				keyExtractor={(one) => one.id}
				contentContainerStyle={{ gap: 10, paddingBottom: 40 }}
				ListHeaderComponent={
					<View style={{ gap: 12 }}>
						<Head title={title(lesson)} onBack={() => go({ name: 'training' })} />
						<Txt size={19}>These farmers did not hear this lesson yet. Touch one to start it.</Txt>
						<Btn icon={Plus} onPress={() => go({ name: 'plan', lesson: id })}>
							Plan a day for them
						</Btn>
					</View>
				}
				renderItem={({ item }) => (
					<FarmerRow farmer={item} onPress={() => go({ name: 'lesson', id, farmer: item.id })} />
				)}
			/>
		</Frame>
	);
}

export function TrainingDay({ go, id }: { go: Go; id: string }) {
	const { store, sync } = useField();
	const day = useStored((one) => one.day(id), [id]);
	const lesson = useStored(
		async (one) => (await one.news('lessons'))?.find((row) => row.id === day?.lesson),
		[day?.lesson],
	);
	const [search, setSearch] = useState('');
	const farmers = useStored(async (one) => (day ? one.ward(day.area, search) : []), [day?.area, search]);
	if (day === undefined) return <Frame go={go}>{null}</Frame>;
	if (day === null)
		return (
			<Frame go={go}>
				<View style={{ gap: 16 }}>
					<Title>This training day is not there any more</Title>
					<Btn onPress={() => go({ name: 'training' })}>Training</Btn>
				</View>
			</Frame>
		);
	const open = !day.done && day.day <= dayOf();
	const came = new Set(day.guests);
	return (
		<Frame go={go} scroll={false}>
			<FlatList
				data={farmers ?? []}
				key="two"
				numColumns={2}
				keyExtractor={(one) => one.id}
				keyboardShouldPersistTaps="handled"
				columnWrapperStyle={{ gap: 10 }}
				contentContainerStyle={{ gap: 10, paddingBottom: 40 }}
				ListHeaderComponent={
					<View style={{ gap: 14, marginBottom: 4 }}>
						<Head title={title(lesson)} onBack={() => go({ name: 'training' })} />
						<View
							style={{
								flexDirection: 'row',
								alignItems: 'center',
								gap: 14,
								backgroundColor: c.maize,
								borderRadius: 28,
								padding: 16,
							}}
						>
							<View style={{ flex: 1, gap: 2 }}>
								<Txt w="bold" size={21}>
									{when(day.day)}
									{day.time ? `, ${day.time}` : ''}
								</Txt>
								<Txt>{day.place}</Txt>
							</View>
							<View
								accessibilityLabel={`${came.size} came`}
								accessibilityRole="image"
								style={{
									backgroundColor: c.white,
									borderRadius: 22,
									paddingHorizontal: 18,
									paddingVertical: 8,
									alignItems: 'center',
								}}
							>
								<Txt w="bold" size={34}>
									{came.size}
								</Txt>
								<Txt w="bold" size={16}>
									came
								</Txt>
							</View>
						</View>
						{lesson && (
							<Btn tone="soil" onPress={() => go({ name: 'lesson', id: lesson.id })}>
								Show the lesson
							</Btn>
						)}
						{day.day <= dayOf() ? (
							<Btn
								icon={CircleCheck}
								tone={day.done ? 'quiet' : 'main'}
								onPress={() => void store.finishDay(day, !day.done).then(sync)}
							>
								{day.done ? 'Open the list again' : 'The training is finished'}
							</Btn>
						) : (
							<Txt size={19}>On this day you touch each farmer who came.</Txt>
						)}
						{open && (
							<View style={{ gap: 10 }}>
								<Txt w="bold" size={20}>
									Touch each farmer who is here
								</Txt>
								<TextInput
									accessibilityLabel="Name of a farmer"
									placeholder="Name of a farmer"
									placeholderTextColor={c.soilSoft}
									value={search}
									onChangeText={setSearch}
									autoCorrect={false}
									style={{
										minHeight: 60,
										borderWidth: 2,
										borderColor: c.soilSoft,
										borderRadius: 18,
										paddingHorizontal: 16,
										fontFamily: font.text,
										fontSize: 20,
										color: c.soil,
									}}
								/>
							</View>
						)}
					</View>
				}
				ListEmptyComponent={farmers ? <Txt size={19}>No farmer found in this ward.</Txt> : undefined}
				renderItem={({ item }) => {
					const here = came.has(item.id);
					return (
						<Pressable
							accessibilityRole="checkbox"
							aria-checked={here}
							accessibilityLabel={item.name}
							disabled={!open}
							onPress={() => void store.touch(day, item.id).then(sync)}
							style={{
								flex: 1,
								maxWidth: '49%',
								alignItems: 'center',
								gap: 8,
								padding: 12,
								minHeight: 150,
								borderRadius: 26,
								borderWidth: 4,
								borderColor: here ? c.spinach : c.line,
								backgroundColor: here ? c.spinachSoft : c.white,
							}}
						>
							<Face face={item.face} size={76} />
							<Txt w="bold" size={18} center>
								{item.name}
							</Txt>
							{here && (
								<View
									style={{
										position: 'absolute',
										top: 8,
										right: 8,
										width: 38,
										height: 38,
										borderRadius: 19,
										backgroundColor: c.spinach,
										alignItems: 'center',
										justifyContent: 'center',
									}}
								>
									<Check size={25} strokeWidth={3.5} color={c.white} />
								</View>
							)}
						</Pressable>
					);
				}}
			/>
		</Frame>
	);
}

/** No calendar to fight with: the next two weeks as buttons. */
export function PlanDay({ go, lesson: first }: { go: Go; lesson?: string }) {
	const { store, sync } = useField();
	const lessons = useStored((one) => one.news('lessons')) ?? [];
	const wards = useStored((one) => one.wards()) ?? [];
	const [lesson, setLesson] = useState(first ?? '');
	const [ward, setWard] = useState('');
	const [place, setPlace] = useState('');
	const [day, setDay] = useState(dayOf());
	const [time, setTime] = useState('09:00');
	const [problem, setProblem] = useState<Record<string, string>>({});
	const area = ward || (wards.length === 1 ? (wards[0]?.id ?? '') : '');
	const now = new Date();
	const days = Array.from({ length: 14 }, (_, n) =>
		dayOf(new Date(now.getFullYear(), now.getMonth(), now.getDate() + n)),
	);
	const save = async () => {
		const wrong: Record<string, string> = {};
		if (!lesson) wrong.lesson = 'Choose a lesson.';
		if (!area) wrong.ward = 'Choose the ward.';
		if (!place.trim()) wrong.place = 'Write where it is.';
		setProblem(wrong);
		if (Object.keys(wrong).length > 0) return;
		const id = newId();
		await store.planDay({ id, lesson, area, place: place.trim(), day, time });
		void sync();
		go({ name: 'day', id });
	};
	const chips = (all: [string, string][], chosen: string, choose: (one: string) => void) => (
		<View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>
			{all.map(([key, name]) => (
				<Btn
					key={key}
					small
					on={chosen === key}
					tone={chosen === key ? 'soil' : 'quiet'}
					onPress={() => choose(key)}
				>
					{name}
				</Btn>
			))}
		</View>
	);
	return (
		<Frame go={go}>
			<View style={{ gap: 16 }}>
				<Head title="Plan a training day" onBack={() => go({ name: 'training' })} />
				<Txt w="bold" size={20}>
					Which lesson?
				</Txt>
				{(lesson ? lessons.filter((one) => one.id === lesson) : lessons).map((one) => (
					<LessonCard
						key={one.id}
						lesson={one}
						on={one.id === lesson}
						onPress={() => setLesson(one.id === lesson ? '' : one.id)}
					/>
				))}
				{problem.lesson && <Problem>{problem.lesson}</Problem>}
				{wards.length !== 1 && (
					<>
						<Txt w="bold" size={20}>
							Ward
						</Txt>
						{chips(
							wards.map((one) => [one.id, one.name]),
							area,
							setWard,
						)}
						{problem.ward && <Problem>{problem.ward}</Problem>}
					</>
				)}
				<Field
					label="Where?"
					placeholder="School hall"
					value={place}
					onChangeText={(text) => {
						setPlace(text);
						setProblem({});
					}}
					error={problem.place}
				/>
				<Txt w="bold" size={20}>
					Which day?
				</Txt>
				{chips(
					days.map((one, n) => [
						one,
						n < 2
							? when(one)
							: new Date(`${one}T12:00`).toLocaleDateString('en-ZA', { weekday: 'short', day: 'numeric' }),
					]),
					day,
					setDay,
				)}
				<Txt w="bold" size={20}>
					What time?
				</Txt>
				{chips(
					['08:00', '09:00', '10:00', '11:00', '13:00', '14:00', '15:00', '16:00'].map((one) => [one, one]),
					time,
					setTime,
				)}
				<Btn icon={Check} onPress={() => void save()}>
					Save the day
				</Btn>
			</View>
		</Frame>
	);
}
