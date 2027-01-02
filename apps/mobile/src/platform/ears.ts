import { ExpoSpeechRecognitionModule as Speech } from 'expo-speech-recognition';

/*
| The phone turns speech into words. We get the words and never the sound, and nothing is recorded.
| Some phones can do it without network, when the language was downloaded in the settings of the phone.
*/

export type Ears = 'quiet' | 'listening' | 'not-heard' | 'no-ears' | 'not-allowed';

export function canListen(): boolean {
	try {
		return Speech.isRecognitionAvailable();
	} catch {
		return false;
	}
}

/** Gives a function that stops. `tell` hears the words while somebody speaks, and `done` how it ended. */
export async function listen(
	language: string,
	tell: (words: string) => void,
	done: (words: string, how: Ears) => void,
): Promise<() => void> {
	const nothing = () => {};
	try {
		const allowed = await Speech.requestPermissionsAsync();
		if (!allowed.granted) {
			done('', 'not-allowed');
			return nothing;
		}
		let words = '';
		let how: Ears = 'not-heard';
		const ears = [
			Speech.addListener('result', ({ results }) => {
				words = results[0]?.transcript ?? words;
				tell(words);
			}),
			Speech.addListener('error', ({ error }) => {
				if (error === 'language-not-supported' || error === 'service-not-allowed') how = 'no-ears';
				if (error === 'not-allowed' || error === 'audio-capture') how = 'not-allowed';
			}),
			Speech.addListener('end', () => {
				for (const one of ears) one.remove();
				done(words, words ? 'quiet' : how);
			}),
		];
		Speech.start({ lang: `${language}-ZA`, interimResults: true, continuous: false });
		return () => Speech.stop();
	} catch {
		done('', 'no-ears');
		return nothing;
	}
}
