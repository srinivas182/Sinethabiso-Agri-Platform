const looks = [
	'bg-maize text-soil',
	'bg-spinach text-white',
	'bg-beetroot text-white',
	'bg-water text-white',
	'bg-tomato text-white',
];

/** The first letter in a colour that stays the same for one name, so that a face is easy to find again. */
export function Initial({ name, size = 48, look }: { name: string; size?: number; look?: number }) {
	const sum = [...name].reduce((total, letter) => (total * 31 + (letter.codePointAt(0) ?? 0)) % 9973, 7);
	return (
		<span
			aria-hidden="true"
			style={{ width: size, height: size, fontSize: size * 0.44 }}
			className={`grid flex-none place-items-center rounded-full font-bold ${looks[(look ?? sum) % looks.length]}`}
		>
			{name.trim().charAt(0).toUpperCase()}
		</span>
	);
}
