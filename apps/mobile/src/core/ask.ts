import type { Asked, Book, Passage, ToAnswer } from '@helper';
import type { Advice, Lesson } from './types';

/* Questions: the phone answers with its own lessons, and a person answers the rest. */

export interface HelperNews {
	book: Book;
	/** Crops and good answers. Lessons and advice are on the phone already. */
	passages: Passage[];
}
export interface Questions {
	/** Of farmers, for me to answer. */
	open: ToAnswer[];
	mine: Asked[];
}
export type AskWork =
	| { kind: 'ask.send'; data: { id: string; words: string; voice: boolean } }
	| { kind: 'ask.reply'; data: { id: string; text: string } }
	| { kind: 'ask.pass'; data: { id: string } }
	| { kind: 'ask.helped'; data: { id: string; yes: boolean } };

/** Every checked sentence on this phone. "Plant your maize now" is wrong in July, so advice is only of this month. */
export function passagesOf(lessons: Lesson[], advice: Advice[], more: Passage[], month: number): Passage[] {
	return [
		...lessons.flatMap((lesson) =>
			lesson.steps.map((step) => ({
				id: `${lesson.id}:${step.id}`,
				kind: 'lesson' as const,
				source: lesson.id,
				title: lesson.title,
				text: step.text,
				picture: step.picture,
				by: lesson.checkedBy ?? null,
			})),
		),
		...advice
			.filter((one) => one.months.length === 0 || one.months.includes(month))
			.map((one) => ({
				id: `advice:${one.id}`,
				kind: 'advice' as const,
				source: one.id,
				title: { en: 'Advice of this month' },
				text: one.text,
				picture: one.picture,
				by: one.checkedBy ?? null,
			})),
		...more,
	];
}

/** What waits on this phone already counts. */
export function applyAsk(known: Questions, work: AskWork, at: string): Questions {
	const { id } = work.data;
	if (work.kind === 'ask.send') {
		if (known.mine.some((one) => one.id === id)) return known;
		const mine: Asked = {
			id,
			words: work.data.words,
			at,
			kind: 'unknown',
			state: 'thinking',
			sentences: [],
			lines: [],
			href: null,
			topic: null,
			number: null,
			reply: null,
			helped: null,
		};
		return { ...known, mine: [mine, ...known.mine] };
	}
	if (work.kind === 'ask.helped')
		return {
			...known,
			mine: known.mine.map((one) => (one.id === id ? { ...one, helped: work.data.yes } : one)),
		};
	return { ...known, open: known.open.filter((one) => one.id !== id) };
}
