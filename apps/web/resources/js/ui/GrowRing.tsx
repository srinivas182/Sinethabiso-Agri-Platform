import type { PictureName } from '@/art/art';
import { Picture } from './Picture';

/** A plant in a ring that closes until the harvest. Green when it can be picked, red when there is spray on it. */
export function GrowRing({
	picture,
	part,
	look,
	size = 120,
}: {
	picture: PictureName;
	part: number;
	look: 'grows' | 'ready' | 'wait';
	size?: number;
}) {
	const around = 2 * Math.PI * 44;
	const colour = { grows: 'stroke-maize', ready: 'stroke-spinach', wait: 'stroke-tomato' }[look];
	return (
		<span className="relative grid flex-none place-items-center" style={{ width: size, height: size }}>
			<svg viewBox="0 0 100 100" aria-hidden="true" className="absolute inset-0 -rotate-90" fill="none">
				<circle cx="50" cy="50" r="44" className="fill-white stroke-line" strokeWidth="9" />
				<circle
					cx="50"
					cy="50"
					r="44"
					className={colour}
					strokeWidth="9"
					strokeLinecap="round"
					strokeDasharray={`${around * part} ${around}`}
				/>
			</svg>
			<span className="relative">
				<Picture name={picture} size={size * 0.56} />
			</span>
		</span>
	);
}
