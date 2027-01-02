import { Mic as Sign, Square } from 'lucide-react';

/** The biggest button of the platform. While it listens, rings go out, and a square says how to stop. */
export function Mic({
	on,
	label,
	onPress,
	size = 176,
}: {
	on: boolean;
	label: string;
	onPress: () => void;
	size?: number;
}) {
	return (
		<button
			type="button"
			onClick={onPress}
			aria-label={label}
			aria-pressed={on}
			style={{ width: size, height: size }}
			className={`relative grid flex-none place-items-center rounded-full text-white shadow-[0_10px_0_rgb(0_0_0/.16)] active:translate-y-1.5 active:shadow-none ${on ? 'bg-tomato' : 'bg-beetroot'}`}
		>
			{on &&
				[0, 1].map((n) => (
					<span
						key={n}
						aria-hidden="true"
						style={{ animationDelay: `${n * 0.6}s` }}
						className="absolute inset-0 rounded-full border-6 border-tomato opacity-50 motion-safe:animate-ping"
					/>
				))}
			{on ? (
				<Square size={size * 0.34} fill="currentColor" aria-hidden="true" />
			) : (
				<Sign size={size * 0.5} strokeWidth={2.2} aria-hidden="true" />
			)}
		</button>
	);
}
