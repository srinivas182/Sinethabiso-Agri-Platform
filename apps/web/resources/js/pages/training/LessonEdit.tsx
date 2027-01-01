import { router } from '@inertiajs/react';
import { ArrowDown, ArrowUp, Check, Plus, Trash2 } from 'lucide-react';
import { type FormEvent, type ReactNode, useState } from 'react';
import type { PictureName } from '@/art/art';
import { Office } from '@/layouts/Office';
import type { Lesson } from '@/lib/training';
import { Button } from '@/ui/Button';
import { Field } from '@/ui/Field';
import { Picture } from '@/ui/Picture';
import { FarmChips, MonthChips, PictureChooser } from '@/ui/TrainingParts';

type Draft = Pick<Lesson, 'picture' | 'title' | 'steps' | 'questions' | 'farms' | 'months' | 'minutes'>;
const freshId = (letter: string) => letter + Math.random().toString(36).slice(2, 9);
const option = (picture: PictureName) => ({ picture, text: { en: '' } });
const question = () => ({
	id: freshId('q'),
	text: { en: '' },
	options: [option('sun'), option('morning')],
	right: 0,
});
const empty: Draft = {
	picture: 'spinach',
	title: { en: '' },
	steps: [{ id: 's1', picture: 'hands', text: { en: '' } }],
	questions: [{ ...question(), id: 'q1' }],
	farms: [],
	months: [],
	minutes: 4,
};
const replace = <T,>(list: T[], at: number, one: T) => list.map((old, n) => (n === at ? one : old));
const move = <T,>(list: T[], at: number, to: number) => {
	const next = [...list];
	const [one] = next.splice(at, 1);
	if (one !== undefined) next.splice(to, 0, one);
	return next;
};
const Small = ({
	label,
	onClick,
	children,
	off,
}: {
	label: string;
	onClick: () => void;
	children: ReactNode;
	off?: boolean;
}) => (
	<button
		type="button"
		aria-label={label}
		disabled={off}
		onClick={onClick}
		className="grid size-11 flex-none place-items-center rounded-xl bg-mist hover:bg-line disabled:opacity-35"
	>
		{children}
	</button>
);

/** English first. Another language shows the English text above each line, so nobody has to go back and forth. */
export default function LessonEdit({
	lesson,
	kinds,
	names,
}: {
	lesson: Lesson | null;
	kinds: string[];
	names: Record<string, string>;
}) {
	const [data, setData] = useState<Draft>(
		lesson
			? {
					picture: lesson.picture,
					title: lesson.title,
					steps: lesson.steps,
					questions: lesson.questions,
					farms: lesson.farms,
					months: lesson.months,
					minutes: lesson.minutes,
				}
			: empty,
	);
	const [language, setLanguage] = useState('en');
	const [errors, setErrors] = useState<Record<string, string>>({});
	const [busy, setBusy] = useState(false);
	const main = language === 'en';
	const change = (more: Partial<Draft>) => setData({ ...data, ...more });
	const text = (
		label: string,
		words: Record<string, string>,
		error: string,
		onChange: (words: Record<string, string>) => void,
	) => (
		<div className="min-w-0 flex-1 basis-56">
			<Field
				label={main ? label : (words.en ?? label)}
				value={words[language] ?? ''}
				lang={language}
				onChange={(event) => onChange({ ...words, [language]: event.target.value })}
				error={errors[`${error}.${language}`] ?? errors[error]}
			/>
		</div>
	);
	const save = (event: FormEvent) => {
		event.preventDefault();
		const options = { onStart: () => setBusy(true), onFinish: () => setBusy(false), onError: setErrors };
		const body = JSON.parse(JSON.stringify(data));
		if (lesson) router.put(`/hq/training/lessons/${lesson.id}`, body, options);
		else router.post('/hq/training/lessons', body, options);
	};
	const broken = Object.values(errors)[0];

	return (
		<Office
			title={lesson ? 'Change the lesson' : 'Write a lesson'}
			lead="One picture and one short sentence for each step."
		>
			<form onSubmit={save} className="grid max-w-4xl gap-9">
				{lesson && (
					<label className="grid gap-1.5 text-lg font-semibold">
						Language
						<select
							value={language}
							onChange={(event) => setLanguage(event.target.value)}
							className="min-h-14 rounded-xl border-2 border-soil-soft bg-white px-3 font-normal"
						>
							{Object.entries(names).map(([code, name]) => (
								<option key={code} value={code}>
									{name}
								</option>
							))}
						</select>
					</label>
				)}
				<section className="flex flex-wrap items-start gap-4">
					{main && (
						<PictureChooser
							label="The lesson"
							value={data.picture}
							onChange={(picture) => change({ picture })}
						/>
					)}
					{text('Name of the lesson', data.title, 'title', (title) => change({ title }))}
				</section>
				{main && (
					<>
						<FarmChips kinds={kinds} chosen={data.farms} onChange={(farms) => change({ farms })} />
						<MonthChips chosen={data.months} onChange={(chosen) => change({ months: chosen })} />
					</>
				)}

				<section>
					<h2 className="mb-3 text-2xl">Steps</h2>
					<ol className="grid gap-3">
						{data.steps.map((step, n) => (
							<li
								key={step.id}
								className="flex flex-wrap items-end gap-4 rounded-3xl border-2 border-line p-4"
							>
								{main ? (
									<PictureChooser
										label={`Step ${n + 1}`}
										value={step.picture}
										onChange={(picture) => change({ steps: replace(data.steps, n, { ...step, picture }) })}
									/>
								) : (
									<Picture name={step.picture} size={64} />
								)}
								{text(`Step ${n + 1}`, step.text, `steps.${n}.text`, (words) =>
									change({ steps: replace(data.steps, n, { ...step, text: words }) }),
								)}
								{main && (
									<div className="flex gap-1.5">
										<Small
											label={`Step ${n + 1} up`}
											off={n === 0}
											onClick={() => change({ steps: move(data.steps, n, n - 1) })}
										>
											<ArrowUp size={20} aria-hidden="true" />
										</Small>
										<Small
											label={`Step ${n + 1} down`}
											off={n === data.steps.length - 1}
											onClick={() => change({ steps: move(data.steps, n, n + 1) })}
										>
											<ArrowDown size={20} aria-hidden="true" />
										</Small>
										<Small
											label={`Erase step ${n + 1}`}
											off={data.steps.length === 1}
											onClick={() => change({ steps: data.steps.filter((_, other) => other !== n) })}
										>
											<Trash2 size={20} aria-hidden="true" />
										</Small>
									</div>
								)}
							</li>
						))}
					</ol>
					{main && data.steps.length < 10 && (
						<Button
							tone="quiet"
							icon={Plus}
							className="mt-3 min-h-13"
							onClick={() =>
								change({ steps: [...data.steps, { id: freshId('s'), picture: 'spinach', text: { en: '' } }] })
							}
						>
							Add a step
						</Button>
					)}
				</section>

				<section>
					<h2 className="mb-3 text-2xl">Questions</h2>
					<ol className="grid gap-4">
						{data.questions.map((one, n) => {
							const put = (more: Partial<typeof one>) =>
								change({ questions: replace(data.questions, n, { ...one, ...more }) });
							return (
								<li key={one.id} className="grid gap-4 rounded-3xl border-2 border-line p-4">
									<div className="flex items-end gap-3">
										{text(`Question ${n + 1}`, one.text, `questions.${n}.text`, (words) =>
											put({ text: words }),
										)}
										{main && (
											<Small
												label={`Erase question ${n + 1}`}
												off={data.questions.length === 1}
												onClick={() =>
													change({ questions: data.questions.filter((_, other) => other !== n) })
												}
											>
												<Trash2 size={20} aria-hidden="true" />
											</Small>
										)}
									</div>
									{one.options.map((answer, place) => (
										<div
											// biome-ignore lint/suspicious/noArrayIndexKey: the place of an answer is its name
											key={place}
											className={`flex flex-wrap items-end gap-3 rounded-2xl p-3 ${one.right === place ? 'bg-spinach-soft' : 'bg-mist'}`}
										>
											{main ? (
												<PictureChooser
													label={`Question ${n + 1}, answer ${place + 1}`}
													value={answer.picture}
													onChange={(picture) =>
														put({ options: replace(one.options, place, { ...answer, picture }) })
													}
												/>
											) : (
												<Picture name={answer.picture} size={56} />
											)}
											{text(
												`Answer ${place + 1}`,
												answer.text,
												`questions.${n}.options.${place}.text`,
												(words) => put({ options: replace(one.options, place, { ...answer, text: words }) }),
											)}
											{main && (
												<label className="flex min-h-14 cursor-pointer items-center gap-2 font-semibold">
													<input
														type="radio"
														name={one.id}
														checked={one.right === place}
														onChange={() => put({ right: place })}
														className="size-6 accent-spinach"
													/>
													Right
												</label>
											)}
										</div>
									))}
									{main && one.options.length < 3 && (
										<div>
											<Button
												tone="quiet"
												icon={Plus}
												onClick={() => put({ options: [...one.options, option('star')] })}
											>
												Add an answer
											</Button>
										</div>
									)}
								</li>
							);
						})}
					</ol>
					{main && data.questions.length < 6 && (
						<Button
							tone="quiet"
							icon={Plus}
							className="mt-3 min-h-13"
							onClick={() => change({ questions: [...data.questions, question()] })}
						>
							Add a question
						</Button>
					)}
				</section>
				{broken && (
					<p role="alert" className="rounded-2xl bg-tomato-soft p-5 text-lg font-semibold text-tomato-dark">
						{broken}
					</p>
				)}
				<div>
					<Button type="submit" large icon={Check} busy={busy}>
						Save the lesson
					</Button>
				</div>
			</form>
		</Office>
	);
}
