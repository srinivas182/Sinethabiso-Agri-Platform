import { router } from '@inertiajs/react';
import { Check, Send } from 'lucide-react';
import { useEffect, useState } from 'react';
import { weights } from '@/lib/yes';
import { Button } from './Button';
import { Field } from './Field';
import { Panel } from './Panel';
import { Initial } from './Person';
import { Words } from './Words';

interface Person {
	id: string;
	name: string;
	role: string;
	area: string;
}
export interface Start {
	what: 'proof' | 'finding';
	title?: string;
	kind?: string | null;
	about?: string | null;
	odd?: string;
}

/** The auditor asks one person, with a day. */
export function AskPanel({
	start,
	audit,
	due,
	today,
	onClose,
}: {
	start: Start;
	audit?: string;
	due: string;
	today: string;
	onClose: () => void;
}) {
	const [name, setName] = useState('');
	const [people, setPeople] = useState<Person[]>([]);
	const [to, setTo] = useState<Person | null>(null);
	const [form, setForm] = useState({ title: start.title ?? '', words: '', due, weight: 2 });
	const [errors, setErrors] = useState<Record<string, string>>({});
	const [busy, setBusy] = useState(false);
	useEffect(() => {
		if (name.trim().length < 2) return setPeople([]);
		const stop = new AbortController();
		const wait = setTimeout(() => {
			fetch(`/hq/audit/people?${new URLSearchParams({ name })}`, {
				headers: { Accept: 'application/json' },
				signal: stop.signal,
			})
				.then((answer) => (answer.ok ? answer.json() : { people: [] }))
				.then((json: { people: Person[] }) => setPeople(json.people))
				.catch(() => {});
		}, 250);
		return () => {
			clearTimeout(wait);
			stop.abort();
		};
	}, [name]);
	const finding = start.what === 'finding';
	return (
		<Panel title={finding ? 'What must become better?' : 'Ask for a proof'} onClose={onClose}>
			<form
				className="grid gap-5"
				onSubmit={(event) => {
					event.preventDefault();
					router.post(
						'/hq/audit/points',
						{
							...form,
							what: start.what,
							kind: start.kind ?? null,
							about: start.about ?? null,
							odd: start.odd ?? null,
							audit: audit ?? null,
							to: to?.id ?? '',
						},
						{
							preserveScroll: true,
							onStart: () => setBusy(true),
							onFinish: () => setBusy(false),
							onError: setErrors,
							onSuccess: onClose,
						},
					);
				}}
			>
				{to ? (
					<div className="flex items-center gap-3 rounded-2xl bg-spinach-soft p-3 text-lg">
						<Initial name={to.name} />
						<span className="min-w-0 flex-1 leading-snug">
							<strong className="block">{to.name}</strong>
							{`${to.role}, ${to.area}`}
						</span>
						<button
							type="button"
							onClick={() => setTo(null)}
							className="min-h-11 px-2 font-semibold underline underline-offset-4"
						>
							Change
						</button>
					</div>
				) : (
					<div>
						<Field
							label="Who answers?"
							placeholder="Write a name"
							autoComplete="off"
							value={name}
							onChange={(event) => setName(event.target.value)}
							error={errors.to}
						/>
						<ul className="mt-2 grid gap-2">
							{people.map((one) => (
								<li key={one.id}>
									<button
										type="button"
										onClick={() => setTo(one)}
										className="flex min-h-16 w-full items-center gap-3 rounded-2xl border-2 border-line p-2 text-left text-lg hover:border-soil"
									>
										<Initial name={one.name} size={42} />
										<span className="min-w-0 leading-snug">
											<strong className="block">{one.name}</strong>
											{`${one.role}, ${one.area}`}
										</span>
									</button>
								</li>
							))}
						</ul>
					</div>
				)}
				<Field
					label={finding ? 'In a few words' : 'What do you want to see?'}
					value={form.title}
					onChange={(event) => setForm({ ...form, title: event.target.value })}
					error={errors.title}
				/>
				<Words
					label={finding ? 'What did you see, and what is better?' : 'Why do you ask?'}
					value={form.words}
					onChange={(words) => setForm({ ...form, words })}
					error={errors.words}
				/>
				{finding && (
					<fieldset>
						<legend className="mb-2 text-lg font-semibold">How important is it?</legend>
						<div className="grid grid-cols-3 gap-2">
							{[1, 2, 3].map((n) => (
								<button
									key={n}
									type="button"
									aria-pressed={form.weight === n}
									onClick={() => setForm({ ...form, weight: n })}
									className={`flex min-h-14 items-center justify-center gap-1 rounded-xl border-3 px-1 text-lg font-semibold ${form.weight === n ? 'border-spinach bg-spinach-soft' : 'border-line'}`}
								>
									{form.weight === n && <Check size={20} strokeWidth={3} aria-hidden="true" />}
									{weights[n]}
								</button>
							))}
						</div>
					</fieldset>
				)}
				<Field
					label="Until which day?"
					type="date"
					min={today}
					value={form.due}
					onChange={(event) => setForm({ ...form, due: event.target.value })}
					error={errors.due}
				/>
				{errors.work && (
					<p role="alert" className="text-lg font-semibold text-tomato-dark">
						{errors.work}
					</p>
				)}
				<Button type="submit" large icon={Send} busy={busy}>
					Send
				</Button>
			</form>
		</Panel>
	);
}
