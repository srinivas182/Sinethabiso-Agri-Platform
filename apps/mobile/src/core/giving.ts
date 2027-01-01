import type { PictureName } from '@art';
import type { Plants, Thing, Wish } from '@giving';

/* The day of a driver, and the plants of a farmer. Everything works without network. */

export interface Parcel {
	id: string;
	farmer: string | null;
	name: string;
	number: string | null;
	phone: string | null;
	face: number;
	/** The code of a batch, or what it is. One line in the car. */
	load: string;
	what: string;
	picture: PictureName;
	unit: string;
	cells: number | null;
	amount: number;
	/** Null until it is handed over. */
	got: number | null;
	stopped: boolean;
}
export interface TripStop {
	id: string;
	place: string;
	time: string | null;
	ward: string;
	done: boolean;
	people: Parcel[];
}
export interface Trip {
	id: string;
	day: string;
	car: string | null;
	state: 'planned' | 'driving' | 'done';
	from: string;
	loaded: Record<string, number>;
	stops: TripStop[];
}
export type Proof = 'card' | 'sign' | 'other';
export type TripWork =
	| { kind: 'trip.load'; data: { trip: string; thing: string; amount: number } }
	| {
			kind: 'trip.give';
			data: {
				trip: string;
				allotment: string;
				got: number;
				broken: number;
				proof: Proof;
				name: string | null;
				sign: string | null;
			};
	  }
	| { kind: 'trip.stop'; data: { trip: string; stop: string } };
export type PlantWork =
	| { kind: 'wish.add'; data: { farmer: string; id: string; thing: string; week: string; asked: number } }
	| { kind: 'wish.gone'; data: { farmer: string; wish: string } }
	| {
			kind: 'plants.planted';
			data: { farmer: string; allotment: string; day: string; planting: string };
	  }
	| {
			kind: 'plants.died';
			data: { farmer: string; allotment: string; plants: number; why: string | null };
	  };
export interface FarmerPlants {
	wishes: Wish[];
	plants: Plants[];
}
export type { Plants, Thing, Wish };

export const isTrip = (kind: string) => kind.startsWith('trip.');
export const isPlants = (kind: string) => kind.startsWith('plants.') || kind.startsWith('wish.');

/** Puts one piece of work on top of the trips. A finished trip goes from the phone. */
export function applyTrip(trips: Trip[], work: TripWork): Trip[] {
	return trips
		.map((trip) => {
			if (trip.id !== work.data.trip) return trip;
			if (work.kind === 'trip.load')
				return {
					...trip,
					state: 'driving' as const,
					loaded: { ...trip.loaded, [work.data.thing]: work.data.amount },
				};
			if (work.kind === 'trip.give')
				return {
					...trip,
					stops: trip.stops.map((stop) => ({
						...stop,
						people: stop.people.map((one) =>
							one.id === work.data.allotment ? { ...one, got: work.data.got } : one,
						),
					})),
				};
			return {
				...trip,
				stops: trip.stops.map((stop) => (stop.id === work.data.stop ? { ...stop, done: true } : stop)),
			};
		})
		.filter((trip) => trip.stops.some((stop) => !stop.done));
}

/** What must be in the car: one line for each batch. */
export function loadsOf(trip: Trip) {
	const lines = new Map<string, Parcel>();
	for (const one of trip.stops.flatMap((stop) => stop.people)) {
		if (one.stopped) continue;
		const so = lines.get(one.load);
		lines.set(one.load, { ...one, amount: (so?.amount ?? 0) + one.amount });
	}
	return [...lines.values()].map((one) => ({ ...one, has: trip.loaded[one.load] ?? null }));
}

/** One person may get spinach and feed. She comes once. */
export function peopleOf(stop: TripStop) {
	const all = new Map<string, Parcel[]>();
	for (const one of stop.people) {
		const key = one.farmer ?? one.id;
		all.set(key, [...(all.get(key) ?? []), one]);
	}
	return [...all.entries()]
		.map(([key, parcels]) => ({
			key,
			name: parcels[0]?.name ?? '',
			number: parcels[0]?.number ?? null,
			phone: parcels[0]?.phone ?? null,
			face: parcels[0]?.face ?? 0,
			nursery: parcels[0]?.farmer === null,
			parcels,
			done: parcels.every((one) => one.got !== null || one.stopped),
		}))
		.sort((a, b) => Number(a.done) - Number(b.done) || a.name.localeCompare(b.name));
}

export function applyPlants(known: FarmerPlants | null | undefined, work: PlantWork): FarmerPlants {
	const now = known ?? { wishes: [], plants: [] };
	const change = (id: string, more: Partial<Plants>) => ({
		...now,
		plants: now.plants.map((one) => (one.id === id ? { ...one, ...more } : one)),
	});
	switch (work.kind) {
		case 'wish.add': {
			const { id, thing, week, asked } = work.data;
			// The same thing in the same week is one wish with a new number, like on the server.
			const others = now.wishes.filter((one) => one.thing !== thing || one.week !== week);
			return {
				...now,
				wishes: [...others, { id, thing, week, asked }].sort((a, b) => a.week.localeCompare(b.week)),
			};
		}
		case 'wish.gone':
			return { ...now, wishes: now.wishes.filter((one) => one.id !== work.data.wish) };
		case 'plants.planted':
			return change(work.data.allotment, { planted: work.data.day });
		case 'plants.died':
			return change(work.data.allotment, { died: work.data.plants });
	}
}

/** The line of a finger on glass as a short text. Points that are close to each other are left out. */
export function signLine(strokes: [number, number][][]): string {
	return strokes
		.map((stroke) => {
			const points: [number, number][] = [];
			for (const [x, y] of stroke) {
				const last = points.at(-1);
				const now: [number, number] = [Math.max(0, Math.round(x)), Math.max(0, Math.round(y))];
				if (!last || Math.hypot(now[0] - last[0], now[1] - last[1]) >= 4) points.push(now);
			}
			return points.length < 2 ? '' : `M${points.map(([x, y]) => `${x} ${y}`).join('L')}`;
		})
		.join('')
		.slice(0, 6000)
		.replace(/[ML][^ML]*$/, (end) => (/^[ML]\d+ \d+$/.test(end) ? end : ''));
}
