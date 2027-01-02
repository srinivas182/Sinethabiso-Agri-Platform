import type { PictureName } from '@art';
import { Camera, ChevronRight, CircleCheck, LockKeyhole, Pencil, Phone } from 'lucide-react-native';
import { useState } from 'react';
import { Linking, Pressable, View } from 'react-native';
import type { Go } from '@/App';
import { groupStage } from '@/core/animals';
import { mustWait } from '@/core/farm';
import { cleanPhone } from '@/core/id-number';
import { type Farmer, type Group, purposes } from '@/core/types';
import { exact } from '@/core/weighing';
import { takePhoto } from '@/platform/things';
import { useField, useStored } from '@/state';
import { Btn, Chip, Face, Field, Head, Picture, Problem, Speaker, Stepper, Title, Txt } from '@/ui/parts';
import { c } from '@/ui/theme';
import { ConsentQuestion, KindChooser } from './Consent';
import { Frame, Sheet } from './Frame';
import { ago, dayOf, fits, inSeason, kindPictures, picture, purposeNames, states } from './words';

function Change({ farmer, onClose }: { farmer: Farmer; onClose: () => void }) {
	const { store, sync } = useField();
	const [now, setNow] = useState({
		name: farmer.name,
		phone: farmer.phone ?? '',
		farms: farmer.farms,
		adults: farmer.adults,
		children: farmer.children,
	});
	const [problem, setProblem] = useState<Record<string, string>>({});
	const save = async () => {
		const phone = now.phone ? cleanPhone(now.phone) : null;
		if (!now.name.trim()) return setProblem({ name: 'Write the name.' });
		if (now.phone && !phone) return setProblem({ phone: 'Write it like 082 123 4567.' });
		await store.change(farmer.id, { ...now, name: now.name.trim(), phone });
		void sync();
		onClose();
	};
	return (
		<Sheet open title={`Change ${farmer.name}`} onClose={onClose}>
			<Field
				label="Name and surname"
				value={now.name}
				onChangeText={(name) => setNow({ ...now, name })}
				error={problem.name}
			/>
			<Field
				label="Phone number"
				keyboardType="phone-pad"
				value={now.phone}
				onChangeText={(phone) => setNow({ ...now, phone })}
				error={problem.phone}
			/>
			<Stepper label="Adults" value={now.adults} onChange={(adults) => setNow({ ...now, adults })} />
			<Stepper label="Children" value={now.children} onChange={(children) => setNow({ ...now, children })} />
			<KindChooser chosen={now.farms} language="en" onChange={(farms) => setNow({ ...now, farms })} />
			<Btn onPress={save}>Save</Btn>
		</Sheet>
	);
}

function Door({
	name,
	text,
	picture,
	back,
	onPress,
}: {
	name: string;
	text: string;
	picture: PictureName;
	back: string;
	onPress: () => void;
}) {
	return (
		<Pressable
			accessibilityRole="button"
			accessibilityLabel={name}
			onPress={onPress}
			style={{
				flexDirection: 'row',
				alignItems: 'center',
				gap: 14,
				minHeight: 92,
				borderRadius: 26,
				backgroundColor: back,
				padding: 14,
			}}
		>
			<View style={{ padding: 8, borderRadius: 18, backgroundColor: c.white }}>
				<Picture name={picture} size={48} />
			</View>
			<View style={{ flex: 1 }}>
				<Txt w="bold" size={23} color={c.white}>
					{name}
				</Txt>
				<Txt color={c.white}>{text}</Txt>
			</View>
			<ChevronRight size={28} color={c.white} />
		</Pressable>
	);
}

export function FarmerPage({ go, id, fresh }: { go: Go; id: string; fresh?: boolean }) {
	const { store, sync } = useField();
	const farmer = useStored((one) => one.farmer(id), [id]);
	const work = useStored((one) => one.work(undefined, id), [id]);
	const photo = useStored((one) => one.photoOf(id), [id]);
	const ward = useStored(
		async (one) => (await one.wards()).find((w) => w.id === farmer?.area)?.name,
		[farmer?.area],
	);
	const write = useStored(async (one) => JSON.parse((await one.meta('me')) ?? '{}').write !== false) ?? true;
	const lessons = useStored(
		async (one) => ((await one.news('lessons')) ?? []).filter((row) => fits(row.farms, farmer?.farms ?? [])),
		[farmer?.farms.join()],
	);
	const advice = useStored(
		async (one) =>
			((await one.news('advice')) ?? []).filter(
				(row) =>
					fits(row.farms, farmer?.farms ?? []) &&
					(row.months.length === 0 || inSeason(row)) &&
					(row.wards === null || row.wards.includes(farmer?.area ?? '')),
			),
		[farmer?.farms.join(), farmer?.area],
	);
	const kinds = useStored(async (one) => (await one.news('animals'))?.kinds ?? null);
	const canPay = useStored(async (one) => (await one.news('money')) === true);
	const hasRights = useStored(async (one) => (await one.news('rights')) === true);
	const canWish = useStored(async (one) => (await one.news('things')) !== null);
	const scale = useStored(async (one) => await one.news('weighing'));
	const hasRound = useStored(async (one) => (await one.news('round')) !== null);
	const hasFarm = useStored(async (one) => (await one.news('crops')) !== null);
	const [open, setOpen] = useState<'ask' | 'change' | null>(null);
	const [problem, setProblem] = useState<string | null>(null);
	if (farmer === undefined) return <Frame go={go}>{null}</Frame>;
	if (farmer === null)
		return (
			<Frame go={go}>
				<View style={{ gap: 16 }}>
					<Title>This farmer is not on this phone any more</Title>
					<Btn onPress={() => go({ name: 'farmers' })}>All farmers</Btn>
				</View>
			</Frame>
		);
	const known = (lesson: string) =>
		(({ passed: ['good', 'Learned'], came: ['good', 'Heard it'], none: ['wait', 'Not yet'] }) as const)[
			farmer.learned?.[lesson] ?? 'none'
		];
	const growing = farmer.farm?.plantings ?? [];
	const animals = farmer.animals ?? [];
	const stageOf = (one: Group) =>
		groupStage(
			one,
			kinds?.find((kind) => kind.id === one.animals),
			dayOf(),
		);
	const waiting = (work?.length ?? 0) > 0 || !!photo;
	const left = purposes.filter((one) => farmer.answers[one] === undefined).length;
	return (
		<Frame go={go}>
			<View style={{ gap: 18 }}>
				{fresh ? (
					<View
						style={{
							backgroundColor: c.spinach,
							borderRadius: 28,
							padding: 20,
							flexDirection: 'row',
							alignItems: 'center',
							gap: 14,
						}}
					>
						<CircleCheck size={48} color={c.white} />
						<View style={{ flex: 1 }}>
							<Title color={c.white} size={25}>
								{farmer.name} is saved
							</Title>
							<Txt color={c.white}>
								{waiting ? 'Safe on this phone. It is sent when there is network.' : 'And sent.'}
							</Txt>
						</View>
					</View>
				) : (
					<Head title={farmer.name} onBack={() => go({ name: 'farmers' })} />
				)}
				<View style={{ backgroundColor: c.maize, borderRadius: 30, padding: 20, gap: 16 }}>
					<View style={{ flexDirection: 'row', alignItems: 'center', gap: 12 }}>
						<Face face={farmer.face} photo={photo} size={80} />
						<View style={{ flex: 1, gap: 4 }}>
							<Txt w="bold" size={farmer.number ? 18 : 20} numberOfLines={farmer.number ? 1 : 2}>
								{farmer.number ?? 'The number comes later'}
							</Txt>
							{ward && <Txt>{ward}</Txt>}
							{waiting && <Chip kind="wait">On this phone</Chip>}
							{farmer.photo && !photo && <Chip kind="good">Photo is sent</Chip>}
						</View>
					</View>
					{farmer.farms.length > 0 && (
						<View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>
							{farmer.farms.map((kind) => (
								<View key={kind} style={{ backgroundColor: c.white, borderRadius: 16, padding: 8 }}>
									<Picture name={kindPictures[kind] ?? 'spinach'} size={46} />
								</View>
							))}
						</View>
					)}
					{farmer.phone && (
						<Btn tone="soil" icon={Phone} onPress={() => void Linking.openURL(`tel:${farmer.phone}`)}>
							{farmer.phone}
						</Btn>
					)}
				</View>
				{fresh && (
					<Btn tone="maize" onPress={() => go({ name: 'new' })}>
						Add the next farmer
					</Btn>
				)}
				{write && (
					<View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 10 }}>
						<Btn small tone="quiet" icon={Pencil} onPress={() => setOpen('change')}>
							Change
						</Btn>
						{farmer.answers.photo && (
							<Btn
								small
								tone="quiet"
								icon={Camera}
								onPress={async () => {
									const taken = await takePhoto();
									if (taken === 'not-allowed')
										return setProblem('The camera is closed. Allow it in the settings of your phone.');
									if (taken) await store.keepPhoto(id, taken);
									void sync();
								}}
							>
								Photo
							</Btn>
						)}
						{hasRights && (
							<Btn small tone="quiet" icon={LockKeyhole} onPress={() => go({ name: 'rights', id })}>
								Privacy
							</Btn>
						)}
					</View>
				)}
				{problem && <Problem>{problem}</Problem>}
				{write && hasRound && (
					<Door
						name="I was here"
						picture="boots"
						back={c.beetroot}
						onPress={() => go({ name: 'visit', farmer: id })}
						text={
							farmer.visit
								? `Last visit ${ago(farmer.visit.last)}: ${states[farmer.visit.state].name.toLowerCase()}`
								: 'Nobody was here yet'
						}
					/>
				)}
				{scale?.weigh && (
					<Door
						name="Weigh"
						picture="scale"
						back={c.water}
						onPress={() => go({ name: 'weigh', farmer: id })}
						text={
							farmer.slips?.[0]
								? `Last time: ${exact(farmer.slips[0].net, farmer.slips[0].unit)}`
								: 'Nothing was weighed yet'
						}
					/>
				)}
				{hasFarm && (
					<Door
						name="Farm"
						picture="plot"
						back={c.spinach}
						onPress={() => go({ name: 'farm', id })}
						text={
							growing.length === 0
								? 'Write down what grows'
								: growing.some((one) => mustWait(one, dayOf()))
									? 'Wait: there is spray on the food'
									: `${growing.length} ${growing.length === 1 ? 'planting' : 'plantings'}`
						}
					/>
				)}
				{canPay && (
					<Door
						name="Money"
						picture="money"
						back={farmer.money?.way || farmer.money?.next ? c.soil : c.tomato}
						onPress={() => go({ name: 'money', id })}
						text={
							!farmer.money?.way && !farmer.money?.next
								? 'Ask where the money goes'
								: farmer.money.backs.some((one) => one.state === 'asks')
									? 'The farmer must say yes or no'
									: farmer.money.payments[0]?.state === 'failed'
										? 'A payment came back'
										: farmer.money.owed > 0
											? 'Money waits for the next payment'
											: 'Everything is paid'
						}
					/>
				)}
				{canWish && (
					<Door
						name="Plants"
						picture="tray"
						back={farmer.plants?.plants.some((one) => one.stopped) ? c.tomato : c.water}
						onPress={() => go({ name: 'plants', id })}
						text={
							farmer.plants?.plants.some((one) => one.stopped)
								? 'Something may be wrong with the plants'
								: farmer.plants?.plants.some((one) => one.state === 'set')
									? 'Plants are on the way'
									: farmer.plants?.wishes.length
										? 'Waits for plants'
										: 'Write down a wish'
						}
					/>
				)}
				{kinds && (
					<Door
						name="Animals"
						picture="hen"
						back={c.beetroot}
						onPress={() => go({ name: 'animals', id })}
						text={
							animals.length === 0
								? 'Write down the animals'
								: animals.some((one) => stageOf(one).many)
									? 'Too many died this week'
									: animals.some((one) => stageOf(one).wait)
										? 'Wait: there is medicine in the food'
										: `${animals.reduce((sum, one) => sum + one.number, 0)} animals`
						}
					/>
				)}
				<View style={{ gap: 4 }}>
					<Title size={24}>What {farmer.name.split(' ')[0] ?? 'the farmer'} said</Title>
					{purposes.map((one) => (
						<View
							key={one}
							style={{
								flexDirection: 'row',
								alignItems: 'center',
								gap: 10,
								minHeight: 58,
								borderBottomWidth: 2,
								borderColor: c.line,
							}}
						>
							<Txt style={{ flex: 1 }}>{purposeNames[one]}</Txt>
							{farmer.answers[one] === undefined ? (
								<Chip middle kind="wait">
									Not asked
								</Chip>
							) : farmer.answers[one] ? (
								<Chip middle kind="good">
									Yes
								</Chip>
							) : (
								<Chip middle kind="none">
									No
								</Chip>
							)}
						</View>
					))}
				</View>
				{write && (
					<Btn tone={left > 0 ? 'main' : 'quiet'} onPress={() => setOpen('ask')}>
						{left > 0 ? `Ask ${left === 1 ? 'one question' : `${left} questions`}` : 'Change an answer'}
					</Btn>
				)}
				{!!advice?.length && (
					<View style={{ gap: 10 }}>
						<Title size={24}>Tell {farmer.name.split(' ')[0] ?? 'the farmer'} now</Title>
						{advice.slice(0, 3).map((one) => (
							<View
								key={one.id}
								style={{
									flexDirection: 'row',
									alignItems: 'center',
									gap: 12,
									borderRadius: 24,
									backgroundColor: c.beetroot,
									padding: 14,
								}}
							>
								<View style={{ padding: 8, borderRadius: 18, backgroundColor: c.white }}>
									<Picture name={picture(one.picture)} size={46} />
								</View>
								<Txt w="bold" color={c.white} style={{ flex: 1 }}>
									{one.text[farmer.language] ?? one.text.en}
								</Txt>
								<Speaker
									text={one.text[farmer.language] ?? one.text.en ?? ''}
									language={one.text[farmer.language] ? farmer.language : 'en'}
									look="white"
								/>
							</View>
						))}
					</View>
				)}
				{!!lessons?.length && (
					<View style={{ gap: 10 }}>
						<Title size={24}>Lessons</Title>
						{lessons.map((one) => (
							<Pressable
								key={one.id}
								accessibilityRole="button"
								accessibilityLabel={`${one.title.en}. ${known(one.id)[1]}`}
								onPress={() => go({ name: 'lesson', id: one.id, farmer: id })}
								style={{
									flexDirection: 'row',
									alignItems: 'center',
									gap: 12,
									minHeight: 78,
									borderRadius: 22,
									borderWidth: 2,
									borderColor: c.line,
									padding: 10,
								}}
							>
								<Picture name={picture(one.picture)} size={50} />
								<View style={{ flex: 1, gap: 3 }}>
									<Txt w="bold">{one.title.en}</Txt>
									<Chip kind={known(one.id)[0]}>{known(one.id)[1]}</Chip>
								</View>
							</Pressable>
						))}
					</View>
				)}
				<Txt color={c.soilSoft}>
					{[
						farmer.adults !== null && `Adults: ${farmer.adults}`,
						farmer.children !== null && `Children: ${farmer.children}`,
						farmer.idEnd && `ID ends with ${farmer.idEnd}`,
					]
						.filter(Boolean)
						.join(', ')}
				</Txt>
			</View>
			{open === 'change' && <Change farmer={farmer} onClose={() => setOpen(null)} />}
			<Sheet open={open === 'ask'} title={`Ask ${farmer.name}`} onClose={() => setOpen(null)}>
				{purposes.map((one) => (
					<ConsentQuestion
						key={one}
						purpose={one}
						language={farmer.language}
						answer={farmer.answers[one]}
						onAnswer={(answer, words) => {
							if (farmer.answers[one] !== answer) void store.answer(id, one, answer, words).then(sync);
						}}
					/>
				))}
				<Btn onPress={() => setOpen(null)}>Done</Btn>
			</Sheet>
		</Frame>
	);
}
