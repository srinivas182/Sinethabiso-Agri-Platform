import type { Batch, Job, Lot, Place, Spray } from '@nursery';
import { addDays, daysBetween } from './farm';

/*
| The nursery on a phone. Which jobs there are today is worked out here with the same rules as on the server
| (modules/nursery/src/Jobs.php). Both are tested with the same file, so they never say different things.
*/

export interface Nursery {
	write: boolean;
	release: boolean;
	nurseries: { id: string; name: string }[];
	places: Place[];
	batches: Batch[];
	lots: Lot[];
	sprays: Spray[];
}
export type Marks = Record<'roots' | 'leaves' | 'pests' | 'size' | 'outside', boolean>;
export type NurseryWork =
	| { kind: 'nursery.water'; data: { at: string; day: string } }
	| {
			kind: 'nursery.sow';
			data: { batch: string; lot: string; place: string; trays: number; day: string };
	  }
	| { kind: 'nursery.feed'; data: { batch: string; day: string } }
	| { kind: 'nursery.spray'; data: { batch: string; spray: string; wait: number; day: string } }
	| { kind: 'nursery.count'; data: { batch: string; alive: number; day: string } }
	| { kind: 'nursery.move'; data: { batch: string; place: string; day: string } }
	| { kind: 'nursery.step'; data: { batch: string; step: string; alive: number | null; day: string } }
	| { kind: 'nursery.lose'; data: { batch: string; plants: number; reason: string; day: string } }
	| {
			kind: 'nursery.check';
			data: {
				batch: string;
				id: string;
				points: Marks;
				result: 'yes' | 'later' | 'no';
				note: string | null;
			};
	  };

export const isNursery = (kind: string) => kind.startsWith('nursery.');
const outside = ['shade', 'open'];
/** The officer may look so many days before the day on the plan. */
const lookBefore = 5;

/** The jobs of today. Water comes first. */
export function jobsOf(batches: Batch[], places: Place[], today: string): Job[] {
	const jobs: Job[] = [];
	const full = new Set<string>();
	const kinds = new Map(places.map((one) => [one.id, one.kind]));
	const job = (kind: Job['kind'], one: Batch, late: number, step: string | null = null) =>
		jobs.push({ kind, place: one.place, batch: one.id, step, late });
	for (const one of batches) {
		if (one.state === 'planned') {
			if (one.sow <= today) job('sow', one, daysBetween(one.sow, today));
			continue;
		}
		if (one.place) full.add(one.place);
		if (one.state !== 'growing' || !one.sown) continue;
		const age = daysBetween(one.sown, today);
		if (!one.counted && age >= one.way.sprout_days) job('count', one, age - one.way.sprout_days);
		const step = one.way.steps.find((it) => !one.done.includes(it.key));
		if (step && age >= step.day) job('step', one, age - step.day, step.key);
		const strong = daysBetween(one.ready, today) + one.way.harden_days;
		if (one.way.harden_days > 0 && strong >= 0 && !outside.includes(kinds.get(one.place ?? '') ?? 'open'))
			job('harden', one, strong);
		if (one.way.feed_every && age >= one.way.sprout_days) {
			const due = one.fed ? daysBetween(one.fed, today) - one.way.feed_every : age - one.way.sprout_days;
			if (due >= 0) job('feed', one, due);
		}
	}
	const order = ['sow', 'step', 'count', 'harden', 'feed'];
	jobs.sort((a, b) => order.indexOf(a.kind) - order.indexOf(b.kind) || b.late - a.late);
	const water = places
		.filter((one) => full.has(one.id) && one.watered !== today)
		.map((one) => ({
			kind: 'water' as const,
			place: one.id,
			batch: null,
			step: null,
			late: one.watered ? Math.max(0, daysBetween(one.watered, today) - 1) : 0,
		}));
	return [...water, ...jobs];
}

/** What waits for the eyes of the officer, the oldest first. */
export const toCheck = (batches: Batch[], today: string) =>
	batches
		.filter((one) => one.state === 'growing' && (one.look ?? addDays(one.ready, -lookBefore)) <= today)
		.sort((a, b) => (a.look ?? a.ready).localeCompare(b.look ?? b.ready));

const later = (one: string | null, other: string) => (one && one > other ? one : other);

function change(one: Batch, work: NurseryWork, at: string, lots: Lot[]): Batch {
	switch (work.kind) {
		case 'nursery.sow': {
			const { day, lot, place, trays } = work.data;
			const seed = lots.find((it) => it.id === lot);
			const ready = addDays(day, one.way.ready_days);
			const seeds = trays * one.way.cells;
			return {
				...one,
				state: 'growing',
				sow: day,
				sown: day,
				ready,
				old: addDays(ready, one.way.hold_days),
				lot,
				place,
				trays,
				seeds,
				alive: seeds,
				variety: seed?.variety ?? one.variety,
			};
		}
		case 'nursery.feed':
			return { ...one, fed: later(one.fed, work.data.day) };
		case 'nursery.spray':
			return { ...one, safe: later(one.safe, addDays(work.data.day, work.data.wait)) };
		case 'nursery.count':
			return { ...one, alive: work.data.alive, counted: work.data.day };
		case 'nursery.move':
			return { ...one, place: work.data.place };
		case 'nursery.step':
			return {
				...one,
				done: [...one.done, work.data.step],
				...(work.data.alive === null ? {} : { alive: work.data.alive, counted: work.data.day }),
			};
		case 'nursery.lose':
			return { ...one, alive: Math.max(0, one.alive - work.data.plants) };
		case 'nursery.check':
			return work.data.result === 'yes'
				? { ...one, state: 'ready', look: null }
				: work.data.result === 'later'
					? { ...one, state: 'growing', look: addDays(at.slice(0, 10), 3) }
					: { ...one, state: 'stopped', look: null };
		default:
			return one;
	}
}

/** Puts one piece of work on top of what the server told us. */
export function applyNursery(known: Nursery, work: NurseryWork, at: string): Nursery {
	if (work.kind === 'nursery.water')
		return {
			...known,
			places: known.places.map((one) =>
				one.id === work.data.at ? { ...one, watered: later(one.watered, work.data.day) } : one,
			),
		};
	const id = work.data.batch;
	const before = known.batches.find((one) => one.id === id);
	return {
		...known,
		// Nothing alive is left: the batch is finished, and goes from the list.
		batches: known.batches
			.map((one) => (one.id === id ? change(one, work, at, known.lots) : one))
			.filter((one) => one.id !== id || one.state === 'planned' || one.alive > 0),
		lots:
			work.kind === 'nursery.sow' && before
				? known.lots.map((one) =>
						one.id === work.data.lot ? { ...one, left: one.left - work.data.trays * before.way.cells } : one,
					)
				: known.lots,
	};
}

/** The code on a label, also when it is a part of a web address. */
export const batchCode = (text: string) => /B-[2-9A-Z]{4}-[2-9A-Z]{4}/.exec(text.toUpperCase())?.[0] ?? null;
