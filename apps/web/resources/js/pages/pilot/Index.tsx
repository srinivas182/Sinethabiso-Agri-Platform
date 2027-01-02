import { Link, router } from '@inertiajs/react';
import { ArrowRight, Check, Minus, Plus, Search } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import type { PictureName } from '@/art/art';
import { Office } from '@/layouts/Office';
import { Button } from '@/ui/Button';
import { Field } from '@/ui/Field';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';

interface Numbers {
	good: number;
	all: number;
}
interface Props {
	pilot: {
		id: string;
		name: string;
		state: 'plan' | 'runs' | 'over';
		from: string | null;
		weeks: number;
		week: number;
		goals: Record<string, number>;
		example: boolean;
		anyway: string | null;
		decision: string | null;
		why: string | null;
		decidedBy: string | null;
		decidedAt: string | null;
	} | null;
	wards: {
		id: string;
		name: string;
		done: number;
		note: string;
		steps: Record<string, { by?: string; on?: string; text?: string } | null>;
	}[];
	steps: { key: string; name: string; text: string; picture: PictureName; auto: boolean }[];
	goals: Record<string, string>;
	least: Record<string, number>;
	weeks: { week: string; numbers: Record<string, Numbers>; counted: string }[];
	advice: { say: 'early' | 'go' | 'repair' | 'stop'; missing: string[]; unknown: string[] } | null;
	said: { people: number; wrong: { key: string; n: number }[]; words: string[] } | null;
	troubles: Record<string, { name: string; picture: PictureName }>;
	decisions: Record<string, string>;
	leads: boolean;
	needs: number;
	choose: { id: string; name: string; above: string }[];
	find: string;
}
const date = (day: string) =>
	new Intl.DateTimeFormat('en-ZA', { day: 'numeric', month: 'long' }).format(new Date(`${day}T12:00`));
const pictures: Record<string, PictureName> = {
	used: 'new-phone',
	slips: 'slip',
	phones: 'no-net',
	trained: 'star',
	easy: 'glad',
};
/** Null: too few to be fair. */
const part = (one: Numbers | undefined, least: number) =>
	!one || one.all < least ? null : Math.floor((one.good * 100) / one.all);

export default function Index(props: Props) {
	const { pilot, leads, advice } = props;
	if (!pilot) return <Plan {...props} />;
	const title = {
		plan: 'Before the pilot starts',
		runs: pilot.week > pilot.weeks ? 'The pilot is over its time' : `Week ${pilot.week} of ${pilot.weeks}`,
		over: props.decisions[pilot.decision ?? 'stop'] ?? '',
	}[pilot.state];
	return (
		<Office title={title} lead={pilot.name}>
			{pilot.example && (
				<p className="mb-6 flex items-center gap-4 rounded-3xl border-3 border-dashed border-soil p-4 text-lg font-semibold">
					<Picture name="unsure" size={46} />
					<span className="min-w-0 flex-1">This is an example. All numbers of it are invented.</span>
				</p>
			)}
			{pilot.state === 'plan' ? <Ready {...props} /> : <Runs {...props} />}
			<Wards {...props} />
			{pilot.state === 'runs' && leads && advice && <Decide {...props} />}
			{pilot.state === 'over' && leads && (
				<Link
					href="/hq/pilot?new=1"
					className="mt-8 inline-flex min-h-15 items-center gap-3 rounded-xl bg-soil px-6 text-xl font-semibold text-white"
				>
					<Plus size={26} aria-hidden="true" />
					Plan another one
				</Link>
			)}
		</Office>
	);
}

/** Which wards, and how long. */
function Plan({ choose, find }: Props) {
	const [name, setName] = useState('');
	const [weeks, setWeeks] = useState(6);
	const [chosen, setChosen] = useState<{ id: string; name: string }[]>([]);
	const [words, setWords] = useState(find);
	const [errors, setErrors] = useState<Record<string, string>>({});
	const [busy, setBusy] = useState(false);
	const look = (event: FormEvent) => {
		event.preventDefault();
		router.get(
			'/hq/pilot',
			{ new: 1, find: words },
			{ preserveState: true, preserveScroll: true, only: ['choose', 'find'] },
		);
	};
	return (
		<Office
			title="Try it in a few wards first"
			lead="Small mistakes stay small, and people help to repair them."
		>
			<div className="grid items-start gap-8 lg:grid-cols-[1.4fr_1fr]">
				<div className="grid min-w-0 gap-6">
					<Field
						label="What do you call it?"
						placeholder="First wards of Region 7"
						maxLength={80}
						value={name}
						onChange={(event) => setName(event.target.value)}
						error={errors.name}
					/>
					<section>
						<h2 className="mb-3 text-2xl">Which wards?</h2>
						<form onSubmit={look} className="mb-3 flex items-end gap-2">
							<span className="min-w-0 flex-1">
								<Field
									label="Ward or region"
									type="search"
									value={words}
									onChange={(event) => setWords(event.target.value)}
								/>
							</span>
							<button
								type="submit"
								aria-label="Look for it"
								className="grid size-14 flex-none place-items-center rounded-xl bg-soil text-white"
							>
								<Search size={26} aria-hidden="true" />
							</button>
						</form>
						<ul className="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
							{[...chosen.filter((one) => !choose.some((other) => other.id === one.id)), ...choose].map(
								(one) => {
									const on = chosen.some((other) => other.id === one.id);
									return (
										<li key={one.id}>
											<button
												type="button"
												aria-pressed={on}
												onClick={() =>
													setChosen(on ? chosen.filter((other) => other.id !== one.id) : [...chosen, one])
												}
												className={`flex min-h-16 w-full items-center justify-between gap-3 rounded-2xl px-5 text-left text-lg ${on ? 'bg-soil text-white' : 'bg-mist'}`}
											>
												<span>
													<strong className="block text-xl">{one.name}</strong>
													{'above' in one ? (one.above as string) : ''}
												</span>
												{on && <Check size={26} strokeWidth={3} aria-hidden="true" />}
											</button>
										</li>
									);
								},
							)}
						</ul>
						{errors.wards && (
							<p role="alert" className="mt-2 text-lg font-semibold text-tomato-dark">
								{errors.wards}
							</p>
						)}
					</section>
					<div className="flex flex-wrap items-center justify-between gap-3 rounded-3xl bg-mist p-4">
						<span className="text-xl font-semibold">How many weeks?</span>
						<span className="flex items-center gap-3">
							<button
								type="button"
								aria-label="One week less"
								disabled={weeks <= 4}
								onClick={() => setWeeks(weeks - 1)}
								className="grid size-14 place-items-center rounded-2xl bg-white disabled:opacity-40"
							>
								<Minus size={28} aria-hidden="true" />
							</button>
							<output className="w-12 text-center text-3xl font-bold tabular-nums">{weeks}</output>
							<button
								type="button"
								aria-label="One week more"
								disabled={weeks >= 26}
								onClick={() => setWeeks(weeks + 1)}
								className="grid size-14 place-items-center rounded-2xl bg-soil text-white disabled:opacity-40"
							>
								<Plus size={28} aria-hidden="true" />
							</button>
						</span>
					</div>
					{errors.work && (
						<p role="alert" className="text-lg font-semibold text-tomato-dark">
							{errors.work}
						</p>
					)}
					<Button
						large
						icon={ArrowRight}
						busy={busy}
						className="flex-row-reverse justify-self-start"
						onClick={() =>
							router.post(
								'/hq/pilot',
								{ name, weeks, wards: chosen.map((one) => one.id) },
								{ onStart: () => setBusy(true), onFinish: () => setBusy(false), onError: setErrors },
							)
						}
					>
						Plan the pilot
					</Button>
				</div>
				<aside className="rounded-[36px] bg-maize p-7 text-xl leading-snug">
					<Picture name="seed" size={90} />
					<h2 className="mt-3 text-2xl">What we advise</h2>
					<ul className="mt-3 grid gap-2.5">
						<li>Three to five wards, and not all easy ones.</li>
						<li>Six weeks. In the first two everything is new.</li>
						<li>One person in each ward whom everybody can call.</li>
						<li>Repair what people say before you add wards.</li>
					</ul>
				</aside>
			</div>
		</Office>
	);
}

/** What is missing, and the start. */
function Ready({ pilot, wards, steps, needs, leads }: Props) {
	const [why, setWhy] = useState('');
	const [errors, setErrors] = useState<Record<string, string>>({});
	const open = wards.reduce((sum, one) => sum + steps.length - one.done, 0);
	if (!leads || !pilot) return null;
	return (
		<section className="mb-8 grid gap-4 lg:grid-cols-2">
			<Link
				href="/hq/start?step=list"
				className={`flex items-center gap-4 rounded-[30px] p-6 ${needs === 0 ? 'bg-spinach-soft' : 'bg-maize-soft'}`}
			>
				<Picture name={needs === 0 ? 'glad' : 'stamp'} size={70} />
				<span className="min-w-0 flex-1 text-lg">
					<strong className="block text-2xl">
						{needs === 0 ? 'The programme is ready' : `${needs} things for the programme`}
					</strong>
					Law, keys, backup and people
				</span>
				<ArrowRight size={28} aria-hidden="true" className="flex-none" />
			</Link>
			<form
				className="grid gap-3 rounded-[30px] bg-mist p-6"
				onSubmit={(event) => {
					event.preventDefault();
					router.post(`/hq/pilot/${pilot.id}/start`, { why: why || null }, { onError: setErrors });
				}}
			>
				<p className="text-xl font-bold">
					{open + needs === 0 ? 'Everything is there.' : `${open + needs} things are still missing.`}
				</p>
				{open + needs > 0 && (
					<Field
						label="Why do you start anyway?"
						value={why}
						maxLength={300}
						onChange={(event) => setWhy(event.target.value)}
						error={errors.why ?? errors.work}
						help="It stays on this page until the end."
					/>
				)}
				<Button
					type="submit"
					large
					className="justify-self-start"
					tone={open + needs === 0 ? 'main' : 'strong'}
				>
					Start today
				</Button>
			</form>
		</section>
	);
}

const Wards = ({ pilot, wards, steps }: Props) => (
	<section className="mt-9">
		<h2 className="mb-4 text-3xl">The start list</h2>
		<ul aria-label="Wards" className="grid grid-cols-1 gap-5 xl:grid-cols-2">
			{wards.map((ward) => (
				<li key={ward.id} className="rounded-[32px] border-3 border-line p-5">
					<div className="flex flex-wrap items-center justify-between gap-2">
						<h3 className="text-2xl">{ward.name}</h3>
						<Status
							kind={ward.done === steps.length ? 'good' : 'wait'}
						>{`${ward.done} of ${steps.length}`}</Status>
					</div>
					<p className="mt-1 text-lg">{ward.note}</p>
					<ul className="mt-4 grid gap-2">
						{steps.map((step) => {
							const done = ward.steps[step.key];
							const look = `flex w-full items-center gap-3.5 rounded-2xl p-3 text-left ${done ? 'bg-spinach-soft' : 'bg-mist'}`;
							const inside = (
								<>
									<Picture name={step.picture} size={44} />
									<span className="min-w-0 flex-1 leading-snug">
										<strong className="block text-lg">{step.name}</strong>
										{done ? (done.text ?? `${done.by}, ${date(done.on ?? '')}`) : step.text}
									</span>
									<span
										className={`grid size-10 flex-none place-items-center rounded-full ${done ? 'bg-spinach text-white' : step.auto ? 'bg-white text-soil-soft' : 'border-3 border-soil bg-white'}`}
									>
										{done ? (
											<Check size={24} strokeWidth={3} aria-label="Done" />
										) : (
											step.auto && <Minus size={22} aria-label="Not yet" />
										)}
									</span>
								</>
							);
							return (
								<li key={step.key}>
									{step.auto || pilot?.state === 'over' ? (
										<div className={look}>{inside}</div>
									) : (
										<button
											type="button"
											aria-pressed={!!done}
											aria-label={`${step.name}, ${ward.name}`}
											onClick={() =>
												router.put(
													`/hq/pilot/${pilot?.id}/wards/${ward.id}/${step.key}`,
													{ done: !done },
													{ preserveScroll: true },
												)
											}
											className={look}
										>
											{inside}
										</button>
									)}
								</li>
							);
						})}
					</ul>
				</li>
			))}
		</ul>
	</section>
);

/** How it goes: five questions, this week and the weeks before. */
function Runs({ pilot, goals, least, weeks, said, troubles }: Props) {
	if (!pilot) return null;
	const now = weeks[0];
	return (
		<>
			{pilot.state === 'over' && (
				<p className="mb-6 rounded-3xl bg-mist p-5 text-xl">
					<strong className="block">{`${pilot.decidedBy}, ${date(pilot.decidedAt ?? '')}`}</strong>
					{pilot.why}
				</p>
			)}
			{pilot.state === 'runs' && pilot.decision === 'repair' && (
				<p className="mb-6 rounded-3xl bg-maize-soft p-5 text-xl">
					<strong className="block">{`We repair first. ${pilot.decidedBy}, ${date(pilot.decidedAt ?? '')}`}</strong>
					{pilot.why}
				</p>
			)}
			{pilot.anyway && (
				<p className="mb-6 rounded-3xl bg-maize-soft p-5 text-lg">
					<strong>It started although something was missing: </strong>
					{pilot.anyway}
				</p>
			)}
			<ul aria-label="How it goes" className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
				{Object.keys(pilot.goals)
					.filter((key) => now?.numbers[key] !== undefined || !now)
					.map((key) => {
						const goal = pilot.goals[key] ?? 0;
						const is = part(now?.numbers[key], least[key] ?? 1);
						const good = is !== null && is >= goal;
						return (
							<li
								key={key}
								className={`grid content-start gap-3 rounded-[30px] p-6 ${is === null ? 'bg-mist' : good ? 'bg-spinach-soft' : 'bg-tomato-soft'}`}
							>
								<div className="flex items-center justify-between gap-3">
									<Picture name={pictures[key] ?? 'star'} size={58} />
									<Status kind={is === null ? 'none' : good ? 'good' : 'bad'}>
										{is === null ? 'Too few to say' : good ? 'Good' : 'Needs work'}
									</Status>
								</div>
								<p className="text-5xl font-bold tabular-nums">
									{is === null ? '–' : is}
									{is !== null && <span className="text-2xl font-semibold"> of 100</span>}
								</p>
								<div className="relative h-4 rounded-full bg-white" aria-hidden="true">
									<div
										className={`h-full rounded-full ${good ? 'bg-spinach' : 'bg-tomato'}`}
										style={{ width: `${is ?? 0}%` }}
									/>
									<span
										className="absolute -top-1.5 h-7 w-1.5 rounded bg-soil"
										style={{ left: `calc(${goal}% - 3px)` }}
									/>
								</div>
								<p className="text-lg leading-snug">
									{goals[key]}
									<span className="block font-semibold">{`Goal: ${goal}. ${now?.numbers[key]?.good ?? 0} of ${now?.numbers[key]?.all ?? 0}`}</span>
								</p>
								{weeks.length > 1 && (
									<div className="flex h-12 items-end gap-1.5" role="img" aria-label="The weeks before">
										{[...weeks].reverse().map((week) => {
											const one = part(week.numbers[key], least[key] ?? 1);
											return (
												<span
													key={week.week}
													className={`w-5 rounded-t-md ${one === null ? 'bg-line' : one >= goal ? 'bg-spinach' : 'bg-tomato'}`}
													style={{ height: `${Math.max(10, one ?? 10)}%` }}
												/>
											);
										})}
									</div>
								)}
							</li>
						);
					})}
			</ul>
			<section className="mt-8 rounded-[32px] bg-beetroot-soft p-6">
				<h2 className="text-2xl">What people say was hard this week</h2>
				{!said || said.people < (least.easy ?? 5) ? (
					<p className="mt-2 text-lg">{`${said?.people ?? 0} answered. From ${least.easy ?? 5} on you see it, so that nobody is recognised.`}</p>
				) : said.wrong.length === 0 ? (
					<p className="mt-2 text-lg">{`${said.people} answered, and nobody named a trouble.`}</p>
				) : (
					<ul className="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
						{said.wrong.map((one) => (
							<li key={one.key} className="flex items-center gap-4 rounded-2xl bg-white p-4">
								<Picture name={troubles[one.key]?.picture ?? 'unsure'} size={52} />
								<span className="text-lg leading-snug">
									<strong className="block text-xl">{troubles[one.key]?.name}</strong>
									{`${one.n} of ${said.people} people`}
								</span>
							</li>
						))}
					</ul>
				)}
				{said && said.words.length > 0 && (
					<ul className="mt-4 grid gap-2 text-lg">
						{said.words.map((one) => (
							<li key={one} className="rounded-2xl bg-white px-4 py-3">
								{one}
							</li>
						))}
					</ul>
				)}
			</section>
		</>
	);
}

/** The program says what the numbers say. A person decides. */
function Decide({ pilot, advice, goals, decisions }: Props) {
	const [decision, setDecision] = useState('');
	const [why, setWhy] = useState('');
	const [errors, setErrors] = useState<Record<string, string>>({});
	if (!pilot || !advice) return null;
	const words = {
		early: ['Too early to say', 'unsure', 'bg-mist'],
		go: ['The numbers say: go on', 'glad', 'bg-spinach-soft'],
		repair: ['The numbers say: repair first', 'spanner', 'bg-maize-soft'],
		stop: ['The numbers say: stop and think', 'sad', 'bg-tomato-soft'],
	} as const;
	const [title, picture, look] = words[advice.say];
	const list = advice.say === 'early' ? advice.unknown : advice.missing;
	return (
		<section className={`mt-9 rounded-[32px] p-6 ${look}`}>
			<div className="flex flex-wrap items-center gap-5">
				<Picture name={picture} size={80} />
				<div className="min-w-0 flex-1 basis-60 text-lg leading-snug">
					<h2 className="text-3xl">{title}</h2>
					{advice.say === 'early' && <p>Four weeks at least, and two weeks in a row that can be counted.</p>}
					{list.length > 0 && (
						<p>
							{advice.say === 'early' ? 'Not known yet: ' : 'Not there yet: '}
							{list.map((key) => goals[key]?.toLowerCase()).join('; ')}.
						</p>
					)}
				</div>
			</div>
			<form
				className="mt-5 grid gap-4 rounded-[26px] bg-white p-5"
				onSubmit={(event) => {
					event.preventDefault();
					router.post(
						`/hq/pilot/${pilot.id}/decide`,
						{ decision, why },
						{ onError: setErrors, onSuccess: () => setErrors({}) },
					);
				}}
			>
				<fieldset>
					<legend className="mb-3 text-xl font-bold">You decide</legend>
					<div className="grid grid-cols-1 gap-2.5 md:grid-cols-3">
						{Object.entries(decisions).map(([key, name]) => (
							<button
								key={key}
								type="button"
								aria-pressed={decision === key}
								onClick={() => setDecision(key)}
								className={`min-h-16 rounded-2xl px-4 text-left text-lg font-semibold ${decision === key ? 'bg-soil text-white' : 'bg-mist'}`}
							>
								{name}
							</button>
						))}
					</div>
					{errors.decision && (
						<p role="alert" className="mt-2 font-semibold text-tomato-dark">
							{errors.decision}
						</p>
					)}
				</fieldset>
				<Field
					label="Why?"
					value={why}
					maxLength={500}
					onChange={(event) => setWhy(event.target.value)}
					error={errors.why}
				/>
				<Button type="submit" large className="justify-self-start">
					Decide
				</Button>
			</form>
		</section>
	);
}
