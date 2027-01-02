import {
	BadgeCheck,
	CircleCheck,
	Footprints,
	GraduationCap,
	House,
	Lock,
	LogOut,
	Menu,
	RefreshCw,
	Scale,
	Send,
	Users,
	WifiOff,
	X,
} from 'lucide-react-native';
import { type ComponentRef, type ReactNode, useEffect, useRef, useState } from 'react';
import { Modal, Pressable, ScrollView, View } from 'react-native';
import { useSafeAreaInsets } from 'react-native-safe-area-context';
import { Circle, Path, Svg } from 'react-native-svg';
import type { Go } from '@/App';
import { useField, useStored } from '@/state';
import { Btn, Title, Txt } from '@/ui/parts';
import { c } from '@/ui/theme';

const Mark = () => (
	<Svg viewBox="0 0 120 67" width={42} height={24}>
		<Circle cx={60} cy={59} r={7} fill={c.maize} />
		{[15, 25, 35, 45, 55].map((r) => (
			<Path
				key={r}
				d={`M${60 - r} 62A${r} ${r} 0 0 1 ${60 + r} 62`}
				stroke="#fff"
				strokeWidth={7.2}
				fill="none"
			/>
		))}
	</Svg>
);

/** One line that always tells the truth about the work: safe here, on its way, or arrived. */
function NetBar({ go }: { go: Go }) {
	const { online, state } = useField();
	const counts = useStored((store) => store.counts());
	const waiting = counts?.waiting ?? 0;
	const problems = counts?.problems ?? 0;
	const offline = !online || state === 'offline';
	const [back, front, Icon, text] = problems
		? ([
				c.tomato,
				c.white,
				Send,
				problems === 1 ? '1 thing needs you' : `${problems} things need you`,
			] as const)
		: offline
			? ([c.maize, c.soil, WifiOff, 'No network. All is safe'] as const)
			: state === 'sending' && waiting
				? ([c.water, c.white, RefreshCw, `Sending ${waiting}`] as const)
				: waiting
					? ([c.maize, c.soil, Send, `${waiting} waiting to go. Safe on this phone`] as const)
					: ([c.spinachSoft, c.spinachDark, CircleCheck, 'Everything is sent'] as const);
	return (
		<Pressable
			accessibilityRole="button"
			accessibilityLabel={text}
			accessibilityLiveRegion="polite"
			onPress={() => go({ name: 'outbox' })}
			style={{
				minHeight: 48,
				backgroundColor: back,
				flexDirection: 'row',
				alignItems: 'center',
				gap: 10,
				paddingHorizontal: 18,
				paddingVertical: 6,
			}}
		>
			<Icon size={22} strokeWidth={2.7} color={front} />
			<Txt w="bold" size={17} color={front} style={{ flex: 1 }}>
				{text}
			</Txt>
		</Pressable>
	);
}

export function Frame({
	go,
	children,
	scroll = true,
	back = c.white,
	top,
}: {
	go: Go;
	children: ReactNode;
	scroll?: boolean;
	back?: string;
	/** When this changes, the page goes to its top, because something new stands there. */
	top?: unknown;
}) {
	const page = useRef<ComponentRef<typeof ScrollView>>(null);
	useEffect(() => {
		if (top) page.current?.scrollTo({ y: 0, animated: false });
	}, [top]);
	const safe = useSafeAreaInsets();
	const { lock, signOut } = useField();
	const counts = useStored((store) => store.counts());
	const [open, setOpen] = useState(false);
	const training = useStored(async (store) => (await store.news('lessons')) !== null);
	const scale = useStored(async (store) => await store.news('weighing'));
	const round = useStored(async (store) => await store.news('round'));
	const [leaving, setLeaving] = useState(false);
	const waiting = (counts?.waiting ?? 0) + (counts?.problems ?? 0);
	const item = (
		Icon: typeof House,
		name: string,
		press: () => void,
		tile: string,
		sign: string = c.white,
	) => (
		<Pressable
			key={name}
			accessibilityRole="button"
			accessibilityLabel={name}
			onPress={() => {
				setOpen(false);
				press();
			}}
			style={{ flexDirection: 'row', alignItems: 'center', gap: 16, minHeight: 68 }}
		>
			<View
				style={{
					width: 48,
					height: 48,
					borderRadius: 14,
					backgroundColor: tile,
					alignItems: 'center',
					justifyContent: 'center',
				}}
			>
				<Icon size={26} color={sign} />
			</View>
			<Txt w="bold" size={22} color={c.white} style={{ flex: 1 }}>
				{name}
			</Txt>
		</Pressable>
	);
	const inner = {
		width: '100%',
		maxWidth: 720,
		alignSelf: 'center',
		padding: 18,
		paddingBottom: safe.bottom + 28,
	} as const;
	return (
		<View style={{ flex: 1, backgroundColor: back }}>
			<View
				style={{
					backgroundColor: c.deep,
					paddingTop: safe.top + 8,
					paddingBottom: 8,
					paddingHorizontal: 16,
					flexDirection: 'row',
					alignItems: 'center',
					gap: 10,
				}}
			>
				<Mark />
				<Txt w="head" size={23} color={c.white} style={{ flex: 1 }}>
					Tshala
				</Txt>
				<Pressable
					accessibilityRole="button"
					accessibilityLabel="Menu"
					onPress={() => setOpen(true)}
					style={{
						flexDirection: 'row',
						alignItems: 'center',
						gap: 8,
						minHeight: 50,
						paddingHorizontal: 16,
						borderRadius: 14,
						backgroundColor: '#2A5344',
					}}
				>
					<Menu size={25} color={c.white} />
					<Txt w="bold" color={c.white}>
						Menu
					</Txt>
				</Pressable>
			</View>
			<NetBar go={go} />
			{scroll ? (
				<ScrollView ref={page} keyboardShouldPersistTaps="handled" contentContainerStyle={inner}>
					{children}
				</ScrollView>
			) : (
				<View style={{ ...inner, flex: 1, paddingBottom: 0 }}>{children}</View>
			)}
			<Modal visible={open} animationType="slide" onRequestClose={() => setOpen(false)}>
				<ScrollView
					style={{ backgroundColor: c.deep }}
					contentContainerStyle={{
						flexGrow: 1,
						padding: 20,
						paddingTop: safe.top + 14,
						paddingBottom: safe.bottom + 20,
						gap: 4,
					}}
				>
					<View
						style={{
							flexDirection: 'row',
							justifyContent: 'space-between',
							alignItems: 'center',
							marginBottom: 12,
						}}
					>
						<Title color={c.white}>Menu</Title>
						<Pressable
							accessibilityRole="button"
							accessibilityLabel="Close the menu"
							onPress={() => setOpen(false)}
							style={{ width: 54, height: 54, alignItems: 'center', justifyContent: 'center' }}
						>
							<X size={32} color={c.white} />
						</Pressable>
					</View>
					{item(House, 'Home', () => go({ name: 'home' }), c.maize, c.soil)}
					{item(Users, 'Farmers', () => go({ name: 'farmers' }), c.spinach)}
					{round && item(Footprints, 'My round', () => go({ name: 'round' }), c.tomato)}
					{scale?.weigh && item(Scale, 'Weigh food', () => go({ name: 'weigh' }), c.maize, c.soil)}
					{scale?.grade && item(BadgeCheck, 'Quality', () => go({ name: 'grade' }), c.spinach)}
					{training && item(GraduationCap, 'Training', () => go({ name: 'training' }), c.beetroot)}
					{item(Send, 'Waiting to send', () => go({ name: 'outbox' }), c.water)}
					{item(Lock, 'Lock the app', lock, c.soilSoft)}
					{item(LogOut, 'Sign out', () => setLeaving(true), c.tomato)}
				</ScrollView>
			</Modal>
			<Sheet open={leaving} title="Sign out?" onClose={() => setLeaving(false)}>
				<Txt size={19}>
					{waiting > 0
						? `${waiting === 1 ? 'One thing was' : `${waiting} things were`} not sent yet, and would be lost. Find network first.`
						: 'All farmers are erased from this phone. At the next sign-in they come back.'}
				</Txt>
				{waiting === 0 && (
					<Btn tone="danger" icon={LogOut} onPress={() => void signOut()}>
						Sign out
					</Btn>
				)}
				<Btn tone="quiet" onPress={() => setLeaving(false)}>
					{waiting > 0 ? 'Okay' : 'Stay here'}
				</Btn>
			</Sheet>
		</View>
	);
}

export function Sheet({
	open,
	title,
	onClose,
	children,
}: {
	open: boolean;
	title: string;
	onClose: () => void;
	children: ReactNode;
}) {
	const safe = useSafeAreaInsets();
	return (
		<Modal visible={open} transparent animationType="fade" onRequestClose={onClose}>
			<View style={{ flex: 1, justifyContent: 'flex-end', backgroundColor: 'rgba(11,59,41,.6)' }}>
				<View
					accessibilityViewIsModal
					style={{
						maxHeight: '92%',
						width: '100%',
						maxWidth: 620,
						alignSelf: 'center',
						backgroundColor: c.white,
						borderTopLeftRadius: 30,
						borderTopRightRadius: 30,
					}}
				>
					<View
						style={{
							flexDirection: 'row',
							alignItems: 'center',
							paddingLeft: 22,
							paddingRight: 10,
							paddingTop: 14,
						}}
					>
						<View style={{ flex: 1 }}>
							<Title size={25}>{title}</Title>
						</View>
						<Pressable
							accessibilityRole="button"
							accessibilityLabel="Close"
							onPress={onClose}
							style={{ width: 54, height: 54, alignItems: 'center', justifyContent: 'center' }}
						>
							<X size={29} color={c.soil} />
						</Pressable>
					</View>
					<ScrollView
						keyboardShouldPersistTaps="handled"
						contentContainerStyle={{ padding: 22, paddingTop: 10, paddingBottom: safe.bottom + 22, gap: 16 }}
					>
						{children}
					</ScrollView>
				</View>
			</View>
		</Modal>
	);
}
