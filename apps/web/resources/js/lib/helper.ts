/*
| The helper finds an answer in the sentences that an expert checked. It never writes one.
| The same rules stand in modules/ai-helper/src/Finder.php, and both are tested with content/cases.json.
| The field app uses this file without network, so it needs no screen and no server.
*/

type Words = Record<string, string>;

/** One checked sentence, and where it comes from. */
export interface Passage {
	id: string;
	/** Lesson, advice, crop or an answer that an expert opened. */
	kind: 'lesson' | 'advice' | 'crop' | 'answer';
	/** The sentences of one source belong together. */
	source: string;
	title: Words;
	text: Words;
	picture: string;
	by: string | null;
	/** More words that lead here, like a question that was asked before. */
	more?: Words;
}
/** Which words mean the same, and which questions no machine may answer. */
export interface Book {
	same: string[][];
	/** Animals and plants: a lesson about one of them answers only who names it. */
	about: string[];
	small: string;
	how: string[];
	mine: string[];
	own: Record<string, string[]>;
	danger: string[];
	person: string[];
}
export type Topic = 'money' | 'slips' | 'plants' | 'farm' | 'officer';
export interface Found {
	/** Somebody is in danger, only a person may answer, it is about me, a checked sentence fits, or nothing does. */
	kind: 'danger' | 'person' | 'own' | 'lesson' | 'unknown';
	topic: Topic | null;
	passages: string[];
}
/** What a screen shows, from the server or from the phone itself. */
export interface Asked {
	id: string;
	words: string;
	at: string;
	kind: Found['kind'] | 'number' | 'again';
	/** "asked": a person must answer. "nothing": we could do nothing with it. */
	state: 'thinking' | 'done' | 'asked' | 'replied' | 'nothing';
	sentences: Sentence[];
	/** The own facts of a farmer: a text with its blanks. */
	lines: { picture: string; key: string; blanks: Record<string, string> }[];
	href: string | null;
	topic: string | null;
	number: Told | null;
	reply: { text: string; by: string; at: string } | null;
	helped: boolean | null;
}
export interface Sentence {
	id: string;
	text: string;
	picture: string;
	from: string;
	by: string | null;
	kind: Passage['kind'];
	href: string | null;
	sound: string | null;
}
/** A number for the office. */
export interface Told {
	key: string;
	name: string;
	picture: string;
	value: string | null;
	text: string;
	href: string | null;
	tone: 'good' | 'watch' | 'bad' | 'none';
	area: string | null;
	which: { name: string; words: string }[];
}
/** What a person must answer. */
export interface ToAnswer {
	id: string;
	words: string;
	kind: Asked['kind'];
	at: string;
	farmer: string | null;
	name: string;
	phone: string | null;
	face: number | null;
	language: string;
	ward: string;
	expert: boolean;
	unhappy: boolean;
	sentences: Sentence[];
}

export const ENOUGH = 0.6;
const MOST = 3;

export const plain = (text: string) =>
	text
		.toLowerCase()
		.replace(/[’‘]/g, "'")
		.normalize('NFD')
		.replace(/\p{M}/gu, '')
		.replace(/[^\p{L}\p{N}']+/gu, ' ')
		.trim();

/** "leaves", "washing" and "picked" without their ends. Simple on purpose: two programs must do the same. */
export function stem(word: string): string {
	if (word.length > 4 && word.endsWith('ies')) return `${word.slice(0, -3)}y`;
	if (word.length > 5 && word.endsWith('ing')) return word.slice(0, -3);
	if (word.length > 4 && /(s|x|z|ch|sh|o)es$/.test(word)) return word.slice(0, -2);
	if (word.length > 4 && word.endsWith('ed')) return word.slice(0, -2);
	if (word.length > 3 && word.endsWith('s') && !word.endsWith('ss')) return word.slice(0, -1);
	return word;
}

export const has = (plainText: string, phrases: string[]) =>
	phrases.some((one) => ` ${plainText} `.includes(` ${one} `));

/** Passages with their words counted once, for many questions. */
export class Finder {
	private readonly heads = new Map<string, string>();
	private readonly about: string[];
	private readonly small: Set<string>;
	private readonly rows: { one: Passage; text: Set<string>; title: Set<string> }[];
	private readonly often = new Map<string, number>();

	constructor(
		private readonly book: Book,
		passages: Passage[],
	) {
		for (const group of book.same)
			for (const word of group) this.heads.set(stem(word), stem(group[0] ?? word));
		this.about = book.about.map(stem);
		this.small = new Set(book.small.split(' '));
		this.rows = passages.map((one) => ({
			one,
			text: new Set(this.wordsOf(Object.values(one.text).join(' '))),
			title: new Set(this.wordsOf([...Object.values(one.title), ...Object.values(one.more ?? {})].join(' '))),
		}));
		for (const row of this.rows)
			for (const word of new Set([...row.text, ...row.title]))
				this.often.set(word, (this.often.get(word) ?? 0) + 1);
	}

	wordsOf(text: string): string[] {
		const all = plain(text)
			.split(' ')
			.filter((one) => one.length > 1 && !this.small.has(one))
			.map((one) => this.heads.get(stem(one)) ?? stem(one));
		return [...new Set(all)];
	}

	find(question: string): Found {
		const text = plain(question);
		const words = this.wordsOf(question);
		if (has(text, this.book.danger)) return { kind: 'danger', topic: null, passages: [] };
		const best = this.best(words);
		if (has(text, this.book.person)) return { kind: 'person', topic: null, passages: best };
		const how = has(text, this.book.how);
		if (!how) {
			const mine = has(text, this.book.mine);
			for (const [topic, names] of Object.entries(this.book.own))
				if (has(text, names) && (mine || (words.length <= 2 && best.length === 0)))
					return { kind: 'own', topic: topic as Topic, passages: [] };
		}
		return { kind: best.length ? 'lesson' : 'unknown', topic: null, passages: best };
	}

	/** The sentences that hold most of what was asked. A word that we never saw counts against all of them. */
	private best(words: string[]): string[] {
		if (words.length === 0) return [];
		const weight = (word: string) =>
			Math.log((this.rows.length + 1) / ((this.often.get(word) ?? 0) + 1)) + 0.5;
		const all = words.reduce((sum, one) => sum + weight(one), 0);
		const scored = this.rows
			.map((row, n) => {
				let score = 0;
				let inText = 0;
				let there = 0;
				for (const word of words) {
					if (row.text.has(word)) {
						score += weight(word) * (row.title.has(word) ? 1.1 : 1);
						inText++;
						there++;
					} else if (row.title.has(word)) {
						score += weight(word) * 0.75;
						there++;
					}
				}
				// A lesson about fish does not answer a question that names no fish.
				if (this.about.some((word) => row.title.has(word) && !words.includes(word))) score *= 0.5;
				// One word like "dry" says nothing, unless a lesson is about it. Of two words both must be there.
				const about =
					(words.length > 2 || there === words.length) &&
					(words.length > 1 || (words[0] !== undefined && row.title.has(words[0])));
				return { id: row.one.id, source: row.one.source, n, score: about ? score / all : 0, inText };
			})
			.filter((one) => one.score >= ENOUGH && (one.inText > 0 || one.score >= 0.74))
			.sort((one, other) => other.score - one.score || other.inText - one.inText || one.n - other.n);
		const first = scored[0];
		if (!first) return [];
		// From one source, and only what fits nearly as well.
		return scored
			.filter((one) => one.source === first.source && one.score >= first.score - 0.2)
			.slice(0, MOST)
			.sort((one, other) => one.n - other.n)
			.map((one) => one.id);
	}
}
