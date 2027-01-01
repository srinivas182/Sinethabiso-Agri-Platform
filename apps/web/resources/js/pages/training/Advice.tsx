import { router } from '@inertiajs/react';
import { Check, Eye, EyeOff, Pencil, Plus } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import type { PictureName } from '@/art/art';
import { Office } from '@/layouts/Office';
import { kindNames, kindPictures } from '@/lib/farmers';
import { months } from '@/lib/training';
import { Button } from '@/ui/Button';
import { Field } from '@/ui/Field';
import { Panel } from '@/ui/Panel';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';
import { FarmChips, MonthChips, PictureChooser, TrainingTabs } from '@/ui/TrainingParts';

interface One {
	id: string;
	picture: PictureName;
	text: Record<string, string>;
	farms: string[];
	months: number[];
	area: { id: string; name: string };
	lesson: string | null;
	open: boolean;
	checkedBy: string | null;
}
interface Props {
	advice: One[];
	lessons: { id: string; name: string }[];
	areas: { id: string; name: string; level: string }[];
	kinds: string[];
	names: Record<string, string>;
	month: number;
	person: string;
}

function Form({ one, props, onClose }: { one: One | null; props: Props; onClose: () => void }) {
	const [data, setData] = useState({
		picture: one?.picture ?? ('rain' as PictureName),
		text: one?.text ?? { en: '' },
		farms: one?.farms ?? [],
		months: one?.months ?? [props.month],
		area: one?.area.id ?? props.areas[0]?.id ?? '',
		lesson: one?.lesson ?? '',
	});
	const [language, setLanguage] = useState('en');
	const [errors, setErrors] = useState<Record<string, string>>({});
	const save = (event: FormEvent) => {
		event.preventDefault();
		const options = { preserveScroll: true, onSuccess: onClose, onError: setErrors };
		const body = { ...data, lesson: data.lesson || null };
		if (one) router.put(`/hq/training/advice/${one.id}`, body, options);
		else router.post('/hq/training/advice', body, options);
	};
	const select = 'min-h-14 rounded-xl border-2 border-soil-soft bg-white px-3 font-normal';
	return (
		<Panel title={one ? 'Change the advice' : 'New advice'} onClose={onClose}>
			<form onSubmit={save} className="grid gap-5">
				<div className="flex items-start gap-3">
					<PictureChooser
						label="Advice"
						value={data.picture}
						onChange={(picture) => setData({ ...data, picture })}
					/>
					<label className="grid flex-1 gap-1.5 font-semibold">
						Language
						<select value={language} onChange={(event) => setLanguage(event.target.value)} className={select}>
							{Object.entries(props.names).map(([code, name]) => (
								<option key={code} value={code}>
									{name}
								</option>
							))}
						</select>
					</label>
				</div>
				<Field
					label={language === 'en' ? 'What should the farmer do?' : (data.text.en ?? '')}
					value={data.text[language] ?? ''}
					onChange={(event) => setData({ ...data, text: { ...data.text, [language]: event.target.value } })}
					error={errors[`text.${language}`] ?? errors['text.en']}
				/>
				<FarmChips
					kinds={props.kinds}
					chosen={data.farms}
					onChange={(farms) => setData({ ...data, farms })}
				/>
				<MonthChips chosen={data.months} onChange={(chosen) => setData({ ...data, months: chosen })} />
				<label className="grid gap-1.5 text-lg font-semibold">
					Where
					<select
						value={data.area}
						onChange={(event) => setData({ ...data, area: event.target.value })}
						className={select}
					>
						{props.areas.map((area) => (
							<option key={area.id} value={area.id}>
								{area.name}
							</option>
						))}
					</select>
				</label>
				<label className="grid gap-1.5 text-lg font-semibold">
					Lesson that explains it
					<select
						value={data.lesson}
						onChange={(event) => setData({ ...data, lesson: event.target.value })}
						className={select}
					>
						<option value="">None</option>
						{props.lessons.map((lesson) => (
							<option key={lesson.id} value={lesson.id}>
								{lesson.name}
							</option>
						))}
					</select>
				</label>
				<Button type="submit" large icon={Check}>
					Save
				</Button>
			</form>
		</Panel>
	);
}

export default function Advice(props: Props) {
	const { advice, month, person } = props;
	const [form, setForm] = useState<One | 'new' | null>(null);
	const [asking, setAsking] = useState<One | null>(null);
	const [checkedBy, setCheckedBy] = useState(person);
	const [now, setNow] = useState(true);
	const isNow = (one: One) => one.months.length === 0 || one.months.includes(month);
	const shown = advice.filter((one) => !now || isNow(one));
	const live = advice.filter((one) => one.open && isNow(one)).length;
	return (
		<Office
			title="Advice"
			lead={`${live === 0 ? 'Farmers see no advice' : `Farmers see ${live} ${live === 1 ? 'piece' : 'pieces'} of advice`} in ${months[month - 1]}.`}
		>
			<TrainingTabs />
			<div className="mb-6 flex flex-wrap gap-3">
				<Button large icon={Plus} onClick={() => setForm('new')}>
					New advice
				</Button>
				<div className="flex gap-2">
					{(
						[
							[true, `For ${months[month - 1]}`],
							[false, 'The whole year'],
						] as const
					).map(([value, name]) => (
						<button
							key={name}
							type="button"
							aria-pressed={now === value}
							onClick={() => setNow(value)}
							className={`min-h-15 rounded-xl px-4 text-lg font-semibold ${now === value ? 'bg-soil text-white' : 'bg-mist'}`}
						>
							{name}
						</button>
					))}
				</div>
			</div>
			{shown.length === 0 && <p className="rounded-3xl bg-mist p-7 text-xl">Nothing for this month yet.</p>}
			<ul className="grid gap-4 lg:grid-cols-2">
				{shown.map((one) => (
					<li key={one.id} className="flex flex-wrap gap-4 rounded-[28px] border-2 border-line p-5">
						<span className="grid size-22 flex-none place-items-center rounded-3xl bg-maize">
							<Picture name={one.picture} size={66} />
						</span>
						<div className="min-w-0 flex-1 basis-56">
							<p className="text-xl font-bold leading-snug">{one.text.en}</p>
							<p className="mt-2 flex flex-wrap items-center gap-1.5">
								{one.farms.map((kind) => (
									<Picture
										key={kind}
										name={kindPictures[kind] ?? 'spinach'}
										size={26}
										label={kindNames[kind]}
									/>
								))}
								<span>
									{one.area.name},{' '}
									{one.months.length === 0
										? 'the whole year'
										: one.months.map((n) => months[n - 1]).join(' ')}
								</span>
							</p>
							<div className="mt-3 flex flex-wrap items-center gap-2">
								{one.open ? <Status kind="good">Farmers see it</Status> : <Status kind="wait">Draft</Status>}
								<Button tone="quiet" icon={Pencil} onClick={() => setForm(one)}>
									Change
								</Button>
								<Button
									tone={one.open ? 'quiet' : 'main'}
									icon={one.open ? EyeOff : Eye}
									onClick={() =>
										one.open
											? router.put(
													`/hq/training/advice/${one.id}/open`,
													{ open: false },
													{ preserveScroll: true },
												)
											: setAsking(one)
									}
								>
									{one.open ? 'Hide' : 'Show'}
								</Button>
							</div>
						</div>
					</li>
				))}
			</ul>
			{form && <Form one={form === 'new' ? null : form} props={props} onClose={() => setForm(null)} />}
			{asking && (
				<Panel title="Who checked this advice?" onClose={() => setAsking(null)}>
					<form
						className="grid gap-4"
						onSubmit={(event) => {
							event.preventDefault();
							router.put(
								`/hq/training/advice/${asking.id}/open`,
								{ open: true, checkedBy },
								{ preserveScroll: true, onSuccess: () => setAsking(null) },
							);
						}}
					>
						<p className="text-lg">{asking.text.en}</p>
						<Field
							label="Name of a person who knows this crop or animal"
							required
							value={checkedBy}
							onChange={(event) => setCheckedBy(event.target.value)}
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
