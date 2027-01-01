import { useMemo, useRef, useState } from 'react';
import { PanResponder, View } from 'react-native';
import { Path, Svg } from 'react-native-svg';
import { signLine } from '@/core/giving';
import { Btn, Txt } from './parts';
import { c } from './theme';

/** Somebody signs with a finger. Who cannot write makes a cross. The line is kept as text, 300 by 120. */
export function SignPad({ onChange }: { onChange: (line: string) => void }) {
	const [line, setLine] = useState('');
	const strokes = useRef<[number, number][][]>([]);
	const width = useRef(300);
	const start = useRef<[number, number]>([0, 0]);
	const pad = useMemo(() => {
		const point = (x: number, y: number): [number, number] => [
			Math.min(300, (x / width.current) * 300),
			Math.min(120, (y / width.current) * 300),
		];
		const draw = () => {
			const now = signLine(strokes.current);
			setLine(now);
			onChange(now);
		};
		return PanResponder.create({
			onStartShouldSetPanResponder: () => true,
			onMoveShouldSetPanResponder: () => true,
			// The page does not scroll away under the finger.
			onPanResponderTerminationRequest: () => false,
			onPanResponderGrant: ({ nativeEvent: { locationX, locationY } }) => {
				start.current = [locationX, locationY];
				strokes.current.push([point(locationX, locationY)]);
			},
			// From where the finger came down: the place inside what is under the finger would jump.
			onPanResponderMove: (_, { dx, dy }) => {
				strokes.current.at(-1)?.push(point(start.current[0] + dx, start.current[1] + dy));
				draw();
			},
		});
	}, [onChange]);
	return (
		<View style={{ gap: 10 }}>
			<View
				{...pad.panHandlers}
				testID="sign"
				accessibilityRole="image"
				accessibilityLabel="Sign here with a finger"
				onLayout={(event) => {
					width.current = event.nativeEvent.layout.width;
				}}
				style={{
					aspectRatio: 2.5,
					borderRadius: 24,
					borderWidth: 3,
					borderColor: line ? c.spinach : c.soilSoft,
					backgroundColor: c.white,
					overflow: 'hidden',
				}}
			>
				<View pointerEvents="none" style={{ flex: 1, justifyContent: 'center' }}>
					{line === '' && (
						<Txt size={19} center color={c.soilSoft}>
							Sign here, or make a cross
						</Txt>
					)}
					{line !== '' && (
						<Svg viewBox="0 0 300 120" width="100%" height="100%">
							<Path d={line} stroke={c.soil} strokeWidth={5} strokeLinecap="round" fill="none" />
						</Svg>
					)}
				</View>
			</View>
			{line !== '' && (
				<Btn
					small
					tone="quiet"
					onPress={() => {
						strokes.current = [];
						setLine('');
						onChange('');
					}}
				>
					Again
				</Btn>
			)}
		</View>
	);
}
