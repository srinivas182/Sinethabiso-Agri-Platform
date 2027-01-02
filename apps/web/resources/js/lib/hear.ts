import { useCallback, useEffect, useRef, useState } from 'react';

/*
| Speech becomes words in the browser or on the phone of the person. We get the words and never the sound.
| The speech service of the browser can hear it, so a person says yes once before the microphone opens.
*/

interface Heard {
	results: ArrayLike<ArrayLike<{ transcript: string }> & { isFinal: boolean }>;
}
interface Listener {
	lang: string;
	interimResults: boolean;
	maxAlternatives: number;
	onresult: ((event: Heard) => void) | null;
	onerror: ((event: { error: string }) => void) | null;
	onend: (() => void) | null;
	start(): void;
	stop(): void;
	abort(): void;
}
type Maker = new () => Listener;

const maker = (): Maker | null => {
	if (typeof window === 'undefined') return null;
	const all = window as unknown as { SpeechRecognition?: Maker; webkitSpeechRecognition?: Maker };
	return all.SpeechRecognition ?? all.webkitSpeechRecognition ?? null;
};
const YES = 'tshala.may-listen';
const said = () => {
	try {
		return localStorage.getItem(YES) === 'yes';
	} catch {
		return false;
	}
};

export type Ears = 'quiet' | 'listening' | 'not-heard' | 'no-ears' | 'not-allowed';

/** `can` is false when this browser cannot listen at all: then a page shows a place to write instead. */
export function useEars(language: string, onWords: (words: string, final: boolean) => void) {
	const [state, setState] = useState<Ears>('quiet');
	const [yes, setYes] = useState(said);
	const now = useRef<Listener | null>(null);
	const tell = useRef(onWords);
	tell.current = onWords;
	useEffect(() => () => now.current?.abort(), []);

	const start = useCallback(() => {
		const Make = maker();
		if (!Make) return setState('no-ears');
		now.current?.abort();
		const ears = new Make();
		now.current = ears;
		ears.lang = `${language}-ZA`;
		ears.interimResults = true;
		ears.maxAlternatives = 1;
		let words = '';
		let problem: Ears | null = null;
		ears.onresult = (event) => {
			words = Array.from(event.results, (one) => one[0]?.transcript ?? '')
				.join(' ')
				.trim();
			tell.current(words, false);
		};
		ears.onerror = ({ error }) => {
			if (error === 'language-not-supported' || error === 'service-not-allowed') problem = 'no-ears';
			else if (error === 'not-allowed' || error === 'audio-capture') problem = 'not-allowed';
			else problem = 'not-heard';
		};
		ears.onend = () => {
			if (now.current !== ears) return;
			now.current = null;
			if (words) {
				setState('quiet');
				tell.current(words, true);
			} else setState(problem ?? 'not-heard');
		};
		setState('listening');
		try {
			ears.start();
		} catch {
			setState('no-ears');
		}
	}, [language]);

	return {
		can: maker() !== null && state !== 'no-ears',
		state,
		yes,
		allow: () => {
			try {
				localStorage.setItem(YES, 'yes');
			} catch {
				// Then we ask again the next time.
			}
			setYes(true);
		},
		start,
		stop: () => now.current?.stop(),
		forget: () => {
			now.current?.abort();
			now.current = null;
			setState('quiet');
		},
	};
}
