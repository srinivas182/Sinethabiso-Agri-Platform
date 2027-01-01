import { Link, router } from '@inertiajs/react';
import { ArrowLeft, Camera, Check, Hand, MapPin, Plus, Trash2, TriangleAlert } from 'lucide-react';
import { type FormEvent, type ReactNode, useState } from 'react';
import { Office } from '@/layouts/Office';
import {
	type Crop,
	care,
	kilos,
	type Planting,
	type Plot,
	problems,
	type Spray,
	shortDay,
	stage,
} from '@/lib/crops';
import { Button } from '@/ui/Button';
import { Field } from '@/ui/Field';
import { GrowRing } from '@/ui/GrowRing';
import { Panel } from '@/ui/Panel';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';

type Open =
	| { what: 'plot' }
	| { what: 'plant' }
	| { what: 'care' | 'harvest' | 'problem' | 'change' | 'end'; one: Planting };
interface Props {
	farmer: { id: string; name: string; area: string };
	farm: { plots: Plot[]; plantings: Planting[] };
	crops: Crop[];
	sprays: Spray[];
	write: boolean;
	today: string;
}

/** Shows the first problem of an answer, and closes when it is saved. */
function useSend(onClose: () => void) {
	const [errors, setErrors] = useState<Record<string, string>>({});
	const [busy, setBusy] = useState(false);
	const send = (url: string, data: Record<string, unknown>, method: 'post' | 'put' = 'post') =>
		router[method](url, data as never, {
			preserveScroll: true,
			forceFormData: Object.values(data).some((one) => one instanceof File),
			onStart: () => setBusy(true),
			onFinish: () => setBusy(false),
			onSuccess: onClose,
			onError: setErrors,
		});
	return { errors, busy, send };
}
const Choice = ({
	on,
	onClick,
	children,
	label,
}: {
	on: boolean;
	onClick: () => void;
	children: ReactNode;
	label?: string;
}) => (
	<button
		type="button"
		aria-pressed={on}
		aria-label={label}
		onClick={onClick}
		className={`flex min-h-28 flex-col items-center justify-center gap-1.5 rounded-3xl border-4 p-2 text-center font-bold leading-tight ${on ? 'border-spinach bg-spinach-soft' : 'border-line bg-white'}`}
	>
		{children}
	</button>
);

function PlotForm({ farmer, onClose }: { farmer: string; onClose: () => void }) {
	const { errors, busy, send } = useSend(onClose);
	const [name, setName] = useState('');
	const [m2, setM2] = useState('');
	return (
		<Panel title="New plot" onClose={onClose}>
			<form
				className="grid gap-5"
				onSubmit={(event) => {
					event.preventDefault();
					send(`/hq/farmers/${farmer}/plots`, { name, m2: m2 || null });
				}}
			>
				<Field
					label="How does the farmer call it?"
					placeholder="By the river"
					value={name}
					onChange={(event) => setName(event.target.value)}
					error={errors.name}
				/>
				<Field
					label="How big, in square metres?"
					inputMode="numeric"
					value={m2}
					onChange={(event) => setM2(event.target.value.replace(/\D/g, ''))}
					help="A soccer field is about 7000. It can stay empty: the field app measures it when you walk around."
					error={errors.m2}
				/>
				<Button type="submit" large icon={Check} busy={busy}>
					Save the plot
				</Button>
			</form>
		</Panel>
	);
}

function PlantForm({ props, onClose }: { props: Props; onClose: () => void }) {
	const { errors, busy, send } = useSend(onClose);
	const open = props.crops.filter((one) => one.open);
	const [crop, setCrop] = useState<Crop | null>(null);
	const [plot, setPlot] = useState(props.farm.plots.length === 1 ? (props.farm.plots[0]?.id ?? '') : '');
	const [day, setDay] = useState(props.today);
	const [plants, setPlants] = useState('');
	const [rows, setRows] = useState('');
	const [variety, setVariety] = useState('');
	const count = (inRow: string, inRows: string) => {
		setRows(inRows);
		if (Number(inRow) && Number(inRows)) setPlants(String(Number(inRow) * Number(inRows)));
	};
	const [inRow, setInRow] = useState('');
	const save = (event: FormEvent) => {
		event.preventDefault();
		send(`/hq/farmers/${props.farmer.id}/plantings`, {
			crop: crop?.id ?? '',
			plot: plot || null,
			day,
			plants: plants || null,
			variety: variety || null,
		});
	};
	const number = (text: string) => text.replace(/\D/g, '');
	return (
		<Panel title={crop ? `New ${crop.name.en?.toLowerCase()}` : 'What was planted?'} onClose={onClose}>
			{!crop ? (
				<div className="grid grid-cols-2 gap-2.5 sm:grid-cols-3">
					{open.length === 0 && (
						<p className="col-span-full text-lg">No crop is open yet. Ask the programme administrator.</p>
					)}
					{open.map((one) => (
						<Choice key={one.id} on={false} onClick={() => setCrop(one)}>
							<Picture name={one.picture} size={62} />
							{one.name.en}
						</Choice>
					))}
				</div>
			) : (
				<form className="grid gap-5" onSubmit={save}>
					{props.farm.plots.length > 0 && (
						<label className="grid gap-1.5 text-lg font-semibold">
							Which plot?
							<select
								value={plot}
								onChange={(event) => setPlot(event.target.value)}
								className="min-h-14 rounded-xl border-2 border-soil-soft bg-white px-3 font-normal"
							>
								<option value="">I do not know</option>
								{props.farm.plots.map((one) => (
									<option key={one.id} value={one.id}>
										{one.name}
									</option>
								))}
							</select>
						</label>
					)}
					<Field
						label={crop.kind === 'tree' ? 'When were the trees planted?' : 'Which day?'}
						type="date"
						max={props.today}
						value={day}
						onChange={(event) => setDay(event.target.value)}
						error={errors.day}
					/>
					{crop.kind === 'crop' && (
						<div className="grid grid-cols-2 gap-3">
							<Field
								label="Rows"
								inputMode="numeric"
								value={rows}
								onChange={(event) => count(inRow, number(event.target.value))}
							/>
							<Field
								label="In each row"
								inputMode="numeric"
								value={inRow}
								onChange={(event) => {
									setInRow(number(event.target.value));
									count(number(event.target.value), rows);
								}}
							/>
						</div>
					)}
					<Field
						label={crop.kind === 'tree' ? 'How many trees?' : 'How many plants?'}
						inputMode="numeric"
						value={plants}
						onChange={(event) => setPlants(number(event.target.value))}
						help="Without a number we cannot say how much harvest comes."
						error={errors.plants}
					/>
					<Field
						label="Variety, if it is on the packet"
						value={variety}
						onChange={(event) => setVariety(event.target.value)}
						error={errors.variety}
					/>
					<Button type="submit" large icon={Check} busy={busy}>
						Save
					</Button>
				</form>
			)}
		</Panel>
	);
}

function CareForm({ one, props, onClose }: { one: Planting; props: Props; onClose: () => void }) {
	const { errors, busy, send } = useSend(onClose);
	const [kind, setKind] = useState('');
	const [day, setDay] = useState(props.today);
	const [spray, setSpray] = useState('');
	const [wait, setWait] = useState('');
	return (
		<Panel title="What was done?" onClose={onClose}>
			<form
				className="grid gap-5"
				onSubmit={(event) => {
					event.preventDefault();
					send(`/hq/plantings/${one.id}/care`, kind === 'spray' ? { kind, day, spray, wait } : { kind, day });
				}}
			>
				<div className="grid grid-cols-3 gap-2.5">
					{['water', 'feed', 'weed', 'prune', 'spray'].map((key) => (
						<Choice key={key} on={kind === key} onClick={() => setKind(key)}>
							<Picture name={care[key]?.picture ?? 'can'} size={56} />
							{care[key]?.name}
						</Choice>
					))}
				</div>
				{kind === 'spray' && (
					<div className="grid gap-4 rounded-3xl bg-tomato-soft p-4">
						{props.sprays.length > 0 && (
							<label className="grid gap-1.5 text-lg font-semibold">
								Which spray?
								<select
									value={props.sprays.some((row) => row.name === spray) ? spray : ''}
									onChange={(event) => {
										setSpray(event.target.value);
										setWait(String(props.sprays.find((row) => row.name === event.target.value)?.wait ?? ''));
									}}
									className="min-h-14 rounded-xl border-2 border-soil-soft bg-white px-3 font-normal"
								>
									<option value="">Another one</option>
									{props.sprays.map((row) => (
										<option key={row.name}>{row.name}</option>
									))}
								</select>
							</label>
						)}
						<Field
							label="Name on the bottle"
							value={spray}
							onChange={(event) => setSpray(event.target.value)}
							error={errors.spray}
						/>
						<Field
							label="Waiting days on the bottle"
							inputMode="numeric"
							value={wait}
							onChange={(event) => setWait(event.target.value.replace(/\D/g, ''))}
							help="So many days nobody may pick, eat or sell it."
							error={errors.wait}
						/>
					</div>
				)}
				<Field
					label="Which day?"
					type="date"
					max={props.today}
					value={day}
					onChange={(event) => setDay(event.target.value)}
					error={errors.day}
				/>
				{errors.kind && (
					<p role="alert" className="font-semibold text-tomato-dark">
						{errors.kind}
					</p>
				)}
				<Button type="submit" large icon={Check} busy={busy}>
					Save
				</Button>
			</form>
		</Panel>
	);
}

function HarvestForm({ one, today, onClose }: { one: Planting; today: string; onClose: () => void }) {
	const { errors, busy, send } = useSend(onClose);
	const [kg, setKg] = useState('');
	const [day, setDay] = useState(today);
	const early = one.safe !== null && day < one.safe;
	return (
		<Panel title="What was picked?" onClose={onClose}>
			<form
				className="grid gap-5"
				onSubmit={(event) => {
					event.preventDefault();
					send(`/hq/plantings/${one.id}/harvest`, { kg: kg.replace(',', '.'), day });
				}}
			>
				{early && one.safe && (
					<p className="flex gap-3 rounded-3xl bg-tomato p-5 text-lg font-bold text-white">
						<TriangleAlert size={28} aria-hidden="true" className="flex-none" />
						There is spray on it until {shortDay(one.safe)}. Do not eat or sell it. Write it down if it was
						picked already.
					</p>
				)}
				<Field
					label="How many kg?"
					inputMode="decimal"
					value={kg}
					onChange={(event) => setKg(event.target.value)}
					error={errors.kg}
				/>
				<Field
					label="Which day?"
					type="date"
					max={today}
					value={day}
					onChange={(event) => setDay(event.target.value)}
					error={errors.day}
				/>
				<Button type="submit" large icon={Check} busy={busy} tone={early ? 'danger' : 'main'}>
					{early ? 'It was picked too early' : 'Save the harvest'}
				</Button>
			</form>
		</Panel>
	);
}

function ProblemForm({ one, onClose }: { one: Planting; onClose: () => void }) {
	const { errors, busy, send } = useSend(onClose);
	const [kind, setKind] = useState('');
	const [note, setNote] = useState('');
	const [photo, setPhoto] = useState<File | null>(null);
	return (
		<Panel title="What is wrong?" onClose={onClose}>
			<form
				className="grid gap-5"
				onSubmit={(event) => {
					event.preventDefault();
					send(`/hq/plantings/${one.id}/problem`, { kind, note: note || null, ...(photo ? { photo } : {}) });
				}}
			>
				<div className="grid grid-cols-3 gap-2.5">
					{['worms', 'spots', 'dry', 'weeds', 'animals', 'other'].map((key) => (
						<Choice key={key} on={kind === key} onClick={() => setKind(key)}>
							<Picture name={problems[key]?.picture ?? 'call'} size={56} />
							{problems[key]?.name}
						</Choice>
					))}
				</div>
				<label className="flex min-h-14 cursor-pointer items-center justify-center gap-3 rounded-xl bg-soil px-4 text-lg font-semibold text-white has-focus-visible:outline-3 has-focus-visible:outline-water">
					{photo ? <Check size={24} aria-hidden="true" /> : <Camera size={24} aria-hidden="true" />}
					{photo ? 'The photo is ready' : 'Photo of the plant'}
					<input
						type="file"
						accept="image/*"
						capture="environment"
						className="sr-only"
						onChange={(event) => setPhoto(event.target.files?.[0] ?? null)}
					/>
				</label>
				<Field
					label="More words, if you like"
					value={note}
					onChange={(event) => setNote(event.target.value)}
					error={errors.note ?? errors.photo ?? errors.kind}
				/>
				<Button type="submit" large icon={Check} busy={busy}>
					Ask for help
				</Button>
			</form>
		</Panel>
	);
}

function ChangeForm({ one, onClose }: { one: Planting; onClose: () => void }) {
	const { errors, busy, send } = useSend(onClose);
	const [plants, setPlants] = useState(String(one.plants ?? ''));
	const [lost, setLost] = useState(one.lost);
	return (
		<Panel title="Change" onClose={onClose}>
			<form
				className="grid gap-5"
				onSubmit={(event) => {
					event.preventDefault();
					send(`/hq/plantings/${one.id}`, { plants: plants || null, lost }, 'put');
				}}
			>
				<Field
					label="How many plants or trees?"
					inputMode="numeric"
					value={plants}
					onChange={(event) => setPlants(event.target.value.replace(/\D/g, ''))}
					error={errors.plants}
				/>
				<fieldset>
					<legend className="mb-2 text-lg font-semibold">How much is lost?</legend>
					<div className="grid grid-cols-3 gap-2">
						{[
							[0, 'Nothing'],
							[25, 'A little'],
							[50, 'Half'],
							[75, 'Most'],
							[100, 'All'],
						].map(([value, name]) => (
							<button
								key={name}
								type="button"
								aria-pressed={lost === value}
								onClick={() => setLost(Number(value))}
								className={`min-h-14 rounded-xl border-2 text-lg font-semibold ${lost === value ? 'border-soil bg-soil text-white' : 'border-line'}`}
							>
								{name}
							</button>
						))}
					</div>
				</fieldset>
				<Button type="submit" large icon={Check} busy={busy}>
					Save
				</Button>
			</form>
		</Panel>
	);
}

function EndForm({ one, onClose }: { one: Planting; onClose: () => void }) {
	const { busy, send } = useSend(onClose);
	return (
		<Panel title="Why does it end?" onClose={onClose}>
			<div className="grid gap-3">
				{[
					['finished', 'The harvest is finished'],
					['lost', 'Everything is lost'],
					['mistake', 'It was written down by mistake'],
				].map(([reason, name]) => (
					<Button
						key={reason}
						large
						tone="quiet"
						busy={busy}
						onClick={() => send(`/hq/plantings/${one.id}/end`, { reason })}
					>
						{name}
					</Button>
				))}
			</div>
		</Panel>
	);
}

export default function Farm(props: Props) {
	const { farmer, farm, crops, write, today } = props;
	const [open, setOpen] = useState<Open | null>(null);
	const close = () => setOpen(null);
	const crop = (one: Planting) => crops.find((row) => row.id === one.crop);
	const ready = farm.plantings.filter((one) => stage(one, today).now && !one.safe).length;
	const waiting = farm.plantings.filter((one) => one.safe).length;
	return (
		<Office
			title={`Farm of ${farmer.name}`}
			lead={
				farm.plantings.length === 0
					? 'Nothing grows here yet.'
					: waiting > 0
						? `${waiting} must wait because of a spray. ${ready} can be picked.`
						: `${farm.plantings.length} ${farm.plantings.length === 1 ? 'thing grows' : 'things grow'} here. ${ready} can be picked now.`
			}
		>
			<Link
				href={`/hq/farmers/${farmer.id}`}
				className="mb-5 inline-flex min-h-11 items-center gap-2 font-semibold underline underline-offset-4"
			>
				<ArrowLeft size={20} aria-hidden="true" />
				{farmer.name}
			</Link>
			{write && (
				<div className="mb-7 flex flex-wrap gap-3">
					<Button large icon={Plus} onClick={() => setOpen({ what: 'plant' })}>
						Write a planting
					</Button>
					<Button large tone="quiet" icon={Plus} onClick={() => setOpen({ what: 'plot' })}>
						Add a plot
					</Button>
				</div>
			)}
			{farm.plots.length > 0 && (
				<ul className="mb-7 flex flex-wrap gap-3">
					{farm.plots.map((one) => (
						<li key={one.id} className="flex items-center gap-3 rounded-2xl bg-mist py-2.5 pr-3 pl-3">
							<Picture name="plot" size={46} />
							<span className="leading-tight">
								<span className="block text-lg font-bold">{one.name}</span>
								<span className="flex items-center gap-1">
									{one.m2 ? `${one.m2.toLocaleString('en-ZA')} m²` : 'Size not known'}
									{one.walked && <MapPin size={17} aria-label="Measured by walking" />}
								</span>
							</span>
							{write && !farm.plantings.some((row) => row.plot === one.id) && (
								<button
									type="button"
									aria-label={`Take ${one.name} off the list`}
									onClick={() =>
										router.delete(`/hq/farmers/${farmer.id}/plots/${one.id}`, { preserveScroll: true })
									}
									className="grid size-11 place-items-center rounded-xl hover:bg-line"
								>
									<Trash2 size={19} aria-hidden="true" />
								</button>
							)}
						</li>
					))}
				</ul>
			)}
			{farm.plantings.length === 0 && (
				<div className="grid place-items-center gap-3 rounded-3xl bg-mist p-10 text-center">
					<Picture name="seed" size={120} />
					<p className="text-xl font-bold">Write down what was planted, and we tell you when it is ready.</p>
				</div>
			)}
			<ul className="grid gap-5 lg:grid-cols-2">
				{farm.plantings.map((one) => {
					const { part, now, over, left } = stage(one, today);
					const kind = crop(one);
					const act = (what: 'care' | 'harvest' | 'problem' | 'change' | 'end', name: string) => (
						<button
							type="button"
							onClick={() => setOpen({ what, one })}
							className="min-h-12 rounded-xl border-2 border-soil bg-white px-4 font-semibold hover:bg-mist"
						>
							{name}
						</button>
					);
					return (
						<li
							key={one.id}
							className={`rounded-[32px] p-5 ${one.safe ? 'bg-tomato-soft' : now ? 'bg-spinach-soft' : 'bg-maize-soft'}`}
						>
							<div className="flex items-center gap-4">
								<GrowRing
									picture={kind?.picture ?? 'spinach'}
									part={part}
									look={one.safe ? 'wait' : now ? 'ready' : 'grows'}
									size={112}
								/>
								<div className="min-w-0 flex-1">
									<h2 className="text-2xl">
										{kind?.name.en}
										{one.variety && `, ${one.variety}`}
									</h2>
									<p className="flex items-start gap-1.5 text-lg font-bold leading-snug">
										{one.safe && (
											<Hand size={22} aria-hidden="true" className="mt-0.5 flex-none text-tomato" />
										)}
										{one.safe
											? `Do not pick before ${shortDay(one.safe)}`
											: now
												? 'Ready to pick'
												: over
													? 'The harvest time is over'
													: left === null
														? 'Growing'
														: left > 13
															? `${Math.round(left / 7)} weeks to go`
															: `${left} days to go`}
									</p>
									<p>
										{one.plants
											? `${one.plants.toLocaleString('en-ZA')} ${kind?.kind === 'tree' ? 'trees' : 'plants'}`
											: 'Number of plants not known'}
										{one.lost > 0 && `, ${one.lost}% lost`}
									</p>
									<p>
										{kilos(one.kg)} picked
										{one.expected !== null && ` of about ${kilos(one.expected)}`}
									</p>
								</div>
							</div>
							{one.problems.map((row) => (
								<div key={row.id} className="mt-3 flex items-center gap-3 rounded-2xl bg-white p-3">
									{row.photo ? (
										<a href={`/hq/crops/problems/${row.id}/photo`} target="_blank" rel="noreferrer">
											<img
												src={`/hq/crops/problems/${row.id}/photo`}
												alt={`Photo: ${problems[row.kind]?.name}`}
												className="size-16 rounded-2xl bg-mist object-cover"
											/>
										</a>
									) : (
										<Picture name={problems[row.kind]?.picture ?? 'call'} size={40} />
									)}
									<p className="min-w-0 flex-1 leading-snug">
										<strong>{problems[row.kind]?.name}</strong>
										{row.answer && `. ${row.by}: ${row.answer}`}
									</p>
									<Status kind={row.open ? (row.answer ? 'good' : 'wait') : 'good'}>
										{row.open ? (row.answer ? 'Answered' : 'Waiting') : 'Solved'}
									</Status>
								</div>
							))}
							{write && (
								<div className="mt-4 flex flex-wrap gap-2">
									{act('harvest', 'Picked')}
									{act('care', 'Care')}
									{act('problem', 'Problem')}
									{act('change', 'Change')}
									{act('end', 'Finish')}
								</div>
							)}
							{one.diary.length > 0 && (
								<ul className="mt-4 grid gap-1">
									{one.diary.map((row, n) => (
										// biome-ignore lint/suspicious/noArrayIndexKey: two jobs on one day can be the same
										<li key={n} className="flex items-center gap-3">
											<Picture name={care[row.kind]?.picture ?? 'can'} size={30} />
											<span className="flex-1 leading-snug">
												{row.kind === 'harvest' ? `${kilos(row.kg ?? 0)} picked` : care[row.kind]?.name}
												{row.spray && `: ${row.spray}`}
												{row.early && ', too early'}
											</span>
											<span>{shortDay(row.day)}</span>
										</li>
									))}
								</ul>
							)}
						</li>
					);
				})}
			</ul>
			{open?.what === 'plot' && <PlotForm farmer={farmer.id} onClose={close} />}
			{open?.what === 'plant' && <PlantForm props={props} onClose={close} />}
			{open?.what === 'care' && <CareForm one={open.one} props={props} onClose={close} />}
			{open?.what === 'harvest' && <HarvestForm one={open.one} today={today} onClose={close} />}
			{open?.what === 'problem' && <ProblemForm one={open.one} onClose={close} />}
			{open?.what === 'change' && <ChangeForm one={open.one} onClose={close} />}
			{open?.what === 'end' && <EndForm one={open.one} onClose={close} />}
		</Office>
	);
}
