import { Link, router, usePage } from '@inertiajs/react';
import { ArrowRight, Check, Minus, Plus, SkipForward, Trash2 } from 'lucide-react';
import { type ReactNode, useState } from 'react';
import type { PictureName } from '@/art/art';
import { Office } from '@/layouts/Office';
import { Button } from '@/ui/Button';
import { selectLook } from '@/ui/Choose';
import { Field } from '@/ui/Field';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';

type Step = 'look' | 'areas' | 'people' | 'modules' | 'languages' | 'contact';
interface Props {
	step: Step | 'list';
	steps: Step[];
	passed: Step[];
	saved: { name: string; main: string };
	looks: Record<string, [string, string]>;
	provinces: string[];
	there: string[];
	packages: { key: string; name: string; text: string; on: boolean }[];
	leaders: { key: string; name: string; text: string }[];
	names: Record<string, string>;
	wanted: string[];
	contact: { name?: string; contact?: string };
	needs: {
		key: string;
		name: string;
		text: string;
		href: string;
		who: string;
		done: boolean;
		sign?: boolean;
		signed?: { who: string; on: string; by: string } | null;
	}[];
}
const words: Record<Step, [string, string, PictureName]> = {
	look: [
		'What is it called?',
		'The name stands on every page. The logo and more colours come later.',
		'house',
	],
	areas: [
		'Where do you work?',
		'Provinces first. Regions and wards get a number, and you can name them later.',
		'plot',
	],
	people: ['Who leads?', 'They add everybody else. Nobody needs a password, only a phone.', 'boots'],
	modules: [
		'What do you need now?',
		'You can switch on more at any time. Nothing is lost when you switch off.',
		'crate',
	],
	languages: ['Which languages?', 'A language opens when a person who speaks it has read every text.', 'mic'],
	contact: [
		'Who answers about privacy?',
		'The law wants one person with a name. Farmers can read it.',
		'stamp',
	],
};

/** A new customer: one question on a page. */
export default function Start(props: Props) {
	const { step, steps, passed } = props;
	const at = step === 'list' ? steps.length : steps.indexOf(step);
	if (step === 'list') return <List {...props} />;
	const [title, lead, picture] = words[step];
	return (
		<Office title={title} lead={lead}>
			<nav aria-label="Steps" className="mb-7">
				<ol className="flex gap-2">
					{steps.map((one, n) => (
						<li key={one} className="flex-1">
							<Link
								href={`/hq/start?step=${one}`}
								aria-label={`Step ${n + 1}: ${words[one][0]}`}
								aria-current={one === step ? 'step' : undefined}
								className="grid min-h-11 place-items-center"
							>
								<span
									className={`block h-3.5 w-full rounded-full ${one === step ? 'bg-soil' : passed.includes(one) ? 'bg-spinach' : 'bg-line'}`}
								/>
							</Link>
						</li>
					))}
				</ol>
				<p className="mt-1 text-lg font-semibold">{`Step ${at + 1} of ${steps.length}`}</p>
			</nav>
			<div className="grid items-start gap-8 lg:grid-cols-[2fr_1fr]">
				<div className="min-w-0">
					{step === 'look' && <LookStep {...props} />}
					{step === 'areas' && <AreasStep {...props} />}
					{step === 'people' && <PeopleStep {...props} />}
					{step === 'modules' && <ModulesStep {...props} />}
					{step === 'languages' && <LanguagesStep {...props} />}
					{step === 'contact' && <ContactStep {...props} />}
				</div>
				<div className="hidden place-items-center rounded-[36px] bg-maize p-8 lg:grid">
					<Picture name={picture} size={220} />
				</div>
			</div>
		</Office>
	);
}

/** Saves a step, or goes on without it. */
function StepForm({
	step,
	data,
	children,
}: {
	step: Step;
	data: object;
	children: (errors: Record<string, string>) => ReactNode;
}) {
	const [errors, setErrors] = useState<Record<string, string>>({});
	const [busy, setBusy] = useState(false);
	const send = (all: object) =>
		router.post(
			`/hq/start/${step}`,
			{ ...all },
			{
				onStart: () => setBusy(true),
				onFinish: () => setBusy(false),
				onError: setErrors,
			},
		);
	return (
		<form
			className="grid gap-6"
			onSubmit={(event) => {
				event.preventDefault();
				send(data);
			}}
		>
			{children(errors)}
			<div className="flex flex-wrap gap-3">
				<Button type="submit" large icon={ArrowRight} busy={busy} className="flex-row-reverse">
					Next
				</Button>
				<Button large tone="quiet" icon={SkipForward} onClick={() => send({ skip: true })}>
					Later
				</Button>
			</div>
		</form>
	);
}
const Wrong = ({ text }: { text?: string }) =>
	text ? (
		<p role="alert" className="mt-2 text-lg font-semibold text-tomato-dark">
			{text}
		</p>
	) : null;

function LookStep({ saved, looks }: Props) {
	const [name, setName] = useState(saved.name === 'Tshala' ? '' : saved.name);
	const [look, setLook] = useState(
		Object.keys(looks).find((key) => looks[key]?.[0] === saved.main) ?? 'green',
	);
	return (
		<StepForm step="look" data={{ name, look }}>
			{(errors) => (
				<>
					<Field
						label="Name of the programme"
						maxLength={40}
						value={name}
						onChange={(event) => setName(event.target.value)}
						error={errors.name}
					/>
					<fieldset>
						<legend className="mb-3 text-lg font-semibold">Choose a look</legend>
						<div className="grid grid-cols-1 gap-4 min-[420px]:grid-cols-3">
							{Object.entries(looks).map(([key, [main, menu]]) => (
								<button
									key={key}
									type="button"
									aria-pressed={look === key}
									aria-label={key}
									onClick={() => setLook(key)}
									className={`flex min-h-36 overflow-hidden rounded-[26px] border-4 ${look === key ? 'border-soil' : 'border-line'}`}
								>
									<span className="w-1/3" style={{ background: menu }} />
									<span className="grid flex-1 content-center justify-items-center gap-2.5 bg-white p-3">
										<span className="h-3 w-4/5 rounded-full bg-line" />
										<span className="h-9 w-4/5 rounded-xl" style={{ background: main }} />
										{look === key && <Check size={26} strokeWidth={3} aria-hidden="true" />}
									</span>
								</button>
							))}
						</div>
					</fieldset>
				</>
			)}
		</StepForm>
	);
}

const Count = ({
	label,
	value,
	least,
	most,
	onChange,
}: {
	label: string;
	value: number;
	least: number;
	most: number;
	onChange: (n: number) => void;
}) => (
	<div className="flex flex-wrap items-center justify-between gap-3 rounded-3xl bg-mist p-4">
		<span className="text-xl font-semibold">{label}</span>
		<span className="flex items-center gap-3">
			<button
				type="button"
				aria-label={`${label}: less`}
				disabled={value <= least}
				onClick={() => onChange(value - 1)}
				className="grid size-14 place-items-center rounded-2xl bg-white disabled:opacity-40"
			>
				<Minus size={28} aria-hidden="true" />
			</button>
			<output aria-label={label} className="w-12 text-center text-3xl font-bold tabular-nums">
				{value}
			</output>
			<button
				type="button"
				aria-label={`${label}: more`}
				disabled={value >= most}
				onClick={() => onChange(value + 1)}
				className="grid size-14 place-items-center rounded-2xl bg-soil text-white disabled:opacity-40"
			>
				<Plus size={28} aria-hidden="true" />
			</button>
		</span>
	</div>
);

function AreasStep({ provinces, there }: Props) {
	const [chosen, setChosen] = useState<string[]>(there.filter((one) => provinces.includes(one)));
	const [regions, setRegions] = useState(1);
	const [wards, setWards] = useState(5);
	return (
		<StepForm step="areas" data={{ provinces: chosen, regions, wards }}>
			{(errors) => (
				<>
					<fieldset>
						<legend className="sr-only">Provinces</legend>
						<div className="grid grid-cols-1 gap-3 min-[420px]:grid-cols-2 xl:grid-cols-3">
							{provinces.map((one) => {
								const on = chosen.includes(one);
								return (
									<button
										key={one}
										type="button"
										aria-pressed={on}
										onClick={() => setChosen(on ? chosen.filter((other) => other !== one) : [...chosen, one])}
										className={`flex min-h-17 items-center justify-between gap-3 rounded-2xl px-5 text-left text-xl font-semibold ${on ? 'bg-soil text-white' : 'bg-mist'}`}
									>
										{one}
										{on && <Check size={26} strokeWidth={3} aria-hidden="true" />}
									</button>
								);
							})}
						</div>
						<Wrong text={errors.provinces} />
					</fieldset>
					<Count label="Regions in each province" value={regions} least={1} most={20} onChange={setRegions} />
					<Count label="Wards in each region" value={wards} least={0} most={40} onChange={setWards} />
					<p className="text-lg">
						{`This makes ${chosen.length * regions} regions and ${chosen.length * regions * wards} wards. What is there already stays.`}
					</p>
				</>
			)}
		</StepForm>
	);
}

function PeopleStep({ leaders }: Props) {
	const [people, setPeople] = useState([
		{ id: 1, name: '', phone: '', role: leaders[0]?.key ?? '' },
		{ id: 2, name: '', phone: '', role: leaders[1]?.key ?? '' },
	]);
	const change = (id: number, more: object) =>
		setPeople(people.map((one) => (one.id === id ? { ...one, ...more } : one)));
	return (
		<StepForm step="people" data={{ people: people.map(({ name, phone, role }) => ({ name, phone, role })) }}>
			{(errors) => (
				<>
					<ul className="grid gap-4">
						{people.map((one, n) => (
							<li key={one.id} className="grid gap-4 rounded-[28px] bg-mist p-5">
								<label className="grid gap-1.5 text-lg font-semibold">
									What does this person do?
									<select
										value={one.role}
										onChange={(event) => change(one.id, { role: event.target.value })}
										className={selectLook}
									>
										{leaders.map((role) => (
											<option key={role.key} value={role.key}>
												{role.name}
											</option>
										))}
									</select>
									<span className="font-normal">{leaders.find((role) => role.key === one.role)?.text}</span>
								</label>
								<div className="grid gap-4 sm:grid-cols-2">
									<Field
										label="Name"
										value={one.name}
										onChange={(event) => change(one.id, { name: event.target.value })}
										error={errors[`people.${n}.name`]}
									/>
									<Field
										label="Phone"
										inputMode="tel"
										value={one.phone}
										onChange={(event) => change(one.id, { phone: event.target.value })}
										error={errors[`people.${n}.phone`]}
									/>
								</div>
								{people.length > 1 && (
									<button
										type="button"
										onClick={() => setPeople(people.filter((other) => other.id !== one.id))}
										className="flex min-h-11 items-center gap-2 justify-self-start font-semibold underline underline-offset-4"
									>
										<Trash2 size={20} aria-hidden="true" />
										Take away
									</button>
								)}
							</li>
						))}
					</ul>
					<Wrong text={errors.people} />
					{people.length < 8 && (
						<Button
							tone="quiet"
							icon={Plus}
							className="min-h-13 justify-self-start text-lg"
							onClick={() =>
								setPeople([
									...people,
									{
										id: Math.max(...people.map((one) => one.id)) + 1,
										name: '',
										phone: '',
										role: leaders[Math.min(people.length, leaders.length - 1)]?.key ?? '',
									},
								])
							}
						>
							One more
						</Button>
					)}
				</>
			)}
		</StepForm>
	);
}

function ModulesStep({ packages }: Props) {
	const last = packages.filter((one) => one.on).at(-1);
	const [chosen, setChosen] = useState(last?.key ?? packages[0]?.key ?? '');
	return (
		<StepForm step="modules" data={{ package: chosen }}>
			{(errors) => (
				<fieldset>
					<legend className="sr-only">What do you need now?</legend>
					<div className="grid gap-3.5">
						{packages.map((one, n) => (
							<button
								key={one.key}
								type="button"
								aria-pressed={chosen === one.key}
								onClick={() => setChosen(one.key)}
								className={`flex flex-wrap items-center gap-5 rounded-[28px] p-5 text-left text-lg leading-snug ${chosen === one.key ? 'bg-soil text-white' : 'bg-mist'}`}
							>
								<span className="flex gap-1 rounded-2xl bg-white p-2.5">
									{(['spinach', 'tray', 'money', 'truck'] as const).slice(0, n + 1).map((name) => (
										<Picture key={name} name={name} size={n > 2 ? 32 : 40} />
									))}
								</span>
								<span className="min-w-0 flex-1 basis-52">
									<strong className="block text-2xl">{one.name}</strong>
									{one.text}
								</span>
								{chosen === one.key && <Check size={32} strokeWidth={3} aria-hidden="true" />}
							</button>
						))}
					</div>
					<Wrong text={errors.package} />
				</fieldset>
			)}
		</StepForm>
	);
}

function LanguagesStep({ names, wanted }: Props) {
	const [chosen, setChosen] = useState<string[]>(wanted.length ? wanted : ['en']);
	return (
		<StepForm step="languages" data={{ languages: chosen }}>
			{() => (
				<fieldset>
					<legend className="sr-only">Languages</legend>
					<div className="grid grid-cols-1 gap-3 min-[420px]:grid-cols-2 xl:grid-cols-3">
						{Object.entries(names).map(([key, name]) => {
							const on = chosen.includes(key);
							return (
								<button
									key={key}
									type="button"
									lang={key}
									aria-pressed={on}
									disabled={key === 'en'}
									onClick={() => setChosen(on ? chosen.filter((one) => one !== key) : [...chosen, key])}
									className={`flex min-h-17 items-center justify-between gap-3 rounded-2xl px-5 text-xl font-semibold ${on ? 'bg-soil text-white' : 'bg-mist'}`}
								>
									{name}
									{on && <Check size={26} strokeWidth={3} aria-hidden="true" />}
								</button>
							);
						})}
					</div>
				</fieldset>
			)}
		</StepForm>
	);
}

function ContactStep({ contact }: Props) {
	const [data, setData] = useState({ name: contact.name ?? '', contact: contact.contact ?? '' });
	return (
		<StepForm step="contact" data={data}>
			{(errors) => (
				<>
					<Field
						label="Name"
						value={data.name}
						onChange={(event) => setData({ ...data, name: event.target.value })}
						error={errors.name}
					/>
					<Field
						label="Phone or email"
						value={data.contact}
						onChange={(event) => setData({ ...data, contact: event.target.value })}
						error={errors.contact}
					/>
				</>
			)}
		</StepForm>
	);
}

/** No program can see this. A person writes who did it, and that stands in the change history. */
function Signed({ one }: { one: Props['needs'][number] }) {
	const [open, setOpen] = useState(false);
	const [who, setWho] = useState('');
	const [error, setError] = useState<string>();
	const send = (done: boolean) =>
		router.put(
			`/hq/start/checks/${one.key.replace('check-', '')}`,
			{ done, who },
			{
				preserveScroll: true,
				onError: (errors) => setError(errors.who),
				onSuccess: () => {
					setOpen(false);
					setError(undefined);
				},
			},
		);
	return (
		<div
			className={`h-full rounded-[28px] p-5 text-lg leading-snug ${one.done ? 'bg-spinach-soft' : 'bg-maize-soft'}`}
		>
			<div className="flex flex-wrap items-center gap-4">
				<span className="min-w-0 flex-1 basis-48">
					<strong className="block text-xl">{one.name}</strong>
					{one.signed ? `${one.signed.who}. Signed by ${one.signed.by}, ${one.signed.on}` : one.text}
				</span>
				<Status kind={one.done ? 'good' : 'wait'}>
					{one.done ? 'Done' : one.who === 'you' ? 'You do it' : `Needs ${one.who}`}
				</Status>
			</div>
			{open ? (
				<form
					className="mt-4 grid gap-3"
					onSubmit={(event) => {
						event.preventDefault();
						send(true);
					}}
				>
					<Field
						label="Who did it, and when?"
						value={who}
						maxLength={120}
						onChange={(event) => setWho(event.target.value)}
						error={error}
					/>
					<Button type="submit" icon={Check} className="justify-self-start">
						Sign it
					</Button>
				</form>
			) : (
				<button
					type="button"
					aria-label={`${one.done ? 'Do it again' : 'It is done'}: ${one.name}`}
					onClick={() => (one.done ? send(false) : setOpen(true))}
					className="mt-3 min-h-11 font-semibold underline underline-offset-4"
				>
					{one.done ? 'It must be done again' : 'It is done'}
				</button>
			)}
		</div>
	);
}

/** What is still missing before real people come. */
function List({ needs, steps }: Props) {
	const { modulesOn } = usePage<{ modulesOn: string[] }>().props;
	const missing = needs.filter((one) => !one.done);
	const ready = needs.length - missing.length;
	return (
		<Office
			title={missing.length === 0 ? 'You are ready' : 'What is still missing'}
			lead={
				missing.length === 0
					? 'Everything is there for real people.'
					: `${ready} of ${needs.length} are done. Real people can come when the list is empty.`
			}
		>
			<div className="mb-8 h-6 overflow-hidden rounded-full bg-mist" aria-hidden="true">
				<div
					className="h-full rounded-full bg-spinach"
					style={{ width: `${(ready / Math.max(1, needs.length)) * 100}%` }}
				/>
			</div>
			<ul aria-label="Missing" className="grid grid-cols-1 gap-3.5 lg:grid-cols-2">
				{[...missing, ...needs.filter((one) => one.done)].map((one) => (
					<li key={one.key}>
						{one.sign ? (
							<Signed one={one} />
						) : (
							<Link
								href={one.href}
								className={`flex h-full flex-wrap items-center gap-4 rounded-[28px] p-5 text-lg leading-snug hover:outline-3 hover:outline-soil ${one.done ? 'bg-spinach-soft' : 'bg-maize-soft'}`}
							>
								<span className="min-w-0 flex-1 basis-48">
									<strong className="block text-xl">{one.name}</strong>
									{one.text}
								</span>
								<Status kind={one.done ? 'good' : 'wait'}>
									{one.done ? 'Done' : one.who === 'you' ? 'You do it' : `Needs ${one.who}`}
								</Status>
							</Link>
						)}
					</li>
				))}
			</ul>
			{modulesOn.includes('pilot') && (
				<Link
					href="/hq/pilot"
					className="mt-6 flex flex-wrap items-center gap-5 rounded-[30px] bg-water-soft p-6 text-lg leading-snug"
				>
					<Picture name="seed" size={70} />
					<span className="min-w-0 flex-1 basis-52">
						<strong className="block text-2xl">Start with a few wards</strong>
						The pilot has its own list, and says after some weeks if it is good enough.
					</span>
					<ArrowRight size={28} aria-hidden="true" />
				</Link>
			)}
			<h2 className="mt-10 mb-3 text-2xl">The six steps again</h2>
			<ul className="flex flex-wrap gap-2.5">
				{steps.map((one) => (
					<li key={one}>
						<Link
							href={`/hq/start?step=${one}`}
							className="flex min-h-13 items-center gap-2.5 rounded-xl bg-mist px-4 text-lg font-semibold"
						>
							<Picture name={words[one][2]} size={30} />
							{words[one][0]}
						</Link>
					</li>
				))}
			</ul>
		</Office>
	);
}
