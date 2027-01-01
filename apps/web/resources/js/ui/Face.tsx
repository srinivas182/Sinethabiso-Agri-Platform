const faces = [
	{ bg: '#FFE7A3', wrap: '#98307A', band: '#FFC01F', top: '#CE3A20', man: false },
	{ bg: '#D8E9FC', wrap: '#1B6ECB', band: '#FFC01F', top: '#12804A', man: true },
	{ bg: '#D6F0E0', wrap: '#CE3A20', band: '#FFC01F', top: '#1B6ECB', man: false },
	{ bg: '#F3DCEC', wrap: '#14281E', band: '#CE3A20', top: '#FFC01F', man: true },
	{ bg: '#F3DCEC', wrap: '#12804A', band: '#FFC01F', top: '#98307A', man: false },
	{ bg: '#FFE7A3', wrap: '#12804A', band: '#FFFFFF', top: '#14281E', man: true },
	{ bg: '#D8E9FC', wrap: '#FFC01F', band: '#CE3A20', top: '#98307A', man: false },
	{ bg: '#D6F0E0', wrap: '#98307A', band: '#FFC01F', top: '#CE3A20', man: true },
];

/** The photo of a farmer, or the drawn face that she chose when she wants no photo. */
export function Face({
	face,
	photo,
	name,
	size = 56,
}: {
	face: number;
	photo?: string | null;
	name?: string;
	size?: number | string;
}) {
	if (photo) {
		return (
			<img
				src={photo}
				alt={name ?? ''}
				loading="lazy"
				className="flex-none rounded-full bg-mist object-cover"
				style={{ width: size, height: size }}
			/>
		);
	}
	const look = faces[face % faces.length] ?? faces[0];
	if (!look) return null;
	return (
		<svg
			viewBox="0 0 100 100"
			style={{ width: size, height: size }}
			fill="none"
			aria-hidden="true"
			className="flex-none rounded-full"
		>
			<rect width="100" height="100" fill={look.bg} />
			<path d="M14 104c0-24 16-32 36-32s36 8 36 32z" fill={look.top} />
			<rect x="42" y="60" width="16" height="18" rx="7" fill="#6A3E25" />
			<ellipse cx="50" cy="48" rx="20" ry="23" fill="#7B4A2D" />
			{look.man ? (
				<>
					<path d="M29 40c-2-20 10-27 21-27s23 7 21 27c-12-6-30-6-42 0z" fill={look.wrap} />
					<path d="M26 41c10-8 38-9 56 1 0 4-3 5-6 4-14-5-34-6-48-1z" fill={look.band} />
				</>
			) : (
				<>
					<path d="M27 42c-3-24 12-32 24-32s27 8 22 32c-12-9-34-9-46 0z" fill={look.wrap} />
					<path d="M27 42c12-9 34-9 46 0l1-7c-14-9-35-9-48 0z" fill={look.band} />
				</>
			)}
			<path
				d="M39 49c2-2.5 5-2.5 7 0M54 49c2-2.5 5-2.5 7 0"
				stroke="#2A160C"
				strokeWidth="2.4"
				strokeLinecap="round"
			/>
			<path d="M42 58c4 5 12 5 16 0" stroke="#fff" strokeWidth="3" strokeLinecap="round" />
		</svg>
	);
}
