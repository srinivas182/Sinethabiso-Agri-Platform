import { Link } from '@inertiajs/react';
import { ArrowRight, Check, X } from 'lucide-react';
import { useState } from 'react';
import { type Change, exact, type Unit } from '@/lib/weighing';
import { Button } from './Button';
import { useSend } from './FarmParts';
import { Field } from './Field';
import { Panel } from './Panel';
import { Status } from './Status';

const titles = {
	weight: 'The weight is wrong',
	cancel: 'This slip should go',
	question: 'The farmer does not agree',
};

/** Somebody says that a slip is wrong. Who asked never sees the buttons. */
export function ChangeCard({
	one,
	unit = 'kg',
	decide,
	link,
}: {
	one: Change;
	unit?: Unit;
	decide: boolean;
	link?: boolean;
}) {
	const [no, setNo] = useState(false);
	const { errors, busy, send } = useSend(() => setNo(false));
	const [answer, setAnswer] = useState('');
	const question = one.kind === 'question';
	return (
		<li className="rounded-3xl border-2 border-line p-5">
			<div className="flex flex-wrap items-center justify-between gap-2">
				<h3 className="text-xl">{titles[one.kind]}</h3>
				{!one.open && (
					<Status kind={one.accepted ? 'good' : 'none'}>
						{question ? 'Answered' : one.accepted ? 'Accepted' : 'Not accepted'}
					</Status>
				)}
			</div>
			{one.now !== null && (
				<p className="my-2 flex flex-wrap items-center gap-3 text-2xl font-bold tabular-nums">
					<s className="text-soil-soft">{exact(one.was, unit)}</s>
					<ArrowRight size={24} aria-label="becomes" />
					{exact(one.now, unit)}
				</p>
			)}
			<p className="text-lg">
				{question ? one.reason : `“${one.reason}”`}. {one.asked}
			</p>
			{one.decided && (
				<p className="text-lg">
					<strong>{one.decided}:</strong> {one.answer ?? 'Yes'}
				</p>
			)}
			{link && (
				<Link
					href={`/hq/weighing/slips/${one.number}`}
					className="inline-flex min-h-11 items-center font-semibold underline underline-offset-4"
				>
					Slip {one.number}
				</Link>
			)}
			{errors.answer && !no && (
				<p role="alert" className="mt-2 font-semibold text-tomato-dark">
					{errors.answer}
				</p>
			)}
			{one.open && decide && (
				<div className="mt-3 flex flex-wrap gap-3">
					{!question && (
						<Button
							icon={Check}
							busy={busy}
							onClick={() => send(`/hq/weighing/changes/${one.id}`, { yes: true })}
						>
							Yes, change it
						</Button>
					)}
					<Button tone={question ? 'main' : 'quiet'} icon={question ? Check : X} onClick={() => setNo(true)}>
						{question ? 'I called the farmer' : 'No'}
					</Button>
				</div>
			)}
			{one.open && !decide && (
				<p className="mt-2">
					<Status kind="wait">Another person decides</Status>
				</p>
			)}
			{no && (
				<Panel title={question ? 'What did you agree?' : 'Why not?'} onClose={() => setNo(false)}>
					<form
						className="grid gap-5"
						onSubmit={(event) => {
							event.preventDefault();
							send(`/hq/weighing/changes/${one.id}`, { yes: question, answer });
						}}
					>
						<Field
							label={question ? 'The farmer reads this' : 'In a few words'}
							value={answer}
							maxLength={300}
							required={question}
							onChange={(event) => setAnswer(event.target.value)}
							error={errors.answer}
						/>
						<Button type="submit" large icon={Check} busy={busy}>
							Save
						</Button>
					</form>
				</Panel>
			)}
		</li>
	);
}
