import { Link, router, usePage } from '@inertiajs/react';
import { ArrowLeft, Check, Eye } from 'lucide-react';
import { useState } from 'react';
import { Office } from '@/layouts/Office';
import { Button } from '@/ui/Button';
import { Recorder } from '@/ui/Recorder';
import { Status } from '@/ui/Status';

export interface Row {
	key: string;
	source: string;
	text: string | null;
	checked: boolean;
	voice: string | null;
	voiceOld: boolean;
}
interface Props {
	language: { code: string; name: string };
	group: { key: string; name: string };
	rows: Row[];
	open: boolean;
}

function Line({ row, language }: { row: Row; language: Props['language'] }) {
	const english = language.code === 'en';
	const [text, setText] = useState(row.text ?? '');
	const [problem, setProblem] = useState('');
	const [busy, setBusy] = useState(false);
	const changed = text.trim() !== (row.text ?? '');
	const address = `/hq/languages/${language.code}`;
	const keep = { preserveScroll: true, preserveState: true } as const;

	const save = () => {
		setBusy(true);
		router.put(
			address,
			{ key: row.key, text: text.trim() },
			{
				...keep,
				onSuccess: () => setProblem(''),
				onError: (errors) => setProblem(Object.values(errors)[0] ?? ''),
				onFinish: () => setBusy(false),
			},
		);
	};
	const recorder = (
		<Recorder
			name={row.source}
			voice={row.voice}
			onSave={(voice) => {
				setProblem('');
				router.post(
					`${address}/voice`,
					{ key: row.key, voice },
					{
						...keep,
						forceFormData: true,
						onError: (errors) => setProblem(Object.values(errors)[0] ?? ''),
					},
				);
			}}
			onErase={() => router.delete(`${address}/voice`, { ...keep, data: { key: row.key } })}
		/>
	);
	return (
		<li className="border-line border-b-2 py-5">
			{english ? (
				<div className="flex items-center justify-between gap-4">
					<p className="font-field text-xl">{row.source}</p>
					{recorder}
				</div>
			) : (
				<>
					<label htmlFor={row.key} className="mb-2 block text-lg text-soil-soft">
						{row.source}
					</label>
					<div className="grid gap-3 md:grid-cols-[1fr_auto] md:items-center">
						<textarea
							id={row.key}
							value={text}
							lang={language.code}
							rows={1}
							onChange={(event) => setText(event.target.value)}
							aria-invalid={problem ? true : undefined}
							className="field-sizing-content min-h-14 w-full resize-none rounded-xl border-2 border-soil-soft bg-white px-4 py-3 font-field text-xl leading-snug"
						/>
						<div className="flex flex-wrap items-center justify-between gap-3 md:w-[22rem]">
							{row.checked && !changed ? (
								<Status kind="good">Checked</Status>
							) : (
								<Button
									className="min-h-12 whitespace-nowrap"
									icon={Check}
									busy={busy}
									disabled={text.trim() === ''}
									onClick={save}
									aria-label={`${changed ? 'Save' : 'This is right'}: ${row.source}`}
								>
									{changed ? 'Save' : 'This is right'}
								</Button>
							)}
							{recorder}
						</div>
					</div>
				</>
			)}
			{problem && (
				<p role="alert" className="mt-2 font-semibold text-tomato-dark">
					{problem}
				</p>
			)}
			{row.voiceOld && (
				<p className="mt-2 font-semibold text-maize-dark">The text changed. Please record it again.</p>
			)}
		</li>
	);
}

export default function Translate({ language, group, rows, open }: Props) {
	const [left, setLeft] = useState(false);
	const errors = usePage().props.errors as Record<string, string>;
	const english = language.code === 'en';
	const waiting = rows.filter((row) => !row.checked).length;
	const shown = left ? rows.filter((row) => !row.checked || row.voice === null) : rows;

	return (
		<Office title={`${language.name}: ${group.name}`}>
			<div className="-mt-3 mb-6 flex flex-wrap gap-3">
				<Link
					href="/hq/languages"
					className="flex min-h-11 items-center gap-2 rounded-xl pr-3 font-semibold underline underline-offset-4"
				>
					<ArrowLeft size={20} aria-hidden="true" />
					All languages
				</Link>
				{group.key === 'farmer' && (
					<Link
						href={`/hq/look?language=${language.code}`}
						className="flex min-h-11 items-center gap-2 rounded-xl px-3 font-semibold underline underline-offset-4"
					>
						<Eye size={20} aria-hidden="true" />
						See it on a phone
					</Link>
				)}
			</div>
			{!english && (
				<div
					className={`flex flex-wrap items-center justify-between gap-4 rounded-3xl p-6 ${open ? 'bg-spinach-soft' : 'bg-maize'}`}
				>
					<div>
						<h2 className="text-2xl">
							{open
								? 'People can choose this language'
								: waiting === 0
									? 'Every text is checked'
									: `${waiting} ${waiting === 1 ? 'text' : 'texts'} to check`}
						</h2>
						<p className="mt-1 text-lg">
							{waiting > 0
								? 'Only a person who speaks this language well should press "This is right".'
								: 'You can close or open it at any time.'}
						</p>
						{errors.open && (
							<p role="alert" className="mt-2 font-semibold">
								{errors.open}
							</p>
						)}
					</div>
					{(open || waiting === 0) && (
						<Button
							large
							tone={open ? 'quiet' : 'strong'}
							onClick={() =>
								router.put(
									`/hq/languages/${language.code}/${group.key}/open`,
									{ open: !open },
									{ preserveScroll: true },
								)
							}
						>
							{open ? 'Hide this language' : 'Open this language'}
						</Button>
					)}
				</div>
			)}
			<label className="mt-6 flex min-h-11 w-fit cursor-pointer items-center gap-3 text-lg font-semibold">
				<input
					type="checkbox"
					checked={left}
					onChange={(event) => setLeft(event.target.checked)}
					className="size-6 accent-soil"
				/>
				Show only what is left to do
			</label>
			<ul className="mt-2">
				{shown.map((row) => (
					<Line key={row.key} row={row} language={language} />
				))}
			</ul>
			{shown.length === 0 && <p className="py-8 text-xl">Nothing is left. Well done.</p>}
		</Office>
	);
}
