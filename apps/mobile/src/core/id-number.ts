/** The same rules as the server (modules/farmers/src/IdNumber.php), so that a mistake is seen in the field. */
export function cleanId(text: string): string | null {
	const number = text.replace(/[\s-]/g, '').toUpperCase();
	if (/^\d{13}$/.test(number)) {
		const sum = [...number].reverse().reduce((total, digit, place) => {
			const value = Number(digit) * (place % 2 === 1 ? 2 : 1);
			return total + (value > 9 ? value - 9 : value);
		}, 0);
		return sum % 10 === 0 ? number : null;
	}
	return /^(?=.*[A-Z])[A-Z0-9]{6,12}$/.test(number) ? number : null;
}

export function cleanPhone(text: string): string | null {
	let digits = text.replace(/[\s().-]/g, '');
	if (digits.startsWith('00')) digits = `+${digits.slice(2)}`;
	else if (digits.startsWith('0')) digits = `+27${digits.slice(1)}`;
	else if (digits.startsWith('27') && digits.length > 9) digits = `+${digits}`;
	if (!/^\+[1-9]\d{7,14}$/.test(digits)) return null;
	return digits.startsWith('+27') && digits.length !== 12 ? null : digits;
}
