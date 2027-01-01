import { describe, expect, it } from 'vitest';
import { contrast, darkEnough, textOn } from './colour';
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
