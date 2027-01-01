import { Camera, Check, type LucideIcon, MapPin, MessageCircle, Users, X } from 'lucide-react-native';
import { Pressable, View } from 'react-native';
import type { Purpose } from '@/core/types';
import { kinds } from '@/core/types';
import { useField } from '@/state';
import { Picture, Speaker, Txt } from '@/ui/parts';
import { c } from '@/ui/theme';
import { kindPictures } from './words';

const looks: Record<Purpose, [LucideIcon, string, string]> = {
	photo: [Camera, c.maize, c.soil],
	place: [MapPin, c.water, c.white],
	messages: [MessageCircle, c.beetroot, c.white],
	share: [Users, c.tomato, c.white],
};

/** One question, read aloud, with two big answers. "No" is as big and as easy as "Yes". */
export function ConsentQuestion({
	purpose,
	language,
	answer,
	onAnswer,
}: {
	purpose: Purpose;
	language: string;
	answer: boolean | undefined;
	onAnswer: (answer: boolean, words: string) => void;
}) {
	const { t } = useField();
	const words = t(`farmer.consent.${purpose}`, language);
	const [Icon, back, front] = looks[purpose];
	const button = (yes: boolean) => {
		const on = answer === yes;
		const Sign = yes ? Check : X;
		const colour = yes ? c.spinach : c.soil;
		return (
			<Pressable
				accessibilityRole="radio"
				accessibilityLabel={`${t(yes ? 'farmer.yes' : 'farmer.no', language)}: ${words}`}
				aria-checked={on}
				onPress={() => onAnswer(yes, words)}
				style={{
					flex: 1,
					minHeight: 72,
					borderRadius: 20,
					borderWidth: 3,
					borderColor: on ? colour : c.soil,
					backgroundColor: on ? colour : c.white,
					flexDirection: 'row',
					gap: 8,
					alignItems: 'center',
					justifyContent: 'center',
				}}
			>
				<Sign size={29} strokeWidth={3.2} color={on ? c.white : c.soil} />
				<Txt w="bold" size={24} color={on ? c.white : c.soil}>
					{t(yes ? 'farmer.yes' : 'farmer.no', language)}
				</Txt>
			</Pressable>
		);
	};
	return (
		<View style={{ borderWidth: 2, borderColor: c.line, borderRadius: 28, padding: 18, gap: 14 }}>
			<View style={{ flexDirection: 'row', justifyContent: 'space-between', alignItems: 'center' }}>
				<View
					style={{
						width: 66,
						height: 66,
						borderRadius: 20,
						backgroundColor: back,
						alignItems: 'center',
						justifyContent: 'center',
					}}
				>
					<Icon size={37} color={front} />
				</View>
				<Speaker text={words} language={language} />
			</View>
			<Txt w="bold" size={21}>
				{words}
			</Txt>
			<View style={{ flexDirection: 'row', gap: 12 }}>
				{button(false)}
				{button(true)}
			</View>
		</View>
	);
}

export function KindChooser({
	chosen,
	language,
	onChange,
}: {
	chosen: string[];
	language: string;
	onChange: (kinds: string[]) => void;
}) {
	const { t } = useField();
	return (
		<View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 12 }}>
			{kinds.map((kind) => {
				const on = chosen.includes(kind);
				return (
					<Pressable
						key={kind}
						accessibilityRole="checkbox"
						accessibilityLabel={t(`farmer.kind.${kind}`, language)}
						aria-checked={on}
						onPress={() => onChange(on ? chosen.filter((one) => one !== kind) : [...chosen, kind])}
						style={{
							flexGrow: 1,
							flexBasis: '44%',
							maxWidth: '48.5%',
							minHeight: 146,
							borderRadius: 26,
							borderWidth: 4,
							borderColor: on ? c.spinach : c.line,
							backgroundColor: on ? c.spinachSoft : c.white,
							alignItems: 'center',
							justifyContent: 'center',
							gap: 8,
							padding: 8,
						}}
					>
						<Picture name={kindPictures[kind] ?? 'spinach'} size={74} />
						<Txt w="bold" size={19} center>
							{t(`farmer.kind.${kind}`, language)}
						</Txt>
						{on && (
							<View
								style={{
									position: 'absolute',
									top: 8,
									right: 8,
									width: 32,
									height: 32,
									borderRadius: 16,
									backgroundColor: c.spinach,
									alignItems: 'center',
									justifyContent: 'center',
								}}
							>
								<Check size={21} strokeWidth={3.6} color={c.white} />
							</View>
						)}
					</Pressable>
				);
			})}
		</View>
	);
}
