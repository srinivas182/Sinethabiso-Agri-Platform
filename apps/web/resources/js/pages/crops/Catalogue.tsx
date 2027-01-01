import { router } from '@inertiajs/react';
import { BookOpen, Check, Eye, EyeOff, Pencil, Plus, Trash2 } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import type { PictureName } from '@/art/art';
import { Office } from '@/layouts/Office';
import type { Crop, Spray } from '@/lib/crops';
import { kindNames } from '@/lib/farmers';
import { months } from '@/lib/training';
import { Button } from '@/ui/Button';
import { Field } from '@/ui/Field';
import { Panel } from '@/ui/Panel';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';
import { MonthChips, PictureChooser } from '@/ui/TrainingParts';

function Form({
	one,
	kinds,
	names,
	onClose,
}: {
	one: Crop | null;
	kinds: string[];
	names: Record<string, string>;
	onClose: () => void;
}) {
	const [data, setData] = useState({
		picture: one?.picture ?? ('spinach' as PictureName),
		name: one?.name ?? { en: '' },
		farm: one?.farm ?? 'vegetables',
		kind: one?.kind ?? 'crop',
		days: String(one?.days ?? ''),
		weeks: String(one?.weeks ?? ''),
		fullAfterYears: String(one?.fullAfterYears ?? ''),
		kgPerPlant: String(one?.kgPerPlant ?? ''),
		months: one?.months ?? [],
		harvestMonths: one?.harvestMonths ?? [],
	});
	const [language, setLanguage] = useState('en');
	const [errors, setErrors] = useState<Record<string, string>>({});
	const change = (more: Partial<typeof data>) => setData({ ...data, ...more });
	const tree = data.kind === 'tree';
	const save = (event: FormEvent) => {
		event.preventDefault();
		const options = { preserveScroll: true, onSuccess: onClose, onError: setErrors };
		const body = { ...data, kgPerPlant: data.kgPerPlant.replace(',', '.') };
		if (one) router.put(`/hq/crops/list/${one.id}`, body, options);
		else router.post('/hq/crops/list', body, options);
	};
	const select = 'min-h-14 w-full rounded-xl border-2 border-soil-soft bg-white px-3 text-lg font-normal';
	return (
		<Panel title={one ? 'Change the crop' : 'New crop'} onClose={onClose}>
			<form onSubmit={save} className="grid gap-5">
				<div className="flex items-end gap-3">
					<PictureChooser label="Crop" value={data.picture} onChange={(picture) => change({ picture })} />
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
						Kind
						<select
							value={data.kind}
							onChange={(event) => change({ kind: event.target.value as 'crop' | 'tree' })}
							className={select}
						>
							<option value="crop">Crop</option>
							<option value="tree">Tree</option>
						</select>
					</label>
					<label className="grid gap-1.5 font-semibold">
						Belongs to
						<select
							value={data.farm}
							onChange={(event) => change({ farm: event.target.value })}
							className={select}
						>
							{kinds.map((kind) => (
								<option key={kind} value={kind}>
									{kindNames[kind]}
								</option>
							))}
						</select>
					</label>
				</div>
				{tree ? (
					<>
						<MonthChips
							legend="Harvest months"
							empty="choose"
							chosen={data.harvestMonths}
							onChange={(harvestMonths) => change({ harvestMonths })}
						/>
						{errors.harvestMonths && (
							<p role="alert" className="font-semibold text-tomato-dark">
								{errors.harvestMonths}
							</p>
						)}
						<Field
							label="Full harvest after how many years?"
							inputMode="numeric"
							value={data.fullAfterYears}
							onChange={(event) => change({ fullAfterYears: event.target.value })}
							error={errors.fullAfterYears}
						/>
					</>
				) : (
					<>
						<Field
							label="Days until the first harvest"
							inputMode="numeric"
							value={data.days}
							onChange={(event) => change({ days: event.target.value })}
							error={errors.days}
						/>
						<Field
							label="It gives for how many weeks?"
							inputMode="numeric"
							value={data.weeks}
							onChange={(event) => change({ weeks: event.target.value })}
							error={errors.weeks}
						/>
						<MonthChips
							legend="Good months to plant"
							chosen={data.months}
							onChange={(chosen) => change({ months: chosen })}
						/>
					</>
				)}
				<Field
					label={`How many kg gives one ${tree ? 'tree in a year' : 'plant'}?`}
					inputMode="decimal"
					value={data.kgPerPlant}
					onChange={(event) => change({ kgPerPlant: event.target.value })}
					error={errors.kgPerPlant}
				/>
				<Button type="submit" large icon={Check}>
					Save the crop
				</Button>
			</form>
		</Panel>
	);
}

export default function Catalogue({
	crops,
	sprays,
	kinds,
	names,
	person,
}: {
	crops: Crop[];
	sprays: Required<Spray>[];
	kinds: string[];
	names: Record<string, string>;
	person: string;
}) {
	const [form, setForm] = useState<Crop | 'new' | null>(null);
	const [asking, setAsking] = useState<Crop | null>(null);
	const [checkedBy, setCheckedBy] = useState(person);
	const [spray, setSpray] = useState({ name: '', wait: '' });
	const [errors, setErrors] = useState<Record<string, string>>({});
	const drafts = crops.filter((one) => !one.open).length;
	return (
		<Office
			title="Crops and sprays"
			lead={
				drafts > 0
					? `${drafts} ${drafts === 1 ? 'crop is a draft' : 'crops are drafts'}. Somebody who knows farming checks the numbers first.`
					: 'These numbers tell farmers when to pick.'
			}
		>
			<div className="mb-6 flex flex-wrap gap-3">
				<Button large icon={Plus} onClick={() => setForm('new')}>
					New crop
				</Button>
				{crops.length === 0 && (
					<Button
						large
						tone="quiet"
						icon={BookOpen}
						onClick={() => router.post('/hq/crops/start', {}, { preserveScroll: true })}
					>
						Start with 12 ready crops
					</Button>
				)}
			</div>
			<ul className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
				{crops.map((one) => (
					<li key={one.id} className="flex flex-col rounded-[28px] border-2 border-line p-5">
						<div className="flex items-center gap-4">
							<span className="grid size-22 flex-none place-items-center rounded-3xl bg-maize">
								<Picture name={one.picture} size={64} />
							</span>
							<div className="min-w-0">
								<h2 className="mb-1.5 text-xl">{one.name.en}</h2>
								{one.open ? <Status kind="good">Open</Status> : <Status kind="wait">Draft</Status>}
							</div>
						</div>
						<p className="mt-3 mb-4 text-lg leading-snug">
							{one.kind === 'tree'
								? `Gives in ${one.harvestMonths.map((month) => months[month - 1]).join(', ')}. Full after ${one.fullAfterYears} years.`
								: `First harvest after ${one.days} days, for ${one.weeks} weeks.`}{' '}
							{one.kgPerPlant !== null &&
								`${one.kgPerPlant} kg from one ${one.kind === 'tree' ? 'tree' : 'plant'}.`}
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
										? router.put(`/hq/crops/list/${one.id}/open`, { open: false }, { preserveScroll: true })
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
				<h2 className="text-2xl">Sprays</h2>
				<p className="mt-1 mb-4 text-lg">
					Copy the waiting days from the label of the bottle. We never fill them in for you.
				</p>
				<form
					className="mb-5 grid items-start gap-3 rounded-3xl bg-mist p-5 sm:grid-cols-[1fr_190px_auto]"
					onSubmit={(event) => {
						event.preventDefault();
						router.post('/hq/crops/sprays', spray, {
							preserveScroll: true,
							onSuccess: () => {
								setSpray({ name: '', wait: '' });
								setErrors({});
							},
							onError: setErrors,
						});
					}}
				>
					<Field
						label="Name on the bottle"
						value={spray.name}
						onChange={(event) => setSpray({ ...spray, name: event.target.value })}
						error={errors.name}
					/>
					<Field
						label="Waiting days"
						inputMode="numeric"
						value={spray.wait}
						onChange={(event) => setSpray({ ...spray, wait: event.target.value.replace(/\D/g, '') })}
						error={errors.wait}
					/>
					<Button type="submit" large icon={Plus} className="sm:mt-8">
						Add
					</Button>
				</form>
				<ul className="grid gap-2">
					{sprays.map((one) => (
						<li
							key={one.id}
							className="flex items-center gap-3 rounded-2xl border-2 border-line px-4 py-2 text-lg"
						>
							<Picture name="spray" size={34} />
							<span className="flex-1 font-semibold">{one.name}</span>
							{one.wait} days
							<button
								type="button"
								aria-label={`Take ${one.name} off the list`}
								onClick={() => router.delete(`/hq/crops/sprays/${one.id}`, { preserveScroll: true })}
								className="grid size-11 shrink-0 place-items-center rounded-xl hover:bg-mist"
							>
								<Trash2 size={20} aria-hidden="true" />
							</button>
						</li>
					))}
				</ul>
			</section>

			{form && (
				<Form one={form === 'new' ? null : form} kinds={kinds} names={names} onClose={() => setForm(null)} />
			)}
			{asking && (
				<Panel title={`Who checked ${asking.name.en?.toLowerCase()}?`} onClose={() => setAsking(null)}>
					<form
						className="grid gap-4"
						onSubmit={(event) => {
							event.preventDefault();
							router.put(
								`/hq/crops/list/${asking.id}/open`,
								{ open: true, checkedBy },
								{ preserveScroll: true, onSuccess: () => setAsking(null) },
							);
						}}
					>
						<p className="text-lg">Farmers and buyers count on these numbers.</p>
						<Field
							label="Name of a person who knows this crop"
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
