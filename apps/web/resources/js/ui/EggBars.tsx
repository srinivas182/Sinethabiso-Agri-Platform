import { lastDays } from '@/lib/animals';

/** Two weeks of eggs as bars. A day that nobody wrote down is a small dot, and never a zero. */
export function EggBars({
	days,
	today,
	look = 'bg-maize',
	label,
}: {
	days: Record<string, number>;
	today: string;
	look?: string;
	label: string;
}) {
	const most = Math.max(1, ...Object.values(days));
	return (
		<div role="img" aria-label={label} className="flex h-20 items-end gap-1 rounded-2xl bg-white p-2.5">
			{lastDays(today).map((day) => {
				const count = days[day];
				return (
					<span key={day} className="flex h-full flex-1 items-end justify-center">
						<span
							className={count === undefined ? 'size-1.5 rounded-full bg-line' : `w-full rounded-md ${look}`}
							style={count === undefined ? undefined : { height: `${Math.max(6, (count / most) * 100)}%` }}
						/>
					</span>
				);
			})}
		</div>
	);
}
