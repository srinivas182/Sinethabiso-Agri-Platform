import type { PictureName } from '@/art/art';
import { kilos } from './crops';

export type Unit = 'kg' | 'eggs';
export type Grade = 'A' | 'B' | 'C' | 'refused';
export type Hold = { until: string; why: 'spray' | 'medicine' } | null;
export interface Product {
	key: string;
	name: Record<string, string>;
	picture: PictureName;
	unit: Unit;
	/** Cents for one kg or one egg, by grade. */
	prices?: Record<string, number>;
}
export interface Slip {
	number: string;
	day: string;
	at: string;
	product: string;
	name: Record<string, string>;
	picture: PictureName;
	unit: Unit;
	net: number;
	/** What the scale said before somebody changed it. */
	first: number;
	grade: Grade | null;
	reason: string | null;
	hold: Hold;
	state: 'waiting' | 'good' | 'refused' | 'cancelled';
	lot: string | null;
	by: string;
}
export interface Change {
	id: string;
	number: string;
	kind: 'weight' | 'cancel' | 'question';
	was: number;
	now: number | null;
	reason: string;
	asked: string;
	at: string;
	accepted: boolean | null;
	answer: string | null;
	decided: string | null;
	open: boolean;
}
export const reasons: Record<string, { name: string; picture: PictureName }> = {
	dirty: { name: 'Dirty', picture: 'dirty' },
	rotten: { name: 'Rotten', picture: 'rotten' },
	small: { name: 'Too small', picture: 'small' },
	insects: { name: 'Insects', picture: 'worm' },
	broken: { name: 'Broken', picture: 'cracked' },
	other: { name: 'Something else', picture: 'call' },
	spray: { name: 'Spray on it', picture: 'spray' },
	medicine: { name: 'Medicine in it', picture: 'medicine' },
};
/** A weight of a slip is exact. Only a total may be rounded. */
export const exact = (net: number, unit: Unit) =>
	unit === 'eggs'
		? `${net.toLocaleString('en-ZA')} ${net === 1 ? 'egg' : 'eggs'}`
		: `${net.toLocaleString('en-ZA', { maximumFractionDigits: 2 })} kg`;
export const total = (net: number, unit: Unit) =>
	unit === 'eggs' ? exact(Math.round(net), unit) : kilos(net);
export const netOf = (crates: number[], tare: number, unit: Unit) =>
	unit === 'eggs'
		? crates.reduce((sum, one) => sum + Math.round(one), 0)
		: Math.round((crates.reduce((sum, one) => sum + one, 0) - tare * crates.length) * 100) / 100;
export const numberIn = (text: string) => Number(text.replace(',', '.').replace(/[^\d.]/g, '')) || 0;
export const stateOf = (one: Pick<Slip, 'state' | 'grade'>) =>
	({
		waiting: ['wait', 'Waits for a grade'],
		good: ['good', `Grade ${one.grade}`],
		refused: ['bad', 'Refused'],
		cancelled: ['none', 'Cancelled'],
	})[one.state] as ['wait' | 'good' | 'bad' | 'none', string];
