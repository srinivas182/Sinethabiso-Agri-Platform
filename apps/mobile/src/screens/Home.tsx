import { say } from '@nursery';
import {
	BadgeCheck,
	ChevronRight,
	CircleQuestionMark,
	GraduationCap,
	MessageCircle,
	Mic,
	Plus,
	ReceiptText,
	TriangleAlert,
	Users,
} from 'lucide-react-native';
import { Pressable, View } from 'react-native';
import type { Go } from '@/App';
import { jobsOf, toCheck } from '@/core/nursery';
import { useStored } from '@/state';
import { Picture, Title, Txt } from '@/ui/parts';
import { c } from '@/ui/theme';
import { Frame } from './Frame';
import { dayOf, jobTitle, shortDay } from './words';

export function Home({ go }: { go: Go }) {
	const counts = useStored((store) => store.counts());
	const me = useStored(
		async (store) =>
			JSON.parse((await store.meta('me')) ?? 'null') as {
				name: string;
				write?: boolean;
				roles: { name: string; area: string }[];
			} | null,
	);
	const training = useStored(async (store) => {
		if ((await store.news('lessons')) === null) return null;
		return (await store.days()).filter((one) => one.day === dayOf() && !one.done);
	});
	const alarms = useStored(async (store) => (await store.news('animals'))?.alarms ?? []);
	const scale = useStored(async (store) => await store.news('weighing'));
	const toGrade = useStored(async (store) => (await store.toGrade()).length) ?? 0;
	const plants = useStored(async (store) => {
		const known = await store.nursery();
		if (!known) return null;
		const today = dayOf();
		const jobs = known.write ? jobsOf(known.batches, known.places, today) : [];
		const first = jobs[0];
		return {
			...known,
			jobs: jobs.length,
			checks: known.release ? toCheck(known.batches, today).length : 0,
			first: first
				? say(
						first,
						known.batches.find((one) => one.id === first.batch),
						known.places.find((one) => one.id === first.place),
					)
				: null,
		};
	});
	const trips = useStored((store) => store.trips());
	const brings = useStored((store) => store.brings());
	const bad = useStored((store) => store.badPlants()) ?? [];
	const round = useStored(async (store) => await store.news('round'));
	const jobs = useStored((store) => store.myJobs()) ?? [];
	const told = useStored((store) => store.news('told'));
	const costs = useStored((store) => store.costs());
	const questions = useStored((store) => store.questions());
	const yes = useStored((store) => store.yeses()) ?? [];
	const fetched = useStored((store) => store.meta('fetched'));
	const card = (
		back: string,
		front: string,
		icon: React.ReactNode,
		title: string,
		text: string,
		press: () => void,
	) => (
		<Pressable
			key={title}
			accessibilityRole="button"
			accessibilityLabel={`${title}. ${text}`}
			onPress={press}
			style={({ pressed }) => ({
				flexDirection: 'row',
				alignItems: 'center',
				gap: 16,
				minHeight: 98,
				borderRadius: 26,
				backgroundColor: back,
				padding: 16,
				transform: [{ scale: pressed ? 0.98 : 1 }],
			})}
		>
			{icon}
			<View style={{ flex: 1 }}>
				<Txt w="bold" size={23} color={front}>
					{title}
				</Txt>
				<Txt size={17} color={front}>
					{text}
				</Txt>
			</View>
			<ChevronRight size={30} color={front} />
		</Pressable>
	);
	return (
		<Frame go={go}>
			<View style={{ gap: 14 }}>
				<View style={{ marginBottom: 4 }}>
					<Title size={32}>{me ? `Hello, ${me.name}` : 'One moment'}</Title>
					<Txt size={19}>
						{me
							? me.roles.map((one) => `${one.name}, ${one.area}`).join('. ')
							: 'Your farmers are coming to this phone.'}
					</Txt>
				</View>
				{alarms?.map((one) => (
					<View
						key={one.id}
						accessibilityRole="alert"
						style={{
							flexDirection: 'row',
							gap: 14,
							borderRadius: 26,
							backgroundColor: c.tomato,
							padding: 18,
						}}
					>
						<TriangleAlert size={38} color={c.white} />
						<View style={{ flex: 1, gap: 4 }}>
							<Txt w="bold" size={21} color={c.white}>
								{`${one.ward}: many ${one.about} die on ${one.farms} farms`}
							</Txt>
							<Txt color={c.white}>
								{`Carry no ${one.about === 'birds' ? 'birds, eggs or feed' : 'fish, water or nets'} from farm to farm. Wash your hands and shoes at each farm.`}
							</Txt>
						</View>
					</View>
				))}
				{round &&
					(round.visits || jobs.length > 0) &&
					card(
						jobs.some((one) => one.late) ? c.tomatoSoft : c.waterSoft,
						c.soil,
						<Picture name="boots" size={58} />,
						'My round',
						jobs[0]
							? `${jobs.length === 1 ? '1 job' : `${jobs.length} jobs`}. First: ${jobTitle(jobs[0])}`
							: 'Whom to visit next',
						() => go({ name: 'round' }),
					)}
				{questions &&
					card(
						questions.open.some((one) => one.kind === 'danger') ? c.tomato : c.beetroot,
						c.white,
						<Mic size={46} color={c.white} />,
						questions.open.length > 0
							? `${questions.open.length} ${questions.open.length === 1 ? 'question' : 'questions'} for you`
							: 'Ask',
						questions.open[0]
							? `${questions.open[0].name}: ${questions.open[0].words}`
							: 'Speak, and hear what the lessons say',
						() => go({ name: 'ask' }),
					)}
				{bad.length > 0 &&
					card(
						c.tomato,
						c.white,
						<TriangleAlert size={44} color={c.white} />,
						bad.length === 1 ? '1 farmer has bad plants' : `${bad.length} farmers have bad plants`,
						'The nursery stopped them. Go there first',
						() => go({ name: 'bad' }),
					)}
				{brings && brings.length > 0 && (
					<Pressable
						accessibilityRole="button"
						accessibilityLabel="Food for buyers"
						onPress={() => go({ name: 'brings' })}
						style={({ pressed }) => ({
							minHeight: 200,
							borderRadius: 32,
							backgroundColor: c.spinach,
							padding: 20,
							gap: 12,
							transform: [{ scale: pressed ? 0.98 : 1 }],
						})}
					>
						<View style={{ flexDirection: 'row', alignItems: 'center', gap: 12 }}>
							<View style={{ flex: 1 }}>
								<Title size={27} color={c.white}>
									{(brings[0]?.day ?? '') <= dayOf() ? 'Food for buyers today' : 'Food for buyers'}
								</Title>
							</View>
							<View style={{ backgroundColor: c.white, borderRadius: 60, padding: 16 }}>
								<Picture name="crate" size={72} />
							</View>
						</View>
						<Txt size={19} color={c.white}>
							{`${shortDay(brings[0]?.day ?? dayOf())}: ${(brings[0]?.stops ?? []).map((one) => one.buyer).join(', ')}`}
						</Txt>
					</Pressable>
				)}
				{trips && (trips.length > 0 || !brings?.length) && (
					<Pressable
						accessibilityRole="button"
						accessibilityLabel="My car"
						onPress={() => go({ name: 'trips' })}
						style={({ pressed }) => ({
							minHeight: 200,
							borderRadius: 32,
							backgroundColor: c.maize,
							padding: 20,
							gap: 12,
							transform: [{ scale: pressed ? 0.98 : 1 }],
						})}
					>
						<View style={{ flexDirection: 'row', alignItems: 'center', gap: 12 }}>
							<View style={{ flex: 1 }}>
								<Title size={27}>
									{trips[0]
										? trips[0].day <= dayOf()
											? 'Your car today'
											: 'Your next car'
										: 'No car for you now'}
								</Title>
							</View>
							<View style={{ backgroundColor: c.white, borderRadius: 60, padding: 16 }}>
								<Picture name="truck" size={72} />
							</View>
						</View>
						<Txt size={19}>
							{trips[0]
								? `${shortDay(trips[0].day)}: ${trips[0].stops.map((one) => one.place).join(', ')}`
								: 'You see it here as soon as the nursery plans one.'}
						</Txt>
					</Pressable>
				)}
				{plants && (
					<Pressable
						accessibilityRole="button"
						accessibilityLabel={plants.write ? 'The nursery today' : 'Check plants'}
						onPress={() => go({ name: 'nursery' })}
						style={({ pressed }) => ({
							minHeight: 190,
							borderRadius: 32,
							backgroundColor: c.maize,
							padding: 20,
							gap: 12,
							transform: [{ scale: pressed ? 0.98 : 1 }],
						})}
					>
						<View style={{ flexDirection: 'row', alignItems: 'center', gap: 12 }}>
							<View style={{ flex: 1 }}>
								<Title size={27}>
									{plants.write
										? plants.jobs === 0
											? 'All jobs are done'
											: `${plants.jobs} ${plants.jobs === 1 ? 'job' : 'jobs'} in the nursery`
										: plants.checks === 0
											? 'Nothing to check'
											: `${plants.checks} ${plants.checks === 1 ? 'batch' : 'batches'} to check`}
								</Title>
							</View>
							<Picture name={plants.first?.picture ?? 'tray'} size={96} />
						</View>
						<Txt size={19}>
							{plants.first
								? `First: ${plants.first.title}`
								: plants.write
									? 'New jobs come by themselves.'
									: 'Only strong plants leave.'}
						</Txt>
					</Pressable>
				)}
				{me?.write !== false && (
					<Pressable
						accessibilityRole="button"
						accessibilityLabel="Add a farmer"
						onPress={() => go({ name: 'new' })}
						style={({ pressed }) => ({
							minHeight: 168,
							borderRadius: 32,
							backgroundColor: c.maize,
							padding: 20,
							flexDirection: 'row',
							alignItems: 'center',
							gap: 12,
							transform: [{ scale: pressed ? 0.98 : 1 }],
						})}
					>
						<View style={{ flex: 1, gap: 12 }}>
							<View
								style={{
									width: 62,
									height: 62,
									borderRadius: 31,
									backgroundColor: c.soil,
									alignItems: 'center',
									justifyContent: 'center',
								}}
							>
								<Plus size={36} strokeWidth={3} color={c.maize} />
							</View>
							<Title size={27}>Add a farmer</Title>
						</View>
						<Picture name="tray" size={104} />
					</Pressable>
				)}
				{scale?.weigh && (
					<Pressable
						accessibilityRole="button"
						accessibilityLabel="Weigh food"
						onPress={() => go({ name: 'weigh' })}
						style={({ pressed }) => ({
							minHeight: me?.write === false ? 168 : 98,
							borderRadius: 32,
							backgroundColor: me?.write === false ? c.maize : c.maizeSoft,
							padding: 20,
							flexDirection: 'row',
							alignItems: 'center',
							gap: 16,
							transform: [{ scale: pressed ? 0.98 : 1 }],
						})}
					>
						<Picture name="scale" size={me?.write === false ? 88 : 58} />
						<View style={{ flex: 1 }}>
							<Title size={me?.write === false ? 27 : 24}>Weigh food</Title>
						</View>
						<ChevronRight size={30} color={c.soil} />
					</Pressable>
				)}
				{scale?.grade &&
					card(
						toGrade > 0 ? c.maize : c.spinachSoft,
						c.soil,
						<BadgeCheck size={48} color={c.soil} />,
						toGrade > 0 ? `${toGrade} to grade` : 'Nothing to grade',
						'You do not see whose food it is',
						() => go({ name: 'grade' }),
					)}
				{!!counts?.problems &&
					card(
						c.tomato,
						c.white,
						<TriangleAlert size={44} color={c.white} />,
						counts.problems === 1 ? '1 thing needs you' : `${counts.problems} things need you`,
						'Look and decide',
						() => go({ name: 'outbox' }),
					)}
				{yes.length > 0 &&
					card(
						c.maize,
						c.soil,
						<Picture name="stamp" size={56} />,
						yes.length === 1 ? '1 thing waits for you' : `${yes.length} things wait for you`,
						'Look, and say yes or no',
						() => go({ name: 'yes' }),
					)}
				{(me?.write !== false || (!scale?.grade && !plants && !trips)) &&
					card(
						c.spinach,
						c.white,
						<Users size={44} color={c.white} />,
						`${counts?.farmers ?? 0} farmers`,
						'On this phone, also without network',
						() => go({ name: 'farmers' }),
					)}
				{scale?.weigh &&
					card(
						c.water,
						c.white,
						<ReceiptText size={44} color={c.white} />,
						'My slips today',
						'Look, share or say that one is wrong',
						() => go({ name: 'slips' }),
					)}
				{costs &&
					card(
						c.soil,
						c.white,
						<Picture name="receipt" size={50} />,
						'Costs',
						'Photo of a receipt, and an amount',
						() => go({ name: 'costs' }),
					)}
				{training &&
					card(
						training.length > 0 ? c.maizeSoft : c.water,
						training.length > 0 ? c.soil : c.white,
						<GraduationCap size={44} color={training.length > 0 ? c.soil : c.white} />,
						training.length > 0 ? 'Training today' : 'Training',
						training[0]
							? [training[0].time, training[0].place].filter(Boolean).join(', ')
							: 'Lessons, days and who came',
						() =>
							go(
								training.length === 1 && training[0]
									? { name: 'day', id: training[0].id }
									: { name: 'training' },
							),
					)}
				{me?.write !== false &&
					!!counts?.ask &&
					card(
						c.beetroot,
						c.white,
						<CircleQuestionMark size={44} color={c.white} />,
						`${counts.ask} still to ask`,
						'Photo, place, messages, sharing',
						() => go({ name: 'farmers', ask: true }),
					)}
				{!!told?.[0] &&
					card(
						c.mist,
						c.soil,
						<MessageCircle size={44} color={c.soil} />,
						'What farmers were told',
						`${shortDay(told[0].day)}: ${told[0].words.slice(0, 60)}${told[0].words.length > 60 ? '…' : ''}`,
						() => go({ name: 'told' }),
					)}
				{fetched && (
					<Txt size={16} color={c.soilSoft}>
						Last news:{' '}
						{new Date(fetched).toLocaleString('en-ZA', {
							weekday: 'long',
							hour: '2-digit',
							minute: '2-digit',
						})}
					</Txt>
				)}
			</View>
		</Frame>
	);
}
