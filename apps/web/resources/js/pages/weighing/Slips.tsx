import { Link, router } from '@inertiajs/react';
import { Scale, Search } from 'lucide-react';
import { useState } from 'react';
import { Office } from '@/layouts/Office';
import { shortDay } from '@/lib/crops';
import { exact, type Slip, stateOf } from '@/lib/weighing';
import { GradeMark } from '@/ui/GradeMark';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';
import { WeighTabs } from '@/ui/WeighTabs';

export default function Slips({
	slips,
	next,
	search,
	show,
	weigh,
}: {
	slips: (Slip & { farmer: string })[];
	next: string | null;
	search: string;
	show: string | null;
	weigh: boolean;
}) {
	const [text, setText] = useState(search);
	const go = (more: Record<string, string | null>) =>
		router.get(
			'/hq/weighing/slips',
			Object.fromEntries(
				Object.entries({ search: text, show, ...more }).filter(([, value]) => value),
			) as never,
			{ preserveState: true },
		);
	return (
		<Office title="Slips" lead="Write a name or the number of a slip. The newest is on top.">
			<WeighTabs at="slips" />
			<form
				className="mb-5 flex max-w-2xl gap-2.5"
				onSubmit={(event) => {
					event.preventDefault();
					go({});
				}}
			>
				<input
					aria-label="Name or number of the slip"
					placeholder="Name or number"
					value={text}
					onChange={(event) => setText(event.target.value)}
					className="min-h-14 w-full min-w-0 rounded-xl border-2 border-soil-soft px-4 text-lg placeholder:text-soil-soft"
				/>
				<button
					type="submit"
					aria-label="Search"
					className="grid size-14 flex-none place-items-center rounded-xl bg-soil text-white"
				>
					<Search size={26} aria-hidden="true" />
				</button>
			</form>
			<div className="mb-6 flex flex-wrap gap-2.5">
				{(
					[
						[null, 'All'],
						['waiting', 'Waits for a grade'],
						['refused', 'Refused'],
					] as const
				).map(([value, name]) => (
					<button
						key={name}
						type="button"
						aria-pressed={show === value}
						onClick={() => go({ show: value })}
						className={`min-h-12 rounded-xl px-5 text-lg font-semibold ${show === value ? 'bg-soil text-white' : 'bg-mist'}`}
					>
						{name}
					</button>
				))}
			</div>
			{slips.length === 0 && (
				<div className="grid max-w-3xl place-items-center gap-3 rounded-3xl bg-mist p-10 text-center">
					<Picture name="slip" size={120} />
					<p className="text-xl font-bold">No slip found.</p>
					{weigh && (
						<Link
							href="/hq/weighing/new"
							className="inline-flex min-h-14 items-center gap-2.5 rounded-xl bg-main px-6 text-xl font-semibold text-on-main"
						>
							<Scale size={24} aria-hidden="true" />
							Weigh food
						</Link>
					)}
				</div>
			)}
			<ul className="grid max-w-3xl gap-2.5">
				{slips.map((one) => {
					const [look, word] = stateOf(one);
					return (
						<li key={one.number}>
							<Link
								href={`/hq/weighing/slips/${one.number}`}
								className="flex min-h-22 items-center gap-4 rounded-3xl border-2 border-line p-3 leading-tight hover:bg-mist"
							>
								<Picture name={one.picture} size={54} />
								<span className="min-w-0 flex-1">
									<strong className="block text-xl">{one.farmer}</strong>
									<span
										className={`block text-xl font-bold tabular-nums ${one.state === 'cancelled' ? 'line-through' : ''}`}
									>
										{exact(one.net, one.unit)}
									</span>
									<span>{shortDay(one.day)}</span>
								</span>
								{one.grade && one.state !== 'cancelled' ? (
									<GradeMark grade={one.grade} size={50} />
								) : (
									<Status kind={look}>{one.state === 'waiting' ? 'Waits' : word}</Status>
								)}
							</Link>
						</li>
					);
				})}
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
