import { createAudioPlayer } from 'expo-audio';
import { Directory, File, Paths } from 'expo-file-system';
import type { LessonFile } from '@/core/types';

/*
| Videos and voices of lessons, kept on the phone. They hold nothing about people, so they lie outside
| the locked database. The name is the id, and a new recording always gets a new id.
*/
const folder = () => {
	const here = new Directory(Paths.document, 'lessons');
	if (!here.exists) here.create();
	return here;
};
const place = (file: LessonFile) =>
	new File(
		folder(),
		`${file.id}.${file.type.split('/')[1] === 'webm' ? 'webm' : file.kind === 'sound' ? 'm4a' : 'mp4'}`,
	);

export const films = {
	has: async (file: LessonFile) => place(file).exists,
	/** Under another name until it is whole: half a video never looks like a whole one. */
	async keep(file: LessonFile, address: string) {
		const whole = place(file);
		if (whole.exists) return;
		const half = new File(folder(), `${file.id}.half`);
		if (half.exists) half.delete();
		await File.downloadFileAsync(address + file.url, half);
		half.move(whole);
	},
	async source(file: LessonFile, address: string) {
		const here = place(file);
		return here.exists ? here.uri : address + file.url;
	},
	/** Files of lessons that are gone or were recorded again. */
	async tidy(files: LessonFile[]) {
		const names = new Set(files.map((file) => place(file).name));
		for (const one of folder().list()) if (!names.has(one.name)) one.delete();
	},
};

let playing: ReturnType<typeof createAudioPlayer> | null = null;
export function stopSound() {
	playing?.remove();
	playing = null;
}
export function playSound(uri: string, done: () => void) {
	stopSound();
	const player = createAudioPlayer(uri);
	playing = player;
	player.addListener('playbackStatusUpdate', (now) => {
		if (!now.didJustFinish) return;
		done();
		if (playing === player) stopSound();
	});
	player.play();
}
