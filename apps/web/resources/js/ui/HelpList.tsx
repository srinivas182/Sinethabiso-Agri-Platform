import { Link, router } from '@inertiajs/react';
import { Phone, Send } from 'lucide-react';
import { type ReactNode, useState } from 'react';
import type { PictureName } from '@/art/art';
import { Office } from '@/layouts/Office';
import type { Ai } from '@/ui/AiBox';
import { Button } from '@/ui/Button';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';

export interface HelpOne {
	id: string;
	kind: string;
	note: string | null;
	photo: string | null;
	answer: string | null;
	by: string | null;
	at: string;
	/** The crop or the animals. */
	of: string;
	picture: PictureName;
	farmer: { id: string; name: string; area: string; phone: string | null };
	write: boolean;
	ai?: Ai | null;
}
const ago = (at: string) => {
	const days = Math.floor((Date.now() - new Date(at).getTime()) / 86_400_000);
	return days === 0 ? 'Today' : days === 1 ? 'Yesterday' : `${days} days ago`;
};

type Kinds = Record<string, { name: string; picture: PictureName }>;

type Aside = (one: HelpOne, write: (words: string) => void) => ReactNode;

function Card({
	one,
	base,
	farm,
	kinds,
	aside,
}: {
	one: HelpOne;
	base: string;
	farm: string;
	kinds: Kinds;
	aside?: Aside;
}) {
	const [answer, setAnswer] = useState(one.answer ?? '');
	// The start of the answer that the photo AI gave. Another choice changes it, and what the officer wrote stays.
	const [start, setStart] = useState('');
	const begin = (words: string) => {
		setAnswer((old) => (old.startsWith(start) ? words + old.slice(start.length) : old));
		setStart(words);
	};
	const [problem, setProblem] = useState('');
	const send = (solved: boolean) =>
		router.post(
			`${base}/${one.id}/answer`,
			{ answer, solved },
			{ preserveScroll: true, onError: (errors) => setProblem(errors.answer ?? '') },
		);
	const kind = kinds[one.kind] ?? { name: one.kind, picture: 'call' as PictureName };
	return (
		<li className="grid gap-5 rounded-[30px] border-2 border-line p-5 md:grid-cols-[240px_1fr]">
			{one.photo ? (
				<img
					src={one.photo}
					alt={`${kind.name} on ${one.of.toLowerCase()}`}
					loading="lazy"
					className="h-56 w-full rounded-3xl bg-mist object-cover"
				/>
			) : (
				<div className="grid h-44 place-items-center rounded-3xl bg-tomato-soft md:h-56">
					<Picture name={kind.picture} size={120} />
				</div>
			)}
			<div className="min-w-0">
				<div className="flex flex-wrap items-center gap-2.5">
					<Picture name={one.picture} size={42} />
					<h2 className="text-2xl">
						{kind.name}
						{`, ${one.of.toLowerCase()}`}
					</h2>
				</div>
				<p className="text-lg">
					<Link
						href={`/hq/farmers/${one.farmer.id}/${farm}`}
						className="inline-flex min-h-11 items-center font-semibold underline underline-offset-4"
					>
						{one.farmer.name}
					</Link>
					, {one.farmer.area}. {ago(one.at)}.
				</p>
				{one.note && <p className="mt-2 text-lg">“{one.note}”</p>}
				{one.farmer.phone && (
					<a
						href={`tel:${one.farmer.phone}`}
						className="mt-3 inline-flex min-h-12 items-center gap-2.5 rounded-xl bg-soil px-4 font-semibold text-white"
					>
						<Phone size={20} aria-hidden="true" />
						{one.farmer.phone}
					</a>
				)}
				{aside?.(one, begin)}
				{one.write ? (
					<form
						className="mt-4 grid gap-3"
						onSubmit={(event) => {
							event.preventDefault();
							send(false);
						}}
					>
						<label className="grid gap-1.5 text-lg font-semibold">
							What can {one.farmer.name.split(' ')[0]} do?
							<textarea
								rows={2}
								maxLength={400}
								value={answer}
								onChange={(event) => setAnswer(event.target.value)}
								className="rounded-xl border-2 border-soil-soft p-3 font-normal"
							/>
						</label>
						{problem && (
							<p role="alert" className="font-semibold text-tomato-dark">
								{problem}
							</p>
						)}
						<div className="flex flex-wrap gap-3">
							<Button type="submit" icon={Send} className="min-h-13 text-lg">
								Send the answer
							</Button>
							<Button tone="quiet" className="min-h-13 text-lg" onClick={() => send(true)}>
								Send, and it is solved
							</Button>
						</div>
					</form>
				) : (
					one.answer && (
						<p className="mt-3 text-lg">
							<strong>{one.by}:</strong> {one.answer}
						</p>
					)
				)}
				{one.answer && one.write && (
					<p className="mt-3">
						<Status kind="good">{`Answered by ${one.by}`}</Status>
					</p>
				)}
			</div>
		</li>
	);
}

/** People who wait for help, the longest on top, with the answer next to the photo. */
export function HelpList({
	title,
	base,
	farm,
	kinds,
	problems,
	next,
	done,
	aside,
}: {
	title: string;
	/** /hq/crops/problems */
	base: string;
	/** The last part of the address of this farm: farm or animals. */
	farm: string;
	kinds: Kinds;
	problems: HelpOne[];
	next: string | null;
	done: boolean;
	/** Something between the photo and the answer. */
	aside?: Aside;
}) {
	return (
		<Office
			title={title}
			lead={
				done
					? 'These are solved.'
					: problems.length === 0
						? 'Nobody waits for help.'
						: 'The one who waits longest is on top.'
			}
		>
			<div className="mb-6 flex gap-2.5">
				{(
					[
						[false, 'Waiting'],
						[true, 'Solved'],
					] as const
				).map(([value, name]) => (
					<button
						key={name}
						type="button"
						aria-pressed={done === value}
						onClick={() => router.get(base, value ? { show: 'done' } : {})}
						className={`min-h-12 rounded-xl px-5 text-lg font-semibold ${done === value ? 'bg-soil text-white' : 'bg-mist'}`}
					>
						{name}
					</button>
				))}
			</div>
			{problems.length === 0 && (
				<div className="grid place-items-center rounded-3xl bg-spinach-soft p-12">
					<Picture name="star" size={130} />
				</div>
			)}
			<ul className="grid max-w-4xl gap-5">
				{problems.map((one) => (
					<Card key={one.id} one={one} base={base} farm={farm} kinds={kinds} aside={aside} />
				))}
			</ul>
			{next && (
				<Link
					href={next}
					className="mt-5 inline-flex min-h-13 items-center rounded-xl border-2 border-soil px-7 text-lg font-semibold"
				>
					More
				</Link>
			)}
		</Office>
	);
}
