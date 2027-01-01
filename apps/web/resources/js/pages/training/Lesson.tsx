import { Link, router } from '@inertiajs/react';
import { Eye, EyeOff, Hand, Pencil, Play, Trash2, Upload } from 'lucide-react';
import { useState } from 'react';
import english from '@/../../texts/en/farmer.json';
import { LessonPlayer } from '@/field/LessonPlayer';
import { Phone } from '@/field/parts';
import { Office } from '@/layouts/Office';
import type { Lesson as LessonInfo } from '@/lib/training';
import { Button } from '@/ui/Button';
import { Field } from '@/ui/Field';
import { Panel } from '@/ui/Panel';
import { Recorder } from '@/ui/Recorder';
import { Status } from '@/ui/Status';

export default function Lesson({
	lesson,
	write,
	names,
	person,
}: {
	lesson: LessonInfo;
	write: boolean;
	names: Record<string, string>;
	person: string;
}) {
	const at = `/hq/training/lessons/${lesson.id}`;
	const [language, setLanguage] = useState('en');
	const [asking, setAsking] = useState(false);
	const [checkedBy, setCheckedBy] = useState(lesson.checkedBy ?? person);
	const [problem, setProblem] = useState('');
	const [busy, setBusy] = useState('');
	const send = (kind: string, part: string, file: File) => {
		setProblem('');
		setBusy(kind);
		router.post(
			`${at}/files`,
			{ kind, language, part, file },
			{
				forceFormData: true,
				preserveScroll: true,
				preserveState: true,
				onError: (errors) => setProblem(Object.values(errors)[0] ?? ''),
				onFinish: () => setBusy(''),
			},
		);
	};
	const erase = (kind: string, part: string) =>
		router.delete(`${at}/files`, {
			data: { kind, language, part },
			preserveScroll: true,
			preserveState: true,
		});
	const of = (kind: string, part = '') =>
		lesson.files.find(
			(one) => one.kind === kind && one.part === part && (kind === 'sign' || one.language === language),
		);
	const parts: [string, string][] = [
		['title', lesson.title[language] ?? ''],
		...lesson.steps.map((one): [string, string] => [one.id, one.text[language] ?? '']),
		...lesson.questions.flatMap((one): [string, string][] => [
			[one.id, one.text[language] ?? ''],
			...one.options.map((option, n): [string, string] => [`${one.id}.${n}`, option.text[language] ?? '']),
		]),
	];
	const spoken = parts.filter(([part]) => of('sound', part)).length;

	return (
		<Office
			title={lesson.title.en ?? ''}
			lead={
				lesson.open
					? `Farmers learn this now. Checked by ${lesson.checkedBy}.`
					: 'This is a draft. Farmers do not see it.'
			}
		>
			{write && (
				<div className="mb-7 flex flex-wrap items-center gap-3">
					{lesson.open ? <Status kind="good">Open</Status> : <Status kind="wait">Draft</Status>}
					<Link
						href={`${at}/edit`}
						className="inline-flex min-h-13 items-center gap-2.5 rounded-xl border-2 border-soil px-5 text-lg font-semibold hover:bg-mist"
					>
						<Pencil size={21} aria-hidden="true" />
						Change or translate
					</Link>
					<Button
						className="min-h-13 text-lg"
						tone={lesson.open ? 'quiet' : 'main'}
						icon={lesson.open ? EyeOff : Eye}
						onClick={() =>
							lesson.open
								? router.put(`${at}/open`, { open: false }, { preserveScroll: true })
								: setAsking(true)
						}
					>
						{lesson.open ? 'Hide from farmers' : 'Show to farmers'}
					</Button>
				</div>
			)}
			<div className="grid gap-10 lg:grid-cols-[372px_1fr]">
				<div>
					{lesson.languages.length > 1 && (
						<select
							aria-label="Language of the lesson"
							value={language}
							onChange={(event) => setLanguage(event.target.value)}
							className="mb-3 min-h-12 w-full rounded-xl border-2 border-soil-soft bg-white px-3 text-lg"
						>
							{lesson.languages.map((one) => (
								<option key={one} value={one}>
									{names[one]}
								</option>
							))}
						</select>
					)}
					<Phone label="The lesson on a phone" className="flex">
						<LessonPlayer key={language} lesson={lesson} farmer={{ language, texts: english, voices: {} }} />
					</Phone>
				</div>
				{write && (
					<div className="grid content-start gap-9">
						{problem && (
							<p
								role="alert"
								className="rounded-2xl bg-tomato-soft p-5 text-lg font-semibold text-tomato-dark"
							>
								{problem}
							</p>
						)}
						<section>
							<h2 className="text-2xl">Videos</h2>
							<p className="mt-1 mb-4 text-lg">
								Two or three minutes, filmed on a local farm. At most 18 MB.
							</p>
							<div className="grid gap-3 xl:grid-cols-2">
								{(
									[
										['video', 'Spoken video', Play, 'bg-beetroot text-white'],
										['sign', 'South African Sign Language', Hand, 'bg-water text-white'],
									] as const
								).map(([kind, name, Icon, look]) => {
									const file = of(kind);
									return (
										<div key={kind} className="rounded-3xl border-2 border-line p-5">
											<p className="flex items-center gap-3 text-lg font-semibold leading-tight">
												<span className={`grid size-12 flex-none place-items-center rounded-2xl ${look}`}>
													<Icon size={25} aria-hidden="true" />
												</span>
												{name}
											</p>
											{file && (
												// biome-ignore lint/a11y/useMediaCaption: the same words are in the steps of the lesson
												<video
													src={file.url}
													controls
													playsInline
													className="mt-4 w-full rounded-2xl bg-soil"
												/>
											)}
											<div className="mt-4 flex gap-2">
												<label className="inline-flex min-h-12 flex-1 cursor-pointer items-center justify-center gap-2 rounded-xl bg-soil px-4 text-center font-semibold text-white has-focus-visible:outline-3 has-focus-visible:outline-water">
													<Upload size={20} aria-hidden="true" />
													{busy === kind ? 'One moment' : file ? 'Choose another' : 'Choose a video'}
													<input
														type="file"
														accept="video/mp4,video/webm"
														aria-label={name}
														className="sr-only"
														onChange={(event) => {
															const chosen = event.target.files?.[0];
															if (chosen) send(kind, '', chosen);
															event.target.value = '';
														}}
													/>
												</label>
												{file && (
													<button
														type="button"
														aria-label={`Erase: ${name}`}
														onClick={() => erase(kind, '')}
														className="grid size-12 place-items-center rounded-xl bg-mist"
													>
														<Trash2 size={21} aria-hidden="true" />
													</button>
												)}
											</div>
										</div>
									);
								})}
							</div>
						</section>
						<section>
							<h2 className="text-2xl">Your voice</h2>
							<p className="mt-1 mb-4 text-lg">
								{spoken} of {parts.length} texts are recorded in {names[language]}. A phone reads the rest, if
								it has a voice.
							</p>
							<ul className="grid gap-2">
								{parts.map(([part, text]) => (
									<li
										key={part}
										className="flex flex-wrap items-center gap-3 rounded-2xl border-2 border-line p-3.5"
									>
										<span className="min-w-0 flex-1 basis-52 text-lg leading-snug">{text}</span>
										<Recorder
											name={text}
											voice={of('sound', part)?.url ?? null}
											onSave={(file) => send('sound', part, file)}
											onErase={() => erase('sound', part)}
										/>
									</li>
								))}
							</ul>
						</section>
					</div>
				)}
			</div>
			{asking && (
				<Panel title="Who checked this lesson?" onClose={() => setAsking(false)}>
					<form
						className="grid gap-4"
						onSubmit={(event) => {
							event.preventDefault();
							router.put(
								`${at}/open`,
								{ open: true, checkedBy },
								{
									preserveScroll: true,
									onSuccess: () => setAsking(false),
									onError: (errors) => setProblem(errors.checkedBy ?? ''),
								},
							);
						}}
					>
						<p className="text-lg">
							Farmers do what a lesson says. A person who knows this crop or animal must have read it.
						</p>
						<Field
							label="Name"
							value={checkedBy}
							onChange={(event) => setCheckedBy(event.target.value)}
							error={problem}
						/>
						<Button type="submit" large icon={Eye}>
							Show to farmers
						</Button>
					</form>
				</Panel>
			)}
		</Office>
	);
}
