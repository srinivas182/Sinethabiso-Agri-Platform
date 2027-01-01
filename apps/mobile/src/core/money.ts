import type { FarmerMoney, PayKind, Payment, Way } from '@money';

/* The money of a farmer, on the phone of the officer. Everything works without network. */

export type PayWork =
	| {
			kind: 'pay.way';
			data: {
				farmer: string;
				id: string;
				kind: PayKind;
				bank: string | null;
				number: string;
				holder: string | null;
			};
	  }
	| { kind: 'pay.say'; data: { farmer: string; back: string; yes: boolean; sign: string | null } }
	| { kind: 'pay.question'; data: { farmer: string; payment: string; words: string } };
export type { FarmerMoney, PayKind, Payment, Way };

/** The same as on the website. A test compares them. */
export const bankNames: Record<string, string> = {
	absa: 'Absa',
	africanbank: 'African Bank',
	capitec: 'Capitec',
	discovery: 'Discovery Bank',
	fnb: 'FNB',
	nedbank: 'Nedbank',
	standard: 'Standard Bank',
	tyme: 'TymeBank',
};
export const isPay = (kind: string) => kind.startsWith('pay.');
export const noMoney: FarmerMoney = { owed: 0, year: 0, payments: [], way: null, next: null, backs: [] };

/** Puts one piece of work on top of what we know. The whole number stays only in the work that waits, and goes when it is sent. */
export function applyPay(known: FarmerMoney | null | undefined, work: PayWork, by: string): FarmerMoney {
	const now = known ?? noMoney;
	if (work.kind === 'pay.way') {
		const { id, kind, bank, number } = work.data;
		const next: Way = {
			id,
			kind,
			bank: bank ? (bankNames[bank] ?? null) : null,
			last: number.replace(/\D/g, '').slice(-4),
			state: 'asks',
			from: null,
			waits: false,
			asked: by,
			agreed: null,
			why: null,
		};
		return { ...now, next };
	}
	if (work.kind === 'pay.say')
		return {
			...now,
			backs: now.backs.flatMap((one) =>
				one.id !== work.data.back ? [one] : work.data.yes ? [{ ...one, state: 'agreed' as const }] : [],
			),
		};
	return {
		...now,
		payments: now.payments.map((one) =>
			one.number === work.data.payment
				? { ...one, asked: { words: work.data.words, answer: null, by: null } }
				: one,
		),
	};
}

/** The same rules as the server, so that a mistake is seen in the field. */
export function wrongWay(kind: PayKind, bank: string, number: string): string | null {
	const digits = number.replace(/\D/g, '');
	if (kind === 'bank') {
		if (!bank) return 'Choose the bank.';
		return digits.length < 7 || digits.length > 13 ? 'The number of an account has 7 to 13 digits.' : null;
	}
	return /^(0|27)\d{9}$/.test(digits) ? null : 'This is not a phone number.';
}
