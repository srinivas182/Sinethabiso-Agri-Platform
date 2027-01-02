import { Link, router } from '@inertiajs/react';
import { ArrowLeft, Check, FileUp, Paperclip, RotateCcw, Send } from 'lucide-react';
import { useRef, useState } from 'react';
import { Office } from '@/layouts/Office';
import { shortDay } from '@/lib/nursery';
import { moment, type Point as PointData, pointStates, type Trail, weights } from '@/lib/yes';
import { Button } from '@/ui/Button';
import { Field } from '@/ui/Field';
import { Initial } from '@/ui/Person';
import { Status } from '@/ui/Status';
import { TrailView } from '@/ui/TrailView';
import { Words } from '@/ui/Words';

interface Said {
	id: string;
	what: 'asked' | 'answered' | 'again' | 'done';
	words: string;
	file: string | null;
	by: string;
	at: string;
}

/** A question of the auditor and its answers, like a talk. Nothing that was said can change. */
export default function Point({
	point,
	words,
	trail,
	can,
	due,
	today,
}: {
	point: PointData;
	words: Said[];
	trail: Trail | null;
	can: { answer: boolean; judge: boolean };
	due: string;
	today: string;
}) {
	const [text, setText] = useState('');
	const [file, setFile] = useState<File | null>(null);
	const [again, setAgain] = useState<string | null>(null);
	const [day, setDay] = useState(due);
	const [errors, setErrors] = useState<Record<string, string>>({});
	const [busy, setBusy] = useState(false);
	const choose = useRef<HTMLInputElement>(null);
	const options = {
		preserveScroll: true,
		onStart: () => setBusy(true),
		onFinish: () => setBusy(false),
		onError: setErrors,
		onSuccess: () => {
			setText('');
			setFile(null);
			setAgain(null);
			setErrors({});
		},
	};
	return (
		<Office
			title={point.title}
			lead={
				can.answer && point.state === 'asked'
					? `${point.by} asks you. Answer until ${shortDay(point.due)}.`
					: point.state === 'done'
						? 'This is finished.'
						: `${point.to} answers until ${shortDay(point.due)}.`
			}
		>
			<Link
				href={can.judge && point.audit ? `/hq/audit/${point.audit}` : can.judge ? '/hq/audit' : '/hq/yes'}
				className="-mt-3 mb-5 inline-flex min-h-11 items-center gap-2 text-lg font-semibold underline underline-offset-4"
			>
				<ArrowLeft size={20} aria-hidden="true" />
				Back
			</Link>
			<div className="mb-6 flex flex-wrap gap-2">
				<Status kind={point.late ? 'bad' : pointStates[point.state][0]}>
					{point.late ? 'The day is over' : pointStates[point.state][1]}
				</Status>
				{point.what === 'finding' && (
					<Status kind={point.weight === 3 ? 'bad' : point.weight === 2 ? 'wait' : 'none'}>
						{weights[point.weight] ?? ''}
					</Status>
				)}
			</div>
			<div className={`grid items-start gap-8 ${trail ? 'lg:grid-cols-2' : 'max-w-3xl'}`}>
				<div className="grid gap-5">
					<ol aria-label="What was said" className="grid gap-4">
						{words.map((one) => {
							const answer = one.what === 'answered';
							return (
								<li key={one.id} className={`flex gap-3 ${answer ? 'flex-row-reverse' : ''}`}>
									<Initial name={one.by} size={42} />
									<div
										className={`min-w-0 flex-1 rounded-3xl p-4 text-lg leading-snug ${answer ? 'bg-spinach-soft' : 'bg-water-soft'}`}
									>
										<p className="mb-1">
											<strong>{one.by}</strong>
											{`, ${moment(one.at)}`}
										</p>
										<p className="break-words whitespace-pre-line">{one.words}</p>
										{one.file && (
											<a
												href={`/hq/audit/points/${point.id}/files/${one.id}`}
												className="mt-2 inline-flex min-h-11 items-center gap-2 font-semibold break-all underline underline-offset-4"
											>
												<Paperclip size={20} aria-hidden="true" className="flex-none" />
												{one.file}
											</a>
										)}
									</div>
								</li>
							);
						})}
					</ol>
					{can.answer && (
						<form
							className="grid gap-4 rounded-3xl bg-mist p-5"
							onSubmit={(event) => {
								event.preventDefault();
								router.post(
									`/hq/audit/points/${point.id}/answer`,
									{ words: text, file },
									{ ...options, forceFormData: true },
								);
							}}
						>
							<Words
								label="Your answer"
								value={text}
								onChange={setText}
								error={errors.words ?? errors.work}
							/>
							<input
								ref={choose}
								type="file"
								accept=".pdf,.jpg,.jpeg,.png,.webp,.csv,.txt,.xlsx,.docx"
								aria-label="A photo or a file"
								className="sr-only"
								onChange={(event) => setFile(event.target.files?.[0] ?? null)}
							/>
							<Button
								large
								tone="quiet"
								className="min-w-0 max-w-full"
								icon={file ? Check : FileUp}
								onClick={() => choose.current?.click()}
							>
								<span className="min-w-0 truncate">{file ? file.name : 'Add a photo or a file'}</span>
							</Button>
							{errors.file && (
								<p role="alert" className="text-lg font-semibold text-tomato-dark">
									{errors.file}
								</p>
							)}
							<Button type="submit" large icon={Send} busy={busy}>
								Send the answer
							</Button>
						</form>
					)}
					{can.judge && (
						<div className="grid gap-3 rounded-3xl bg-mist p-5">
							{again === null ? (
								<>
									{errors.work && (
										<p role="alert" className="text-lg font-semibold text-tomato-dark">
											{errors.work}
										</p>
									)}
									<div className="grid gap-2 sm:grid-cols-2">
										<Button
											large
											icon={Check}
											busy={busy}
											onClick={() =>
												router.post(`/hq/audit/points/${point.id}/judge`, { done: true }, options)
											}
										>
											This is finished
										</Button>
										<Button large tone="quiet" icon={RotateCcw} onClick={() => setAgain('')}>
											Ask again
										</Button>
									</div>
								</>
							) : (
								<form
									className="grid gap-4"
									onSubmit={(event) => {
										event.preventDefault();
										router.post(
											`/hq/audit/points/${point.id}/judge`,
											{ done: false, words: again, due: day },
											options,
										);
									}}
								>
									<Words
										label="What is still missing?"
										value={again}
										onChange={setAgain}
										error={errors.words ?? errors.work}
									/>
									<Field
										label="Until which day?"
										type="date"
										min={today}
										value={day}
										onChange={(event) => setDay(event.target.value)}
										error={errors.due}
									/>
									<Button type="submit" large icon={Send} busy={busy}>
										Ask again
									</Button>
								</form>
							)}
						</div>
					)}
				</div>
				{trail && (
					<section aria-labelledby="trail" className="rounded-[28px] border-2 border-line p-5">
						<h2 id="trail" className="mb-3 text-2xl">
							{trail.title}
						</h2>
						<TrailView trail={trail} />
					</section>
				)}
			</div>
		</Office>
	);
}
