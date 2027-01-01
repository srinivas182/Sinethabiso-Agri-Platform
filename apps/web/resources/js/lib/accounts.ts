import type { PictureName } from '../art/art';
import { rand } from './money';

export type PotKey = 'farmers' | 'income' | 'costs' | 'duties';
export const pots: Record<
	PotKey,
	{ name: string; picture: PictureName; say: string; colour: string; soft: string }
> = {
	farmers: {
		name: 'Farmer money',
		picture: 'crate',
		say: 'Only for food that farmers sold. It never pays for anything else.',
		colour: 'bg-spinach text-white',
		soft: 'bg-spinach-soft',
	},
	income: {
		name: 'Company income',
		picture: 'shop',
		say: 'What buyers paid. It fills the other pots.',
		colour: 'bg-water text-white',
		soft: 'bg-water-soft',
	},
	costs: {
		name: 'Running costs',
		picture: 'fuel',
		say: 'Fuel, seed, wages and everything else that the work needs.',
		colour: 'bg-maize text-soil',
		soft: 'bg-maize-soft',
	},
	duties: {
		name: 'Money for others',
		picture: 'stamp',
		say: 'Tax, grants and money that we only keep for somebody.',
		colour: 'bg-beetroot text-white',
		soft: 'bg-beetroot-soft',
	},
};

/** The same as on the server. A test compares them. */
export const costKinds: Record<string, { name: string; picture: PictureName }> = {
	fuel: { name: 'Fuel', picture: 'fuel' },
	transport: { name: 'Transport', picture: 'truck' },
	seed: { name: 'Seed and plants', picture: 'seed' },
	feed: { name: 'Feed', picture: 'feed' },
	tools: { name: 'Tools', picture: 'spanner' },
	water: { name: 'Water and power', picture: 'can' },
	wages: { name: 'Wages', picture: 'pair' },
	rent: { name: 'Rent', picture: 'house' },
	repair: { name: 'Repair', picture: 'hammer' },
	training: { name: 'Training', picture: 'board' },
	phone: { name: 'Phone and data', picture: 'phone' },
	bank: { name: 'Bank fees', picture: 'bank' },
	tax: { name: 'Tax', picture: 'stamp' },
	other: { name: 'Something else', picture: 'receipt' },
};
export const budgetKinds: Record<string, { name: string; picture: PictureName }> = {
	'': { name: 'Everything together', picture: 'money' },
	food: { name: 'Food from farmers', picture: 'crate' },
	...costKinds,
};
export const incomeKinds: Record<string, { name: string; pot: PotKey; picture: PictureName }> = {
	sale: { name: 'Food sold', pot: 'income', picture: 'crate' },
	plants: { name: 'Plants sold', pot: 'income', picture: 'tray' },
	service: { name: 'Work for others', pot: 'income', picture: 'boots' },
	other: { name: 'Something else', pot: 'income', picture: 'receipt' },
	grant: { name: 'Grant, or money for others', pot: 'duties', picture: 'stamp' },
};
export const payers = {
	company: 'The company card or account',
	own: 'I paid. Please pay me back',
	later: 'Not paid yet, there is a bill',
} as const;
export type CostState = 'asks' | 'agreed' | 'refused' | 'gone';
export const costStates: Record<CostState, ['good' | 'wait' | 'bad' | 'none', string]> = {
	asks: ['wait', 'Waits for a yes'],
	agreed: ['good', 'Agreed'],
	refused: ['bad', 'No'],
	gone: ['none', 'Taken back'],
};
export interface Cost {
	id: string;
	number: string;
	pot: PotKey;
	kind: string;
	what: string;
	cents: number;
	day: string;
	area: string;
	paid: keyof typeof payers;
	photo: boolean;
	state: CostState;
	big: boolean;
	why: string | null;
	by: string;
	agreed: string | null;
	banked: string | null;
}
export type Left = { left: number; area: string; kind: string } | null;
/** What is left of a budget after this cost, as one sentence. */
export const leftText = (left: Left, cents = 0) => {
	if (!left) return null;
	const after = left.left - cents;
	const what = left.kind ? ` for ${(budgetKinds[left.kind]?.name ?? '').toLowerCase()}` : '';
	return after < 0
		? `This is ${rand(-after)} more than the budget of ${left.area}${what}.`
		: `After this ${rand(after)} is left in the budget of ${left.area}${what}.`;
};
