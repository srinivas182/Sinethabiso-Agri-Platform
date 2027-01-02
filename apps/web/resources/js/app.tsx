import { createInertiaApp } from '@inertiajs/react';
import type { ComponentType } from 'react';
import { createRoot } from 'react-dom/client';

const pages = import.meta.glob<{ default: ComponentType }>(['./pages/**/*.tsx', '!**/*.test.tsx']);

void createInertiaApp({
	// Only styles with the word of this page are used by the browser. The loading bar brings one.
	nonce: document.querySelector<HTMLStyleElement>('style[nonce]')?.nonce,
	title: (title) => (title ? `${title} | Tshala` : 'Tshala'),
	resolve: async (name) => {
		const page = pages[`./pages/${name}.tsx`];
		if (!page) throw new Error(`There is no page "${name}"`);
		return (await page()).default;
	},
	setup({ el, App, props }) {
		if (el) createRoot(el).render(<App {...props} />);
	},
	progress: { color: '#FFC01F' },
});
