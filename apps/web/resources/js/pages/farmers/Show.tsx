import { Link, router, useForm, usePage } from '@inertiajs/react';
import {
	ArrowLeft,
	Award,
	Camera,
	ChevronRight,
	FileText,
	Footprints,
	IdCard,
	LockKeyhole,
	MapPin,
	Pencil,
	Phone,
	Plus,
	Printer,
	Trash2,
	TriangleAlert,
	UserRoundX,
} from 'lucide-react';
import { type FormEvent, useState } from 'react';
import type { PictureName } from '@/art/art';
import { ConsentQuestion } from '@/field/Consent';
import { Office } from '@/layouts/Office';
import type { Group } from '@/lib/animals';
import type { Planting, Plot } from '@/lib/crops';
import { kindNames, kindPictures, purposeNames, type SmallFarmer } from '@/lib/farmers';
import type { Plants, Wish } from '@/lib/giving';
import { happenings } from '@/lib/history';
import { type FarmerMoney, rand } from '@/lib/money';
import type { Pack } from '@/lib/texts';
import type { Visit } from '@/lib/wards';
import { exact, type Slip } from '@/lib/weighing';
import { Button } from '@/ui/Button';
import { Face } from '@/ui/Face';
import { FaceChooser, KindChooser, Stepper } from '@/ui/FarmerParts';
import { Field } from '@/ui/Field';
import { GradeMark } from '@/ui/GradeMark';
import { Panel } from '@/ui/Panel';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';
import { VisitForm, VisitRow } from '@/ui/VisitParts';

interface Props {
	farmer: SmallFarmer & {
		line: string[];
		phone: string | null;
		language: string;
		languageName: string;
		idEnd: string | null;
		born: number | null;
		sex: string | null;
		adults: number | null;
		children: number | null;
		place: { latitude: number; longitude: number } | null;
		signsIn: boolean;
		since: string;
		left: string | null;
	};
	parts: {
		animals?: Group[];
		slips?: Slip[];
		visits?: Visit[];
		plants?: { wishes: Wish[]; plants: Plants[] };
		money?: FarmerMoney | null;
		farm?: { plots: Plot[]; plantings: Planting[] };
		heard?: {
			id: string;
			day: string;
			state: 'sent' | 'arrived' | 'failed';
			topic: string;
			words: string;
			example: boolean;
		}[];
		lessons?: { id: string; name: string; picture: PictureName; passed: boolean }[];
	};
	answers: Record<string, boolean>;
	purposes: string[];
	consents: { id: string; purpose: string; answer: boolean; words: string; by: string; at: string }[];
	documents: { id: string; kind: string; picture: boolean; at: string }[];
	documentKinds: Record<string, string>;
	pack: Pack;
	canWrite: boolean;
	kinds: string[];
	faces: number;
	languages: Record<string, string>;
	/** Arrives a moment after the page. */
	doubles?: SmallFarmer[];
	history: { id: string; at: string; who: string; action: string; subject: string; reason: string | null }[];
}
const day = new Intl.DateTimeFormat('en-ZA', { day: 'numeric', month: 'long', year: 'numeric' });
const time = new Intl.DateTimeFormat('en-ZA', {
	day: 'numeric',
	month: 'short',
	hour: '2-digit',
	minute: '2-digit',
});

function Change({
	farmer,
	kinds,
	faces,
	languages,
	onClose,
}: Pick<Props, 'farmer' | 'kinds' | 'faces' | 'languages'> & { onClose: () => void }) {
	const form = useForm({
		name: farmer.name,
		phone: farmer.phone ?? '',
		id_number: '',
		language: farmer.language,
		farms: farmer.farms,
		adults: farmer.adults,
		children: farmer.children,
		born: farmer.born === null ? '' : String(farmer.born),
		sex: farmer.sex ?? '',
		face: farmer.face,
	});
	const save = (event: FormEvent) => {
		event.preventDefault();
		form.put(`/hq/farmers/${farmer.id}`, { preserveScroll: true, onSuccess: onClose });
	};
	return (
		<Panel title={`Change ${farmer.name}`} onClose={onClose}>
			<form onSubmit={save} noValidate className="grid gap-5">
				<Field
					label="Name and surname"
					value={form.data.name}
					onChange={(event) => form.setData('name', event.target.value)}
					error={form.errors.name}
				/>
				<Field
					label="Phone number"
					type="tel"
					value={form.data.phone}
					onChange={(event) => form.setData('phone', event.target.value)}
					error={form.errors.phone}
				/>
				<Field
					label={farmer.idEnd ? `New ID number, if *** ${farmer.idEnd} is wrong` : 'ID number'}
					value={form.data.id_number}
					onChange={(event) => form.setData('id_number', event.target.value)}
					error={form.errors.id_number}
				/>
				<KindChooser
					kinds={kinds}
					chosen={form.data.farms}
					name={(kind) => kindNames[kind] ?? kind}
					onChange={(farms) => form.setData('farms', farms)}
				/>
				<Stepper
					label="Adults"
					value={form.data.adults}
					onChange={(adults) => form.setData('adults', adults)}
				/>
				<Stepper
					label="Children"
					value={form.data.children}
					onChange={(children) => form.setData('children', children)}
				/>
				<Field
					label="Year of birth"
					inputMode="numeric"
					maxLength={4}
					value={form.data.born}
					onChange={(event) => form.setData('born', event.target.value)}
					error={form.errors.born}
				/>
				{Object.keys(languages).length > 1 && (
					<label className="text-lg font-semibold">
						Language
						<select
							value={form.data.language}
							onChange={(event) => form.setData('language', event.target.value)}
							className="mt-1.5 block min-h-14 w-full rounded-xl border-2 border-soil-soft bg-white px-4"
						>
							{Object.entries(languages).map(([code, name]) => (
								<option key={code} value={code}>
									{name}
								</option>
							))}
						</select>
					</label>
				)}
				{!farmer.photo && (
					<FaceChooser
						amount={faces}
						chosen={form.data.face}
						onChoose={(face) => form.setData('face', face)}
					/>
				)}
				<Button type="submit" large busy={form.processing}>
					{form.processing ? 'One moment' : 'Save'}
				</Button>
			</form>
		</Panel>
	);
}

function AddPaper({
	id,
	kinds,
	onClose,
}: {
	id: string;
	kinds: Record<string, string>;
	onClose: () => void;
}) {
	const form = useForm<{ kind: string; file: File | null }>({ kind: 'id', file: null });
	return (
		<Panel title="Add a paper" onClose={onClose}>
			<div className="grid gap-5">
				<fieldset className="grid gap-2">
					<legend className="mb-2 text-lg font-semibold">What is it?</legend>
					{Object.entries(kinds).map(([key, name]) => (
						<label
							key={key}
							className="flex min-h-13 cursor-pointer items-center gap-3 rounded-xl border-2 border-line px-4 text-lg has-checked:border-soil has-checked:bg-mist"
						>
							<input
								type="radio"
								name="kind"
								checked={form.data.kind === key}
								onChange={() => form.setData('kind', key)}
								className="size-6 accent-soil"
							/>
							{name}
						</label>
					))}
				</fieldset>
				<label className="inline-flex min-h-15 cursor-pointer items-center justify-center gap-3 rounded-2xl border-2 border-soil px-5 text-lg font-semibold has-focus-visible:outline-3 has-focus-visible:outline-water has-focus-visible:outline-offset-3">
					<Camera size={26} aria-hidden="true" />
					<span className="min-w-0 truncate">{form.data.file?.name ?? 'Take a photo or choose a file'}</span>
					<input
						type="file"
						accept="image/*,application/pdf"
						className="sr-only"
						onChange={(event) => form.setData('file', event.target.files?.[0] ?? null)}
					/>
				</label>
				{form.errors.file && (
					<p role="alert" className="font-semibold text-tomato-dark">
						{form.errors.file}
					</p>
				)}
				<Button
					large
					busy={form.processing}
					disabled={!form.data.file}
					onClick={() =>
						form.post(`/hq/farmers/${id}/papers`, {
							forceFormData: true,
							preserveScroll: true,
							onSuccess: onClose,
						})
					}
				>
					{form.processing ? 'One moment' : 'Save the paper'}
				</Button>
			</div>
		</Panel>
	);
}

function Leave({ farmer, onClose }: { farmer: Props['farmer']; onClose: () => void }) {
	const form = useForm({ left: true, reason: '' });
	const send = (event: FormEvent) => {
		event.preventDefault();
		form.post(`/hq/farmers/${farmer.id}/left`, { preserveScroll: true, onSuccess: onClose });
	};
	return (
		<Panel title={`Did ${farmer.name} leave?`} onClose={onClose}>
			<form onSubmit={send} noValidate className="grid gap-5">
				<p className="text-lg">
					The farmer disappears from the lists. Nothing is erased, and you can bring the farmer back.
				</p>
				<Field
					label="Why?"
					value={form.data.reason}
					onChange={(event) => form.setData('reason', event.target.value)}
					error={form.errors.reason}
				/>
				<Button type="submit" tone="danger" large busy={form.processing}>
					Yes, left the programme
				</Button>
			</form>
		</Panel>
	);
}

export default function Show(props: Props) {
	const {
		farmer,
		answers,
		parts,
		purposes,
		consents,
		documents,
		documentKinds,
		pack,
		canWrite,
		doubles = [],
		history,
	} = props;
	const [open, setOpen] = useState<'change' | 'paper' | 'leave' | 'ask' | 'visit' | null>(null);
	const [merging, setMerging] = useState<SmallFarmer | null>(null);
	const [erasing, setErasing] = useState<Props['documents'][number] | null>(null);
	const [problem, setProblem] = useState('');
	const [proof, setProof] = useState(false);
	const at = `/hq/farmers/${farmer.id}`;
	const { modulesOn } = usePage<{ modulesOn: string[] }>().props;
	const left = purposes.filter((purpose) => answers[purpose] === undefined);
	const fail = (errors: Record<string, string>) => setProblem(Object.values(errors)[0] ?? '');
	const answer = (purpose: string, yes: boolean) =>
		router.post(`${at}/answers`, { purpose, answer: yes }, { preserveScroll: true, preserveState: true });
	const findPlace = () =>
		navigator.geolocation?.getCurrentPosition(
			({ coords }) =>
				router.post(
					`${at}/place`,
					{ latitude: coords.latitude, longitude: coords.longitude },
					{ preserveScroll: true, onError: fail },
				),
			() => setProblem('The place was not found. Go outside and try again.'),
			{ enableHighAccuracy: true, timeout: 20_000 },
		);
	const facts = [
		farmer.born && `Born in ${farmer.born}`,
		farmer.sex && (farmer.sex === 'woman' ? 'Woman' : 'Man'),
		farmer.adults !== null && `${farmer.adults} ${farmer.adults === 1 ? 'adult' : 'adults'} at home`,
		farmer.children !== null && `${farmer.children} ${farmer.children === 1 ? 'child' : 'children'} at home`,
		`Speaks ${farmer.languageName}`,
	].filter(Boolean);

	return (
		<Office title={farmer.name}>
			<Link
				href="/hq/farmers"
				className="-mt-3 mb-5 flex min-h-11 w-fit items-center gap-2 font-semibold underline underline-offset-4"
			>
				<ArrowLeft size={20} aria-hidden="true" />
				All farmers
			</Link>
			{farmer.left && (
				<div className="mb-6 flex flex-wrap items-center justify-between gap-4 rounded-3xl bg-mist p-6">
					<h2 className="text-2xl">Left the programme on {day.format(new Date(farmer.left))}</h2>
					{canWrite && (
						<Button
							tone="strong"
							className="min-h-13"
							onClick={() => router.post(`${at}/left`, { left: false }, { preserveScroll: true })}
						>
							Bring back
						</Button>
					)}
				</div>
			)}
			{problem && (
				<p
					role="alert"
					className="mb-5 rounded-2xl bg-tomato-soft px-5 py-4 text-lg font-semibold text-tomato-dark"
				>
					{problem}
				</p>
			)}

			<section className="furrows flex flex-wrap items-center gap-6 rounded-[32px] bg-maize p-6 sm:p-8">
				<div className="relative">
					<Face face={farmer.face} photo={farmer.photo} name={farmer.name} size={138} />
					{canWrite && answers.photo && (
						<label className="absolute -right-1 -bottom-1 grid size-13 cursor-pointer place-items-center rounded-full border-4 border-maize bg-soil text-white has-focus-visible:outline-3 has-focus-visible:outline-water">
							<Camera size={23} aria-hidden="true" />
							<span className="sr-only">New photo</span>
							<input
								type="file"
								accept="image/*"
								capture="user"
								className="sr-only"
								onChange={(event) => {
									const photo = event.target.files?.[0];
									if (photo)
										router.post(
											`${at}/photo`,
											{ photo },
											{ forceFormData: true, preserveScroll: true, onError: fail },
										);
								}}
							/>
						</label>
					)}
				</div>
				<div className="min-w-0 flex-1 basis-56">
					<p className="text-2xl font-bold tracking-tight">{farmer.number}</p>
					<p className="text-lg">{farmer.line.join(', ')}</p>
					{farmer.phone && (
						<a
							href={`tel:${farmer.phone}`}
							className="mt-3 inline-flex min-h-13 items-center gap-2.5 rounded-xl bg-soil px-5 text-lg font-semibold text-white"
						>
							<Phone size={22} aria-hidden="true" />
							{farmer.phone}
						</a>
					)}
				</div>
				<ul className="flex flex-wrap gap-3">
					{farmer.farms.map((kind) => (
						<li
							key={kind}
							className="grid size-26 place-items-center content-center gap-1 rounded-2xl bg-white text-center text-sm font-semibold leading-tight"
						>
							<Picture name={kindPictures[kind] ?? 'spinach'} size={52} />
							{kindNames[kind]}
						</li>
					))}
				</ul>
			</section>

			<div className="mt-5 flex flex-wrap gap-3">
				{canWrite && !farmer.left && (
					<Button icon={Pencil} tone="quiet" className="min-h-13" onClick={() => setOpen('change')}>
						Change
					</Button>
				)}
				<Link
					href={`${at}/card`}
					className="inline-flex min-h-13 items-center gap-2.5 rounded-xl border-2 border-soil px-5 font-semibold hover:bg-mist"
				>
					<Printer size={20} aria-hidden="true" />
					Farmer card
				</Link>
				{canWrite && modulesOn.includes('privacy') && (
					<Link
						href={`${at}/rights`}
						className="inline-flex min-h-13 items-center gap-2.5 rounded-xl border-2 border-soil px-5 font-semibold hover:bg-mist"
					>
						<LockKeyhole size={20} aria-hidden="true" />
						Privacy
					</Link>
				)}
				{canWrite && !farmer.left && (
					<Button icon={UserRoundX} tone="quiet" className="min-h-13" onClick={() => setOpen('leave')}>
						Left the programme
					</Button>
				)}
			</div>

			{doubles.length > 0 && (
				<section className="mt-7 rounded-3xl border-3 border-maize p-5">
					<h2 className="flex items-center gap-2.5 text-xl">
						<TriangleAlert size={24} aria-hidden="true" />
						Maybe the same person
					</h2>
					<ul className="mt-3 grid gap-2">
						{doubles.map((one) => (
							<li key={one.id} className="flex flex-wrap items-center gap-3.5">
								<Face face={one.face} photo={one.photo} size={50} />
								<Link
									href={`/hq/farmers/${one.id}`}
									className="flex min-h-11 flex-1 basis-40 items-center text-lg font-semibold underline underline-offset-4"
								>
									{one.name}, {one.area}
								</Link>
								<Button
									tone="quiet"
									onClick={() => {
										setProblem('');
										setMerging(one);
									}}
								>
									Make one record
								</Button>
							</li>
						))}
					</ul>
				</section>
			)}

			<div className="mt-9 grid gap-x-12 gap-y-9 lg:grid-cols-2">
				<section>
					<h2 className="mb-3 text-2xl">What {farmer.name.split(' ')[0]} said</h2>
					{canWrite && left.length > 0 && (
						<div className="mb-3 flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-maize-soft p-4">
							<p className="text-lg font-semibold">
								{left.length === 1 ? 'One question is' : `${left.length} questions are`} still open
							</p>
							<Button onClick={() => setOpen('ask')}>Ask now</Button>
						</div>
					)}
					<ul>
						{purposes.map((purpose) => (
							<li
								key={purpose}
								className="flex min-h-14 items-center justify-between gap-3 border-line border-b"
							>
								<span className="text-lg">{purposeNames[purpose]}</span>
								{answers[purpose] === undefined ? (
									<Status kind="wait">Not asked</Status>
								) : answers[purpose] ? (
									<Status kind="good">Yes</Status>
								) : (
									<Status kind="none">No</Status>
								)}
							</li>
						))}
					</ul>
					<div className="mt-2 flex flex-wrap gap-x-6">
						{canWrite && left.length < purposes.length && (
							<button
								type="button"
								onClick={() => setOpen('ask')}
								className="min-h-11 font-semibold underline underline-offset-4"
							>
								Change an answer
							</button>
						)}
						{consents.length > 0 && (
							<button
								type="button"
								aria-expanded={proof}
								onClick={() => setProof(!proof)}
								className="min-h-11 font-semibold underline underline-offset-4"
							>
								Show the proof
							</button>
						)}
					</div>
					{proof && (
						<ol className="mt-2 grid gap-3 rounded-2xl bg-mist p-4">
							{consents.map((one) => (
								<li key={one.id}>
									<p>“{one.words}”</p>
									<p className="font-semibold">
										{one.answer ? 'Yes' : 'No'}, asked by {one.by}, {time.format(new Date(one.at))}
									</p>
								</li>
							))}
						</ol>
					)}
				</section>

				<section>
					<h2 className="mb-3 text-2xl">Facts</h2>
					<ul className="grid gap-2.5 text-lg">
						<li className="flex gap-3">
							<IdCard size={24} aria-hidden="true" className="flex-none" />
							{farmer.idEnd ? `ID number ends with ${farmer.idEnd}` : 'No ID number yet'}
						</li>
						<li className="flex flex-wrap items-center gap-3">
							<MapPin size={24} aria-hidden="true" className="flex-none" />
							{farmer.place ? (
								<a
									href={`https://www.openstreetmap.org/?mlat=${farmer.place.latitude}&mlon=${farmer.place.longitude}#map=16/${farmer.place.latitude}/${farmer.place.longitude}`}
									target="_blank"
									rel="noreferrer"
									className="inline-flex min-h-11 items-center font-semibold underline underline-offset-4"
								>
									Show the farm on a map
								</a>
							) : (
								<span>No place yet</span>
							)}
							{canWrite && answers.place && (
								<Button tone="quiet" onClick={findPlace}>
									{farmer.place ? 'I am at a new place' : 'I am at the farm now'}
								</Button>
							)}
						</li>
						{facts.map((fact) => (
							<li key={String(fact)} className="pl-9">
								{fact}
							</li>
						))}
						<li className="pl-9 text-soil-soft">
							In the programme since {day.format(new Date(farmer.since))}.{' '}
							{farmer.signsIn ? 'Can sign in with the phone.' : 'Cannot sign in: no phone.'}
						</li>
					</ul>
				</section>

				{parts.farm && (
					<section>
						<h2 className="mb-3 text-2xl">Farm</h2>
						<Link
							href={`${at}/farm`}
							className="flex min-h-20 items-center gap-4 rounded-3xl bg-spinach p-4 text-white"
						>
							<span className="grid size-16 flex-none place-items-center rounded-2xl bg-white">
								<Picture name="plot" size={48} />
							</span>
							<span className="flex-1 text-xl font-bold leading-tight">
								{parts.farm.plantings.length === 0
									? 'Write down what grows'
									: `${parts.farm.plantings.length} ${parts.farm.plantings.length === 1 ? 'planting grows' : 'plantings grow'}`}
								{parts.farm.plantings.some((one) => one.safe) && '. Wait because of a spray'}
							</span>
							<ChevronRight size={28} aria-hidden="true" className="flex-none" />
						</Link>
					</section>
				)}
				{parts.plants && (
					<section>
						<h2 className="mb-3 text-2xl">Plants and seed</h2>
						<Link
							href={`${at}/plants`}
							className={`flex min-h-20 items-center gap-4 rounded-3xl p-4 ${parts.plants.plants.some((one) => one.stopped) ? 'bg-tomato text-white' : 'bg-maize'}`}
						>
							<span className="grid size-16 flex-none place-items-center rounded-2xl bg-white">
								<Picture name="tray" size={48} />
							</span>
							<span className="flex-1 text-xl font-bold leading-tight">
								{parts.plants.plants.some((one) => one.stopped)
									? 'Something may be wrong with the plants'
									: parts.plants.plants.some((one) => one.state === 'set')
										? 'Plants are on the way'
										: parts.plants.wishes.length > 0
											? 'Waits for plants'
											: 'Write down a wish'}
							</span>
							<ChevronRight size={28} aria-hidden="true" className="flex-none" />
						</Link>
					</section>
				)}
				{parts.money !== undefined && (
					<section>
						<h2 className="mb-3 text-2xl">Money</h2>
						<Link
							href={`${at}/money`}
							className={`flex min-h-20 items-center gap-4 rounded-3xl p-4 ${parts.money?.way || parts.money?.next ? 'bg-soil text-white' : 'bg-maize'}`}
						>
							<span className="grid size-16 flex-none place-items-center rounded-2xl bg-white">
								<Picture name="money" size={48} />
							</span>
							<span className="flex-1 text-xl font-bold leading-tight">
								{!parts.money?.way && !parts.money?.next
									? 'Ask where the money goes'
									: parts.money.owed > 0
										? `${rand(parts.money.owed)} waits`
										: 'Everything is paid'}
							</span>
							<ChevronRight size={28} aria-hidden="true" className="flex-none" />
						</Link>
					</section>
				)}
				{parts.visits && (
					<section>
						<div className="mb-3 flex items-center justify-between gap-3">
							<h2 className="text-2xl">Visits</h2>
							{canWrite && !farmer.left && (
								<Button icon={Footprints} onClick={() => setOpen('visit')}>
									I was there
								</Button>
							)}
						</div>
						{parts.visits.length === 0 && (
							<p className="rounded-2xl bg-mist p-5 text-lg">Nobody was at this farm yet.</p>
						)}
						<ul className="grid gap-2">
							{parts.visits.map((one) => (
								<VisitRow key={one.id} visit={one} />
							))}
						</ul>
					</section>
				)}
				{parts.animals && (
					<section>
						<h2 className="mb-3 text-2xl">Animals</h2>
						<Link
							href={`${at}/animals`}
							className="flex min-h-20 items-center gap-4 rounded-3xl bg-beetroot p-4 text-white"
						>
							<span className="grid size-16 flex-none place-items-center rounded-2xl bg-white">
								<Picture name="hen" size={48} />
							</span>
							<span className="flex-1 text-xl font-bold leading-tight">
								{parts.animals.length === 0
									? 'Write down the animals'
									: `${parts.animals.reduce((sum, one) => sum + one.number, 0).toLocaleString('en-ZA')} animals`}
								{parts.animals.some((one) => one.eggsSafe ?? one.meatSafe) && '. Wait because of a medicine'}
							</span>
							<ChevronRight size={28} aria-hidden="true" className="flex-none" />
						</Link>
					</section>
				)}
				{parts.slips && parts.slips.length > 0 && (
					<section>
						<h2 className="mb-3 text-2xl">Last slips</h2>
						<ul className="grid gap-2">
							{parts.slips.map((one) => (
								<li key={one.number}>
									<Link
										href={`/hq/weighing/slips/${one.number}`}
										className="flex min-h-16 items-center gap-3 rounded-2xl border-2 border-line px-3 py-2 text-lg leading-tight"
									>
										<Picture name={one.picture} size={40} />
										<span className="flex-1">
											<strong className={one.state === 'cancelled' ? 'line-through' : ''}>
												{exact(one.net, one.unit)}
											</strong>{' '}
											{one.name.en}
										</span>
										{one.grade && <GradeMark grade={one.grade} size={38} />}
									</Link>
								</li>
							))}
						</ul>
					</section>
				)}
				{parts.heard && parts.heard.length > 0 && (
					<section>
						<h2 className="mb-3 text-2xl">Messages</h2>
						<ul className="grid gap-2">
							{parts.heard.map((one) => (
								<li key={one.id} className="rounded-2xl bg-mist p-4 text-lg leading-snug">
									“{one.words}”
									<span className="mt-2 flex flex-wrap items-center gap-2.5 text-base">
										{day.format(new Date(one.day))}
										<Status kind={one.state === 'arrived' ? 'good' : one.state === 'failed' ? 'bad' : 'wait'}>
											{{ arrived: 'Arrived', failed: 'Did not arrive', sent: 'On the way' }[one.state]}
										</Status>
										{one.example && <Status kind="none">Example</Status>}
									</span>
								</li>
							))}
						</ul>
					</section>
				)}
				{parts.lessons && (
					<section>
						<h2 className="mb-3 text-2xl">Lessons</h2>
						{parts.lessons.length === 0 && (
							<p className="rounded-2xl bg-mist p-5 text-lg">{farmer.name} did not hear a lesson yet.</p>
						)}
						<ul className="grid gap-2">
							{parts.lessons.map((one) => (
								<li
									key={one.id}
									className="flex flex-wrap items-center gap-3.5 rounded-2xl border-2 border-line p-3"
								>
									<Picture name={one.picture} size={46} />
									<span className="min-w-0 flex-1 basis-36 text-lg font-semibold leading-tight">
										{one.name}
									</span>
									{one.passed ? (
										<Link
											href={`${at}/certificates/${one.id}`}
											className="inline-flex min-h-11 items-center gap-2 rounded-xl bg-beetroot px-4 font-semibold text-white"
										>
											<Award size={20} aria-hidden="true" />
											Certificate
										</Link>
									) : (
										<Status kind="good">Heard it</Status>
									)}
								</li>
							))}
						</ul>
					</section>
				)}
				{canWrite && (
					<section>
						<div className="mb-3 flex items-center justify-between gap-3">
							<h2 className="text-2xl">Papers</h2>
							<Button icon={Plus} onClick={() => setOpen('paper')}>
								Add
							</Button>
						</div>
						{documents.length === 0 && (
							<p className="rounded-2xl bg-mist px-5 py-4 text-lg">No papers yet.</p>
						)}
						<ul className="grid gap-2">
							{documents.map((one) => (
								<li
									key={one.id}
									className="flex items-center gap-2 rounded-2xl border-2 border-line p-2 pl-4"
								>
									<FileText size={25} aria-hidden="true" className="flex-none" />
									<a
										href={`${at}/papers/${one.id}`}
										target="_blank"
										rel="noreferrer"
										className="flex min-h-12 flex-1 items-center text-lg font-semibold underline underline-offset-4"
									>
										{one.kind}
									</a>
									<button
										type="button"
										aria-label={`Erase ${one.kind}`}
										onClick={() => setErasing(one)}
										className="grid size-12 place-items-center rounded-xl hover:bg-mist"
									>
										<Trash2 size={22} aria-hidden="true" />
									</button>
								</li>
							))}
						</ul>
						<p className="mt-2 text-soil-soft">Every look at a paper is written down.</p>
					</section>
				)}

				<section>
					<h2 className="mb-1 text-2xl">What happened</h2>
					<ol>
						{history.map((entry) => {
							const word = happenings[entry.action] ?? {
								icon: Pencil,
								look: 'bg-soil text-white',
								text: (s: string) => `changed ${s}`,
							};
							const Icon = word.icon;
							return (
								<li key={entry.id} className="flex items-center gap-3.5 border-line border-b py-3">
									<span className={`grid size-10 flex-none place-items-center rounded-full ${word.look}`}>
										<Icon size={20} aria-hidden="true" />
									</span>
									<p className="min-w-0 flex-1 text-lg leading-snug">
										<strong>{entry.who}</strong> {word.text(entry.subject)}
										{entry.reason && <span className="block text-soil-soft">{entry.reason}</span>}
										<time dateTime={entry.at} className="block text-base text-soil-soft">
											{time.format(new Date(entry.at))}
										</time>
									</p>
								</li>
							);
						})}
					</ol>
				</section>
			</div>

			{open === 'change' && <Change {...props} onClose={() => setOpen(null)} />}
			{open === 'paper' && <AddPaper id={farmer.id} kinds={documentKinds} onClose={() => setOpen(null)} />}
			{open === 'visit' && <VisitForm farmer={farmer} onClose={() => setOpen(null)} />}
			{open === 'leave' && <Leave farmer={farmer} onClose={() => setOpen(null)} />}
			{open === 'ask' && (
				<Panel title={`Ask ${farmer.name}`} onClose={() => setOpen(null)}>
					<div className="grid gap-4">
						{purposes.map((purpose) => (
							<ConsentQuestion
								key={purpose}
								pack={pack}
								purpose={purpose}
								answer={answers[purpose]}
								onAnswer={(yes) => answers[purpose] !== yes && answer(purpose, yes)}
							/>
						))}
						<Button large onClick={() => setOpen(null)}>
							Done
						</Button>
					</div>
				</Panel>
			)}
			{merging && (
				<Panel title="Make one record?" onClose={() => setMerging(null)}>
					<p className="mb-5 text-lg">
						{farmer.name} ({farmer.number}) stays. {merging.name} ({merging.number}) moves into it, with the
						papers. This cannot be undone here.
					</p>
					{problem && (
						<p role="alert" className="mb-4 font-semibold text-tomato-dark">
							{problem}
						</p>
					)}
					<div className="flex flex-wrap gap-3">
						<Button
							tone="danger"
							className="min-h-13"
							onClick={() =>
								router.post(
									`${at}/merge`,
									{ double: merging.id },
									{ preserveScroll: true, onSuccess: () => setMerging(null), onError: fail },
								)
							}
						>
							Yes, the same person
						</Button>
						<Button tone="quiet" className="min-h-13" onClick={() => setMerging(null)}>
							No, two people
						</Button>
					</div>
				</Panel>
			)}
			{erasing && (
				<Panel title={`Erase "${erasing.kind}"?`} onClose={() => setErasing(null)}>
					<p className="mb-5 text-lg">The paper is gone for ever.</p>
					<div className="flex flex-wrap gap-3">
						<Button
							tone="danger"
							className="min-h-13"
							onClick={() =>
								router.delete(`${at}/papers/${erasing.id}`, {
									preserveScroll: true,
									onSuccess: () => setErasing(null),
								})
							}
						>
							Erase
						</Button>
						<Button tone="quiet" className="min-h-13" onClick={() => setErasing(null)}>
							Keep it
						</Button>
					</div>
				</Panel>
			)}
		</Office>
	);
}
