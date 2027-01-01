import type { PictureName } from '@/art/art';
import { daysBetween } from './crops';

export interface Kind {
	id: string;
	picture: PictureName;
	name: Record<string, string>;
	farm: string;
	type: 'eggs' | 'meat' | 'fish';
	layFrom: number | null;
	layUntil: number | null;
	layBest: number | null;
	layLast: number | null;
	readyWeeks: number | null;
	kgEach: number | null;
	deathsLimit: number;
	plan: { day: number; name: string }[];
	open: boolean;
	checkedBy: string | null;
}
export interface Medicine {
	id?: string;
	name: string;
	waitEggs: number;
	waitMeat: number;
}
/** A flock or a pond. */
export interface Group {
	id: string;
	animals: string;
	name: string | null;
	number: number;
	came: number;
	cameOn: string;
	born: string;
	dead: number;
	eggs: number;
	feedKg: number;
	sold: number;
	soldKg: number;
	/** No eggs or no meat before this day, because of a medicine. */
	eggsSafe: string | null;
	meatSafe: string | null;
	given: string[];
	/** The vaccine of the plan that is missing now. */
	due: string | null;
	/** The last 14 days. A day that is missing was not written down. */
	eggDays: Record<string, number>;
	deadWeek: number;
	diary: {
		kind: string;
		day: string;
		count: number | null;
		broken: number | null;
		kg: number | null;
		medicine: string | null;
		temperature: number | null;
		colour: string | null;
		early: boolean;
		by: string;
	}[];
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

export const jobs: Record<string, { name: string; picture: PictureName }> = {
	eggs: { name: 'Eggs', picture: 'egg' },
	feed: { name: 'Feed', picture: 'feed' },
	water: { name: 'Water', picture: 'can' },
	dead: { name: 'Died', picture: 'gone' },
	sold: { name: 'Sold', picture: 'money' },
	pond: { name: 'Water', picture: 'pond' },
	medicine: { name: 'Medicine', picture: 'medicine' },
	vaccine: { name: 'Vaccine', picture: 'medicine' },
};
export const waters: Record<string, { name: string; picture: PictureName }> = {
	clear: { name: 'Clear', picture: 'water-clear' },
	green: { name: 'Green', picture: 'water-green' },
	dark: { name: 'Dark green', picture: 'water-dark' },
	brown: { name: 'Brown', picture: 'water-brown' },
};
/** What somebody can see. It is never the name of a sickness. */
export const problems: Record<string, { name: string; picture: PictureName }> = {
	cough: { name: 'Cough', picture: 'cough' },
	droppings: { name: 'Bad droppings', picture: 'droppings' },
	tired: { name: 'Tired', picture: 'sick' },
	'few-eggs': { name: 'Few eggs', picture: 'few-eggs' },
	animals: { name: 'Wild animals', picture: 'dog' },
	gasping: { name: 'Fish at the top', picture: 'gasping' },
	'fish-spots': { name: 'Spots', picture: 'fish-spots' },
	water: { name: 'Bad water', picture: 'water-brown' },
	other: { name: 'Something else', picture: 'call' },
	deaths: { name: 'Too many died', picture: 'gone' },
	'too-early': { name: 'Sold too early after a medicine', picture: 'medicine' },
};
export const seenIn = (type: Kind['type']) =>
	type === 'fish'
		? ['gasping', 'fish-spots', 'water', 'other']
		: ['cough', 'droppings', 'tired', ...(type === 'eggs' ? ['few-eggs'] : []), 'animals', 'other'];
export const jobsOf = (type: Kind['type']) =>
	({ eggs: ['eggs', 'feed', 'dead'], meat: ['feed', 'dead'], fish: ['feed', 'pond', 'dead'] })[type];

export const addDays = (day: string, days: number) => {
	const date = new Date(`${day}T12:00:00Z`);
	date.setUTCDate(date.getUTCDate() + days);
	return date.toISOString().slice(0, 10);
};
export const lastDays = (today: string, count = 14) =>
	Array.from({ length: count }, (_, n) => addDays(today, n - count + 1));

/** Fewer eggs than she is used to: three written days far under the seven before. */
export function fewer(eggDays: Record<string, number>, today: string) {
	const written = lastDays(today)
		.slice(0, -1)
		.map((day) => eggDays[day])
		.filter((count) => count !== undefined);
	const mean = (list: number[]) => list.reduce((sum, one) => sum + one, 0) / list.length;
	const before = written.slice(-10, -3);
	return before.length >= 4 && mean(before) >= 5 && mean(written.slice(-3)) < mean(before) * 0.7;
}
export const tooMany = (one: Pick<Group, 'deadWeek' | 'number'>, limit: number) =>
	one.deadWeek >= 2 && one.deadWeek * 100 > limit * (one.number + one.deadWeek);

/** How far they are: until the first egg, or until they are big enough. */
export function stage(one: Group, kind: Kind | undefined, today: string) {
	const weeks = kind?.type === 'eggs' ? kind.layFrom : kind?.readyWeeks;
	const ready = weeks === null || weeks === undefined ? null : addDays(one.born, weeks * 7);
	const left = ready === null ? null : Math.max(0, daysBetween(today, ready));
	return {
		left,
		now: left === 0,
		part:
			ready === null || left === null
				? 0.5
				: Math.max(0.04, 1 - left / Math.max(1, daysBetween(one.born, ready))),
		wait: kind?.type === 'eggs' ? one.eggsSafe : one.meatSafe,
		many: tooMany(one, kind?.deathsLimit ?? 2),
		fewer: kind?.type === 'eggs' && fewer(one.eggDays, today),
	};
}
export const weeksOld = (one: Group, today: string) => Math.floor(daysBetween(one.born, today) / 7);
export const some = (count: number, type: Kind['type']) =>
	`${count.toLocaleString('en-ZA')} ${type === 'eggs' ? (count === 1 ? 'egg' : 'eggs') : type === 'fish' ? 'fish' : count === 1 ? 'bird' : 'birds'}`;
