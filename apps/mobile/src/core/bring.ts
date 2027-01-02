import type { PictureName } from '@art';

/* The car of the market: fetch food at the farms, bring it to the buyers. Everything works without network. */

type Unit = 'kg' | 'eggs';
type Grade = 'A' | 'B' | 'C';
export interface BringLoad {
	number: string;
	ward: string;
	place: string;
	name: string;
	picture: PictureName;
	unit: Unit;
	grade: Grade;
	amount: number;
	/** Null until it is in the car. */
	has: number | null;
}
export interface BringLine {
	id: string;
	name: string;
	picture: PictureName;
	unit: Unit;
	grade: Grade;
	amount: number;
}
export interface BringStop {
	id: string;
	number: string;
	buyer: string;
	phone: string | null;
	address: string;
	area: string;
	note: string | null;
	done: boolean;
	lines: BringLine[];
}
export interface Bring {
	id: string;
	day: string;
	car: string | null;
	state: 'planned' | 'driving';
	loads: BringLoad[];
	stops: BringStop[];
}
export type LessWhy = 'missing' | 'bad' | 'other';
export type BringWork =
	| { kind: 'bring.load'; data: { drive: string; offer: string; amount: number } }
	| {
			kind: 'bring.hand';
			data: {
				drive: string;
				order: string;
				lines: { id: string; got: number; why: LessWhy | null }[];
				proof: 'sign' | 'name';
				name: string;
				sign: string | null;
			};
	  }
	| { kind: 'bring.closed'; data: { drive: string; order: string } };

export const isBring = (kind: string) => kind.startsWith('bring.');

/** Puts one piece of work on top of the cars. A finished car goes from the phone. */
export const applyBring = (drives: Bring[], { kind, data }: BringWork): Bring[] =>
	drives
		.map((one): Bring => {
			if (one.id !== data.drive) return one;
			if (kind === 'bring.load')
				return {
					...one,
					state: 'driving',
					loads: one.loads.map((it) => (it.number === data.offer ? { ...it, has: data.amount } : it)),
				};
			return kind === 'bring.hand'
				? { ...one, stops: one.stops.map((it) => (it.id === data.order ? { ...it, done: true } : it)) }
				: { ...one, stops: one.stops.filter((it) => it.id !== data.order) };
		})
		.filter((one) => one.stops.some((it) => !it.done));

/** The places where food stands, in the order of the list. */
export const placesOf = (drive: Bring) => {
	const all = new Map<string, BringLoad[]>();
	for (const one of drive.loads) {
		const place = `${one.place}, ${one.ward}`;
		all.set(place, [...(all.get(place) ?? []), one]);
	}
	return [...all.entries()].map(([place, loads]) => ({ place, loads }));
};
export const lotCode = (text: string) =>
	/L\d{6}-[2-9A-Z]{5}-[2-9A-Z]{5}/.exec(text.toUpperCase())?.[0] ?? null;
