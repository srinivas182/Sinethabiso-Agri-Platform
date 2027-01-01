import type { Farmer, RoundWork, Visited } from './types';

/*
| Whom to visit next. The same order as on the server (Modules\Visits\Rounds), worked out on the phone,
| so that it is right on a day without network too.
*/

export const isVisit = (kind: string) => kind === 'visit.add';

const before = (day: string, days: number) => {
	const date = new Date(`${day}T12:00:00Z`);
	date.setUTCDate(date.getUTCDate() - days);
	return date.toISOString().slice(0, 10);
};

/** What somebody asked for, and nobody answered yet. */
export function asked(farmer: Farmer): string | null {
	const all = [...(farmer.farm?.plantings ?? []), ...(farmer.animals ?? [])].flatMap((one) => one.problems);
	return all.find((one) => one.open && !one.answer)?.kind ?? null;
}

export interface Next {
	/** 0 is first. */
	turn: 0 | 1 | 2 | 3;
	why: 'help' | 'promised' | 'never' | 'long';
	problem: string | null;
}
/** Null: this farm does not need a visit now. */
export function nextFor(farmer: Farmer, today: string, every: number): Next | null {
	const visit = farmer.visit ?? null;
	const problem = asked(farmer);
	if (problem || visit?.state === 'help') return { turn: 0, why: 'help', problem };
	if (visit?.next && visit.next <= today) return { turn: 1, why: 'promised', problem };
	if (!visit) return { turn: 2, why: 'never', problem };
	return !visit.next && visit.last <= before(today, every) ? { turn: 3, why: 'long', problem } : null;
}

/** The first is who needs us most. */
export const inOrder = (farmers: Farmer[], today: string, every: number) =>
	farmers
		.map((farmer) => ({ farmer, next: nextFor(farmer, today, every) }))
		.filter((one): one is { farmer: Farmer; next: Next } => one.next !== null)
		.sort(
			(a, b) =>
				a.next.turn - b.next.turn ||
				(a.farmer.visit?.last ?? '').localeCompare(b.farmer.visit?.last ?? '') ||
				a.farmer.name.localeCompare(b.farmer.name),
		);

/** Puts a visit on top of what we know. An old one never hides a newer one. */
export function applyVisit(
	known: Visited | null | undefined,
	work: Extract<RoundWork, { kind: 'visit.add' }>,
	by: string,
	at: string,
): Visited {
	const last = at.slice(0, 10);
	return known && known.last > last
		? known
		: {
				last,
				state: work.data.state,
				next: work.data.next && work.data.next > last ? work.data.next : null,
				by,
			};
}
