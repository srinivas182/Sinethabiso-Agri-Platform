import { Link } from '@inertiajs/react';
import { ArrowRight, Send, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import type { PictureName } from '@/art/art';
import { Mic } from '@/field/Mic';
import { Office } from '@/layouts/Office';
import { useAsk } from '@/lib/ask';
import { useEars } from '@/lib/hear';
import type { Asked } from '@/lib/helper';
import { Button } from '@/ui/Button';
import { Panel } from '@/ui/Panel';
import { Picture } from '@/ui/Picture';

interface Props {
	numbers: { key: string; name: string; picture: PictureName }[];
	questions: Asked[];
}
const looks = {
	good: 'bg-spinach text-white',
	watch: 'bg-maize',
	bad: 'bg-tomato text-white',
	none: 'bg-maize',
} as const;

/** A manager asks in plain words. The answer is one number with its page, and never more than the person may see. */
export default function Ask({ numbers, questions }: Props) {
	const [words, setWords] = useState('');
	const [permit, setPermit] = useState(false);
	const { one, problem, busy, ask, show } = useAsk('/hq/ask');
	const ears = useEars('en', (heard, final) => {
		setWords(heard);
		if (final) void ask(heard, true);
	});
	const listening = ears.state === 'listening';
	return (
		<Office title="Ask" lead="Ask for a number of your area, or how to do something.">
			<form
				className="flex flex-wrap items-center gap-4 rounded-[32px] bg-mist p-5 sm:flex-nowrap"
				onSubmit={(event) => {
					event.preventDefault();
					if (words.trim()) void ask(words.trim());
				}}
			>
				{ears.can && (
					<Mic
						on={listening}
						size={88}
						label={listening ? 'Stop' : 'Press and speak'}
						onPress={() => (listening ? ears.stop() : ears.yes ? ears.start() : setPermit(true))}
					/>
				)}
				<label className="min-w-0 flex-1 basis-60">
					<span className="sr-only">Your question</span>
					<input
						value={words}
						maxLength={300}
						onChange={(event) => setWords(event.target.value)}
						placeholder={listening ? 'Speak now' : 'How many farmers are in Ward 12?'}
						className="min-h-16 w-full rounded-2xl border-2 border-soil-soft bg-white px-5 text-xl placeholder:text-soil-soft"
					/>
				</label>
				<Button type="submit" large icon={Send} busy={busy}>
					Ask
				</Button>
			</form>
			{(problem || ears.state === 'not-heard' || ears.state === 'not-allowed') && (
				<p role="alert" className="mt-4 flex gap-2.5 rounded-2xl bg-tomato-soft p-4 text-lg font-semibold">
					<TriangleAlert size={24} className="flex-none" aria-hidden="true" />
					{problem === 'offline'
						? 'No network now. Ask again when it is back.'
						: (problem ?? 'I did not hear you. Try again, or write.')}
				</p>
			)}
			<section aria-live="polite" aria-label="Answer" className="mt-6">
				{one && !busy && <Answer one={one} again={(next) => void ask(next)} />}
			</section>
			{numbers.length > 0 && (
				<section className="mt-9">
					<h2 className="mb-3 text-2xl">Numbers you can ask for</h2>
					<ul className="grid grid-cols-1 gap-3 min-[420px]:grid-cols-2 xl:grid-cols-4">
						{numbers.map((number) => (
							<li key={number.key}>
								<button
									type="button"
									onClick={() => {
										setWords(number.name);
										void ask(number.name);
									}}
									className="flex min-h-18 w-full items-center gap-3 rounded-2xl bg-mist px-4 py-2 text-left text-lg leading-tight font-semibold hover:outline-3 hover:outline-soil"
								>
									<Picture name={number.picture} size={44} />
									{number.name}
								</button>
							</li>
						))}
					</ul>
				</section>
			)}
			{questions.length > 0 && (
				<section className="mt-9">
					<h2 className="mb-3 text-2xl">What you asked before</h2>
					<ul className="grid gap-2.5">
						{questions.map((old) => (
							<li key={old.id}>
								<button
									type="button"
									onClick={() => (old.number ? void ask(old.words) : show(old))}
									className="min-h-14 w-full rounded-2xl border-2 border-line px-4 py-2 text-left text-lg"
								>
									<strong>{old.words}</strong>
									{old.reply && <span className="block">{`${old.reply.by}: ${old.reply.text}`}</span>}
									{old.state === 'asked' && <span className="block">An expert has this question.</span>}
								</button>
							</li>
						))}
					</ul>
				</section>
			)}
			{permit && (
				<Panel title="May this computer listen?" onClose={() => setPermit(false)}>
					<p className="text-lg">
						Your browser turns your voice into words. The company that made the browser may hear it. We keep
						no recording.
					</p>
					<div className="mt-6 flex flex-wrap gap-3">
						<Button
							large
							onClick={() => {
								ears.allow();
								setPermit(false);
								ears.start();
							}}
						>
							Yes, listen
						</Button>
						<Button large tone="quiet" onClick={() => setPermit(false)}>
							No, I write
						</Button>
					</div>
				</Panel>
			)}
		</Office>
	);
}

function Answer({ one, again }: { one: Asked; again: (words: string) => void }) {
	const number = one.number;
	if (number)
		return (
			<div
				className={`flex flex-wrap items-center gap-x-7 gap-y-4 rounded-[32px] p-6 ${looks[number.value ? number.tone : 'none']}`}
			>
				<span className="grid size-24 flex-none place-items-center rounded-full bg-white">
					<Picture name={number.picture as PictureName} size={66} />
				</span>
				<div className="min-w-0 flex-1 basis-56">
					{number.value && (
						<p className="text-[clamp(44px,9vw,84px)] leading-none font-bold tabular-nums">{number.value}</p>
					)}
					<p className="mt-1.5 text-2xl leading-snug font-semibold">{number.text}</p>
					{number.which.length > 0 && (
						<div className="mt-4 flex flex-wrap gap-2.5">
							{number.which.map((area) => (
								<button
									key={area.words}
									type="button"
									onClick={() => again(area.words)}
									className="min-h-13 rounded-xl bg-white px-4 text-lg font-semibold text-soil"
								>
									{area.name}
								</button>
							))}
						</div>
					)}
				</div>
				{number.href && (
					<Link
						href={number.href}
						className="inline-flex min-h-14 items-center gap-2 rounded-xl bg-soil px-5 text-lg font-semibold text-white"
					>
						Open the page
						<ArrowRight size={22} aria-hidden="true" />
					</Link>
				)}
			</div>
		);
	if (one.sentences.length > 0)
		return (
			<div className="rounded-[32px] bg-spinach-soft p-6">
				<ul className="grid gap-4">
					{one.sentences.map((sentence) => (
						<li key={sentence.id} className="flex items-center gap-4 text-xl leading-snug font-semibold">
							<Picture name={sentence.picture as PictureName} size={64} />
							{sentence.text}
						</li>
					))}
				</ul>
				<p className="mt-4 text-lg">
					{`From: ${one.sentences[0]?.from}.`} {one.sentences[0]?.by && `Checked by ${one.sentences[0].by}.`}
				</p>
				{one.kind === 'person' && (
					<p className="mt-2 text-lg font-semibold">
						Nobody may guess about this. An expert has your question.
					</p>
				)}
			</div>
		);
	return (
		<div className="flex items-center gap-5 rounded-[32px] bg-mist p-6">
			<Picture name={one.kind === 'danger' ? 'call' : 'unsure'} size={80} />
			<p className="text-2xl leading-snug font-semibold">
				{one.kind === 'danger'
					? 'Call 112 now.'
					: one.state === 'nothing'
						? 'I do not know this. Ask for one of the numbers below.'
						: one.kind === 'person'
							? 'Nobody may guess about this. An expert has your question.'
							: 'I do not know this. An expert has your question.'}
			</p>
		</div>
	);
}
