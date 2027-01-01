import type { LessonFile } from '@/core/types';

/** The same as films.ts, for the preview in a browser. */
const open = () => caches.open('lessons');
export const films = {
	has: async (file: LessonFile) => (await (await open()).match(file.url)) !== undefined,
	keep: async (file: LessonFile, address: string) => {
		const answer = await fetch(address + file.url);
		if (!answer.ok) throw new Error('The file did not come');
		await (await open()).put(file.url, answer);
	},
	source: async (file: LessonFile, address: string) => {
		const kept = await (await open()).match(file.url);
		return kept ? URL.createObjectURL(await kept.blob()) : address + file.url;
	},
	tidy: async (files: LessonFile[]) => {
		const names = new Set(files.map((file) => file.url));
		const cache = await open();
		for (const one of await cache.keys()) if (!names.has(new URL(one.url).pathname)) await cache.delete(one);
	},
};

let playing: HTMLAudioElement | null = null;
export function stopSound() {
	playing?.pause();
	playing = null;
}
export function playSound(uri: string, done: () => void) {
	stopSound();
	playing = new Audio(uri);
	playing.onended = done;
	playing.onerror = done;
	playing.play().catch(done);
}
