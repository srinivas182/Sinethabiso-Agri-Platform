import { Check, ExternalLink, Minus, TriangleAlert } from 'lucide-react';
import { rand } from '@/lib/money';
import { moment, type Trail } from '@/lib/yes';

/** The way of one thing, from the first hand to the last. A green sign means that it is there. */
export function TrailView({ trail }: { trail: Trail }) {
	return (
		<div className="grid gap-5 text-lg">
			<div className="flex flex-wrap items-baseline justify-between gap-x-4">
				<p>{trail.text}</p>
				{trail.cents !== null && (
					<strong className="text-2xl whitespace-nowrap tabular-nums">{rand(trail.cents)}</strong>
				)}
			</div>
			<ul aria-label="What the platform sees" className="grid gap-2">
				{trail.checks.map((one) => (
					<li
						key={one.words}
						className={`flex items-center gap-3 rounded-2xl p-3 leading-snug font-semibold ${one.ok ? 'bg-spinach-soft' : 'bg-tomato-soft'}`}
					>
						{one.ok ? (
							<Check size={24} strokeWidth={3} aria-label="Good:" className="flex-none text-spinach-dark" />
						) : (
							<TriangleAlert size={24} aria-label="Look:" className="flex-none text-tomato-dark" />
						)}
						{one.words}
					</li>
				))}
			</ul>
			<ol aria-label="Step by step">
				{trail.steps.map((one, n) => (
					<li
						// biome-ignore lint/suspicious/noArrayIndexKey: the steps of one thing never move
						key={n}
						className="relative flex gap-4 pb-5 last:pb-0"
					>
						{n < trail.steps.length - 1 && (
							<span aria-hidden="true" className="absolute top-9 bottom-0 left-[17px] w-1 bg-line" />
						)}
						<span
							className={`grid size-9.5 flex-none place-items-center rounded-full ${one.ok ? 'bg-spinach text-white' : 'bg-maize text-soil'}`}
						>
							{one.ok ? (
								<Check size={21} strokeWidth={3.2} aria-hidden="true" />
							) : (
								<Minus size={21} strokeWidth={3.2} aria-hidden="true" />
							)}
						</span>
						<span className="min-w-0 pt-1 leading-snug">
							{one.words}
							{(one.who || one.at) && (
								<span className="block">
									{one.who && <strong>{one.who}</strong>}
									{one.who && one.at && ', '}
									{one.at && moment(one.at)}
								</span>
							)}
						</span>
					</li>
				))}
			</ol>
			{trail.href && (
				<a
					href={trail.href}
					target="_blank"
					rel="noreferrer"
					className="inline-flex min-h-12 items-center gap-2 font-semibold underline underline-offset-4 print:hidden"
				>
					Open it
					<ExternalLink size={19} aria-hidden="true" />
				</a>
			)}
		</div>
	);
}
