import { Link, router } from '@inertiajs/react';
import { Check, Mic } from 'lucide-react';
import { useState } from 'react';
import { Office } from '@/layouts/Office';
import { ago } from '@/lib/yes';
import { Button } from '@/ui/Button';
import { Field } from '@/ui/Field';
import { HelperTabs, type Rights } from '@/ui/HelperTabs';
import { Pages } from '@/ui/Pages';
import { Status } from '@/ui/Status';

interface Props {
	service: string | null;
	example: boolean;
	on: boolean;
	month: Record<string, number>;
	limit: number;
	each: number;
	day: number;
	cents: number;
	model: string;
	kind: string | null;
	rights: Rights;
	log: {
		id: string;
		words: string;
		at: string;
		kind: string;
		topic: string | null;
		state: string;
		by: string;
		helped: boolean | null;
		office: boolean;
		voice: boolean;
		said: string[];
		number: string | null;
		reply: string | null;
		replier: string | null;
	}[];
	before: string | null;
	next: string | null;
}
/** kind => [name, colour of its part] */
const kinds: Record<string, [string, string]> = {
	lesson: ['A checked sentence', 'bg-spinach'],
	own: ['The own farm', 'bg-water'],
	number: ['A number for the office', 'bg-maize'],
	person: ['Only a person may answer', 'bg-beetroot'],
	danger: ['Danger', 'bg-tomato'],
	unknown: ['Not known', 'bg-soil-soft'],
};
const number = (n: number) => n.toLocaleString('en-ZA');

/** How it goes, what it costs, and every question with what was said. */
export default function Use(props: Props) {
	const { service, example, on, month, limit, cents, kind, rights, log } = props;
	const [wanted, setWanted] = useState(String(limit));
	const [error, setError] = useState<string>();
	const n = (key: string) => month[key] ?? 0;
	const asked = n('asked');
	const judged = n('yes') + n('no');
	const known = n('lesson') + n('own') + n('number');
	const save = (next: boolean) =>
		router.put(
			'/hq/questions/use',
			{ on: next, limit: wanted },
			{ preserveScroll: true, onSuccess: () => setError(undefined), onError: (all) => setError(all.limit) },
		);
	return (
		<Office
			title="How the helper does"
			lead={
				asked === 0
					? 'Nobody asked anything this month.'
					: `${Math.round((known / asked) * 100)} of 100 questions got an answer at once. People answer the others.`
			}
		>
			<HelperTabs at="use" rights={rights} />
			<div className="grid items-start gap-7 lg:grid-cols-[3fr_2fr]">
				<section className="rounded-[30px] bg-mist p-6">
					<h2 className="text-2xl">Questions this month</h2>
					<p className="mt-1 text-[56px] leading-none font-bold tabular-nums">{number(asked)}</p>
					<div aria-hidden="true" className="mt-4 flex h-9 overflow-hidden rounded-xl bg-white">
						{Object.entries(kinds).map(([key, [, look]]) => (
							<span key={key} className={look} style={{ width: `${(n(key) / Math.max(1, asked)) * 100}%` }} />
						))}
					</div>
					<ul className="mt-4 grid gap-x-8 gap-y-2 text-lg min-[420px]:grid-cols-2">
						{Object.entries(kinds).map(([key, [name, look]]) => (
							<li key={key} className="flex items-center gap-2.5">
								<span aria-hidden="true" className={`size-5 flex-none rounded-md ${look}`} />
								<span className="flex-1">{name}</span>
								<strong className="tabular-nums">{number(n(key))}</strong>
							</li>
						))}
					</ul>
					<p className="mt-5 text-lg font-semibold">
						{judged === 0
							? 'Nobody said yet if an answer helped.'
							: `${n('yes')} of ${judged} people said that the answer helped.`}
					</p>
				</section>
				<section className="rounded-[30px] border-2 border-line p-6">
					<h2 className="text-2xl">The AI</h2>
					<p className="mt-2 flex flex-wrap items-center gap-2.5 text-lg">
						{example ? (
							<Status kind="none">Example, not real</Status>
						) : !on ? (
							<Status kind="none">Off</Status>
						) : service ? (
							<Status kind="good">{service}</Status>
						) : (
							<Status kind="none">Not connected</Status>
						)}
					</p>
					<p className="mt-3 text-lg leading-snug">
						It only chooses among our checked sentences. It writes nothing that a farmer hears. It gets the
						question without numbers of people, and without the names that we find.
					</p>
					<dl className="mt-4 grid grid-cols-2 gap-3 text-lg">
						<div>
							<dt>Asked the AI</dt>
							<dd className="text-2xl font-bold tabular-nums">{number(n('sent'))}</dd>
						</div>
						<div>
							<dt>Cost, at most</dt>
							<dd className="text-2xl font-bold tabular-nums">{`$${(cents / 100).toFixed(2)}`}</dd>
						</div>
					</dl>
					{rights.set && (
						<form
							className="mt-5 grid gap-4"
							onSubmit={(event) => {
								event.preventDefault();
								save(on);
							}}
						>
							<Field
								label="Questions to the AI in a month"
								inputMode="numeric"
								value={wanted}
								onChange={(event) => setWanted(event.target.value)}
								error={error}
								help={`At this number our own words answer. One person asks at most ${props.day} questions in a day, and the AI hears ${props.each} of them in a month.`}
							/>
							<div className="flex flex-wrap gap-3">
								<Button type="submit" icon={Check} className="min-h-13 text-lg">
									Save
								</Button>
								<Button
									tone={on ? 'danger' : 'strong'}
									className="min-h-13 text-lg"
									onClick={() => save(!on)}
								>
									{on ? 'Switch the AI off' : 'Switch the AI on'}
								</Button>
							</div>
						</form>
					)}
				</section>
			</div>
			<section className="mt-10">
				<h2 className="mb-3 text-2xl">Every question and its answer</h2>
				<nav aria-label="Show" className="mb-4 flex flex-wrap gap-2">
					{[
						[null, 'All'],
						['unknown', 'Not known'],
						['no', 'Did not help'],
						['person', 'For a person'],
						['danger', 'Danger'],
					].map(([key, name]) => (
						<Link
							key={name}
							href={key ? `/hq/questions/use?kind=${key}` : '/hq/questions/use'}
							preserveScroll
							aria-current={kind === key ? 'page' : undefined}
							className={`flex min-h-12 items-center rounded-xl px-4 text-lg font-semibold ${kind === key ? 'bg-soil text-white' : 'bg-mist'}`}
						>
							{name}
						</Link>
					))}
				</nav>
				{log.length === 0 && <p className="rounded-3xl bg-mist p-6 text-lg">There is nothing here.</p>}
				<ul aria-label="Log" className="grid gap-3">
					{log.map((one) => (
						<li key={one.id} className="rounded-3xl border-2 border-line p-5 text-lg leading-snug">
							<div className="flex flex-wrap items-center gap-x-4 gap-y-2">
								<strong className="min-w-0 flex-1 basis-52 text-xl">{one.words}</strong>
								<span className="flex items-center gap-2">
									{one.voice && <Mic size={20} aria-label="Spoken" />}
									{ago(one.at)}
								</span>
							</div>
							<p className="mt-1.5">
								{one.number ??
									(one.said.length > 0
										? one.said.join(' ')
										: one.kind === 'own'
											? `Showed the own page: ${one.topic}`
											: 'Said that a person answers.')}
							</p>
							{one.reply && <p className="mt-1.5 font-semibold">{`${one.replier}: ${one.reply}`}</p>}
							<div className="mt-3 flex flex-wrap items-center gap-2">
								<span className="flex items-center gap-2 text-base">
									<span
										aria-hidden="true"
										className={`size-4 rounded ${kinds[one.kind]?.[1] ?? 'bg-line'}`}
									/>
									{kinds[one.kind]?.[0] ?? 'Not understood'}
									{one.by === 'words' ? ', found by our own words' : ', chosen by the AI'}
								</span>
								{one.helped !== null && (
									<Status kind={one.helped ? 'good' : 'bad'}>
										{one.helped ? 'It helped' : 'Did not help'}
									</Status>
								)}
								{one.state === 'asked' && <Status kind="wait">Waits for a person</Status>}
							</div>
						</li>
					))}
				</ul>
				<Pages before={props.before} next={props.next} />
			</section>
		</Office>
	);
}
