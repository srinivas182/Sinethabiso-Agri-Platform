import { type PictureName, pictures, thandi } from '@art';
import {
	ArrowLeft,
	Check,
	Clock,
	type LucideIcon,
	Minus,
	Plus,
	Square,
	TriangleAlert,
	Volume2,
} from 'lucide-react-native';
import { type ReactNode, useEffect, useState } from 'react';
import {
	ActivityIndicator,
	Image,
	Pressable,
	type StyleProp,
	Text,
	TextInput,
	type TextInputProps,
	type TextProps,
	View,
	type ViewStyle,
} from 'react-native';
import { SvgXml } from 'react-native-svg';
import type { LessonFile } from '@/core/types';
import { address } from '@/platform/address';
import { films, playSound, stopSound } from '@/platform/films';
import { hush, say as speak, voiceFor } from '@/platform/things';
import { c, font } from './theme';

type Weight = 'text' | 'bold' | 'head';
export function Txt({
	size = 18,
	w = 'text',
	color = c.soil,
	center,
	style,
	...rest
}: TextProps & { size?: number; w?: Weight; color?: string; center?: boolean }) {
	return (
		<Text
			{...rest}
			style={[
				{
					fontFamily: font[w],
					fontSize: size,
					lineHeight: Math.round(size * (size > 26 ? 1.18 : 1.34)),
					color,
				},
				center && { textAlign: 'center' },
				style,
			]}
		/>
	);
}
export const Title = ({
	children,
	size = 28,
	color,
}: {
	children: ReactNode;
	size?: number;
	color?: string;
}) => (
	<Txt w="head" size={size} color={color} accessibilityRole="header">
		{children}
	</Txt>
);

export const Picture = ({ name, size = 64 }: { name: PictureName; size?: number }) => (
	<SvgXml
		xml={`<svg viewBox="0 0 100 100" fill="none" xmlns="http://www.w3.org/2000/svg">${pictures[name]}</svg>`}
		width={size}
		height={size}
	/>
);
export const Thandi = ({ height }: { height: number }) => (
	<SvgXml
		xml={`<svg viewBox="0 0 360 520" fill="none" xmlns="http://www.w3.org/2000/svg">${thandi}</svg>`}
		width={(height * 360) / 520}
		height={height}
	/>
);

const tones = {
	main: [c.spinach, c.white, c.spinach],
	maize: [c.maize, c.soil, c.maize],
	soil: [c.soil, c.white, c.soil],
	danger: [c.tomato, c.white, c.tomato],
	quiet: [c.white, c.soil, c.soil],
} as const;
export function Btn({
	children,
	icon: Icon,
	tone = 'main',
	onPress,
	busy,
	small,
	style,
	label,
	on,
}: {
	children: string;
	/** For a choice between buttons: is this one chosen? */
	on?: boolean;
	icon?: LucideIcon;
	tone?: keyof typeof tones;
	onPress: () => void;
	busy?: boolean;
	small?: boolean;
	style?: StyleProp<ViewStyle>;
	label?: string;
}) {
	const [back, front, edge] = tones[tone];
	return (
		<Pressable
			accessibilityRole={on === undefined ? 'button' : 'radio'}
			aria-checked={on}
			accessibilityLabel={label ?? children}
			accessibilityState={{ busy, disabled: busy }}
			disabled={busy}
			onPress={onPress}
			style={({ pressed }) => [
				{
					minHeight: small ? 52 : 68,
					borderRadius: small ? 16 : 22,
					borderWidth: 2,
					borderColor: edge,
					backgroundColor: back,
					flexDirection: 'row',
					alignItems: 'center',
					justifyContent: 'center',
					gap: 10,
					paddingHorizontal: small ? 16 : 18,
					paddingVertical: 8,
					transform: [{ scale: pressed ? 0.97 : 1 }],
				},
				style,
			]}
		>
			{busy ? (
				<ActivityIndicator accessibilityLabel="One moment" color={front} />
			) : (
				Icon && <Icon size={small ? 22 : 28} strokeWidth={2.6} color={front} />
			)}
			<Txt w="bold" size={small ? 18 : 21} color={front} center style={{ flexShrink: 1 }}>
				{children}
			</Txt>
		</Pressable>
	);
}

/** A recording by a person comes first, then a voice of the phone. With neither, there is no button that stays silent. */
export function Speaker({
	text,
	language,
	look = 'soil',
	recording,
}: {
	text: string;
	language: string;
	look?: 'soil' | 'white';
	recording?: LessonFile;
}) {
	const [voice, setVoice] = useState<string | null>(null);
	const [on, setOn] = useState(false);
	const quiet = () => {
		hush();
		stopSound();
	};
	useEffect(() => {
		let here = true;
		setOn(false);
		void voiceFor(language).then((one) => here && setVoice(one));
		return () => {
			here = false;
			hush();
			stopSound();
		};
	}, [language, text]);
	if (!voice && !recording) return null;
	const Icon = on ? Square : Volume2;
	return (
		<Pressable
			accessibilityRole="button"
			accessibilityLabel={on ? 'Stop' : 'Listen'}
			onPress={() => {
				quiet();
				if (on) return setOn(false);
				setOn(true);
				const done = () => setOn(false);
				if (recording) void films.source(recording, address).then((uri) => playSound(uri, done));
				else if (voice) speak(text, language, voice, done);
			}}
			style={{
				width: 58,
				height: 58,
				borderRadius: 29,
				alignItems: 'center',
				justifyContent: 'center',
				backgroundColor: look === 'soil' ? c.soil : c.white,
			}}
		>
			<Icon
				size={29}
				strokeWidth={2.4}
				color={look === 'soil' ? c.maize : c.soil}
				fill={on ? (look === 'soil' ? c.maize : c.soil) : 'none'}
			/>
		</Pressable>
	);
}

export function Field({
	label,
	help,
	error,
	style,
	...input
}: TextInputProps & { label: string; help?: string; error?: string | null }) {
	return (
		<View style={{ gap: 6 }}>
			<Txt w="bold">{label}</Txt>
			<TextInput
				{...input}
				accessibilityLabel={label}
				accessibilityHint={error ?? help}
				placeholderTextColor={c.soilSoft}
				style={[
					{
						minHeight: 62,
						borderRadius: 16,
						borderWidth: 2,
						borderColor: error ? c.tomato : c.soilSoft,
						paddingHorizontal: 16,
						fontFamily: font.text,
						fontSize: 21,
						color: c.soil,
						backgroundColor: c.white,
					},
					style,
				]}
			/>
			{error ? (
				<Problem>{error}</Problem>
			) : help ? (
				<Txt size={16} color={c.soilSoft}>
					{help}
				</Txt>
			) : null}
		</View>
	);
}
export const Problem = ({ children }: { children: string }) => (
	<View
		accessibilityRole="alert"
		accessibilityLiveRegion="assertive"
		style={{ flexDirection: 'row', gap: 8, alignItems: 'flex-start' }}
	>
		<TriangleAlert size={23} color={c.tomatoDark} style={{ marginTop: 2 }} />
		<Txt w="bold" color={c.tomatoDark} style={{ flex: 1 }}>
			{children}
		</Txt>
	</View>
);

export function Head({
	title,
	onBack,
	right,
	color = c.soil,
}: {
	title: string;
	onBack?: () => void;
	right?: ReactNode;
	color?: string;
}) {
	return (
		<View style={{ flexDirection: 'row', alignItems: 'center', minHeight: 64, gap: 4 }}>
			{onBack && (
				<Pressable
					accessibilityRole="button"
					accessibilityLabel="Back"
					onPress={onBack}
					style={{ width: 54, height: 56, marginLeft: -12, alignItems: 'center', justifyContent: 'center' }}
				>
					<ArrowLeft size={32} strokeWidth={2.6} color={color} />
				</Pressable>
			)}
			<View style={{ flex: 1 }}>
				<Title color={color}>{title}</Title>
			</View>
			{right}
		</View>
	);
}

/** Always a colour, a sign and a word. */
export function Chip({
	kind,
	children,
	middle,
}: {
	kind: 'good' | 'wait' | 'bad' | 'none';
	children: string;
	/** In the middle of a row, in place of at its top. */
	middle?: boolean;
}) {
	const [back, front, Icon] = {
		good: [c.spinachSoft, c.spinachDark, Check],
		wait: [c.maizeSoft, c.maizeDark, Clock],
		bad: [c.tomatoSoft, c.tomatoDark, TriangleAlert],
		none: [c.mist, c.soilSoft, Minus],
	}[kind] as [string, string, LucideIcon];
	return (
		<View
			style={{
				flexDirection: 'row',
				alignItems: 'center',
				alignSelf: middle ? 'center' : 'flex-start',
				gap: 6,
				backgroundColor: back,
				borderRadius: 10,
				paddingHorizontal: 10,
				paddingVertical: 4,
			}}
		>
			<Icon size={17} strokeWidth={2.9} color={front} />
			<Txt w="bold" size={15} color={front}>
				{children}
			</Txt>
		</View>
	);
}

const looks = [
	['#FFE7A3', '#98307A', '#FFC01F', '#CE3A20', 0],
	['#D8E9FC', '#1B6ECB', '#FFC01F', '#12804A', 1],
	['#D6F0E0', '#CE3A20', '#FFC01F', '#1B6ECB', 0],
	['#F3DCEC', '#14281E', '#CE3A20', '#FFC01F', 1],
	['#F3DCEC', '#12804A', '#FFC01F', '#98307A', 0],
	['#FFE7A3', '#12804A', '#FFFFFF', '#14281E', 1],
	['#D8E9FC', '#FFC01F', '#CE3A20', '#98307A', 0],
	['#D6F0E0', '#98307A', '#FFC01F', '#CE3A20', 1],
] as const;
export const faceCount = looks.length;
/** The drawn face that the farmer chose, or the photo that still waits on this phone. */
export function Face({ face, photo, size = 56 }: { face: number; photo?: string | null; size?: number }) {
	if (photo)
		return (
			<Image
				accessibilityIgnoresInvertColors
				source={{ uri: `data:image/jpeg;base64,${photo}` }}
				style={{ width: size, height: size, borderRadius: size / 2 }}
			/>
		);
	const [bg, wrap, band, top, man] = looks[face % looks.length] ?? looks[0];
	const hat = man
		? `<path d="M29 40c-2-20 10-27 21-27s23 7 21 27c-12-6-30-6-42 0z" fill="${wrap}"/><path d="M26 41c10-8 38-9 56 1 0 4-3 5-6 4-14-5-34-6-48-1z" fill="${band}"/>`
		: `<path d="M27 42c-3-24 12-32 24-32s27 8 22 32c-12-9-34-9-46 0z" fill="${wrap}"/><path d="M27 42c12-9 34-9 46 0l1-7c-14-9-35-9-48 0z" fill="${band}"/>`;
	return (
		<View style={{ width: size, height: size, borderRadius: size / 2, overflow: 'hidden' }}>
			<SvgXml
				width={size}
				height={size}
				xml={`<svg viewBox="0 0 100 100" fill="none" xmlns="http://www.w3.org/2000/svg"><rect width="100" height="100" fill="${bg}"/><path d="M14 104c0-24 16-32 36-32s36 8 36 32z" fill="${top}"/><rect x="42" y="60" width="16" height="18" rx="7" fill="#6A3E25"/><ellipse cx="50" cy="48" rx="20" ry="23" fill="#7B4A2D"/>${hat}<path d="M39 49c2-2.5 5-2.5 7 0M54 49c2-2.5 5-2.5 7 0" stroke="#2A160C" stroke-width="2.4" stroke-linecap="round"/><path d="M42 58c4 5 12 5 16 0" stroke="#fff" stroke-width="3" stroke-linecap="round"/></svg>`}
			/>
		</View>
	);
}

export function Stepper({
	label,
	value,
	onChange,
}: {
	label: string;
	value: number | null;
	onChange: (value: number) => void;
}) {
	const round = (name: string, Icon: LucideIcon, to: number) => (
		<Pressable
			accessibilityRole="button"
			accessibilityLabel={`${label}: ${name}`}
			onPress={() => onChange(Math.min(50, Math.max(0, to)))}
			style={{
				width: 58,
				height: 58,
				borderRadius: 29,
				backgroundColor: c.mist,
				alignItems: 'center',
				justifyContent: 'center',
			}}
		>
			<Icon size={27} strokeWidth={2.8} color={c.soil} />
		</Pressable>
	);
	return (
		<View style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>
			<Txt w="bold" size={20} style={{ flex: 1 }}>
				{label}
			</Txt>
			{round('one less', Minus, (value ?? 0) - 1)}
			<Txt w="bold" size={30} center style={{ width: 42 }}>
				{value ?? '?'}
			</Txt>
			{round('one more', Plus, (value ?? 0) + 1)}
		</View>
	);
}
