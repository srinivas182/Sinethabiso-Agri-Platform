import type { PictureName } from '@/art/art';

export interface Sums {
	farmers: number | null;
	people: number | null;
	women: number | null;
	young: number | null;
	trained: number | null;
	asked: { women: number; young: number };
	regions: { name: string; farmers: number | null }[];
	months: { month: string; kg: number }[];
	kg: number | null;
	paid: number | null;
}
export interface Programme {
	id: string;
	name: string;
	funder: string;
	about: string | null;
	from: string;
	to: string;
	goals: Record<string, number>;
	sums: Sums | null;
	counted: string | null;
	closed: boolean;
	areas: string[];
	smallest: number;
}
export type GoalKinds = Record<string, [string, string, PictureName]>;
export interface ProgrammeForm {
	areas: { id: string; name: string; level: string }[];
	people: { id: string; name: string }[];
}
export const big = (n: number) => n.toLocaleString('en-ZA').replace(/,/g, ' ');
/** "62%", "R 12 000" or "340 kg" */
export const withUnit = (n: number, unit: string) =>
	unit === '%' ? `${n}%` : unit === 'R' ? `R ${big(n)}` : unit ? `${big(n)} ${unit}` : big(n);
