import { Link, router } from '@inertiajs/react';
import { Check, Phone, Search, Undo2 } from 'lucide-react';
import { useState } from 'react';
import type { PictureName } from '@/art/art';
import { Office } from '@/layouts/Office';
import { ago } from '@/lib/yes';
import { Button } from '@/ui/Button';
import { Field } from '@/ui/Field';
import { Lines } from '@/ui/HelperTabs';
import { Pages } from '@/ui/Pages';
import { Panel } from '@/ui/Panel';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';

interface Call {
	id: string;
	number: string;
	name: string;
	phone: string;
	about: string;
	picture: PictureName;
	words: string | null;
	state: 'open' | 'busy' | 'done';
	by: string | null;
	mine: boolean;
	answer: string | null;
	at: string;
}
interface Found {
	id: string;
	name: string;
	role: string;
	questions: Record<string, string>;
}
const token = () => decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');

/** Who waits for a call, and the way to look why something does not work. */
export default function Desk({
	calls,
	done,
	before,
	next,
	waits,
	minutes,
}: {
	calls: Call[];
	done: boolean;
	before: string | null;
	next: string | null;
	waits: number;
	minutes: number;
}) {
	const [finish, setFinish] = useState<Call | null>(null);
	const [answer, setAnswer] = useState('');
	const [problem, setProblem] = useState('');
	const [words, setWords] = useState('');
	const [found, setFound] = useState<Found[] | null>(null);
	const [person, setPerson] = useState<Found | null>(null);
	const post = (url: string) =>
		router.post(
			url,
			{},
			{ preserveScroll: true, onError: (errors) => setProblem(Object.values(errors)[0] ?? '') },
		);
	const find = async () => {
		setProblem('');
		const answer = await fetch('/hq/support/find', {
			method: 'POST',
			headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-XSRF-TOKEN': token() },
			body: JSON.stringify({ words }),
		});
		const said = (await answer.json().catch(() => ({}))) as { people?: Found[]; problem?: string };
		if (answer.ok) setFound(said.people ?? []);
		else setProblem(said.problem ?? 'Write a phone number or a card number.');
	};
	return (
		<Office
			title="Help people"
			lead={
				waits === 0
					? 'Nobody waits for a call.'
					: `${waits} ${waits === 1 ? 'person waits' : 'people wait'} for a call.`
			}
		>
			<div className="grid items-start gap-8 lg:grid-cols-[3fr_2fr]">
				<section className="min-w-0">
					<nav aria-label="Show" className="mb-4 flex flex-wrap gap-2">
						{(
							[
								['/hq/support', 'Waiting', !done],
								['/hq/support?show=done', 'Helped', done],
							] as const
						).map(([href, name, on]) => (
							<Link
								key={name}
								href={href}
								aria-current={on ? 'page' : undefined}
								className={`flex min-h-12 items-center rounded-xl px-4 text-lg font-semibold ${on ? 'bg-soil text-white' : 'bg-mist'}`}
							>
								{name}
							</Link>
						))}
					</nav>
					{problem && !person && (
						<p role="alert" className="mb-4 rounded-2xl bg-tomato-soft p-4 text-lg font-semibold">
							{problem}
						</p>
					)}
					{calls.length === 0 && (
						<div className="flex flex-wrap items-center gap-6 rounded-[32px] bg-spinach-soft p-7">
							<Picture name="glad" size={100} />
							<p className="min-w-0 flex-1 basis-44 text-2xl font-semibold">All calls are made.</p>
						</div>
					)}
					<ul aria-label="Calls" className="grid gap-3.5">
						{calls.map((one) => (
							<li
								key={one.id}
								aria-label={`${one.name}, ${one.about}`}
								className={`rounded-[28px] p-5 ${one.mine && one.state === 'busy' ? 'border-3 border-soil bg-maize-soft' : 'bg-mist'}`}
							>
								<div className="flex flex-wrap items-center gap-4">
									<Picture name={one.picture} size={56} />
									<div className="min-w-0 flex-1 basis-44 text-lg leading-snug">
										<strong className="block text-xl">{one.name}</strong>
										{`${one.about}, ${ago(one.at)}`}
										{one.words && <span className="block font-semibold">{`“${one.words}”`}</span>}
										{one.answer && <span className="block">{`${one.by}: ${one.answer}`}</span>}
									</div>
									{one.state === 'busy' && !one.mine && <Status kind="wait">{`${one.by} calls`}</Status>}
									{one.state === 'done' && <Status kind="good">Helped</Status>}
								</div>
								{one.state === 'open' && (
									<Button
										large
										icon={Phone}
										className="mt-4 w-full"
										onClick={() => post(`/hq/support/calls/${one.id}/take`)}
									>
										I call
									</Button>
								)}
								{one.state === 'busy' && one.mine && (
									<div className="mt-4 flex flex-wrap gap-3">
										<a
											href={`tel:${one.phone}`}
											className="flex min-h-15 flex-1 basis-44 items-center justify-center gap-2.5 rounded-xl bg-soil px-4 text-xl font-semibold text-white"
										>
											<Phone size={24} aria-hidden="true" />
											{one.phone}
										</a>
										<Button
											large
											icon={Check}
											onClick={() => {
												setAnswer('');
												setProblem('');
												setFinish(one);
											}}
										>
											Helped
										</Button>
										<Button
											large
											tone="quiet"
											icon={Undo2}
											onClick={() => post(`/hq/support/calls/${one.id}/back`)}
										>
											Later
										</Button>
									</div>
								)}
							</li>
						))}
					</ul>
					<Pages before={before} next={next} />
				</section>
				<section className="min-w-0 rounded-[30px] border-2 border-line p-5">
					<h2 className="text-2xl">Look why it does not work</h2>
					<p className="mt-1.5 text-lg leading-snug">
						{`You see the sign-in, the phones and the SMS for ${minutes} minutes. Never money, and never the farm. The person can read that you looked.`}
					</p>
					<form
						className="mt-4 grid gap-3"
						onSubmit={(event) => {
							event.preventDefault();
							void find();
						}}
					>
						<Field
							label="Phone number or card number"
							value={words}
							onChange={(event) => setWords(event.target.value)}
							help="The whole number. You cannot look for a name."
						/>
						<Button type="submit" large icon={Search}>
							Find
						</Button>
					</form>
					{found?.length === 0 && <p className="mt-4 text-lg font-semibold">Nobody has this number.</p>}
					<ul aria-label="Found" className="mt-4 grid gap-2.5">
						{found?.map((one) => (
							<li key={one.id} className="flex flex-wrap items-center gap-3 rounded-2xl bg-mist p-4 text-lg">
								<span className="min-w-0 flex-1 basis-32">
									<strong className="block">{one.name}</strong>
									{one.role}
								</span>
								{Object.keys(one.questions).length > 0 ? (
									<Button
										className="min-h-12"
										onClick={() => {
											setProblem('');
											setPerson(one);
										}}
									>
										Ask the person
									</Button>
								) : (
									<span className="basis-full leading-snug">
										We have no question to ask. Send the person to the field officer.
									</span>
								)}
							</li>
						))}
					</ul>
				</section>
			</div>
			{finish && (
				<Panel title={`What helped ${finish.name}?`} onClose={() => setFinish(null)}>
					<form
						className="grid gap-4"
						onSubmit={(event) => {
							event.preventDefault();
							router.post(
								`/hq/support/calls/${finish.id}/done`,
								{ answer },
								{
									preserveScroll: true,
									onSuccess: () => setFinish(null),
									onError: (errors) => setProblem(errors.answer ?? ''),
								},
							);
						}}
					>
						<Lines label="In a few words" most={500} value={answer} onChange={setAnswer} error={problem} />
						<Button type="submit" large icon={Check}>
							Done
						</Button>
					</form>
				</Panel>
			)}
			{person && <Prove key={person.id} person={person} onClose={() => setPerson(null)} />}
		</Office>
	);
}

/** The helper reads a question aloud, and hears only right or wrong. */
function Prove({ person, onClose }: { person: Found; onClose: () => void }) {
	const keys = Object.keys(person.questions);
	const [data, setData] = useState({ question: keys[0] ?? '', answer: '', why: '', yes: false });
	const [errors, setErrors] = useState<Record<string, string>>({});
	return (
		<Panel title="Who is on the phone?" onClose={onClose}>
			<form
				className="grid gap-5"
				onSubmit={(event) => {
					event.preventDefault();
					router.post(`/hq/support/people/${person.id}`, data, { onError: setErrors });
				}}
			>
				{keys.length > 1 && (
					<div className="flex flex-wrap gap-2">
						{keys.map((key, n) => (
							<button
								key={key}
								type="button"
								aria-pressed={data.question === key}
								onClick={() => setData({ ...data, question: key, answer: '' })}
								className={`min-h-12 rounded-xl px-4 text-lg font-semibold ${data.question === key ? 'bg-soil text-white' : 'bg-mist'}`}
							>
								{`Question ${n + 1}`}
							</button>
						))}
					</div>
				)}
				<p className="rounded-[22px] rounded-bl-md bg-beetroot-soft p-4 text-2xl leading-snug font-semibold">
					{person.questions[data.question]}
				</p>
				<Field
					label="What the person says"
					value={data.answer}
					onChange={(event) => setData({ ...data, answer: event.target.value })}
					error={errors.answer}
					autoComplete="off"
				/>
				<Field
					label="Why do you look?"
					value={data.why}
					onChange={(event) => setData({ ...data, why: event.target.value })}
					error={errors.why}
					help="The person can read this."
				/>
				<label className="flex min-h-14 cursor-pointer items-center gap-3.5 rounded-2xl bg-mist p-4 text-lg leading-snug font-semibold">
					<input
						type="checkbox"
						checked={data.yes}
						onChange={(event) => setData({ ...data, yes: event.target.checked })}
						className="size-7 flex-none accent-spinach"
					/>
					I asked “May I look?”, and the person said yes
				</label>
				{errors.yes && (
					<p role="alert" className="font-semibold text-tomato-dark">
						{errors.yes}
					</p>
				)}
				<Button type="submit" large icon={Check}>
					Look
				</Button>
			</form>
		</Panel>
	);
}
