import type { PictureName } from '../art/art';

/** Like the sign Status. This file is used by the app too, so it takes nothing from a screen. */
type StatusKind = 'good' | 'wait' | 'bad' | 'none';

export type PayKind = 'bank' | 'shap' | 'cash';
export type PayState = 'ready' | 'sent' | 'paid' | 'failed';
export interface PayLine {
	slip: string;
	day: string;
	product: string;
	picture: PictureName;
	unit: 'kg' | 'eggs';
	grade: string;
	net: number;
	/** Cents for one. */
	price: number;
	cents: number;
}
export interface Payment {
	number: string;
	day: string;
	gross: number;
	back: number;
	net: number;
	lines: PayLine[];
	backs: { id: string; what: string; cents: number }[];
	kind: PayKind;
	last: string;
	state: PayState;
	why: string | null;
	asked: { words: string | null; answer: string | null; by: string | null } | null;
}
export interface Way {
	id: string;
	kind: PayKind;
	bank: string | null;
	last: string;
	state: 'asks' | 'agreed' | 'refused' | 'stopped' | 'old';
	from: string | null;
	waits: boolean;
	asked: string;
	agreed: string | null;
	why: string | null;
}
export interface PayBack {
	id: string;
	what: string;
	cents: number;
	left: number;
	part: number;
	state: 'asks' | 'agreed';
	agreed: string | null;
}
export interface FarmerMoney {
	owed: number;
	year: number;
	payments: Payment[];
	way: Way | null;
	/** New: somebody looks at it, or it starts in some days. */
	next: Way | null;
	backs: PayBack[];
}
export interface Run {
	id: string;
	name: string;
	area: string;
	until: string;
	how: 'service' | 'file';
	state: 'counting' | 'draft' | 'asks' | 'agreed' | 'sending' | 'done' | 'stopped' | 'gone';
	wards: number;
	farmers: number;
	gross: number;
	net: number;
	leftOut: { way?: number; price?: number; asked?: number };
	example: boolean;
	by: string;
	agreed: string | null;
	agreedAt: string | null;
	why: string | null;
	day: string;
	fileBy: string | null;
}

/** R 1 234,50, and without cents when there are none. The same on every phone. */
export function rand(cents: number): string {
	const whole = String(Math.floor(Math.abs(cents) / 100)).replace(/\B(?=(\d{3})+$)/g, ' ');
	const rest = Math.abs(cents) % 100;
	return `${cents < 0 ? '-' : ''}R ${whole}${rest ? `,${String(rest).padStart(2, '0')}` : ''}`;
}
/** For a small place on the scale: cents only while the sum is small. */
export const nearly = (cents: number) =>
	rand(cents >= 100000 ? Math.floor(cents / 100) * 100 : Math.round(cents));
/** "12,50" or "12.5" as cents, or null. */
export function toCents(text: string): number | null {
	const clean = text.replace(/[R\s ]/gi, '').replace(',', '.');
	return /^\d{1,7}(\.\d{1,2})?$/.test(clean) ? Math.round(Number(clean) * 100) : null;
}

/** The same names as on the server. */
export const banks: Record<string, string> = {
	absa: 'Absa',
	africanbank: 'African Bank',
	capitec: 'Capitec',
	discovery: 'Discovery Bank',
	fnb: 'FNB',
	nedbank: 'Nedbank',
	standard: 'Standard Bank',
	tyme: 'TymeBank',
};
export const kinds: Record<PayKind, { name: string; picture: PictureName; help: string }> = {
	bank: { name: 'Bank account', picture: 'bank', help: 'The number on the letter of the bank' },
	shap: { name: 'PayShap', picture: 'phone', help: 'Straight to the bank, with a phone number' },
	cash: { name: 'Cash by phone', picture: 'shop', help: 'A message, and cash at a shop or machine' },
};
export const states: Record<PayState, [StatusKind, string]> = {
	ready: ['wait', 'Two people check it'],
	sent: ['wait', 'On its way'],
	paid: ['good', 'Paid'],
	failed: ['bad', 'Came back'],
};
export const fails: Record<string, { name: string; todo: string }> = {
	account: { name: 'The account is wrong or closed', todo: 'Ask the farmer for the right account.' },
	phone: { name: 'The phone number is wrong', todo: 'Ask the farmer for the right number.' },
	name: { name: 'The name does not match', todo: 'Ask for the name on the bank card.' },
	limit: { name: 'Too much for one day', todo: 'It comes again in the next list.' },
	stopped: { name: 'The farmer said no to this account', todo: 'Ask where the money goes.' },
	other: { name: 'Something else', todo: 'It comes again in the next list.' },
};
export const looks: Record<string, string> = {
	new: 'New bank details in the last 30 days',
	shared: 'Three or more farmers have this account',
	again: 'A payment came back before. Is that money really back?',
	much: 'More than four times the usual',
	limit: 'Over R 5 000: often too much for one day',
	own: 'The person who weighed is this farmer',
};
export const runStates: Record<Run['state'], [StatusKind, string]> = {
	counting: ['wait', 'We add it up'],
	draft: ['wait', 'Not finished'],
	asks: ['wait', 'Waits for a yes'],
	agreed: ['wait', 'Waits for the bank'],
	sending: ['wait', 'On its way'],
	done: ['good', 'Done'],
	stopped: ['bad', 'Stopped'],
	gone: ['none', 'Gone'],
};
