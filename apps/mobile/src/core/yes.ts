import type { PictureName } from '@art';

/* What waits for the yes of a manager. The answer is written down at once and travels when there is network. */

export type YesKind = 'cost' | 'weight' | 'way' | 'message';
export interface YesCard {
	kind: YesKind;
	id: string;
	picture: PictureName;
	title: string;
	text: string;
	cents: number | null;
	at: string;
	warn: string | null;
	good: string | null;
	photo: boolean;
}
export type YesWork = {
	kind: 'yes.say';
	data: { kind: YesKind; id: string; yes: boolean; why: string | null; title: string };
};

/** What somebody answered on this phone does not wait any more. */
export const stillWaits = (known: YesCard[], said: YesWork[]): YesCard[] => {
	const done = new Set(said.map((one) => `${one.data.kind}:${one.data.id}`));
	return known.filter((one) => !done.has(`${one.kind}:${one.id}`));
};
