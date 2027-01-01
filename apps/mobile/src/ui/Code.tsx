import qrcode from 'qrcode-generator';
import { useMemo } from 'react';
import { Path, Svg } from 'react-native-svg';
import { c } from './theme';

/** A code that another phone can read. It is made here, so it also works without network. */
export function Code({ text, size = 168, label }: { text: string; size?: number; label: string }) {
	const [path, count] = useMemo(() => {
		const code = qrcode(0, 'M');
		code.addData(text);
		code.make();
		const many = code.getModuleCount();
		let draw = '';
		for (let y = 0; y < many; y++)
			for (let x = 0; x < many; x++) if (code.isDark(y, x)) draw += `M${x} ${y}h1v1h-1z`;
		return [draw, many];
	}, [text]);
	return (
		<Svg
			viewBox={`-2 -2 ${count + 4} ${count + 4}`}
			width={size}
			height={size}
			accessibilityRole="image"
			accessibilityLabel={label}
		>
			<Path d={path} fill={c.soil} />
		</Svg>
	);
}
