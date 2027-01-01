/** A tray as it stands on the bench: the plants get taller until they are ready, and empty cells stay empty. */
export function Tray({
	part,
	full,
	look = 'grows',
	bags = false,
	label,
	className = '',
}: {
	/** 0 is just sown, 1 is ready. */
	part: number;
	/** The part of the cells with a plant. */
	full: number;
	look?: 'plan' | 'grows' | 'ready' | 'stop';
	/** Trees stand in bags. */
	bags?: boolean;
	label: string;
	className?: string;
}) {
	const cols = 9;
	const rows = 3;
	const cells = cols * rows;
	// The gaps are spread out, and stay in the same cells.
	const empty = new Set(
		Array.from({ length: Math.round((1 - full) * cells) }, (_, n) => (n * 11 + 4) % cells),
	);
	const leaf = { plan: '', grows: 'fill-spinach', ready: 'fill-spinach-dark', stop: 'fill-tomato' }[look];
	const size = 0.3 + part * 0.9;
	if (bags) {
		const gone = new Set(Array.from({ length: Math.round((1 - full) * 5) }, (_, n) => (n * 3 + 1) % 5));
		const high = 14 + part * 34;
		return (
			<svg viewBox="0 0 220 112" role="img" aria-label={label} className={`w-full ${className}`}>
				{[0, 1, 2, 3, 4].map((n) => (
					<g key={n} transform={`translate(${30 + n * 40} 0)`}>
						<path
							d="M-15 70h30l-3 36a4 4 0 0 1-4 4H-8a4 4 0 0 1-4-4z"
							className={look === 'plan' ? 'fill-mist' : 'fill-soil'}
						/>
						<ellipse cy="70" rx="15" ry="4" className={look === 'plan' ? 'fill-white' : 'fill-maize-dark'} />
						{look !== 'plan' && !gone.has(n) && (
							<g className={leaf}>
								<path d={`M-1.6 70V${70 - high}h3.2V70z`} className="fill-maize-dark" />
								{[0.45, 0.72, 1].map((at, turn) => {
									const size = (0.5 + part * 0.5) * (1.15 - at * 0.25);
									return (
										<g key={at} transform={`translate(0 ${70 - high * at}) scale(${size})`}>
											<path d="M0 2C-9 3-17-2-19-9-9-11-2-6 0 2z" />
											<path d="M0 2C9 3 17-2 19-9 9-11 2-6 0 2z" />
											{turn === 2 && <path d="M0 2C-6-4-6-14 0-20 6-14 6-4 0 2z" />}
										</g>
									);
								})}
							</g>
						)}
					</g>
				))}
			</svg>
		);
	}
	return (
		<svg viewBox="0 0 220 112" role="img" aria-label={label} className={`w-full ${className}`}>
			<path
				d="M26 34h168l20 64a8 8 0 0 1-8 10H14a8 8 0 0 1-8-10z"
				className={look === 'plan' ? 'fill-mist' : 'fill-beetroot'}
			/>
			{Array.from({ length: cells }, (_, n) => {
				const row = Math.floor(n / cols);
				const wide = 17.6 + row * 1.7;
				const x = 110 + ((n % cols) - (cols - 1) / 2) * wide;
				const y = 45 + row * 22;
				return (
					// biome-ignore lint/suspicious/noArrayIndexKey: the cells never change places
					<g key={n}>
						<ellipse
							cx={x}
							cy={y}
							rx={6.6 + row * 0.5}
							ry={4.4 + row * 0.3}
							className={look === 'plan' ? 'fill-white' : 'fill-soil'}
						/>
						{look !== 'plan' && !empty.has(n) && (
							<g transform={`translate(${x} ${y}) scale(${size})`} className={leaf}>
								<path d="M-1.1 1V-11h2.2V1z" />
								<path d="M0-9C-10-9-12-16-12-21-4-21 0-16 0-9z" />
								<path d="M0-11C10-11 12-18 12-23 4-23 0-18 0-11z" />
								{part > 0.55 && <path d="M0-14C-6-17-6-25 0-32 6-25 6-17 0-14z" />}
							</g>
						)}
					</g>
				);
			})}
		</svg>
	);
}
