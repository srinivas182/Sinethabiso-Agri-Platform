import { usePage } from '@inertiajs/react';

type Look = 'colour' | 'white' | 'soil';

const looks: Record<Look, { furrow: string; seed: string; text: string }> = {
	colour: { furrow: '#12804A', seed: '#FFC01F', text: '#14281E' },
	white: { furrow: '#fff', seed: '#FFC01F', text: '#fff' },
	soil: { furrow: '#14281E', seed: '#CE3A20', text: '#14281E' },
};

/** One seed, five furrows: the farmer, and the five levels around her. */
export function Mark({ look = 'colour', width = 48 }: { look?: Look; width?: number }) {
	const { furrow, seed } = looks[look];
	return (
		<svg viewBox="0 0 120 67" width={width} height={width * 0.56} aria-hidden="true" className="flex-none">
			<circle cx="60" cy="59" r="7" fill={seed} />
			{[15, 25, 35, 45, 55].map((r) => (
				<path
					key={r}
					d={`M${60 - r} 62A${r} ${r} 0 0 1 ${60 + r} 62`}
					stroke={furrow}
					strokeWidth="7.2"
					fill="none"
				/>
			))}
		</svg>
	);
}

/** The name of the customer, with their own logo when they have one. */
export function Logo({ look = 'colour', size = 26 }: { look?: Look; size?: number }) {
	const brand = usePage<{ brand?: { name: string; logo: string | null } }>().props.brand;
	const name = brand?.name ?? 'Tshala';
	if (brand?.logo) {
		return (
			<span className="inline-block rounded-xl bg-white p-1.5">
				<img
					src={`/brand/${brand.logo}`}
					alt={name}
					style={{ height: size * 1.25 }}
					className="max-w-44 object-contain"
				/>
			</span>
		);
	}
	return (
		<span
			className="inline-flex min-w-0 items-center gap-[0.38em] font-extrabold leading-none tracking-[-0.03em]"
			style={{ fontSize: size, color: looks[look].text }}
		>
			<Mark look={look} width={size * 1.65} />
			<span className="truncate py-[0.1em]">{name}</span>
		</span>
	);
}
