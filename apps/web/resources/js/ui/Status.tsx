import { Check, Clock, type LucideIcon, Minus, TriangleAlert } from 'lucide-react';

export type StatusKind = 'good' | 'wait' | 'bad' | 'none';

const kinds: Record<StatusKind, { icon: LucideIcon; look: string }> = {
	good: { icon: Check, look: 'bg-spinach-soft text-spinach-dark' },
	wait: { icon: Clock, look: 'bg-maize-soft text-maize-dark' },
	bad: { icon: TriangleAlert, look: 'bg-tomato-soft text-tomato-dark' },
	none: { icon: Minus, look: 'bg-mist text-soil-soft' },
};

/** Always a colour, a sign and a word together. */
export function Status({ kind, children }: { kind: StatusKind; children: string }) {
	const { icon: Icon, look } = kinds[kind];
	return (
		<span
			className={`inline-flex items-center gap-1.5 whitespace-nowrap rounded-lg px-2.5 py-1 text-sm font-semibold ${look}`}
		>
			<Icon size={15} strokeWidth={2.8} aria-hidden="true" />
			{children}
		</span>
	);
}
