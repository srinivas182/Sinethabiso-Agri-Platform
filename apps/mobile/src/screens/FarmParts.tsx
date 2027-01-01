import type { ReactNode } from 'react';
import { Pressable, View } from 'react-native';
import { Circle, Svg } from 'react-native-svg';
import { Btn, Picture, Txt } from '@/ui/parts';
import { c } from '@/ui/theme';
import { dayOf, picture } from './words';

/** The plant in a ring that closes until the harvest. */
export function Ring({
	name,
	part,
	look,
	size = 104,
}: {
	name: string;
	part: number;
	look: string;
	size?: number;
}) {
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

export function Tile({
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
export const Tiles = ({ children }: { children: ReactNode }) => (
	<View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 10 }}>{children}</View>
);

/** Today and the days before, because people write things down a little later. */
export function Days({
	day,
	onChange,
	back = [0, 1, 2, 3, 7],
	title = 'How long ago?',
}: {
	title?: string;
	day: string;
	onChange: (day: string) => void;
	back?: number[];
}) {
	const now = new Date();
	const before = (days: number) => dayOf(new Date(now.getFullYear(), now.getMonth(), now.getDate() - days));
	return (
		<View style={{ gap: 8 }}>
			<Txt w="bold">{title}</Txt>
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
