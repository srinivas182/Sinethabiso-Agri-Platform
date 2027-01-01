import { Link } from '@inertiajs/react';
import { ArrowLeft, Check, Hand, Pill, Plus, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import { Office } from '@/layouts/Office';
import {
	type Group,
	jobs,
	type Kind,
	type Medicine,
	problems,
	seenIn,
	some,
	stage,
	waters,
	weeksOld,
} from '@/lib/animals';
import { kilos, shortDay } from '@/lib/crops';
import { Button } from '@/ui/Button';
import { EggBars } from '@/ui/EggBars';
import { Choice, PhotoButton, useSend } from '@/ui/FarmParts';
import { Field } from '@/ui/Field';
import { GrowRing } from '@/ui/GrowRing';
import { Panel } from '@/ui/Panel';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';

type What = 'eggs' | 'feed' | 'dead' | 'sold' | 'pond' | 'medicine' | 'problem' | 'count' | 'end';
type Open = { what: 'add' } | { what: What; one: Group };
interface Props {
	farmer: { id: string; name: string; area: string; farms: string[] };
	groups: Group[];
	kinds: Kind[];
	medicines: Medicine[];
	write: boolean;
	today: string;
}
interface FormProps {
	one: Group;
	kind: Kind;
	props: Props;
	onClose: () => void;
}
const number = (text: string) => text.replace(/\D/g, '');

function AddForm({ props, onClose }: { props: Props; onClose: () => void }) {
	const { errors, busy, send } = useSend(onClose);
	const [kind, setKind] = useState<Kind | null>(null);
	const [count, setCount] = useState('');
	const [weeks, setWeeks] = useState('');
	const [name, setName] = useState('');
	const [day, setDay] = useState(props.today);
	const open = props.kinds.filter((one) => one.open);
	return (
		<Panel title={kind ? `New: ${kind.name.en?.toLowerCase()}` : 'Which animals?'} onClose={onClose}>
			{!kind ? (
				<div className="grid grid-cols-2 gap-2.5 sm:grid-cols-3">
					{open.length === 0 && (
						<p className="col-span-full text-lg">Nothing is open yet. Ask the programme administrator.</p>
					)}
					{open.map((one) => (
						<Choice key={one.id} on={false} onClick={() => setKind(one)}>
							<Picture name={one.picture} size={62} />
							{one.name.en}
						</Choice>
					))}
				</div>
			) : (
				<form
					className="grid gap-5"
					onSubmit={(event) => {
						event.preventDefault();
						send(`/hq/farmers/${props.farmer.id}/animals`, {
							animals: kind.id,
							number: count,
							weeks: weeks || null,
							name: name || null,
							day,
						});
					}}
				>
					<Field
						label="How many?"
						inputMode="numeric"
						value={count}
						onChange={(event) => setCount(number(event.target.value))}
						error={errors.number}
					/>
					<Field
						label="How many weeks old are they?"
						inputMode="numeric"
						value={weeks}
						onChange={(event) => setWeeks(number(event.target.value))}
						help={
							kind.type === 'fish'
								? 'Leave it empty for small fish from the hatchery.'
								: 'Leave it empty for chicks of one day.'
						}
						error={errors.weeks}
					/>
					<Field
						label="Which day did they come?"
						type="date"
						max={props.today}
						value={day}
						onChange={(event) => setDay(event.target.value)}
						error={errors.day}
					/>
					<Field
						label={kind.type === 'fish' ? 'Name of the pond, if you like' : 'Name of the house, if you like'}
						value={name}
						onChange={(event) => setName(event.target.value)}
						error={errors.name}
					/>
					<Button type="submit" large icon={Check} busy={busy}>
						Save
					</Button>
				</form>
			)}
		</Panel>
	);
}

const titles = {
	eggs: 'How many eggs?',
	feed: 'How much feed?',
	dead: 'How many died?',
	sold: 'How many were sold?',
	pond: 'How is the water?',
};
function DayForm({ what, one, kind, props: { today }, onClose }: FormProps & { what: keyof typeof titles }) {
	const { errors, busy, send } = useSend(onClose);
	const [count, setCount] = useState('');
	const [broken, setBroken] = useState('');
	const [kg, setKg] = useState('');
	const [temperature, setTemperature] = useState('');
	const [colour, setColour] = useState('');
	const [day, setDay] = useState(today);
	const safe = what === 'eggs' ? one.eggsSafe : what === 'sold' ? one.meatSafe : null;
	const early = safe !== null && day < safe;
	return (
		<Panel title={titles[what]} onClose={onClose}>
			<form
				className="grid gap-5"
				onSubmit={(event) => {
					event.preventDefault();
					send(`/hq/animals/${one.id}/day`, {
						kind: what,
						day,
						count: count || null,
						broken: broken || null,
						kg: kg.replace(',', '.') || null,
						temperature: temperature.replace(',', '.') || null,
						colour: colour || null,
					});
				}}
			>
				{early && safe && (
					<p className="flex gap-3 rounded-3xl bg-tomato p-5 text-lg font-bold text-white">
						<TriangleAlert size={28} aria-hidden="true" className="flex-none" />
						{what === 'eggs'
							? `There is medicine in these eggs until ${shortDay(safe)}. Write them down and throw them away.`
							: `There is medicine in them until ${shortDay(safe)}. Nobody may eat or sell them.`}
					</p>
				)}
				{(what === 'eggs' || what === 'dead' || what === 'sold') && (
					<Field
						label={what === 'eggs' ? 'Eggs' : kind.type === 'fish' ? 'Fish' : 'Birds'}
						inputMode="numeric"
						value={count}
						onChange={(event) => setCount(number(event.target.value))}
						help={
							what === 'eggs' && Number(count) > one.number
								? 'More eggs than hens. Is this right?'
								: undefined
						}
						error={errors.count}
					/>
				)}
				{what === 'eggs' && (
					<Field
						label="How many of them are broken?"
						inputMode="numeric"
						value={broken}
						onChange={(event) => setBroken(number(event.target.value))}
						error={errors.broken}
					/>
				)}
				{(what === 'feed' || what === 'sold') && (
					<Field
						label={what === 'feed' ? 'Kg of feed, if you know' : 'How many kg together, if you know'}
						inputMode="decimal"
						value={kg}
						onChange={(event) => setKg(event.target.value)}
						error={errors.kg}
					/>
				)}
				{what === 'pond' && (
					<>
						<div className="grid grid-cols-2 gap-2.5">
							{Object.entries(waters).map(([key, water]) => (
								<Choice key={key} on={colour === key} onClick={() => setColour(key)}>
									<Picture name={water.picture} size={72} />
									{water.name}
								</Choice>
							))}
						</div>
						{errors.colour && (
							<p role="alert" className="font-semibold text-tomato-dark">
								{errors.colour}
							</p>
						)}
						<Field
							label="How warm is the water, in °C, if you know"
							inputMode="decimal"
							value={temperature}
							onChange={(event) => setTemperature(event.target.value)}
							error={errors.temperature}
						/>
					</>
				)}
				<Field
					label="Which day?"
					type="date"
					max={today}
					value={day}
					onChange={(event) => setDay(event.target.value)}
					error={errors.day}
				/>
				<Button
					type="submit"
					large
					icon={Check}
					busy={busy}
					tone={early && what === 'sold' ? 'danger' : 'main'}
				>
					{early ? (what === 'eggs' ? 'Write down and throw away' : 'They were sold too early') : 'Save'}
				</Button>
			</form>
		</Panel>
	);
}

function MedicineForm({ one, kind, props, onClose }: FormProps) {
	const { errors, busy, send } = useSend(onClose);
	const [what, setWhat] = useState<'medicine' | 'vaccine'>(one.due ? 'vaccine' : 'medicine');
	const [medicine, setMedicine] = useState(one.due ?? '');
	const known = (name: string) => props.medicines.find((row) => row.name === name);
	const [waitEggs, setWaitEggs] = useState(String(known(one.due ?? '')?.waitEggs ?? ''));
	const [waitMeat, setWaitMeat] = useState(String(known(one.due ?? '')?.waitMeat ?? ''));
	const [day, setDay] = useState(props.today);
	return (
		<Panel title="What did they get?" onClose={onClose}>
			<form
				className="grid gap-5"
				onSubmit={(event) => {
					event.preventDefault();
					send(`/hq/animals/${one.id}/medicine`, {
						kind: what,
						day,
						medicine,
						waitEggs: waitEggs === '' ? null : waitEggs,
						waitMeat,
					});
				}}
			>
				<div className="grid grid-cols-2 gap-2.5">
					{(
						[
							['medicine', 'Medicine'],
							['vaccine', 'Vaccine'],
						] as const
					).map(([key, name]) => (
						<button
							key={key}
							type="button"
							aria-pressed={what === key}
							onClick={() => setWhat(key)}
							className={`min-h-14 rounded-xl border-2 text-lg font-semibold ${what === key ? 'border-soil bg-soil text-white' : 'border-line'}`}
						>
							{name}
						</button>
					))}
				</div>
				{props.medicines.length > 0 && (
					<label className="grid min-w-0 gap-1.5 text-lg font-semibold">
						Which one?
						<select
							value={known(medicine) ? medicine : ''}
							onChange={(event) => {
								const row = known(event.target.value);
								setMedicine(event.target.value);
								setWaitEggs(String(row?.waitEggs ?? ''));
								setWaitMeat(String(row?.waitMeat ?? ''));
							}}
							className="min-h-14 w-full min-w-0 rounded-xl border-2 border-soil-soft bg-white px-3 font-normal"
						>
							<option value="">Another one</option>
							{props.medicines.map((row) => (
								<option key={row.name}>{row.name}</option>
							))}
						</select>
					</label>
				)}
				<Field
					label="Name on the label"
					value={medicine}
					onChange={(event) => setMedicine(event.target.value)}
					error={errors.medicine}
				/>
				<div className="grid gap-4 rounded-3xl bg-tomato-soft p-4">
					<p className="text-lg font-bold">
						Copy the waiting days from the label. A vet or the shop can help.
					</p>
					{kind.type === 'eggs' && (
						<Field
							label="Waiting days for eggs"
							inputMode="numeric"
							value={waitEggs}
							onChange={(event) => setWaitEggs(number(event.target.value))}
							error={errors.waitEggs}
						/>
					)}
					<Field
						label={kind.type === 'fish' ? 'Waiting days for fish' : 'Waiting days for meat'}
						inputMode="numeric"
						value={waitMeat}
						onChange={(event) => setWaitMeat(number(event.target.value))}
						error={errors.waitMeat}
					/>
				</div>
				<Field
					label="Which day?"
					type="date"
					max={props.today}
					value={day}
					onChange={(event) => setDay(event.target.value)}
					error={errors.day}
				/>
				<Button type="submit" large icon={Check} busy={busy}>
					Save
				</Button>
			</form>
		</Panel>
	);
}

function ProblemForm({ one, kind, onClose }: FormProps) {
	const { errors, busy, send } = useSend(onClose);
	const [seen, setSeen] = useState('');
	const [note, setNote] = useState('');
	const [photo, setPhoto] = useState<File | null>(null);
	return (
		<Panel title="What do you see?" onClose={onClose}>
			<form
				className="grid gap-5"
				onSubmit={(event) => {
					event.preventDefault();
					send(`/hq/animals/${one.id}/problem`, {
						kind: seen,
						note: note || null,
						...(photo ? { photo } : {}),
					});
				}}
			>
				<div className="grid grid-cols-2 gap-2.5 sm:grid-cols-3">
					{seenIn(kind.type).map((key) => (
						<Choice key={key} on={seen === key} onClick={() => setSeen(key)}>
							<Picture name={problems[key]?.picture ?? 'call'} size={56} />
							{problems[key]?.name}
						</Choice>
					))}
				</div>
				<PhotoButton photo={photo} onChange={setPhoto}>
					Photo of the animals
				</PhotoButton>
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

function CountForm({ one, onClose }: FormProps) {
	const { errors, busy, send } = useSend(onClose);
	const [count, setCount] = useState(String(one.number));
	return (
		<Panel title="Count again" onClose={onClose}>
			<form
				className="grid gap-5"
				onSubmit={(event) => {
					event.preventDefault();
					send(`/hq/animals/${one.id}`, { number: count }, 'put');
				}}
			>
				<Field
					label="How many are alive now?"
					inputMode="numeric"
					value={count}
					onChange={(event) => setCount(number(event.target.value))}
					error={errors.number}
				/>
				<Button type="submit" large icon={Check} busy={busy}>
					Save
				</Button>
			</form>
		</Panel>
	);
}

function EndForm({ one, onClose }: FormProps) {
	const { busy, send } = useSend(onClose);
	return (
		<Panel title="Why does it end?" onClose={onClose}>
			<div className="grid gap-3">
				{[
					['finished', 'All are sold or eaten'],
					['lost', 'All are lost'],
					['mistake', 'It was written down by mistake'],
				].map(([reason, name]) => (
					<Button
						key={reason}
						large
						tone="quiet"
						busy={busy}
						onClick={() => send(`/hq/animals/${one.id}/end`, { reason })}
					>
						{name}
					</Button>
				))}
			</div>
		</Panel>
	);
}

function GroupCard({
	one,
	kind,
	props: { today, write },
	onOpen,
}: {
	one: Group;
	kind: Kind;
	props: Props;
	onOpen: (what: What) => void;
}) {
	const { part, left, now, wait, many, fewer } = stage(one, kind, today);
	const eggs = kind.type === 'eggs';
	const bad = wait !== null || many;
	const line = wait
		? eggs
			? `Do not eat or sell the eggs before ${shortDay(wait)}`
			: `Do not eat or sell them before ${shortDay(wait)}`
		: eggs && now
			? one.eggDays[today] !== undefined
				? `${some(one.eggDays[today] ?? 0, 'eggs')} today`
				: 'No eggs written down today'
			: now
				? 'Big enough to sell'
				: left === null
					? 'Growing'
					: `${left > 13 ? `${Math.round(left / 7)} weeks` : `${left} days`} ${eggs ? 'until the first eggs' : 'to go'}`;
	const acts: [What, string][] = [
		...(eggs ? [['eggs', 'Eggs'] as [What, string]] : []),
		['feed', 'Feed'],
		...(kind.type === 'fish' ? [['pond', 'Water'] as [What, string]] : []),
		['dead', 'Died'],
		['sold', 'Sold'],
		['medicine', 'Medicine'],
		['problem', 'Problem'],
		['count', 'Count again'],
		['end', 'Finish'],
	];
	return (
		<li
			className={`rounded-[32px] p-5 ${bad ? 'bg-tomato-soft' : now && !fewer ? 'bg-spinach-soft' : 'bg-maize-soft'}`}
		>
			<div className="flex items-center gap-4">
				<GrowRing
					picture={kind.picture}
					part={part}
					look={bad ? 'wait' : now ? 'ready' : 'grows'}
					size={112}
				/>
				<div className="min-w-0 flex-1">
					<h2 className="text-2xl">
						{one.number.toLocaleString('en-ZA')} {kind.name.en?.toLowerCase()}
						{one.name && `, ${one.name}`}
					</h2>
					<p className="flex items-start gap-1.5 text-lg font-bold leading-snug">
						{wait && <Hand size={22} aria-hidden="true" className="mt-0.5 flex-none text-tomato" />}
						{line}
					</p>
					<p>
						{weeksOld(one, today)} weeks old. {one.dead > 0 ? `${one.dead} died.` : 'None died.'}
						{one.sold > 0 && ` ${one.sold} sold.`}
					</p>
					{one.feedKg > 0 && (
						<p>
							{kilos(one.feedKg)} of feed
							{eggs &&
								one.eggs >= 12 &&
								`, ${((one.feedKg * 12) / one.eggs).toLocaleString('en-ZA', { maximumFractionDigits: 1 })} kg for 12 eggs`}
						</p>
					)}
				</div>
			</div>
			{many && (
				<p className="mt-3 flex items-center gap-3 rounded-2xl bg-tomato p-4 text-lg font-bold text-white">
					<TriangleAlert size={26} aria-hidden="true" className="flex-none" />
					{one.deadWeek} died this week. That is too many.
				</p>
			)}
			{fewer && !many && (
				<p className="mt-3 flex items-center gap-3 rounded-2xl bg-maize p-4 text-lg font-bold">
					<TriangleAlert size={26} aria-hidden="true" className="flex-none" />
					Far fewer eggs than last week. Look at water, feed and health.
				</p>
			)}
			{one.due && (
				<p className="mt-3 flex items-center gap-3 rounded-2xl bg-white p-4 text-lg font-bold">
					<Pill size={26} aria-hidden="true" className="flex-none text-beetroot" />
					Time for the vaccine {one.due}
				</p>
			)}
			{eggs && Object.keys(one.eggDays).length > 0 && (
				<div className="mt-3">
					<EggBars
						days={one.eggDays}
						today={today}
						look={wait ? 'bg-tomato' : 'bg-maize'}
						label={`Eggs of the last two weeks: ${Object.values(one.eggDays).join(', ')}`}
					/>
				</div>
			)}
			{one.problems.map((row) => (
				<div key={row.id} className="mt-3 flex items-center gap-3 rounded-2xl bg-white p-3">
					{row.photo ? (
						<a href={`/hq/animals/problems/${row.id}/photo`} target="_blank" rel="noreferrer">
							<img
								src={`/hq/animals/problems/${row.id}/photo`}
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
					<Status kind={row.open && !row.answer ? 'wait' : 'good'}>
						{row.open ? (row.answer ? 'Answered' : 'Waiting') : 'Solved'}
					</Status>
				</div>
			))}
			{write && (
				<div className="mt-4 flex flex-wrap gap-2">
					{acts.map(([what, name], n) => (
						<button
							key={what}
							type="button"
							onClick={() => onOpen(what)}
							className={`min-h-12 rounded-xl border-2 px-4 font-semibold ${n === 0 ? 'border-spinach bg-spinach text-white' : 'border-soil bg-white hover:bg-mist'}`}
						>
							{name}
						</button>
					))}
				</div>
			)}
			{one.diary.length > 0 && (
				<ul className="mt-4 grid gap-1">
					{one.diary.map((row, n) => (
						// biome-ignore lint/suspicious/noArrayIndexKey: two jobs on one day can be the same
						<li key={n} className="flex items-center gap-3">
							<Picture name={jobs[row.kind]?.picture ?? 'feed'} size={30} />
							<span className="flex-1 leading-snug">{told(row, kind)}</span>
							<span>{shortDay(row.day)}</span>
						</li>
					))}
				</ul>
			)}
		</li>
	);
}
const told = (row: Group['diary'][number], kind: Kind) => {
	const early = row.early ? ', too early after a medicine' : '';
	if (row.kind === 'eggs')
		return `${some(row.count ?? 0, 'eggs')}${row.broken ? `, ${row.broken} broken` : ''}${row.early ? ', thrown away' : ''}`;
	if (row.kind === 'dead') return `${some(row.count ?? 0, kind.type === 'eggs' ? 'meat' : kind.type)} died`;
	if (row.kind === 'sold')
		return `${some(row.count ?? 0, kind.type === 'eggs' ? 'meat' : kind.type)} sold${row.kg ? `, ${kilos(row.kg)}` : ''}${early}`;
	if (row.kind === 'pond')
		return `Water: ${waters[row.colour ?? '']?.name.toLowerCase()}${row.temperature ? `, ${row.temperature} °C` : ''}`;
	if (row.medicine) return `${jobs[row.kind]?.name}: ${row.medicine}`;
	return `${jobs[row.kind]?.name}${row.kg ? `, ${kilos(row.kg)}` : ''}`;
};

export default function Farm(props: Props) {
	const { farmer, groups, kinds, write, today } = props;
	const [open, setOpen] = useState<Open | null>(null);
	const onClose = () => setOpen(null);
	const kindOf = (one: Group) => kinds.find((row) => row.id === one.animals);
	const bad = groups.filter((one) => stage(one, kindOf(one), today).many).length;
	const waiting = groups.filter((one) => stage(one, kindOf(one), today).wait).length;
	const eggs = groups.reduce((sum, one) => sum + (one.eggDays[today] ?? 0), 0);
	const one = open && open.what !== 'add' ? open.one : null;
	const kind = one && kindOf(one);
	const form = one && kind ? { one, kind, props, onClose } : null;
	return (
		<Office
			title={`Animals of ${farmer.name}`}
			lead={
				groups.length === 0
					? 'No animals are written down yet.'
					: bad > 0
						? 'Too many animals died this week. Go there or call.'
						: waiting > 0
							? 'There is medicine in the food. Nobody may eat or sell it yet.'
							: eggs > 0
								? `${some(eggs, 'eggs')} today. All is well.`
								: `${groups.length} ${groups.length === 1 ? 'group' : 'groups'} of animals.`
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
				<div className="mb-7">
					<Button large icon={Plus} onClick={() => setOpen({ what: 'add' })}>
						Add animals
					</Button>
				</div>
			)}
			{groups.length === 0 && (
				<div className="grid place-items-center gap-3 rounded-3xl bg-mist p-10 text-center">
					<Picture name="hen" size={120} />
					<p className="text-xl font-bold">
						Write down which animals there are. Then one touch a day is enough.
					</p>
				</div>
			)}
			<ul className="grid items-start gap-5 lg:grid-cols-2">
				{groups.map((row) => {
					const its = kindOf(row);
					return (
						its && (
							<GroupCard
								key={row.id}
								one={row}
								kind={its}
								props={props}
								onOpen={(what) => setOpen({ what, one: row })}
							/>
						)
					);
				})}
			</ul>
			{open?.what === 'add' && <AddForm props={props} onClose={onClose} />}
			{form &&
				(open?.what === 'eggs' ||
					open?.what === 'feed' ||
					open?.what === 'dead' ||
					open?.what === 'sold' ||
					open?.what === 'pond') && <DayForm what={open.what} {...form} />}
			{form && open?.what === 'medicine' && <MedicineForm {...form} />}
			{form && open?.what === 'problem' && <ProblemForm {...form} />}
			{form && open?.what === 'count' && <CountForm {...form} />}
			{form && open?.what === 'end' && <EndForm {...form} />}
		</Office>
	);
}
