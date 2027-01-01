import { Link, router } from '@inertiajs/react';
import { Check, CircleCheck, Play, Search, X } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { Office } from '@/layouts/Office';
import type { SmallFarmer } from '@/lib/farmers';
import { type Day as DayInfo, when } from '@/lib/training';
import { Button } from '@/ui/Button';
import { Face } from '@/ui/Face';
import { Field } from '@/ui/Field';
import { Panel } from '@/ui/Panel';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';

type Guest = SmallFarmer & { came: boolean };

export default function Day({
	day,
	farmers,
	next,
	previous,
	search,
	write,
	today,
}: {
	day: DayInfo;
	farmers: Guest[];
	next: string | null;
	previous: string | null;
	search: string;
	write: boolean;
	today: boolean;
}) {
	const at = `/hq/training/days/${day.id}`;
	const [words, setWords] = useState(search);
	const [busy, setBusy] = useState<string | null>(null);
	const [stop, setStop] = useState(false);
	const [reason, setReason] = useState('');
	const [problem, setProblem] = useState('');
	const mark = write && today && !day.done;
	const find = (event: FormEvent) => {
		event.preventDefault();
		router.get(at, words ? { search: words } : {}, { preserveState: true, preserveScroll: true });
	};
	return (
		<Office
			title={day.lesson.name}
			lead={
				day.cancelled
					? 'This day was cancelled.'
					: day.done
						? `${day.came} farmers came.`
						: today
							? `${day.came} came. Touch each farmer who is here.`
							: `On this day you touch each farmer who came.`
			}
		>
			<section className="furrows mb-6 flex flex-wrap items-center gap-6 rounded-[32px] bg-maize p-6">
				<div className="grid size-28 place-items-center rounded-3xl bg-white">
					<Picture name={day.lesson.picture} size={84} />
				</div>
				<div className="min-w-0 flex-1 basis-56">
					<p className="text-2xl font-bold tracking-tight">
						{when(day.day)}
						{day.time && `, ${day.time}`}
					</p>
					<p className="text-lg">
						{day.place}, {day.area}
					</p>
					<p className="text-lg">With {day.trainer}</p>
					{day.done && (
						<p className="mt-2">
							<Status kind="good">Finished</Status>
						</p>
					)}
				</div>
				<p className="rounded-3xl bg-white px-7 py-4 text-center font-semibold">
					<span className="block text-5xl font-bold tabular-nums">{day.came}</span>came
				</p>
			</section>
			<div className="mb-6 flex flex-wrap gap-3">
				<Link
					href={`/hq/training/lessons/${day.lesson.id}`}
					className="inline-flex min-h-15 items-center gap-2.5 rounded-xl border-2 border-soil px-6 text-xl font-semibold hover:bg-mist"
				>
					<Play size={24} aria-hidden="true" />
					Show the lesson
				</Link>
				{write && today && (
					<Button
						large
						icon={CircleCheck}
						tone={day.done ? 'quiet' : 'main'}
						onClick={() => router.put(`${at}/done`, { done: !day.done }, { preserveScroll: true })}
					>
						{day.done ? 'Open the list again' : 'The training is finished'}
					</Button>
				)}
				{write && !day.done && day.came === 0 && (
					<Button large tone="quiet" icon={X} onClick={() => setStop(true)}>
						Cancel the day
					</Button>
				)}
			</div>
			<search>
				<form onSubmit={find} className="relative mb-4">
					<input
						type="search"
						aria-label="Name of a farmer"
						placeholder="Name of a farmer"
						value={words}
						onChange={(event) => setWords(event.target.value)}
						className="min-h-15 w-full rounded-2xl border-2 border-soil-soft pr-17 pl-5 text-xl placeholder:text-soil-soft"
					/>
					<button
						type="submit"
						aria-label="Search"
						className="absolute inset-y-1.5 right-1.5 grid w-13 place-items-center rounded-xl bg-soil text-white"
					>
						<Search size={24} aria-hidden="true" />
					</button>
				</form>
			</search>
			{farmers.length === 0 && <p className="rounded-3xl bg-mist p-7 text-xl">No farmer found here.</p>}
			<ul className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4 xl:grid-cols-5">
				{farmers.map((one) => (
					<li key={one.id}>
						<button
							type="button"
							aria-pressed={one.came}
							disabled={!mark || busy === one.id}
							onClick={() => {
								setBusy(one.id);
								router.post(
									`${at}/came`,
									{ farmer: one.id, came: !one.came },
									{ preserveScroll: true, preserveState: true, onFinish: () => setBusy(null) },
								);
							}}
							className={`relative flex h-full w-full flex-col items-center gap-2 rounded-3xl border-4 p-4 text-center font-bold leading-tight ${one.came ? 'border-spinach bg-spinach-soft' : 'border-line bg-white'} ${mark ? 'active:scale-[.97]' : 'cursor-default'}`}
						>
							<Face face={one.face} photo={one.photo} size={84} />
							<span className="text-lg">{one.name}</span>
							{one.came && (
								<span className="absolute top-2 right-2 grid size-10 place-items-center rounded-full bg-spinach text-white">
									<Check size={25} strokeWidth={3.5} aria-hidden="true" />
									<span className="sr-only">came</span>
								</span>
							)}
						</button>
					</li>
				))}
			</ul>
			<nav aria-label="Pages" className="mt-6 flex justify-between gap-3">
				{[
					[previous, 'Back'],
					[next, 'More'],
				].map(([href, name]) =>
					href ? (
						<Link
							key={name}
							href={href}
							className="inline-flex min-h-13 items-center rounded-xl border-2 border-soil px-7 text-lg font-semibold"
						>
							{name}
						</Link>
					) : (
						<span key={name} />
					),
				)}
			</nav>
			{stop && (
				<Panel title="Cancel this day?" onClose={() => setStop(false)}>
					<form
						className="grid gap-4"
						onSubmit={(event) => {
							event.preventDefault();
							router.post(
								`${at}/cancel`,
								{ reason },
								{ onError: (errors) => setProblem(errors.reason ?? '') },
							);
						}}
					>
						<Field
							label="Why?"
							placeholder="Heavy rain"
							value={reason}
							onChange={(event) => setReason(event.target.value)}
							error={problem}
						/>
						<Button type="submit" tone="danger" large>
							Cancel the day
						</Button>
					</form>
				</Panel>
			)}
		</Office>
	);
}
