import { ChevronRight, CircleQuestionMark, Plus, TriangleAlert, Users } from 'lucide-react-native';
import { Pressable, View } from 'react-native';
import type { Go } from '@/App';
import { useStored } from '@/state';
import { Picture, Title, Txt } from '@/ui/parts';
import { c } from '@/ui/theme';
import { Frame } from './Frame';

export function Home({ go }: { go: Go }) {
	const counts = useStored((store) => store.counts());
	const me = useStored(
		async (store) =>
			JSON.parse((await store.meta('me')) ?? 'null') as {
				name: string;
				roles: { name: string; area: string }[];
			} | null,
	);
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
				{!!counts?.problems &&
					card(
						c.tomato,
						c.white,
						<TriangleAlert size={44} color={c.white} />,
						counts.problems === 1 ? '1 thing needs you' : `${counts.problems} things need you`,
						'Look and decide',
						() => go({ name: 'outbox' }),
					)}
				{card(
					c.spinach,
					c.white,
					<Users size={44} color={c.white} />,
					`${counts?.farmers ?? 0} farmers`,
					'On this phone, also without network',
					() => go({ name: 'farmers' }),
				)}
				{!!counts?.ask &&
					card(
						c.beetroot,
						c.white,
						<CircleQuestionMark size={44} color={c.white} />,
						`${counts.ask} still to ask`,
						'Photo, place, messages, sharing',
						() => go({ name: 'farmers', ask: true }),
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
