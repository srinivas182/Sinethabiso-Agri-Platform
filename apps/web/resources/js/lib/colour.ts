/** The same sums as on the server (app/Platform/Brand/Colour.php), to warn before saving. */
const parts = (colour: string) => [1, 3, 5].map((at) => Number.parseInt(colour.slice(at, at + 2), 16));

const light = (colour: string) => {
	const [r = 0, g = 0, b = 0] = parts(colour).map((value) => {
		const part = value / 255;
		return part <= 0.04045 ? part / 12.92 : ((part + 0.055) / 1.055) ** 2.4;
	});
	return 0.2126 * r + 0.7152 * g + 0.0722 * b;
};

export const isColour = (colour: string) => /^#[0-9a-f]{6}$/i.test(colour);

export const contrast = (one: string, two: string) => {
	const a = light(one);
	const b = light(two);
	return (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05);
};

export const textOn = (colour: string) =>
	contrast(colour, '#FFFFFF') >= contrast(colour, '#14281E') ? '#FFFFFF' : '#14281E';

/** Makes a colour darker, a little at a time, until white words on it have this contrast. */
export const darkEnough = (colour: string, wanted: number) => {
	let now = colour;
	for (let step = 0; step < 40 && contrast(now, '#FFFFFF') < wanted; step++) {
		now = `#${parts(now)
			.map((value) =>
				Math.floor(value * 0.94)
					.toString(16)
					.padStart(2, '0'),
			)
			.join('')}`.toUpperCase();
	}
	return now;
};
