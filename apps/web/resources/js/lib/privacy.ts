import type { PictureName } from '@/art/art';

export interface Ask {
	id: string;
	number: string;
	kind: 'see' | 'correct' | 'erase' | 'stop';
	words: string | null;
	state: 'open' | 'agreed' | 'done' | 'refused' | 'taken';
	at: string;
	due: string;
	left: number;
	eraseOn: string | null;
	answer: string | null;
	doneBy: string | null;
	doneAt: string | null;
	channel: string;
	askedBy: string;
	card: string;
}
export interface Paper {
	parts: { key: string; name: string; picture: PictureName; lines: string[]; more: boolean }[];
	day: string;
	officer: Officer;
}
export interface Officer {
	name: string | null;
	contact: string | null;
	registered: string | null;
}
export const askKinds: Record<Ask['kind'], { name: string; picture: PictureName; look: string }> = {
	see: { name: 'Wants to see everything', picture: 'lens', look: 'bg-water-soft' },
	correct: { name: 'Says that something is wrong', picture: 'unsure', look: 'bg-maize-soft' },
	stop: { name: 'Wants us to stop something', picture: 'sad', look: 'bg-beetroot-soft' },
	erase: { name: 'Wants to be forgotten', picture: 'forget', look: 'bg-tomato-soft' },
};
export const askStates: Record<Ask['state'], ['good' | 'wait' | 'bad' | 'none', string]> = {
	open: ['wait', 'Waits for an answer'],
	agreed: ['wait', 'Agreed, still there'],
	done: ['good', 'Done'],
	refused: ['bad', 'We said no'],
	taken: ['none', 'Taken back'],
};
export const longDay = (day: string, language = 'en') =>
	new Date(`${day.slice(0, 10)}T12:00:00Z`).toLocaleDateString(language === 'en' ? 'en-ZA' : language, {
		day: 'numeric',
		month: 'long',
		year: 'numeric',
		timeZone: 'UTC',
	});
/** "3 days left", "today", "2 days late" */
export const left = (days: number) =>
	days > 1
		? `${days} days left`
		: days === 1
			? '1 day left'
			: days === 0
				? 'Last day'
				: days === -1
					? '1 day late'
					: `${-days} days late`;
