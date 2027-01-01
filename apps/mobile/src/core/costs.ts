import type { CostState } from '@accounts';

/* Costs with a receipt. The photo is taken at once, because paper gets lost. */

export interface MyCost {
	id: string;
	kind: string;
	what: string;
	cents: number;
	day: string;
	state: CostState;
	why: string | null;
	photo: boolean;
}
export interface CostNews {
	/** Up to so many cents a day nobody else is needed. */
	alone: number;
	areas: { id: string; name: string }[];
	mine: MyCost[];
}
export type Paid = 'company' | 'own' | 'later';
export type CostWork = {
	kind: 'cost.add';
	data: { id: string; kind: string; what: string; cents: number; day: string; area: string; paid: Paid };
};

/** "12,50" or "R 1 200" as cents, or null. The same as on the website. */
export function toCents(text: string): number | null {
	const clean = text.replace(/[R\s]/gi, '').replace(',', '.');
	const cents = /^\d{1,7}(\.\d{1,2})?$/.test(clean) ? Math.round(Number(clean) * 100) : 0;
	return cents > 0 ? cents : null;
}

/** What waits on this phone comes on top. */
export function applyCost(known: CostNews, work: CostWork): CostNews {
	const { id, kind, what, cents, day } = work.data;
	if (known.mine.some((one) => one.id === id)) return known;
	return {
		...known,
		mine: [{ id, kind, what, cents, day, state: 'asks', why: null, photo: true }, ...known.mine],
	};
}
