import type { PictureName } from '@/art/art';

export type VisitState = 'good' | 'watch' | 'help';
export interface Visit {
	id: string;
	day: string;
	state: VisitState;
	about: string[];
	note: string | null;
	next: string | null;
	card: boolean;
	by: string;
}
export const states: Record<VisitState, { name: string; picture: PictureName; look: string }> = {
	good: { name: 'Good', picture: 'glad', look: 'bg-spinach-soft' },
	watch: { name: 'Look again soon', picture: 'unsure', look: 'bg-maize-soft' },
	help: { name: 'Needs help', picture: 'sad', look: 'bg-tomato-soft' },
};
export const abouts: Record<string, { name: string; picture: PictureName }> = {
	crops: { name: 'Crops', picture: 'spinach' },
	animals: { name: 'Animals', picture: 'hen' },
	water: { name: 'Water', picture: 'can' },
	advice: { name: 'Advice', picture: 'star' },
	papers: { name: 'Papers', picture: 'slip' },
	other: { name: 'Something else', picture: 'call' },
};

export interface Job {
	id: string;
	kind: string;
	words: string | null;
	for: string;
	due: string;
	by: string;
	done: string | null;
	answer: string | null;
	late: boolean;
	farmer: { id: string; name: string; phone: string | null } | null;
}
export const jobKinds: Record<string, { name: string; picture: PictureName; farmer: boolean }> = {
	visit: { name: 'Visit', picture: 'boots', farmer: true },
	call: { name: 'Call', picture: 'call', farmer: true },
	bring: { name: 'Bring', picture: 'truck', farmer: true },
	repair: { name: 'Repair', picture: 'spanner', farmer: false },
	question: { name: 'Question', picture: 'mic', farmer: false },
	other: { name: 'Something else', picture: 'star', farmer: false },
};
/** "Visit Gogo Maseko", or what somebody wrote. */
export const jobTitle = (one: Pick<Job, 'kind' | 'words' | 'farmer'>) =>
	one.farmer
		? `${{ call: 'Call', bring: 'Bring to' }[one.kind] ?? 'Visit'} ${one.farmer.name}`
		: (one.words ?? jobKinds[one.kind]?.name ?? 'Job');

/** "since 12 days", "yesterday": nobody counts on fingers. */
export function ago(day: string, today = new Date()) {
	const days = Math.round(
		(Date.UTC(today.getFullYear(), today.getMonth(), today.getDate()) - Date.parse(`${day}T00:00Z`)) /
			86_400_000,
	);
	if (days === 0) return 'today';
	if (days === 1) return 'yesterday';
	if (days === -1) return 'tomorrow';
	return days > 0 ? `${days} days ago` : `in ${-days} days`;
}

export interface ToVisit {
	id: string;
	name: string;
	face: number;
	photo: string | null;
	phone: string | null;
	farms: string[];
	why: 'help' | 'promised' | 'never' | 'long';
	text: string | null;
	/** Somebody has this visit as a job already. */
	goes: string | null;
	last: string | null;
	next: string | null;
}
export const whyVisit = (one: ToVisit) =>
	({
		help: one.text ?? 'Needed help at the last visit',
		promised: `We promised to come ${one.next ? ago(one.next) : ''}`.trim(),
		never: 'Nobody was there yet',
		long: `Last visit ${one.last ? ago(one.last) : ''}`.trim(),
	})[one.why];

export type WardState = 'good' | 'watch' | 'bad' | 'none';
export const wardStates: Record<WardState, { name: string; field: string; soft: string }> = {
	bad: { name: 'Needs help', field: 'bg-tomato text-white', soft: 'bg-tomato-soft text-tomato-dark' },
	watch: { name: 'Watch', field: 'bg-maize text-soil', soft: 'bg-maize-soft text-maize-dark' },
	good: { name: 'Good', field: 'bg-spinach text-white', soft: 'bg-spinach-soft text-spinach-dark' },
	none: { name: 'Too small to compare', field: 'bg-mist text-soil', soft: 'bg-mist text-soil-soft' },
};
export interface Measure {
	key: string;
	name: string;
	goal: number;
	picture: PictureName;
	tip: string;
}

export interface Small {
	id: string;
	name: string;
}
/** An area below this one, added up from its wards. */
export interface Child {
	id: string;
	name: string;
	level: 'province' | 'region' | 'ward';
	state: WardState;
	score: number;
	change: number | null;
	farmers: number;
	officers: number;
	wards: number;
	badWards: number;
	alarms: number;
	measures: Record<string, [number | null, WardState]>;
	why: string[];
	manager: { name: string; phone: string | null } | null;
}
export interface PlanLine {
	id: string;
	product: string;
	name: string;
	picture: PictureName;
	unit: 'kg' | 'eggs';
	from: string;
	to: string;
	amount: number;
	came: number;
	comes: number;
	part: number;
	state: WardState;
	blind: boolean;
}
export interface Point {
	key: string;
	picture: PictureName;
	tone: 'bad' | 'wait';
	title: string;
	text: string;
	href: string;
}
export interface LevelPage {
	area: Small & { level: 'nation' | 'province' | 'region' };
	line: Small[];
	lead: string;
	state: WardState;
	numbers: Record<string, number>;
	wards: Partial<Record<WardState, number>>;
	children: Child[];
	plans: PlanLine[];
	ahead: {
		weeks: string[];
		products: {
			key: string;
			name: string;
			picture: PictureName;
			unit: 'kg' | 'eggs';
			weeks: number[];
			sum: number;
		}[];
	};
	measures: Measure[];
	values: { key: string; value: number | null; state: WardState; before: number | null }[];
	why: string[];
	points: Point[];
	counted: string | null;
	can: { jobs: boolean; goals: boolean };
}

/** 12 400 kg is "12,4 t": a large number must be read in one look. */
export const much = (amount: number, unit: 'kg' | 'eggs') =>
	unit === 'eggs'
		? `${Math.round(amount).toLocaleString('en-ZA')} eggs`
		: amount >= 10_000
			? `${(amount / 1000).toLocaleString('en-ZA', { maximumFractionDigits: amount < 1_000_000 ? 1 : 0 })} t`
			: `${Math.round(amount).toLocaleString('en-ZA')} kg`;
export const monthName = (day: string) =>
	new Intl.DateTimeFormat('en-ZA', { month: 'long', year: 'numeric' }).format(new Date(`${day}T12:00`));
export const below = { nation: 'provinces', province: 'regions', region: 'wards' } as const;
export const shortMonth = (day: string) =>
	new Intl.DateTimeFormat('en-ZA', { month: 'short', year: 'numeric' }).format(new Date(`${day}T12:00`));
