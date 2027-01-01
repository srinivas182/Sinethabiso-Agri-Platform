import { router } from '@inertiajs/react';
import { Check, LoaderCircle, ScanEye, TriangleAlert, UserRound, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button } from './Button';
import { Status } from './Status';

export interface Suggestion {
	key: string;
	name: string;
	latin: string | null;
	/** In parts of a hundred. */
	sure: number;
}
export interface Ai {
	look: {
		id: string;
		status: 'waiting' | 'done' | 'failed';
		message: string | null;
		example: boolean;
		suggestions: Suggestion[];
		right: string | null;
		by: string | null;
		/** Where to ask if the answer is there. */
		wait: string | null;
	} | null;
	service: string | null;
	ask: boolean;
	knows: boolean;
}
/** A number alone sounds like the truth. A word says what it is. */
export const sureness = (sure: number) => (sure >= 70 ? 'Quite sure' : sure >= 40 ? 'Maybe' : 'Not sure');

/** A second pair of eyes for the officer. The farmer never sees this box. */
export function AiBox({
	ai,
	problem,
	write,
	onWords,
}: {
	ai: Ai;
	problem: string;
	write: boolean;
	/** Starts the answer. The officer writes the rest. */
	onWords: (words: string) => void;
}) {
	const [asking, setAsking] = useState(false);
	const [person, setPerson] = useState(false);
	const [busy, setBusy] = useState(false);
	const [wrong, setWrong] = useState('');
	const look = ai.look;
	const waiting = look?.status === 'waiting';
	const wait = look?.wait;
	useEffect(() => {
		if (!wait) return;
		const timer = setInterval(async () => {
			const answer = await fetch(wait, { headers: { Accept: 'application/json' } }).catch(() => null);
			if (answer && !answer.ok) clearInterval(timer);
			if (answer?.ok && (await answer.json()).ready) {
				clearInterval(timer);
				router.reload({ only: ['problems'] });
			}
		}, 2000);
		return () => clearInterval(timer);
	}, [wait]);
	const send = (url: string, data: Record<string, string | boolean>, done?: () => void) =>
		router.post(url, data, {
			preserveScroll: true,
			preserveState: true,
			onStart: () => setBusy(true),
			onFinish: () => setBusy(false),
			onSuccess: done,
			onError: (errors) => setWrong(Object.values(errors)[0] ?? ''),
		});
	if (!look && !ai.ask && ai.knows) return null;
	if (!look && !write) return null;
	return (
		<section aria-label="Photo AI" className="mt-4 rounded-3xl bg-water-soft p-4">
			<h3 className="flex flex-wrap items-center gap-2.5 text-xl">
				<ScanEye size={26} aria-hidden="true" />
				Photo AI
				{look?.example && <Status kind="none">Example, not real</Status>}
			</h3>
			{!ai.knows && !look && (
				<p className="mt-1.5 text-lg">It does not know this crop yet. You know more than it does.</p>
			)}
			{wrong && (
				<p role="alert" className="mt-2 font-semibold text-tomato-dark">
					{wrong}
				</p>
			)}
			{waiting && (
				<p role="status" className="mt-2 flex items-center gap-2.5 text-lg font-semibold">
					<LoaderCircle size={24} aria-hidden="true" className="animate-spin" />
					It looks at the photo. You can go on.
				</p>
			)}
			{look?.status === 'failed' && (
				<p className="mt-2 flex items-start gap-2.5 text-lg">
					<TriangleAlert size={22} aria-hidden="true" className="mt-1 flex-none text-tomato-dark" />
					{look.message}
				</p>
			)}
			{ai.ask && write && !asking && (
				<Button
					tone="strong"
					icon={ScanEye}
					className="mt-3 min-h-13 sm:text-lg"
					onClick={() => setAsking(true)}
				>
					{look ? 'Ask again' : 'What could it be?'}
				</Button>
			)}
			{ai.ask && asking && !person && (
				<div className="mt-3">
					<p className="text-lg font-semibold">Look at the photo. Is a person in it?</p>
					<div className="mt-2 flex flex-wrap gap-2.5">
						<Button
							icon={Check}
							className="min-h-13 text-lg"
							busy={busy}
							onClick={() => send(`/hq/photo-ai/ask/${problem}`, { no_person: true }, () => setAsking(false))}
						>
							No, only the plant
						</Button>
						<Button
							tone="quiet"
							icon={UserRound}
							className="min-h-13 text-lg"
							onClick={() => setPerson(true)}
						>
							Yes, a person
						</Button>
					</div>
					<p className="mt-2">
						Only the photo goes to {ai.service}. No name, no place, and it is erased there.
					</p>
				</div>
			)}
			{person && (
				<p role="status" className="mt-3 text-lg font-semibold">
					Then it stays here. Ask for a new photo of only the plant.
				</p>
			)}
			{look?.status === 'done' && (
				<>
					{look.message && <p className="mt-2 text-lg">{look.message}</p>}
					{look.suggestions.length > 0 && (
						<p className="mt-1 text-lg">
							{look.right ? `${look.by} checked it.` : 'It can be wrong. What do you see?'}
						</p>
					)}
					<ul className="mt-2.5 grid gap-2">
						{look.suggestions.map((one) => {
							const chosen = look.right === one.key;
							return (
								<li key={one.key}>
									<button
										type="button"
										disabled={!write || busy}
										aria-pressed={chosen}
										onClick={() =>
											send(`/hq/photo-ai/looks/${look.id}`, { right: one.key }, () =>
												onWords(
													one.key === 'healthy'
														? 'The plant looks healthy. '
														: `It looks like ${one.name.toLowerCase()}. `,
												),
											)
										}
										className={`w-full rounded-2xl border-3 bg-white p-3 text-left ${chosen ? 'border-spinach' : 'border-white'}`}
									>
										<span className="flex items-center gap-3">
											<span className="min-w-0 flex-1 leading-tight">
												<strong className="block text-lg">{one.name}</strong>
												{one.latin && <em className="text-soil-soft">{one.latin}</em>}
											</span>
											{chosen && (
												<Check size={26} strokeWidth={3} className="text-spinach" aria-label="Chosen" />
											)}
											<span className="text-right leading-tight">
												<strong className="block text-lg tabular-nums">{one.sure}%</strong>
												{sureness(one.sure)}
											</span>
										</span>
										<span className="mt-2 block h-2.5 rounded-full bg-mist">
											<span
												className={`block h-2.5 rounded-full ${one.sure >= 70 ? 'bg-spinach' : one.sure >= 40 ? 'bg-maize' : 'bg-soil-soft'}`}
												style={{ width: `${one.sure}%` }}
											/>
										</span>
									</button>
								</li>
							);
						})}
					</ul>
					{look.suggestions.length > 0 && write && (
						<Button
							tone={look.right === 'none' ? 'strong' : 'quiet'}
							icon={X}
							className="mt-2.5 min-h-12"
							aria-pressed={look.right === 'none'}
							busy={busy}
							onClick={() => send(`/hq/photo-ai/looks/${look.id}`, { right: 'none' }, () => onWords(''))}
						>
							None of these
						</Button>
					)}
				</>
			)}
		</section>
	);
}
