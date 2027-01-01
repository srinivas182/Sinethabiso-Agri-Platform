import type { PictureName } from '@/art/art';

export interface Crop {
	id: string;
	picture: PictureName;
	name: Record<string, string>;
	farm: string;
	kind: 'crop' | 'tree';
	days: number | null;
	weeks: number | null;
	harvestMonths: number[];
	fullAfterYears: number | null;
	kgPerPlant: number | null;
	months: number[];
	open: boolean;
	checkedBy: string | null;
}
export interface Spray {
	id?: string;
	name: string;
	wait: number;
}
export interface Plot {
	id: string;
	name: string;
	m2: number | null;
	walked: boolean;
}
export interface Planting {
	id: string;
	plot: string | null;
	crop: string;
	variety: string | null;
	day: string;
	plants: number | null;
	lost: number;
	/** Picked in this harvest time. */
	kg: number;
	expected: number | null;
	first: string | null;
	last: string | null;
	/** No picking before this day. */
	safe: string | null;
	diary: { kind: string; day: string; kg: number | null; spray: string | null; early: boolean; by: string }[];
	problems: {
		id: string;
		kind: string;
		note: string | null;
		photo: boolean;
		answer: string | null;
		by: string | null;
		open: boolean;
	}[];
}

export const care: Record<string, { name: string; picture: PictureName }> = {
	water: { name: 'Water', picture: 'can' },
	feed: { name: 'Feed', picture: 'feed' },
	weed: { name: 'Weed', picture: 'weeds' },
	prune: { name: 'Cut', picture: 'scissors' },
	spray: { name: 'Spray', picture: 'spray' },
	harvest: { name: 'Harvest', picture: 'crate' },
};
export const problems: Record<string, { name: string; picture: PictureName }> = {
	worms: { name: 'Worms', picture: 'worm' },
	spots: { name: 'Spots', picture: 'spots' },
	dry: { name: 'Dry', picture: 'dry' },
	weeds: { name: 'Weeds', picture: 'weeds' },
	animals: { name: 'Animals', picture: 'goat' },
	other: { name: 'Something else', picture: 'call' },
	'too-early': { name: 'Picked too early after a spray', picture: 'spray' },
};

const noon = (day: string) => new Date(`${day}T12:00`).getTime();
export const daysBetween = (from: string, to: string) => Math.round((noon(to) - noon(from)) / 86_400_000);
export const shortDay = (day: string, language = 'en') =>
	new Intl.DateTimeFormat(`${language}-ZA`, { day: 'numeric', month: 'long' }).format(
		new Date(`${day}T12:00`),
	);
export const kilos = (kg: number) =>
	kg >= 1000
		? `${(kg / 1000).toLocaleString('en-ZA', { maximumFractionDigits: 1 })} t`
		: `${kg.toLocaleString('en-ZA', { maximumFractionDigits: kg < 10 ? 1 : 0 })} kg`;

/** Where a planting is: how far it grew, and whether it gives now. */
export function stage(one: Pick<Planting, 'day' | 'first' | 'last'>, today: string) {
	if (!one.first || !one.last) return { part: 0.5, left: null, now: false, over: false };
	const left = daysBetween(today, one.first);
	const whole = Math.max(1, daysBetween(one.day, one.first));
	return {
		// A tree stands for years. For a tree the ring shows the last year before the harvest.
		part: left <= 0 ? 1 : Math.max(0.04, 1 - left / Math.min(365, whole)),
		left: Math.max(left, 0),
		now: left <= 0 && daysBetween(today, one.last) >= 0,
		over: daysBetween(today, one.last) < 0,
	};
}
