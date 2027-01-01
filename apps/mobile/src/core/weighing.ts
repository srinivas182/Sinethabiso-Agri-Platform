import type { Farmer, Hold, Product, Slip, Unit, WeighWork } from './types';

/*
| The scale, with the same rules as modules/weighing/src. A phone without network makes its own slip
| numbers, adds up crates, and knows that there is still spray on the cabbage.
*/

const letters = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';
/** 270109-K7QM4-XZPRT: the day, and ten letters from 20 hex digits of chance. */
export function slipNumber(day: string, hex: string): string {
	const some = Array.from(
		{ length: 10 },
		(_, n) => letters[Number.parseInt(hex.slice(n * 2, n * 2 + 2), 16) % 32],
	).join('');
	return `${day.slice(2).replaceAll('-', '')}-${some.slice(0, 5)}-${some.slice(5)}`;
}
export const numberIn = (text: string) => Number(text.replace(',', '.').replace(/[^\d.]/g, '')) || 0;
export const netOf = (crates: number[], tare: number, unit: Unit) =>
	unit === 'eggs'
		? crates.reduce((sum, one) => sum + Math.round(one), 0)
		: Math.round((crates.reduce((sum, one) => sum + one, 0) - tare * crates.length) * 100) / 100;
export const exact = (net: number, unit: Unit) =>
	unit === 'eggs'
		? `${net.toLocaleString('en-ZA')} ${net === 1 ? 'egg' : 'eggs'}`
		: `${net.toLocaleString('en-ZA', { maximumFractionDigits: 2 })} kg`;

/** What this farmer has, and why it must wait on this day. */
export function sells(farmer: Farmer, day: string): Record<string, Hold> {
	const all: Record<string, Hold> = {};
	const put = (key: string, safe: string | null, why: 'spray' | 'medicine') => {
		const before = all[key];
		const hold = safe !== null && safe > day ? { until: safe, why } : null;
		all[key] = before && (!hold || before.until > hold.until) ? before : hold;
	};
	for (const one of farmer.farm?.plantings ?? []) put(`crop:${one.crop}`, one.safe, 'spray');
	for (const one of farmer.animals ?? []) {
		put(`eggs:${one.animals}`, one.eggsSafe, 'medicine');
		put(`meat:${one.animals}`, one.meatSafe, 'medicine');
	}
	return all;
}

export const isWeighing = (kind: string): kind is WeighWork['kind'] => kind.startsWith('weigh.');

/** Puts a weighing of this phone on top of the slips that came from the server. */
export function applySlips(
	farmer: Farmer,
	work: WeighWork,
	products: Product[],
	by: string,
	at: string,
): Slip[] {
	const slips = farmer.slips ?? [];
	if (work.kind === 'weigh.grade') return slips;
	const { number } = work.data;
	if (work.kind === 'weigh.change')
		return slips.map((one) => (one.number === number ? { ...one, asked: true } : one));
	const { product, crates, tare } = work.data;
	const kind = products.find((one) => one.key === product);
	const day = `20${number.slice(0, 2)}-${number.slice(2, 4)}-${number.slice(4, 6)}`;
	const unit = kind?.unit ?? 'kg';
	const net = netOf(crates, tare, unit);
	const hold = sells(farmer, day)[product] ?? null;
	const slip: Slip = {
		...{ number, day, at, product, unit, net, first: net, hold, by, lot: null },
		...{ name: kind?.name ?? { en: 'Food' }, picture: kind?.picture ?? 'scale' },
		...{ grade: hold ? 'refused' : null, reason: hold?.why ?? null, state: hold ? 'refused' : 'waiting' },
	};
	return [slip, ...slips.filter((one) => one.number !== number)];
}

/** The number on a farmer card, out of whatever a camera reads. */
export const cardNumber = (text: string) => /T-[2-9A-Z]{4}-[2-9A-Z]{4}/.exec(text.toUpperCase())?.[0] ?? null;

/**
 * A scale that talks to the phone. None is connected yet: each maker has its own way over bluetooth, and
 * we build on the one that the customer buys. Until then the weight is written by hand.
 */
export interface LiveScale {
	name: string;
	/** Gives every weight until the returned function is called. */
	listen(onWeight: (weight: { kg: number; steady: boolean }) => void): () => void;
}
/** The line that most scales send, like "ST,GS,+  12.34kg". Null when it is something else. */
export function readScaleLine(line: string): { kg: number; steady: boolean } | null {
	const found = /^\s*(ST|US)\s*,\s*(?:GS|NT)\s*,\s*([+-]?)\s*(\d+(?:\.\d+)?)\s*(kg|g)\s*$/i.exec(line);
	if (!found) return null;
	const [, state, sign, amount, unit] = found;
	const kg = Number(amount) / (unit?.toLowerCase() === 'g' ? 1000 : 1);
	return { kg: sign === '-' ? -kg : kg, steady: state?.toUpperCase() === 'ST' };
}
