import { router } from '@inertiajs/react';
import { Check, GraduationCap, Phone, Star } from 'lucide-react';
import { useState } from 'react';
import type { PictureName } from '@/art/art';
import { Office } from '@/layouts/Office';
import type { ToAnswer } from '@/lib/helper';
import { ago } from '@/lib/yes';
import { Button } from '@/ui/Button';
import { HelperTabs, Lines, type Rights } from '@/ui/HelperTabs';
import { Initial } from '@/ui/Person';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';

interface Props {
	open: ToAnswer[];
	done: {
		id: string;
		words: string;
		reply: string;
		at: string;
		helped: boolean | null;
		kept: boolean;
	}[];
	rights: Rights;
	names: Record<string, string>;
}

/** What the helper did not know. A person answers, and the best answers help everybody. */
export default function Questions({ open, done, rights, names }: Props) {
	const danger = open.filter((one) => one.kind === 'danger').length;
	return (
		<Office
			title="Questions"
			lead={
				danger > 0
					? 'Somebody may be in danger. Call at once.'
					: open.length === 0
						? 'Nobody waits for an answer.'
						: open.length === 1
							? '1 person waits for your answer.'
							: `${open.length} people wait for your answer.`
			}
		>
			<HelperTabs at="questions" rights={rights} />
			<ul aria-label="Open questions" className="grid grid-cols-1 gap-5 xl:grid-cols-2">
				{open.map((one) => (
					<Card key={one.id} one={one} spoken={names[one.language] ?? 'English'} />
				))}
			</ul>
			{open.length === 0 && (
				<div className="flex flex-wrap items-center gap-6 rounded-[32px] bg-spinach-soft p-7">
					<Picture name="glad" size={110} />
					<p className="min-w-0 flex-1 basis-52 text-2xl font-semibold">All questions have an answer.</p>
				</div>
			)}
			{done.length > 0 && (
				<section className="mt-10">
					<h2 className="mb-3 text-2xl">You answered</h2>
					<ul aria-label="Answered" className="grid gap-3">
						{done.map((one) => (
							<li
								key={one.id}
								aria-label={one.words}
								className="flex flex-wrap items-center gap-x-5 gap-y-3 rounded-3xl border-2 border-line p-5 text-lg leading-snug"
							>
								<div className="min-w-0 flex-1 basis-60">
									<strong className="block text-xl">{one.words}</strong>
									{one.reply}
								</div>
								{one.helped !== null && (
									<Status kind={one.helped ? 'good' : 'wait'}>
										{one.helped ? 'It helped' : 'Call again'}
									</Status>
								)}
								{one.kept ? (
									<Status kind="good">Good for everybody</Status>
								) : (
									<Button
										tone="quiet"
										icon={Star}
										onClick={() => router.post(`/hq/questions/${one.id}/keep`, {}, { preserveScroll: true })}
									>
										Good for everybody
									</Button>
								)}
							</li>
						))}
					</ul>
				</section>
			)}
		</Office>
	);
}

function Card({ one, spoken }: { one: ToAnswer; spoken: string }) {
	const [text, setText] = useState('');
	const [problem, setProblem] = useState('');
	const [busy, setBusy] = useState(false);
	const danger = one.kind === 'danger';
	const post = (what: string, data: Record<string, string>) =>
		router.post(`/hq/questions/${one.id}/${what}`, data, {
			preserveScroll: true,
			onStart: () => setBusy(true),
			onFinish: () => setBusy(false),
			onError: (errors) => setProblem(errors.text ?? 'Look at your answer again.'),
		});
	return (
		<li
			aria-label={one.words}
			className={`grid content-start gap-4 rounded-[30px] border-3 p-5 ${danger ? 'border-tomato bg-tomato-soft' : 'border-line'}`}
		>
			<div className="flex flex-wrap items-center gap-3">
				<Initial name={one.name} size={52} />
				<p className="min-w-0 flex-1 basis-32 text-lg leading-tight">
					<strong className="block text-xl">{one.name}</strong>
					{`${one.ward}, ${ago(one.at)}`}
				</p>
				{danger ? (
					<Status kind="bad">Danger</Status>
				) : one.unhappy ? (
					<Status kind="wait">The answer did not help</Status>
				) : (
					one.kind === 'person' && <Status kind="wait">Only a person may answer</Status>
				)}
			</div>
			<p className="rounded-[22px] rounded-bl-md bg-soil px-5 py-4 text-2xl leading-snug font-semibold text-white">
				{one.words}
			</p>
			{one.language !== 'en' && <p className="text-lg">{`Speaks ${spoken}.`}</p>}
			{one.sentences.length > 0 && (
				<div className="rounded-2xl bg-mist p-4 text-lg leading-snug">
					<strong>The farmer heard already</strong>
					{one.sentences.map((sentence) => (
						<p key={sentence.id} className="mt-1.5 flex items-center gap-2.5">
							<Picture name={sentence.picture as PictureName} size={32} />
							{sentence.text}
						</p>
					))}
				</div>
			)}
			{one.phone && (
				<a
					href={`tel:${one.phone}`}
					className={`flex min-h-14 items-center justify-center gap-2.5 rounded-xl text-xl font-semibold ${danger ? 'bg-tomato text-white' : 'border-2 border-soil'}`}
				>
					<Phone size={24} aria-hidden="true" />
					{`Call ${one.name.split(' ')[0]}`}
				</a>
			)}
			<form
				className="grid gap-3"
				onSubmit={(event) => {
					event.preventDefault();
					post('reply', { text });
				}}
			>
				<Lines label="Your answer" most={600} value={text} onChange={setText} error={problem} />
				<div className="flex flex-wrap gap-3">
					<Button type="submit" large icon={Check} busy={busy} className="flex-1">
						Answer
					</Button>
					{!one.expert && (
						<Button large tone="quiet" icon={GraduationCap} busy={busy} onClick={() => post('pass', {})}>
							Ask an expert
						</Button>
					)}
				</div>
			</form>
		</li>
	);
}
