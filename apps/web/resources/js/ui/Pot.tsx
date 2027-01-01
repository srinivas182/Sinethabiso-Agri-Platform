import { useId } from 'react';
import { pictures } from '@/art/art';
import { type PotKey, pots } from '@/lib/accounts';

const fills: Record<PotKey, string> = {
	farmers: 'var(--color-spinach)',
	income: 'var(--color-water)',
	costs: 'var(--color-maize)',
	duties: 'var(--color-beetroot)',
};
const shape = 'M38 26h64c-2 8 4 14 13 24 15 17 17 52-3 72-8 8-76 8-84 0C8 102 10 67 25 50c9-10 15-16 13-24z';

/** A clay pot that is as full as its money. The wall is always there, because pots never mix. */
export function Pot({ pot, full, size = 150 }: { pot: PotKey; full: number; size?: number }) {
	const id = useId();
	const top = 128 - Math.min(1, Math.max(0, full)) * 96;
	return (
		<svg
			viewBox="0 0 140 140"
			width={size}
			height={size}
			fill="none"
			aria-hidden="true"
			className="flex-none"
		>
			<clipPath id={id}>
				<path d={shape} />
			</clipPath>
			<path d={shape} fill="#fff" />
			<g clipPath={`url(#${id})`}>
				{full > 0 && <path d={`M0 ${top}c24-7 46 7 70 0s46-7 70 0v140H0z`} fill={fills[pot]} />}
			</g>
			<path d={shape} fill="none" stroke="var(--color-soil)" strokeWidth="6" strokeLinejoin="round" />
			<rect x="28" y="14" width="84" height="13" rx="6.500" fill="var(--color-soil)" />
			<circle cx="70" cy="88" r="27" fill="#fff" />
			<g
				transform="translate(49 67) scale(.42)"
				// biome-ignore lint/security/noDangerouslySetInnerHtml: our own drawing, never text of a user
				dangerouslySetInnerHTML={{ __html: pictures[pots[pot].picture] }}
			/>
		</svg>
	);
}
