import { Check } from 'lucide-react';
import { useState } from 'react';
import { shortDay } from '@/lib/crops';
import { abouts, states, type Visit, type VisitState } from '@/lib/wards';
import { Button } from './Button';
import { Choice, useSend } from './FarmParts';
import { Field } from './Field';
import { Panel } from './Panel';
import { Picture } from './Picture';

/** 2027-01-31, so many days from today. */
export function dayIn(days: number) {
	const day = new Date();
	day.setDate(day.getDate() + days);
	return `${day.getFullYear()}-${String(day.getMonth() + 1).padStart(2, '0')}-${String(day.getDate()).padStart(2, '0')}`;
}

/** Three faces first. Everything else may stay empty. */
export function VisitForm({
	farmer,
	onClose,
}: {
	farmer: { id: string; name: string };
	onClose: () => void;
}) {
	const { errors, busy, send } = useSend(onClose);
	const [state, setState] = useState<VisitState | null>(null);
	const [about, setAbout] = useState<string[]>([]);
	const [note, setNote] = useState('');
	const [next, setNext] = useState<number | null>(null);
	const [day, setDay] = useState(dayIn(0));
	return (
		<Panel title={`How is the farm of ${farmer.name}?`} onClose={onClose}>
			<form
				className="grid gap-5"
				onSubmit={(event) => {
					event.preventDefault();
					send(`/hq/farmers/${farmer.id}/visits`, {
						...{ state, about, note: note || null, day },
						next: next === null ? null : dayIn(next),
					});
				}}
			>
				<div className="grid grid-cols-3 gap-2">
					{Object.entries(states).map(([key, one]) => (
						<Choice key={key} on={state === key} onClick={() => setState(key as VisitState)}>
							<Picture name={one.picture} size={58} />
							{one.name}
						</Choice>
					))}
				</div>
				{errors.state && (
					<p role="alert" className="-mt-2 font-semibold text-tomato-dark">
						{errors.state}
					</p>
				)}
				<Field
					label={state === 'help' ? 'What is wrong?' : 'In a few words, if you want'}
					value={note}
					maxLength={300}
					onChange={(event) => setNote(event.target.value)}
					error={errors.note}
				/>
				<fieldset>
					<legend className="mb-2 text-lg font-semibold">What was it about?</legend>
					<div className="grid grid-cols-3 gap-2">
						{Object.entries(abouts).map(([key, one]) => (
							<Choice
								key={key}
								on={about.includes(key)}
								onClick={() =>
									setAbout(about.includes(key) ? about.filter((it) => it !== key) : [...about, key])
								}
							>
								<Picture name={one.picture} size={40} />
								{one.name}
							</Choice>
						))}
					</div>
				</fieldset>
				<fieldset>
					<legend className="mb-2 text-lg font-semibold">When do you come again?</legend>
					<div className="flex flex-wrap gap-2">
						{(
							[
								[null, 'No day yet'],
								[7, 'In a week'],
								[14, 'In two weeks'],
								[30, 'In a month'],
							] as const
						).map(([value, name]) => (
							<button
								key={name}
								type="button"
								aria-pressed={next === value}
								onClick={() => setNext(value)}
								className={`min-h-12 rounded-xl px-4 font-semibold ${next === value ? 'bg-soil text-white' : 'bg-mist'}`}
							>
								{name}
							</button>
						))}
					</div>
				</fieldset>
				<Field
					label="Day of the visit"
					type="date"
					value={day}
					max={dayIn(0)}
					onChange={(event) => setDay(event.target.value)}
					error={errors.day}
				/>
				<Button type="submit" large icon={Check} busy={busy}>
					Save the visit
				</Button>
			</form>
		</Panel>
	);
}

export const VisitRow = ({ visit }: { visit: Visit }) => (
	<li className={`flex items-start gap-3.5 rounded-2xl p-3.5 ${states[visit.state].look}`}>
		<Picture name={states[visit.state].picture} size={46} />
		<div className="min-w-0 flex-1 text-lg leading-snug">
			<p>
				<strong>{states[visit.state].name}</strong>. {visit.by}, {shortDay(visit.day)}
			</p>
			{visit.note && <p>“{visit.note}”</p>}
			{visit.next && <p>Comes again on {shortDay(visit.next)}</p>}
		</div>
	</li>
);
