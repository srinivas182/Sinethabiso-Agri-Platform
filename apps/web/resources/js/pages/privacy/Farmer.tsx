import { router } from '@inertiajs/react';
import { Check } from 'lucide-react';
import { useState } from 'react';
import { Office } from '@/layouts/Office';
import { type Ask, askKinds, askStates, longDay } from '@/lib/privacy';
import { Button } from '@/ui/Button';
import { Lines } from '@/ui/HelperTabs';
import { Panel } from '@/ui/Panel';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';

/** The farmer sits at the desk. Four pictures, and everything else is written by itself. */
export default function Farmer({
	farmer,
	days,
	asks,
}: {
	farmer: { id: string; name: string; number: string };
	days: number;
	asks: Ask[];
}) {
	const [open, setOpen] = useState<'correct' | 'stop' | 'erase' | null>(null);
	const [words, setWords] = useState('');
	const [problem, setProblem] = useState('');
	return (
		<Office title={`Data of ${farmer.name}`} lead="What does the farmer want? It costs nothing.">
			<ul className="grid grid-cols-1 gap-4 min-[420px]:grid-cols-2 xl:grid-cols-4">
				{(
					[
						['see', 'See everything', 'A paper, at once'],
						['correct', 'Something is wrong', 'The ward puts it right'],
						['stop', 'Stop something', 'Like calls or visits'],
						['erase', 'Be forgotten', 'The privacy officer calls first'],
					] as const
				).map(([kind, name, text]) => (
					<li key={kind}>
						<button
							type="button"
							onClick={() => {
								setProblem('');
								setWords('');
								if (kind === 'see') router.post(`/hq/farmers/${farmer.id}/paper`);
								else setOpen(kind);
							}}
							className={`flex h-full min-h-48 w-full flex-col items-center justify-center gap-2 rounded-[30px] p-4 text-center text-lg leading-tight hover:outline-3 hover:outline-soil ${askKinds[kind].look}`}
						>
							<Picture name={askKinds[kind].picture} size={84} />
							<strong className="text-2xl">{name}</strong>
							{text}
						</button>
					</li>
				))}
			</ul>
			{asks.length > 0 && (
				<section className="mt-9">
					<h2 className="mb-3 text-2xl">Asked before</h2>
					<ul aria-label="Asked before" className="grid gap-3">
						{asks.map((one) => (
							<li
								key={one.id}
								className="flex flex-wrap items-center gap-4 rounded-3xl border-2 border-line p-4 text-lg leading-snug"
							>
								<Picture name={askKinds[one.kind].picture} size={44} />
								<span className="min-w-0 flex-1 basis-52">
									<strong className="block">{`${askKinds[one.kind].name}, ${longDay(one.at)}`}</strong>
									{one.words}
									{one.answer && <span className="block">{one.answer}</span>}
								</span>
								<Status kind={askStates[one.state][0]}>{askStates[one.state][1]}</Status>
							</li>
						))}
					</ul>
				</section>
			)}
			{open && (
				<Panel
					title={
						open === 'erase'
							? `Shall we forget ${farmer.name}?`
							: open === 'correct'
								? 'What is wrong?'
								: 'What must we stop?'
					}
					onClose={() => setOpen(null)}
				>
					<form
						className="grid gap-5"
						onSubmit={(event) => {
							event.preventDefault();
							router.post(
								`/hq/farmers/${farmer.id}/rights`,
								{ kind: open, words: words || null },
								{ onSuccess: () => setOpen(null), onError: (errors) => setProblem(errors.words ?? '') },
							);
						}}
					>
						{open === 'erase' ? (
							<p className="text-lg leading-snug">
								The privacy officer calls the farmer, and then it is erased a week later. Slips and payments
								stay without a name, because the law on accounts asks for it.
							</p>
						) : (
							<Lines
								label="In the words of the farmer"
								most={500}
								value={words}
								onChange={setWords}
								error={problem}
								help={`We answer within ${days} days.`}
							/>
						)}
						<Button type="submit" large icon={Check} tone={open === 'erase' ? 'danger' : 'main'}>
							{open === 'erase' ? 'Yes, ask for it' : 'Write it down'}
						</Button>
					</form>
				</Panel>
			)}
		</Office>
	);
}
