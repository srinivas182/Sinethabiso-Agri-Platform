import { Check } from 'lucide-react';
import { useEffect, useState } from 'react';
import { jobKinds } from '@/lib/wards';
import { Button } from './Button';
import { Face } from './Face';
import { Choice, useSend } from './FarmParts';
import { Field } from './Field';
import { Panel } from './Panel';
import { Initial } from './Person';
import { Picture } from './Picture';
import { dayIn } from './VisitParts';

interface Worker {
	id: string;
	name: string;
	roles: string[];
	open: number;
}
interface Small {
	id: string;
	name: string;
	face: number;
}

/** Who does what until when. With a farmer that is known already, only two touches are left. */
export function JobForm({
	wards,
	farmer: known,
	kind: start = 'visit',
	title,
	words: asked = '',
	onClose,
}: {
	wards: { id: string; name: string }[];
	farmer?: Small;
	kind?: string;
	title?: string;
	words?: string;
	onClose: () => void;
}) {
	const { errors, busy, send } = useSend(onClose);
	const [ward, setWard] = useState(wards[0]?.id ?? '');
	const [team, setTeam] = useState<Worker[] | null>(null);
	const [kind, setKind] = useState(start);
	const [worker, setWorker] = useState('');
	const [farmer, setFarmer] = useState<Small | null>(known ?? null);
	const [search, setSearch] = useState('');
	const [names, setNames] = useState(true);
	const [found, setFound] = useState<Small[]>([]);
	const [words, setWords] = useState(asked);
	const [due, setDue] = useState(dayIn(1));
	useEffect(() => {
		let here = true;
		const timer = setTimeout(
			async () => {
				const answer = await fetch(`/hq/jobs/ward/${ward}?search=${encodeURIComponent(search)}`, {
					headers: { Accept: 'application/json' },
				}).catch(() => null);
				if (!here || !answer?.ok) return;
				const data = (await answer.json()) as { team: Worker[]; farmers: Small[]; farmers_too: boolean };
				setNames(data.farmers_too);
				// One person leads a region: then there is nobody to choose.
				if (data.team.length === 1) setWorker(data.team[0]?.id ?? '');
				setTeam(data.team);
				setFound(data.farmers);
			},
			search ? 250 : 0,
		);
		return () => {
			here = false;
			clearTimeout(timer);
		};
	}, [ward, search]);
	const needs = jobKinds[kind]?.farmer;
	return (
		<Panel title={title ?? (known ? `Who goes to ${known.name}?` : 'New job')} onClose={onClose}>
			<form
				className="grid gap-5"
				aria-busy={team === null}
				onSubmit={(event) => {
					event.preventDefault();
					send(`/hq/jobs/ward/${ward}`, {
						...{ kind, words: words || null, for: worker, due },
						farmer: needs ? (farmer?.id ?? null) : null,
					});
				}}
			>
				{wards.length > 1 && (
					<label className="grid min-w-0 gap-1.5 text-lg font-semibold">
						Ward
						<select
							value={ward}
							onChange={(event) => {
								setWard(event.target.value);
								setWorker('');
								setFarmer(null);
							}}
							className="min-h-14 w-full min-w-0 rounded-xl border-2 border-soil-soft bg-white px-3 font-normal"
						>
							{wards.map((one) => (
								<option key={one.id} value={one.id}>
									{one.name}
								</option>
							))}
						</select>
					</label>
				)}
				<div className="grid grid-cols-3 gap-2">
					{Object.entries(jobKinds)
						.filter(([, one]) => names || !one.farmer)
						.map(([key, one]) => (
							<Choice key={key} on={kind === key} onClick={() => setKind(key)}>
								<Picture name={one.picture} size={44} />
								{one.name}
							</Choice>
						))}
				</div>
				{needs && !known && (
					<div className="grid gap-2">
						<Field
							label="Which farmer?"
							type="search"
							autoComplete="off"
							placeholder="Write a name"
							value={farmer?.name ?? search}
							onChange={(event) => {
								setFarmer(null);
								setSearch(event.target.value);
							}}
							error={errors.farmer}
						/>
						{!farmer &&
							found.map((one) => (
								<button
									key={one.id}
									type="button"
									onClick={() => setFarmer(one)}
									className="flex min-h-14 items-center gap-3 rounded-2xl border-2 border-line px-3 text-left text-lg font-semibold"
								>
									<Face face={one.face} size={40} />
									{one.name}
								</button>
							))}
					</div>
				)}
				<Field
					label={
						kind === 'question'
							? 'What do you want to know?'
							: needs && kind !== 'bring'
								? 'In a few words, if you want'
								: 'What should be done?'
					}
					value={words}
					maxLength={200}
					onChange={(event) => setWords(event.target.value)}
					error={errors.words}
				/>
				<fieldset>
					<legend className="mb-2 text-lg font-semibold">Who does it?</legend>
					<div className="grid gap-2">
						{team?.map((one) => (
							<button
								key={one.id}
								type="button"
								aria-pressed={worker === one.id}
								onClick={() => setWorker(one.id)}
								className={`flex min-h-16 items-center gap-3 rounded-2xl border-3 px-3 text-left leading-tight ${worker === one.id ? 'border-spinach bg-spinach-soft' : 'border-line'}`}
							>
								<Initial name={one.name} size={42} />
								<span className="flex-1">
									<strong className="block text-lg">{one.name}</strong>
									{one.roles.join(', ')}
								</span>
								<span>{one.open === 0 ? 'No open jobs' : `${one.open} open`}</span>
							</button>
						))}
						{team?.length === 0 && (
							<p className="rounded-2xl bg-mist p-4 text-lg">
								Nobody works here yet. Give somebody a role in this area first.
							</p>
						)}
					</div>
					{errors.for && (
						<p role="alert" className="mt-2 font-semibold text-tomato-dark">
							{errors.for}
						</p>
					)}
				</fieldset>
				<fieldset>
					<legend className="mb-2 text-lg font-semibold">Until when?</legend>
					<div className="mb-2 flex flex-wrap gap-2">
						{(
							[
								[0, 'Today'],
								[1, 'Tomorrow'],
								[3, 'In 3 days'],
								[7, 'In a week'],
							] as const
						).map(([days, name]) => (
							<button
								key={days}
								type="button"
								aria-pressed={due === dayIn(days)}
								onClick={() => setDue(dayIn(days))}
								className={`min-h-12 rounded-xl px-4 font-semibold ${due === dayIn(days) ? 'bg-soil text-white' : 'bg-mist'}`}
							>
								{name}
							</button>
						))}
					</div>
					<Field
						label="Or another day"
						type="date"
						value={due}
						min={dayIn(0)}
						onChange={(event) => setDue(event.target.value)}
						error={errors.due}
					/>
				</fieldset>
				<Button type="submit" large icon={Check} busy={busy} disabled={team === null}>
					{kind === 'question' ? 'Send the question' : 'Give the job'}
				</Button>
			</form>
		</Panel>
	);
}
