/* What a farmer may ask about the own data. The office answers, and the phone only carries it. */

export type Right = 'see' | 'correct' | 'stop' | 'erase';
export interface RightWork {
	kind: 'privacy.ask';
	data: { id: string; farmer: string; kind: Right; words: string | null };
}

/** The office must know what is wrong, or what must stop. */
export const rightProblem = (kind: Right, words: string): string | null =>
	words.trim() !== '' || kind === 'see' || kind === 'erase'
		? null
		: kind === 'correct'
			? 'Write what is wrong.'
			: 'Write what we must stop.';
