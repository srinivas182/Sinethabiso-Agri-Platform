import type { PictureName } from '../art/art';
import { number } from './nursery';

export interface Thing {
	key: string;
	name: string;
	picture: PictureName;
	/** plants, bags, packets or pieces */
	unit: string;
	step?: number;
	months?: number[];
}
export interface Plants {
	id: string;
	thing: string;
	name: string;
	picture: PictureName;
	unit: string;
	amount: number;
	state: 'set' | 'given';
	code: string | null;
	day: string | null;
	place: string | null;
	time: string | null;
	planted: string | null;
	died: number | null;
	before: string | null;
	stopped: boolean;
	/** Something that is planted, and not a bag. */
	plant: boolean;
}
export interface Wish {
	id: string;
	thing: string;
	week: string;
	asked: number;
}
export interface Person {
	id: string;
	farmer: string | null;
	name: string;
	number: string | null;
	load: string;
	what: string;
	picture: PictureName;
	unit: string;
	cells: number | null;
	amount: number;
	got: number | null;
	stopped: boolean;
	state: 'set' | 'given' | 'back';
	broken: number;
	proof: 'card' | 'sign' | 'other' | 'staff' | null;
	by: string | null;
	sign: string | null;
}
const one: Record<string, string> = { plants: 'plant', bags: 'bag', packets: 'packet', pieces: 'piece' };
export const much = (n: number, unit: string) => `${number(n)} ${n === 1 ? (one[unit] ?? unit) : unit}`;
export const deaths: Record<string, { name: string; picture: PictureName }> = {
	dry: { name: 'Dry', picture: 'dry' },
	insects: { name: 'Insects', picture: 'worm' },
	sick: { name: 'Sick', picture: 'spots' },
	cold: { name: 'Cold', picture: 'rain' },
	animals: { name: 'Animals', picture: 'goat' },
	other: { name: 'Other', picture: 'call' },
};
export const proofs = {
	card: 'Showed the card',
	sign: 'Signed',
	other: 'Fetched by',
	staff: 'Written down by the office',
};
/** The Monday of a day, and the weeks after it. */
export const weeksFrom = (today: string, amount: number) => {
	const day = new Date(`${today}T12:00:00Z`);
	day.setUTCDate(day.getUTCDate() - ((day.getUTCDay() + 6) % 7));
	return Array.from({ length: amount }, (_, n) => {
		const week = new Date(day);
		week.setUTCDate(day.getUTCDate() + n * 7);
		return week.toISOString().slice(0, 10);
	});
};
