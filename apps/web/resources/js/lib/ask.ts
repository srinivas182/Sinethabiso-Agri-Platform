import { useCallback, useEffect, useRef, useState } from 'react';
import type { Asked } from './helper';

const token = () => decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
const call = (url: string, body?: unknown) =>
	fetch(url, {
		method: body === undefined ? 'GET' : 'POST',
		headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': token() },
		body: body === undefined ? undefined : JSON.stringify(body),
	});

/** Sends a question and waits for the answer. The server thinks in the background, and we look again every second. */
export function useAsk(url: string, onAnswer?: (one: Asked, voice: boolean) => void) {
	const [one, setOne] = useState<Asked | null>(null);
	const [problem, setProblem] = useState<string | null>(null);
	const [busy, setBusy] = useState(false);
	const turn = useRef(0);
	const tell = useRef(onAnswer);
	tell.current = onAnswer;
	useEffect(
		() => () => {
			turn.current++;
		},
		[],
	);

	const ask = useCallback(
		async (words: string, voice = false) => {
			const mine = ++turn.current;
			setBusy(true);
			setProblem(null);
			try {
				let answer = await call(url, { words, voice });
				if (answer.status === 422) {
					setProblem(((await answer.json()) as { problem?: string }).problem ?? 'again');
					return;
				}
				if (!answer.ok) throw new Error(String(answer.status));
				let found = (await answer.json()) as Asked;
				for (let n = 0; found.state === 'thinking' && n < 130; n++) {
					await new Promise((done) => setTimeout(done, n < 5 ? 600 : 1000));
					if (mine !== turn.current) return;
					answer = await call(`/ask/${found.id}`);
					if (answer.ok) found = (await answer.json()) as Asked;
				}
				if (mine !== turn.current) return;
				setOne(found);
				tell.current?.(found, voice);
			} catch {
				if (mine === turn.current) setProblem('offline');
			} finally {
				if (mine === turn.current) setBusy(false);
			}
		},
		[url],
	);
	const helped = async (yes: boolean) => {
		if (!one) return;
		const answer = await call(`/ask/${one.id}/helped`, { yes }).catch(() => null);
		if (answer?.ok) setOne((await answer.json()) as Asked);
	};
	return {
		one,
		problem,
		busy,
		ask,
		helped,
		clear: () => {
			turn.current++;
			setOne(null);
			setProblem(null);
			setBusy(false);
		},
		show: setOne,
	};
}
