import { router } from '@inertiajs/react';
import { Check, EyeOff, Pencil } from 'lucide-react';
import { useState } from 'react';
import type { PictureName } from '@/art/art';
import { Office } from '@/layouts/Office';
import { Button } from '@/ui/Button';
import { Field } from '@/ui/Field';
import { HelperTabs, Lines, type Rights } from '@/ui/HelperTabs';
import { Panel } from '@/ui/Panel';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';
import { PictureChooser } from '@/ui/TrainingParts';

interface Good {
	id: string;
	question: Record<string, string>;
	text: Record<string, string>;
	picture: PictureName;
	madeBy: string;
	open: boolean;
	checkedBy: string | null;
}

/** One farmer asked, and everybody hears the answer, after an expert read it. */
export default function Answers({
	answers,
	rights,
	names,
	person,
}: {
	answers: Good[];
	rights: Rights;
	names: Record<string, string>;
	person: string;
}) {
	const [edit, setEdit] = useState<Good | null>(null);
	const wait = answers.filter((one) => !one.open).length;
	return (
		<Office
			title="Good answers"
			lead={
				wait > 0
					? `${wait} ${wait === 1 ? 'answer waits' : 'answers wait'} for an expert.`
					: answers.length === 0
						? 'There are no good answers yet.'
						: `${answers.length} ${answers.length === 1 ? 'answer helps' : 'answers help'} everybody.`
			}
		>
			<HelperTabs at="answers" rights={rights} />
			{answers.length === 0 && (
				<p className="max-w-2xl rounded-3xl bg-mist p-6 text-lg">
					Answer a question, and press “Good for everybody”. An expert reads it, and then the helper knows it.
				</p>
			)}
			<ul aria-label="Good answers" className="grid grid-cols-1 gap-4 lg:grid-cols-2">
				{answers.map((one) => (
					<li
						key={one.id}
						aria-label={one.question.en}
						className={`flex flex-wrap items-start gap-4 rounded-[28px] p-5 text-lg leading-snug ${one.open ? 'bg-spinach-soft' : 'bg-maize-soft'}`}
					>
						<Picture name={one.picture} size={64} />
						<div className="min-w-0 flex-1 basis-52">
							<strong className="block text-xl">{one.question.en}</strong>
							<p className="mt-1">{one.text.en}</p>
							<p className="mt-2 text-base">
								{one.open && one.checkedBy ? `Checked by ${one.checkedBy}` : `From ${one.madeBy}`}
							</p>
						</div>
						<div className="grid justify-items-end gap-2.5">
							<Status kind={one.open ? 'good' : 'wait'}>{one.open ? 'Farmers hear it' : 'Waits'}</Status>
							{rights.expert && (
								<Button tone="quiet" icon={Pencil} onClick={() => setEdit(one)}>
									{one.open ? 'Change' : 'Check'}
								</Button>
							)}
						</div>
					</li>
				))}
			</ul>
			{edit && <Edit key={edit.id} one={edit} names={names} person={person} onClose={() => setEdit(null)} />}
		</Office>
	);
}

function Edit({
	one,
	names,
	person,
	onClose,
}: {
	one: Good;
	names: Record<string, string>;
	person: string;
	onClose: () => void;
}) {
	const [question, setQuestion] = useState(one.question);
	const [text, setText] = useState(one.text);
	const [picture, setPicture] = useState(one.picture);
	const [checkedBy, setCheckedBy] = useState(one.checkedBy ?? person);
	const [errors, setErrors] = useState<Record<string, string>>({});
	const save = (open: boolean) =>
		router.put(
			`/hq/questions/answers/${one.id}`,
			{ question, text, picture, checkedBy, open },
			{ preserveScroll: true, onSuccess: onClose, onError: setErrors },
		);
	return (
		<Panel title="Is this right for everybody?" onClose={onClose}>
			<form
				className="grid gap-5"
				onSubmit={(event) => {
					event.preventDefault();
					save(true);
				}}
			>
				<p className="rounded-2xl bg-maize-soft p-4 text-lg">Take out names, places and every dose.</p>
				<PictureChooser label="Answer" value={picture} onChange={setPicture} />
				{Object.entries(names).map(([language, name]) => (
					<fieldset key={language} className="grid gap-3">
						<legend className="mb-1 text-xl font-bold">{name}</legend>
						<Field
							label="Question"
							maxLength={160}
							value={question[language] ?? ''}
							onChange={(event) => setQuestion({ ...question, [language]: event.target.value })}
							error={errors[`question.${language}`]}
						/>
						<Lines
							label="Answer"
							most={200}
							value={text[language] ?? ''}
							onChange={(words) => setText({ ...text, [language]: words })}
							error={errors[`text.${language}`]}
						/>
					</fieldset>
				))}
				<Field
					label="Who checked it?"
					value={checkedBy}
					onChange={(event) => setCheckedBy(event.target.value)}
					error={errors.checkedBy}
					help="Farmers see this name."
				/>
				<div className="flex flex-wrap gap-3">
					<Button type="submit" large icon={Check}>
						Farmers may hear it
					</Button>
					<Button large tone="quiet" icon={EyeOff} onClick={() => save(false)}>
						{one.open ? 'Hide it' : 'Not yet'}
					</Button>
				</div>
			</form>
		</Panel>
	);
}
