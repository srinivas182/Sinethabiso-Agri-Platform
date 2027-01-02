import type { PictureName } from '../art/art';

/** Like the sign Status. */
type StatusKind = 'good' | 'wait' | 'bad' | 'none';
type Unit = 'kg' | 'eggs';
export type SellGrade = 'A' | 'B' | 'C';

export interface Good {
	product: string;
	grade: SellGrade;
	/** How much cheaper, of 100. */
	off: number;
	name: string;
	picture: PictureName;
	unit: Unit;
	amount: number;
	farms: number;
	newest: string;
	until: string;
	price: number;
	full: number;
	photo: string | null;
}
export interface OrderLine {
	id: string;
	product: string;
	name: string;
	picture: PictureName;
	unit: Unit;
	grade: SellGrade;
	off: number;
	price: number;
	asked: number;
	amount: number;
	got: number | null;
	why: string | null;
	contract: boolean;
}
export interface OrderData {
	id: string;
	number: string;
	day: string;
	state: 'booked' | 'driving' | 'done' | 'gone';
	cents: number;
	due: number;
	note: string | null;
	standing: boolean;
	/** Given to a charity. */
	gift: boolean;
	/** The number in the system of the buyer. */
	ref: string | null;
	bill: 'open' | 'late' | 'paid' | null;
	until: string | null;
	lines: OrderLine[];
}
export interface OfferData {
	number: string;
	name: string;
	picture: PictureName;
	unit: Unit;
	grade: SellGrade;
	total: number;
	left: number;
	farms: number;
	off: number;
	photo: boolean;
	picked: string;
	until: string;
	state: 'open' | 'sold' | 'given' | 'thrown' | 'stopped';
	why: string | null;
	place: string;
	ward: string;
}
export interface ClaimData {
	id: string;
	line: string;
	amount: number;
	cents: number;
	words: string;
	state: 'asks' | 'agreed' | 'refused';
	answer: string | null;
	photo: boolean;
}
export interface FetchLoad {
	number: string;
	ward: string;
	place: string;
	name: string;
	picture: PictureName;
	unit: Unit;
	grade: SellGrade;
	amount: number;
	has: number | null;
}

/** How a buyer and the office see an order. */
export function stand(one: Pick<OrderData, 'state' | 'bill'> & { gift?: boolean }): [StatusKind, string] {
	if (one.state === 'gone') return ['none', 'Cancelled'];
	if (one.state === 'booked') return ['wait', 'Booked'];
	if (one.state === 'driving') return ['wait', 'On the way'];
	if (one.gift) return ['good', 'Given'];
	if (one.bill === 'late') return ['bad', 'Pay now'];
	return one.bill === 'open' ? ['wait', 'To pay'] : ['good', 'Paid'];
}
export const whys: Record<string, { name: string; picture: PictureName }> = {
	missing: { name: 'Too little in the car', picture: 'gone' },
	bad: { name: 'Not good', picture: 'rotten' },
	other: { name: 'Not wanted', picture: 'hands' },
	stopped: { name: 'Stopped by us, not safe', picture: 'rotten' },
};
/** One press on plus. */
export const step = (unit: Unit) => (unit === 'eggs' ? 30 : 5);
/** A day as a person says it. */
export function dayName(day: string, today: string): string {
	const days = Math.round((Date.parse(`${day}T12:00:00Z`) - Date.parse(`${today}T12:00:00Z`)) / 86_400_000);
	if (days === 0) return 'today';
	if (days === 1) return 'tomorrow';
	return new Date(`${day}T12:00:00Z`).toLocaleDateString('en-ZA', {
		weekday: 'long',
		day: 'numeric',
		month: 'short',
		timeZone: 'UTC',
	});
}
export const weekdays = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
/** The scale says "Eggs, Laying hens". Somebody who buys says "Eggs". */
export const food = (name: string) => name.replace(/^Eggs, Laying hens$/i, 'Eggs');

export type ContractState = 'wanted' | 'asks' | 'offered' | 'agreed' | 'refused' | 'ended';
export const contractStates: Record<
	ContractState,
	{ office: [StatusKind, string]; buyer: [StatusKind, string] }
> = {
	wanted: { office: ['bad', 'Needs a price'], buyer: ['wait', 'We write a price'] },
	asks: { office: ['wait', 'Waits for a yes'], buyer: ['wait', 'We write a price'] },
	offered: { office: ['wait', 'The buyer thinks'], buyer: ['bad', 'Say yes or no'] },
	agreed: { office: ['good', 'Agreed'], buyer: ['good', 'Agreed'] },
	refused: { office: ['none', 'No'], buyer: ['none', 'No'] },
	ended: { office: ['none', 'Ended'], buyer: ['none', 'Ended'] },
};

/** Reads a list that came back: the code stands first and the amount last. A comma or a semicolon, as the spreadsheet likes it. */
export function readList(
	text: string,
	there: { key: string; amount: number }[],
): { basket: Record<string, number>; missing: number } {
	const basket: Record<string, number> = {};
	let missing = 0;
	for (const row of text.replace(/^\uFEFF/, '').split(/\r?\n/)) {
		const cells = row.split(row.includes(';') ? ';' : ',').map((one) => one.trim().replace(/^"|"$/g, ''));
		const [code = ''] = cells;
		const want = Math.floor(Number((cells.at(-1) ?? '').replace(',', '.')));
		if (!code.includes('|') || !Number.isFinite(want) || want < 1) continue;
		const one = there.find((it) => it.key === code);
		if (!one || one.amount < want) missing++;
		if (one) basket[code] = Math.min(one.amount, want);
	}
	return { basket, missing };
}
