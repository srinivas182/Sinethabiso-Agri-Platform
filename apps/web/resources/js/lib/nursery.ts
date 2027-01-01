import type { PictureName } from '../art/art';

export interface Step {
	key: string;
	name: string;
	picture: PictureName;
	day: number;
}
export interface Numbers {
	cells: number;
	sprout_days: number;
	sprout_percent: number;
	ready_days: number;
	harden_days: number;
	hold_days: number;
	feed_every: number | null;
	steps: Step[];
}
export type State = 'planned' | 'growing' | 'ready' | 'stopped' | 'ended';
export interface Batch {
	id: string;
	code: string;
	nursery: string;
	crop: string;
	name: string;
	picture: PictureName;
	variety: string | null;
	lot: string | null;
	place: string | null;
	placeName?: string | null;
	nurseryName?: string;
	state: State;
	way: Numbers;
	sow: string;
	sown: string | null;
	ready: string;
	old: string;
	trays: number;
	seeds: number;
	alive: number;
	counted: string | null;
	fed: string | null;
	safe: string | null;
	done: string[];
	look: string | null;
	releasedBy: string | null;
}
export interface Place {
	id: string;
	nursery: string;
	name: string;
	kind: 'warm' | 'tunnel' | 'shade' | 'open';
	trays: number | null;
	watered: string | null;
}
export interface Lot {
	id: string;
	nursery: string;
	crop: string;
	name: string;
	picture: PictureName;
	variety: string | null;
	supplier: string | null;
	number: string;
	seeds: number;
	left: number;
	percent: number | null;
	best: string | null;
	old: boolean;
	came: string;
	batches?: number;
}
export type About = 'sow' | 'water' | 'feed' | 'spray' | 'count' | 'move' | 'step' | 'lose';
export interface Job {
	kind: 'sow' | 'water' | 'feed' | 'count' | 'harden' | 'step';
	place: string | null;
	batch: string | null;
	step: string | null;
	late: number;
}
export interface Spray {
	name: string;
	wait: number;
}

export const number = (n: number) => n.toLocaleString('en-US').replace(/,/g, ' ');
export const kinds: Record<Place['kind'], { name: string; picture: PictureName }> = {
	warm: { name: 'Warm room', picture: 'seed' },
	tunnel: { name: 'Tunnel', picture: 'house' },
	shade: { name: 'Under shade cloth', picture: 'shade' },
	open: { name: 'Open field', picture: 'sun' },
};
export const losses: Record<string, { name: string; picture: PictureName }> = {
	dry: { name: 'Dry', picture: 'dry' },
	insects: { name: 'Insects', picture: 'worm' },
	sick: { name: 'Sick', picture: 'spots' },
	cold: { name: 'Cold', picture: 'rain' },
	broken: { name: 'Broken', picture: 'cracked' },
	other: { name: 'Other', picture: 'call' },
};
export const points: Record<string, { name: string; ask: string; picture: PictureName }> = {
	roots: { name: 'Roots', ask: 'White roots hold the soil together', picture: 'carrot' },
	leaves: { name: 'Leaves', ask: 'Green, without spots', picture: 'spinach' },
	pests: { name: 'No insects', ask: 'Look under the leaves too', picture: 'worm' },
	size: { name: 'Size', ask: 'All about the same', picture: 'tray' },
	outside: { name: 'Strong', ask: 'Stood outside long enough', picture: 'sun' },
};
export const states: Record<State, { name: string; kind: 'good' | 'wait' | 'bad' | 'none' }> = {
	planned: { name: 'In the plan', kind: 'none' },
	growing: { name: 'Growing', kind: 'wait' },
	ready: { name: 'May leave', kind: 'good' },
	stopped: { name: 'Stopped', kind: 'bad' },
	ended: { name: 'Finished', kind: 'none' },
};
export const trays = (n: number, cells = 2) =>
	cells === 1 ? `${number(n)} ${n === 1 ? 'bag' : 'bags'}` : `${number(n)} ${n === 1 ? 'tray' : 'trays'}`;
export const plants = (n: number) => `${number(n)} ${n === 1 ? 'plant' : 'plants'}`;

const at = (day: string) => new Date(`${day}T12:00:00Z`).getTime();
export const between = (from: string, to: string) => Math.round((at(to) - at(from)) / 86_400_000);
export const shortDay = (day: string, year = false) =>
	new Date(`${day}T12:00:00Z`).toLocaleDateString('en-ZA', {
		day: 'numeric',
		month: 'short',
		...(year ? { year: 'numeric' } : {}),
		timeZone: 'UTC',
	});
/** From 0 on the day of sowing to 1 when it is ready. */
export const grown = (one: Batch, today: string) =>
	one.sown === null
		? 0
		: Math.min(1, Math.max(0, between(one.sown, today) / Math.max(1, between(one.sown, one.ready))));
/** Of the cells in a tray, the part with a plant. */
export const full = (one: Batch) => (one.counted === null ? 1 : one.alive / one.seeds);
export const inDays = (day: string, today: string) => {
	const n = between(today, day);
	return n === 0
		? 'today'
		: n === 1
			? 'tomorrow'
			: n > 0
				? n > 60
					? `in ${Math.round(n / 30)} months`
					: `in ${n} days`
				: n === -1
					? 'yesterday'
					: `${-n} days ago`;
};

const words: Record<Job['kind'], { picture: PictureName; go: string }> = {
	water: { picture: 'can', go: 'Done' },
	sow: { picture: 'seed', go: 'Sow' },
	count: { picture: 'tray', go: 'Count' },
	harden: { picture: 'sun', go: 'Move' },
	feed: { picture: 'feed', go: 'Done' },
	step: { picture: 'scissors', go: 'Done' },
};
/** What a job says, in the words of the person who does it. */
export function say(
	job: Job,
	batch: Batch | undefined,
	place: Place | undefined,
): { picture: PictureName; title: string; text: string; go: string } {
	const what = batch ? batch.name.toLowerCase() : '';
	const where = [place?.name, batch?.code].filter(Boolean).join(', ');
	const step = batch?.way.steps.find((one) => one.key === job.step);
	const title = {
		water: `Water ${place?.name ?? ''}`,
		sow: batch ? `Sow ${trays(batch.trays, batch.way.cells)} of ${what}` : 'Sow',
		count: `Count the ${what}`,
		harden: `Bring the ${what} outside`,
		feed: `Feed the ${what}`,
		step: step ? `${batch?.name}: ${step.name.charAt(0).toLowerCase()}${step.name.slice(1)}` : what,
	}[job.kind];
	const text = {
		water: place?.watered ? `Last water: ${shortDay(place.watered)}` : 'No water written down yet',
		sow: batch?.code ?? '',
		count: `How many came up? ${where}`,
		harden: `They get strong before they leave. ${where}`,
		feed: where,
		step: where,
	}[job.kind];
	return {
		...words[job.kind],
		picture: step?.picture ?? words[job.kind].picture,
		title,
		text,
		go: job.step === 'look' ? 'Count' : words[job.kind].go,
	};
}
