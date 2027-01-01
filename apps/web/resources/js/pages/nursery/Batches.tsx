import { Link, router } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { useState } from 'react';
import { Office } from '@/layouts/Office';
import { type Batch, type State, states } from '@/lib/nursery';
import { Button } from '@/ui/Button';
import { BatchCard, NurseryTabs } from '@/ui/NurseryParts';

export default function Batches({
	nurseries,
	nursery,
	show,
	search,
	batches,
	next,
	today,
}: {
	nurseries: { id: string; name: string }[];
	nursery: string | null;
	show: State;
	search: string;
	batches: Batch[];
	next: string | null;
	today: string;
}) {
	const [words, setWords] = useState(search);
	const go = (more: Record<string, string>) =>
		router.get('/hq/nursery/batches', { ...(nursery ? { nursery } : {}), ...more });
	return (
		<Office title="Batches" lead="Trays that were sown together stay together, from the seed to the farmer.">
			<NurseryTabs at="batches" nurseries={nurseries} nursery={nursery} />
			<form
				className="mb-5 flex max-w-xl gap-2"
				onSubmit={(event) => {
					event.preventDefault();
					go(words.trim() ? { search: words } : { show });
				}}
			>
				<input
					aria-label="Number on the label"
					placeholder="Number on the label"
					value={words}
					onChange={(event) => setWords(event.target.value)}
					className="min-h-14 w-full min-w-0 rounded-xl border-2 border-soil-soft px-4 text-lg placeholder:text-soil-soft"
				/>
				<Button type="submit" tone="strong" icon={Search} aria-label="Find the batch" />
			</form>
			<nav aria-label="Which batches" className="mb-6 flex flex-wrap gap-2">
				{(['growing', 'ready', 'planned', 'stopped', 'ended'] as const).map((one) => (
					<button
						key={one}
						type="button"
						aria-pressed={!search && show === one}
						onClick={() => go({ show: one })}
						className={`min-h-12 rounded-xl border-2 px-4 text-lg font-semibold ${!search && show === one ? 'border-soil bg-maize' : 'border-line'}`}
					>
						{states[one].name}
					</button>
				))}
			</nav>
			{batches.length === 0 ? (
				<p className="rounded-3xl bg-mist p-6 text-lg">
					{search ? 'No batch has this number.' : 'Nothing here now.'}
				</p>
			) : (
				<ul className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
					{batches.map((one) => (
						<li key={one.id}>
							<BatchCard one={one} today={today} />
						</li>
					))}
				</ul>
			)}
			{next && (
				<Link
					href={next}
					className="mt-6 inline-flex min-h-13 items-center rounded-xl border-2 border-soil px-6 text-lg font-semibold"
				>
					More batches
				</Link>
			)}
		</Office>
	);
}
