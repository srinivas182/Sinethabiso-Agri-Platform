import type { Corner, Crop, Farm, FarmWork, Planting } from './types';

/*
| What grows, in plain arithmetic. The same rules as modules/crops/src/Growth.php and Plot.php, because a
| phone without network must also know when the spinach is ready.
*/

const noon = (day: string) => new Date(`${day}T12:00:00Z`);
const text = (date: Date) => date.toISOString().slice(0, 10);
export const addDays = (day: string, days: number) => {
	const date = noon(day);
	date.setUTCDate(date.getUTCDate() + days);
	return text(date);
};
export const daysBetween = (from: string, to: string) =>
	Math.round((noon(to).getTime() - noon(from).getTime()) / 86_400_000);

/** The harvest time that is now or comes next. */
export function harvestTime(
	crop: Crop,
	planted: string,
	today: string,
): { first: string; last: string } | null {
	if (crop.kind === 'crop') {
		if (crop.days === null) return null;
		const first = addDays(planted, crop.days);
		return { first, last: addDays(first, Math.max(1, crop.weeks ?? 1) * 7 - 1) };
	}
	const all = crop.harvestMonths;
	if (all.length === 0) return null;
	// The months may go over the new year: 11, 12, 1. The first is the one whose neighbour before is missing.
	const start = all.find((month) => !all.includes(month === 1 ? 12 : month - 1)) ?? 1;
	const year = Number(today.slice(0, 4));
	for (const one of [year - 1, year, year + 1]) {
		const first = text(new Date(Date.UTC(one, start - 1, 1, 12)));
		const last = text(new Date(Date.UTC(one, start - 1 + all.length, 0, 12)));
		if (last >= today) return { first, last };
	}
	return null;
}

/** What the whole harvest time gives. Null when nobody counted the plants. */
export function expected(
	crop: Crop,
	one: Pick<Planting, 'plants' | 'lost' | 'day'>,
	first: string,
): number | null {
	if (one.plants === null || crop.kgPerPlant === null) return null;
	let part = 1;
	if (crop.kind === 'tree') {
		const age =
			Number(first.slice(0, 4)) - Number(one.day.slice(0, 4)) - (first.slice(5) < one.day.slice(5) ? 1 : 0);
		const full = Math.max(3, crop.fullAfterYears ?? 0);
		part = age < 2 ? 0 : Math.min(1, (age - 1) / (full - 1));
	}
	return Math.round(one.plants * crop.kgPerPlant * (1 - one.lost / 100) * part * 10) / 10;
}

/** Where a planting is: how far it grew, and if it can be picked. */
export function stage(crop: Crop | undefined, one: Planting, today: string) {
	const time = crop ? harvestTime(crop, one.day, today) : null;
	if (!crop || !time) return { part: 0.5, left: null, now: false, over: false, kg: null };
	const left = daysBetween(today, time.first);
	const whole = Math.max(1, daysBetween(one.day, time.first));
	return {
		part: left <= 0 ? 1 : Math.max(0.04, 1 - left / Math.min(365, whole)),
		left: Math.max(left, 0),
		now: left <= 0 && time.last >= today,
		over: time.last < today,
		kg: expected(crop, one, time.first),
	};
}
export const mustWait = (one: Planting, today: string) => one.safe !== null && one.safe > today;

const metre = 111_320;
/** Metres between two corners. */
export const apart = ([a, b]: Corner, [c, d]: Corner) =>
	Math.hypot((c - a) * metre, (d - b) * metre * Math.cos((a * Math.PI) / 180));
/** How big the land inside the corners is, in square metres. */
export function landSize(corners: Corner[]): number {
	const [first] = corners;
	if (!first || corners.length < 3) return 0;
	const flat = corners.map(
		([north, east]) =>
			[(east - first[1]) * metre * Math.cos((first[0] * Math.PI) / 180), (north - first[0]) * metre] as const,
	);
	const twice = flat.reduce((sum, [x, y], n) => {
		const [nextX, nextY] = flat[(n + 1) % flat.length] ?? [0, 0];
		return sum + x * nextY - nextX * y;
	}, 0);
	return Math.round(Math.abs(twice) / 2);
}

export const isFarm = (kind: string): kind is FarmWork['kind'] => /^(plot|planting|crop)\./.test(kind);

/** Puts one piece of work on top of what grows. */
export function applyFarm(
	farm: Farm | null | undefined,
	work: FarmWork,
	by: string,
	mayKeepPlace: boolean,
): Farm {
	const now: Farm = farm ?? { plots: [], plantings: [] };
	if (work.kind === 'plot.add') {
		const { id, name, m2, shape } = work.data;
		const plot = { id, name, m2: shape ? landSize(shape) : m2, walked: shape !== null && mayKeepPlace };
		return { ...now, plots: [...now.plots.filter((one) => one.id !== id), plot] };
	}
	if (work.kind === 'planting.add') {
		const { id, crop, plot, day, plants, variety } = work.data;
		const planting: Planting = {
			...{ id, crop, plot, day, plants, variety },
			...{ lost: 0, kg: 0, safe: null, diary: [], problems: [] },
		};
		return { ...now, plantings: [...now.plantings.filter((one) => one.id !== id), planting] };
	}
	if (work.kind === 'planting.end')
		return { ...now, plantings: now.plantings.filter((one) => one.id !== work.data.planting) };
	return {
		...now,
		plantings: now.plantings.map((one) => {
			if (one.id !== work.data.planting) return one;
			if (work.kind === 'crop.problem') {
				const { id, kind, note } = work.data;
				const problem = { id, kind, note, photo: false, answer: null, by: null, open: true };
				return { ...one, problems: [problem, ...one.problems.filter((row) => row.id !== id)] };
			}
			const harvest = work.kind === 'crop.harvest';
			const { day } = work.data;
			const row = {
				...{ kind: harvest ? 'harvest' : work.data.kind, day, by },
				kg: harvest ? work.data.kg : null,
				spray: harvest ? null : work.data.spray,
				early: harvest && one.safe !== null && day < one.safe,
			};
			const until = !harvest && work.data.kind === 'spray' ? addDays(day, work.data.wait ?? 0) : null;
			return {
				...one,
				kg: harvest ? Math.round((one.kg + work.data.kg) * 10) / 10 : one.kg,
				// A short wait never ends a longer one.
				safe: until && (one.safe === null || until > one.safe) ? until : one.safe,
				diary: [row, ...one.diary].slice(0, 6),
			};
		}),
	};
}
