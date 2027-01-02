import { useCallback, useEffect, useRef, useState } from 'react';
import { type Pack, texts } from './texts';

/** The voices that this browser has, in the language. Some browsers find them a moment later. */
function useBrowserVoice(language: string) {
	const [voice, setVoice] = useState<SpeechSynthesisVoice | null>(null);
	useEffect(() => {
		const speech = window.speechSynthesis;
		if (!speech) return;
		const look = () =>
			setVoice(speech.getVoices().find((one) => one.lang.toLowerCase().startsWith(language)) ?? null);
		look();
		speech.addEventListener?.('voiceschanged', look);
		return () => speech.removeEventListener?.('voiceschanged', look);
	}, [language]);
	return voice;
}

/**
 * Reads a text aloud. A recording by a person comes first, then a voice of the browser.
 * `can` is false when there is neither: then a screen shows no speaker button that stays silent.
 */
export function useVoice(pack: Pack) {
	const [speaking, setSpeaking] = useState<string | null>(null);
	const sound = useRef<HTMLAudioElement | null>(null);
	const voice = useBrowserVoice(pack.language);

	const stop = useCallback(() => {
		sound.current?.pause();
		sound.current = null;
		window.speechSynthesis?.cancel();
		setSpeaking(null);
	}, []);
	useEffect(() => stop, [stop]);

	const can = (key: string) => key in pack.voices || voice !== null;
	const say = (key: string) => {
		stop();
		if (!can(key)) return;
		const done = () => setSpeaking((now) => (now === key ? null : now));
		setSpeaking(key);
		if (pack.voices[key]) {
			const audio = new Audio(pack.voices[key]);
			sound.current = audio;
			audio.onended = done;
			audio.onerror = done;
			audio.play().catch(done);
			return;
		}
		const words = new SpeechSynthesisUtterance(texts(pack)(key));
		words.voice = voice;
		words.lang = voice?.lang ?? pack.language;
		words.rate = 0.9;
		words.onend = done;
		words.onerror = done;
		window.speechSynthesis.speak(words);
	};
	return { can, say, stop, speaking };
}

/** Reads several sentences one after the other. Each one with its recording, or with a voice of the browser. */
export function useReader(language: string) {
	const [reading, setReading] = useState<string | null>(null);
	const sound = useRef<HTMLAudioElement | null>(null);
	const turn = useRef(0);
	const voice = useBrowserVoice(language);

	const stop = useCallback(() => {
		turn.current++;
		sound.current?.pause();
		sound.current = null;
		window.speechSynthesis?.cancel();
		setReading(null);
	}, []);
	useEffect(() => stop, [stop]);

	const can = (all: { id: string; sound?: string | null }[]) =>
		all.length > 0 && (voice !== null || all.every((one) => !!one.sound));
	const read = (all: { id: string; text: string; sound?: string | null }[]) => {
		stop();
		const mine = turn.current;
		const next = (n: number): void => {
			const one = all[n];
			if (mine !== turn.current) return;
			if (!one) {
				setReading(null);
				return;
			}
			setReading(one.id);
			const done = () => next(n + 1);
			if (one.sound) {
				const audio = new Audio(one.sound);
				sound.current = audio;
				audio.onended = done;
				audio.onerror = done;
				audio.play().catch(done);
				return;
			}
			if (!voice) {
				done();
				return;
			}
			const words = new SpeechSynthesisUtterance(one.text);
			words.voice = voice;
			words.lang = voice.lang;
			words.rate = 0.9;
			words.onend = done;
			words.onerror = done;
			window.speechSynthesis.speak(words);
		};
		next(0);
	};
	return { can, read, stop, reading };
}
