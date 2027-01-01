import type { Safe } from '@/core/pin';

/** Only for previews in a browser. See db.web.ts. */
export const safe: Safe = {
	get: async (key) => localStorage.getItem(`safe.${key}`),
	set: async (key, value) => localStorage.setItem(`safe.${key}`, value),
	remove: async (key) => localStorage.removeItem(`safe.${key}`),
};
