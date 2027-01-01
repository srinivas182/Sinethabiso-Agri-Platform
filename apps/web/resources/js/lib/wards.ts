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
