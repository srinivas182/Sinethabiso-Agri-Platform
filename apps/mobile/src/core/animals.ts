import { addDays, daysBetween } from './farm';
import type { AnimalKind, AnimalWork, Group } from './types';

/*
| Flocks and ponds in plain arithmetic. The same rules as modules/livestock/src/Animals.php and Outlook.php,
| because a phone without network must also know that there is medicine in the eggs.
*/

const later = (now: string | null, day: string, wait: number | null) => {
	// A short wait never ends a longer one.
	const until = wait ? addDays(day, wait) : null;
	return until !== null && (now === null || until > now) ? until : now;
};
export const isAnimals = (kind: string): kind is AnimalWork['kind'] => kind.startsWith('animals.');

/** Puts one piece of work on top of the animals. */
export function applyAnimals(
	groups: Group[] | null | undefined,
	work: AnimalWork,
	by: string,
	today: string,
): Group[] {
	const now = groups ?? [];
	if (work.kind === 'animals.add') {
		const { id, animals, name, number, weeks, day } = work.data;
		const group: Group = {
			...{ id, animals, name, number, came: number, cameOn: day, born: addDays(day, -7 * (weeks ?? 0)) },
			...{ dead: 0, eggs: 0, feedKg: 0, sold: 0, soldKg: 0, eggsSafe: null, meatSafe: null, given: [] },
			...{ due: null, eggDays: {}, deadWeek: 0, diary: [], problems: [] },
		};
		return [...now.filter((one) => one.id !== id), group];
	}
	const { group } = work.data;
	if (work.kind === 'animals.end') return now.filter((one) => one.id !== group);
	return now.map((one) => {
		if (one.id !== group) return one;
		if (work.kind === 'animals.problem') {
			const { id, kind, note } = work.data;
			const problem = { id, kind, note, photo: false, answer: null, by: null, open: true };
			return { ...one, problems: [problem, ...one.problems.filter((row) => row.id !== id)] };
		}
		const empty = { count: null, broken: null, kg: null, medicine: null, temperature: null, colour: null };
		if (work.kind === 'animals.medicine') {
			const { kind, day, medicine, waitEggs, waitMeat } = work.data;
			const given = kind === 'vaccine' ? [...new Set([...one.given, medicine])] : one.given;
			return {
				...one,
				given,
				due: one.due !== null && given.includes(one.due) ? null : one.due,
				eggsSafe: later(one.eggsSafe, day, waitEggs),
				meatSafe: later(one.meatSafe, day, waitMeat),
				diary: [{ ...empty, kind, day, medicine, early: false, by }, ...one.diary].slice(0, 12),
			};
		}
		const { kind, day, count, kg } = work.data;
		const safe = kind === 'eggs' ? one.eggsSafe : kind === 'sold' ? one.meatSafe : null;
		const early = safe !== null && day < safe;
		const many = count ?? 0;
		const row = {
			...{ ...empty, kind, day, count, kg, early, by },
			...{ broken: work.data.broken, temperature: work.data.temperature, colour: work.data.colour },
		};
		const next = { ...one, diary: [row, ...one.diary].slice(0, 12) };
		if (kind === 'eggs')
			return {
				...next,
				eggs: one.eggs + (early ? 0 : many),
				eggDays: { ...one.eggDays, [day]: (one.eggDays[day] ?? 0) + many },
			};
		if (kind === 'feed') return { ...next, feedKg: one.feedKg + (kg ?? 0) };
		if (kind === 'dead')
			return {
				...next,
				dead: one.dead + many,
				number: Math.max(0, one.number - many),
				deadWeek: one.deadWeek + (day > addDays(today, -7) ? many : 0),
			};
		if (kind === 'sold')
			return {
				...next,
				sold: one.sold + many,
				soldKg: one.soldKg + (kg ?? 0),
				number: Math.max(0, one.number - many),
			};
		return next;
	});
}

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

/** How far they are, and what is wrong. */
export function groupStage(one: Group, kind: AnimalKind | undefined, today: string) {
	const eggs = kind?.type === 'eggs';
	const weeks = eggs ? kind.layFrom : (kind?.readyWeeks ?? null);
	const ready = weeks === null ? null : addDays(one.born, weeks * 7);
	const left = ready === null ? null : Math.max(0, daysBetween(today, ready));
	const wait = eggs ? one.eggsSafe : one.meatSafe;
	return {
		left,
		now: left === 0,
		part:
			ready === null || left === null
				? 0.5
				: Math.max(0.04, 1 - left / Math.max(1, daysBetween(one.born, ready))),
		wait: wait !== null && wait > today ? wait : null,
		many: one.deadWeek >= 2 && one.deadWeek * 100 > (kind?.deathsLimit ?? 2) * (one.number + one.deadWeek),
		fewer: eggs && fewer(one.eggDays, today),
	};
}
