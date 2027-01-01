/** The texts and recordings of one group, as the server sends them. */
export interface Pack {
	language: string;
	texts: Record<string, string>;
	voices: Record<string, string>;
}

/** Gives the text of a key and fills in the blanks: t('farmer.hello', { name: 'Thandi' }). */
export function texts(pack: Pack) {
	return (key: string, blanks: Record<string, string | number> = {}) =>
		Object.entries(blanks).reduce(
			(text, [name, value]) => text.replaceAll(`{${name}}`, String(value)),
			pack.texts[key] ?? key,
		);
}
