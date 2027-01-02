import { readFileSync } from 'node:fs';
import { describe, expect, it } from 'vitest';
import { contrast, darkEnough, textOn } from './colour';
import { Finder, type Passage } from './helper';
import { texts } from './texts';

describe('colours of a customer', () => {
	it('makes any light colour dark enough for white words', () => {
		for (const colour of ['#FFC01F', '#FFFFFF', '#00FF00', '#F7A8C0']) {
			expect(contrast(darkEnough(colour, 4.5), '#FFFFFF')).toBeGreaterThanOrEqual(4.5);
		}
	});
	it('leaves a good colour as it is', () => {
		expect(darkEnough('#12804A', 4.5)).toBe('#12804A');
		expect(textOn('#FFC01F')).toBe('#14281E');
		expect(textOn('#12804A')).toBe('#FFFFFF');
	});
});

describe('texts', () => {
	const t = texts({ language: 'zu', texts: { hello: 'Sawubona, {name}' }, voices: {} });
	it('fills in the blanks, and shows the key when a text is missing', () => {
		expect(t('hello', { name: 'Thandi' })).toBe('Sawubona, Thandi');
		expect(t('nothing')).toBe('nothing');
	});
});

describe('the helper', () => {
	const read = (path: string) => JSON.parse(readFileSync(path, 'utf8'));
	const start = read('modules/training/content/start.json');
	const passages: Passage[] = [
		...start.lessons.flatMap(
			(lesson: { key: string; title: string; steps: { id: string; text: string }[] }) =>
				lesson.steps.map((step) => ({
					id: `${lesson.key}:${step.id}`,
					kind: 'lesson',
					source: lesson.key,
					title: { en: lesson.title },
					text: { en: step.text },
					picture: 'star',
					by: null,
				})),
		),
		...start.advice.map((one: { text: string }, n: number) => ({
			id: `a${n}`,
			kind: 'advice',
			source: `a${n}`,
			title: { en: 'Advice of this month' },
			text: { en: one.text },
			picture: 'star',
			by: null,
		})),
	];
	const finder = new Finder(read('modules/ai-helper/content/book.json'), passages);
	it.each(read('modules/ai-helper/content/cases.json').cases as [string, string, string | null, string[]][])(
		'finds the same as the server: %s',
		(words, kind, topic, found) => {
			expect(finder.find(words)).toEqual({ kind, topic, passages: found });
		},
	);
});
