import { router } from '@inertiajs/react';
import { BookOpen, Check, Eye, EyeOff, Pencil, Plus, Trash2 } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import type { PictureName } from '@/art/art';
import { Office } from '@/layouts/Office';
import type { Kind, Medicine } from '@/lib/animals';
import { kindNames } from '@/lib/farmers';
import { Button } from '@/ui/Button';
import { Field } from '@/ui/Field';
import { Panel } from '@/ui/Panel';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';
import { PictureChooser } from '@/ui/TrainingParts';

const typeNames = { eggs: 'For eggs', meat: 'For meat', fish: 'Fish' };

function Form({
	one,
	farms,
	names,
	onClose,
}: {
	one: Kind | null;
	farms: string[];
	names: Record<string, string>;
	onClose: () => void;
}) {
	const [data, setData] = useState({
		picture: one?.picture ?? ('hen' as PictureName),
		name: one?.name ?? { en: '' },
		farm: one?.farm ?? 'eggs',
		type: one?.type ?? 'eggs',
		layFrom: String(one?.layFrom ?? ''),
		layUntil: String(one?.layUntil ?? ''),
		layBest: String(one?.layBest ?? ''),
		layLast: String(one?.layLast ?? ''),
		readyWeeks: String(one?.readyWeeks ?? ''),
		kgEach: String(one?.kgEach ?? ''),
		deathsLimit: String(one?.deathsLimit ?? ''),
	});
	const [plan, setPlan] = useState(
		(one?.plan ?? []).map((row, key) => ({ key, day: String(row.day), name: row.name })),
	);
	const [language, setLanguage] = useState('en');
	const [errors, setErrors] = useState<Record<string, string>>({});
	const change = (more: Partial<typeof data>) => setData({ ...data, ...more });
	const save = (event: FormEvent) => {
		event.preventDefault();
		const options = { preserveScroll: true, onSuccess: onClose, onError: setErrors };
		const dot = (text: string) => text.replace(',', '.');
		const body = {
			...data,
			kgEach: dot(data.kgEach),
			deathsLimit: dot(data.deathsLimit),
			plan: plan.map(({ day, name }) => ({ day, name })),
		};
		if (one) router.put(`/hq/animals/list/${one.id}`, body, options);
		else router.post('/hq/animals/list', body, options);
	};
	const select = 'min-h-14 w-full rounded-xl border-2 border-soil-soft bg-white px-3 text-lg font-normal';
	const ask = (
		key: 'layFrom' | 'layUntil' | 'layBest' | 'layLast' | 'readyWeeks' | 'kgEach' | 'deathsLimit',
		label: string,
	) => (
		<Field
			label={label}
			inputMode="decimal"
			value={data[key]}
			onChange={(event) => change({ [key]: event.target.value })}
			error={errors[key]}
		/>
	);
	const broken = Object.entries(errors).find(([key]) => key.startsWith('plan'))?.[1];
	return (
		<Panel title={one ? 'Change' : 'New animals'} onClose={onClose}>
			<form onSubmit={save} className="grid gap-5">
				<div className="flex items-end gap-3">
					<PictureChooser label="Animal" value={data.picture} onChange={(picture) => change({ picture })} />
					<label className="grid flex-1 gap-1.5 font-semibold">
						Language
						<select value={language} onChange={(event) => setLanguage(event.target.value)} className={select}>
							{Object.entries(names).map(([code, name]) => (
								<option key={code} value={code}>
									{name}
								</option>
							))}
						</select>
					</label>
				</div>
				<Field
					label={language === 'en' ? 'Name' : (data.name.en ?? '')}
					value={data.name[language] ?? ''}
					onChange={(event) => change({ name: { ...data.name, [language]: event.target.value } })}
					error={errors['name.en']}
				/>
				<div className="grid grid-cols-2 gap-3">
					<label className="grid gap-1.5 font-semibold">
						What for
						<select
							value={data.type}
							onChange={(event) => change({ type: event.target.value as Kind['type'] })}
							className={select}
						>
							{Object.entries(typeNames).map(([key, name]) => (
								<option key={key} value={key}>
									{name}
								</option>
							))}
						</select>
					</label>
					<label className="grid gap-1.5 font-semibold">
						Belongs to
						<select
							value={data.farm}
							onChange={(event) => change({ farm: event.target.value })}
							className={select}
						>
							{farms.map((key) => (
								<option key={key} value={key}>
									{kindNames[key]}
								</option>
							))}
						</select>
					</label>
				</div>
				{data.type === 'eggs' ? (
					<>
						{ask('layFrom', 'They lay from week')}
						{ask('layUntil', 'until week')}
						{ask('layBest', 'Eggs a day from 100 hens, at their best')}
						{ask('layLast', 'Eggs a day from 100 hens, at the end')}
					</>
				) : (
					<>
						{ask('readyWeeks', 'Big enough after how many weeks?')}
						{ask('kgEach', 'How many kg is one?')}
					</>
				)}
				{ask('deathsLimit', 'Warn when more than this die from 100 in a week')}
				<fieldset className="grid gap-3 rounded-3xl bg-mist p-4">
					<legend className="float-left mb-1 text-lg font-bold">Vaccine plan</legend>
					<p>Only from a vet. We never fill it in.</p>
					{plan.map((row, n) => (
						<div key={row.key} className="grid grid-cols-[92px_1fr_44px] items-end gap-2">
							<Field
								label="Day of life"
								inputMode="numeric"
								value={row.day}
								onChange={(event) =>
									setPlan(plan.map((other, at) => (at === n ? { ...row, day: event.target.value } : other)))
								}
							/>
							<Field
								label="Vaccine"
								value={row.name}
								onChange={(event) =>
									setPlan(plan.map((other, at) => (at === n ? { ...row, name: event.target.value } : other)))
								}
							/>
							<button
								type="button"
								aria-label={`Take ${row.name || 'this vaccine'} away`}
								onClick={() => setPlan(plan.filter((other) => other !== row))}
								className="mb-1.5 grid size-11 place-items-center rounded-xl hover:bg-line"
							>
								<Trash2 size={20} aria-hidden="true" />
							</button>
						</div>
					))}
					{broken && (
						<p role="alert" className="font-semibold text-tomato-dark">
							{broken}
						</p>
					)}
					<Button
						tone="quiet"
						icon={Plus}
						onClick={() => setPlan([...plan, { key: Date.now(), day: '', name: '' }])}
					>
						Add a vaccine
					</Button>
				</fieldset>
				<Button type="submit" large icon={Check}>
					Save
				</Button>
			</form>
		</Panel>
	);
}

export default function Catalogue({
	kinds,
	medicines,
	farms,
	names,
	person,
}: {
	kinds: Kind[];
	medicines: Required<Medicine>[];
	farms: string[];
	names: Record<string, string>;
	person: string;
}) {
	const [form, setForm] = useState<Kind | 'new' | null>(null);
	const [asking, setAsking] = useState<Kind | null>(null);
	const [checkedBy, setCheckedBy] = useState(person);
	const empty = { name: '', waitEggs: '', waitMeat: '' };
	const [medicine, setMedicine] = useState(empty);
	const [errors, setErrors] = useState<Record<string, string>>({});
	const drafts = kinds.filter((one) => !one.open).length;
	return (
		<Office
			title="Animals and medicines"
			lead={
				drafts > 0
					? `${drafts} ${drafts === 1 ? 'is a draft' : 'are drafts'}. Somebody who knows animals checks the numbers first.`
					: 'These numbers tell farmers what to expect and when to worry.'
			}
		>
			<div className="mb-6 flex flex-wrap gap-3">
				<Button large icon={Plus} onClick={() => setForm('new')}>
					New animals
				</Button>
				{kinds.length === 0 && (
					<Button
						large
						tone="quiet"
						icon={BookOpen}
						onClick={() => router.post('/hq/animals/start', {}, { preserveScroll: true })}
					>
						Start with 6 ready kinds
					</Button>
				)}
			</div>
			<ul className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
				{kinds.map((one) => (
					<li key={one.id} className="flex flex-col rounded-[28px] border-2 border-line p-5">
						<div className="flex items-center gap-4">
							<span className="grid size-22 flex-none place-items-center rounded-3xl bg-maize-soft">
								<Picture name={one.picture} size={68} />
							</span>
							<div className="min-w-0">
								<h2 className="mb-1.5 text-xl">{one.name.en}</h2>
								{one.open ? <Status kind="good">Open</Status> : <Status kind="wait">Draft</Status>}
							</div>
						</div>
						<p className="mt-3 mb-4 text-lg leading-snug">
							{one.type === 'eggs'
								? `Eggs from week ${one.layFrom} to ${one.layUntil}. At best ${one.layBest} a day from 100 hens.`
								: `Big enough after ${one.readyWeeks} weeks, ${one.kgEach} kg each.`}{' '}
							{one.plan.length === 0
								? 'No vaccine plan yet.'
								: `${one.plan.length} ${one.plan.length === 1 ? 'vaccine' : 'vaccines'} in the plan.`}
						</p>
						<div className="mt-auto flex flex-wrap gap-2">
							<Button tone="quiet" icon={Pencil} onClick={() => setForm(one)}>
								Change
							</Button>
							<Button
								tone={one.open ? 'quiet' : 'main'}
								icon={one.open ? EyeOff : Eye}
								onClick={() =>
									one.open
										? router.put(`/hq/animals/list/${one.id}/open`, { open: false }, { preserveScroll: true })
										: setAsking(one)
								}
							>
								{one.open ? 'Close' : 'Open'}
							</Button>
						</div>
					</li>
				))}
			</ul>

			<section className="mt-12 max-w-3xl">
				<h2 className="text-2xl">Medicines and vaccines</h2>
				<p className="mt-1 mb-4 text-lg">
					Copy the waiting days from the label. We never fill them in, and we never say how much to give.
				</p>
				<form
					className="mb-5 grid items-start gap-3 rounded-3xl bg-mist p-5 sm:grid-cols-2"
					onSubmit={(event) => {
						event.preventDefault();
						router.post('/hq/animals/medicines', medicine, {
							preserveScroll: true,
							onSuccess: () => {
								setMedicine(empty);
								setErrors({});
							},
							onError: setErrors,
						});
					}}
				>
					<div className="sm:col-span-2">
						<Field
							label="Name on the label"
							value={medicine.name}
							onChange={(event) => setMedicine({ ...medicine, name: event.target.value })}
							error={errors.name}
						/>
					</div>
					<Field
						label="Waiting days for eggs"
						inputMode="numeric"
						value={medicine.waitEggs}
						onChange={(event) =>
							setMedicine({ ...medicine, waitEggs: event.target.value.replace(/\D/g, '') })
						}
						error={errors.waitEggs}
					/>
					<Field
						label="Waiting days for meat"
						inputMode="numeric"
						value={medicine.waitMeat}
						onChange={(event) =>
							setMedicine({ ...medicine, waitMeat: event.target.value.replace(/\D/g, '') })
						}
						error={errors.waitMeat}
					/>
					<Button type="submit" large icon={Plus}>
						Add
					</Button>
				</form>
				<ul className="grid gap-2">
					{medicines.map((one) => (
						<li
							key={one.id}
							className="flex items-center gap-3 rounded-2xl border-2 border-line px-4 py-2 text-lg leading-tight"
						>
							<Picture name="medicine" size={34} />
							<span className="min-w-0 flex-1">
								<span className="block font-semibold">{one.name}</span>
								Eggs {one.waitEggs} days, meat {one.waitMeat} days
							</span>
							<button
								type="button"
								aria-label={`Take ${one.name} off the list`}
								onClick={() => router.delete(`/hq/animals/medicines/${one.id}`, { preserveScroll: true })}
								className="grid size-11 shrink-0 place-items-center rounded-xl hover:bg-mist"
							>
								<Trash2 size={20} aria-hidden="true" />
							</button>
						</li>
					))}
				</ul>
			</section>

			{form && (
				<Form one={form === 'new' ? null : form} farms={farms} names={names} onClose={() => setForm(null)} />
			)}
			{asking && (
				<Panel title={`Who checked ${asking.name.en?.toLowerCase()}?`} onClose={() => setAsking(null)}>
					<form
						className="grid gap-4"
						onSubmit={(event) => {
							event.preventDefault();
							router.put(
								`/hq/animals/list/${asking.id}/open`,
								{ open: true, checkedBy },
								{ preserveScroll: true, onSuccess: () => setAsking(null) },
							);
						}}
					>
						<p className="text-lg">These numbers decide when a farmer is warned.</p>
						<Field
							label="Name of a person who knows these animals"
							required
							value={checkedBy}
							onChange={(event) => setCheckedBy(event.target.value)}
						/>
						<Button type="submit" large icon={Eye}>
							Open
						</Button>
					</form>
				</Panel>
			)}
		</Office>
	);
}
