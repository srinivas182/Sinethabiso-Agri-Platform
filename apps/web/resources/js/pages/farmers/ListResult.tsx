import { Link, router } from '@inertiajs/react';
import { Check, LoaderCircle, TriangleAlert } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Office } from '@/layouts/Office';
import { Button } from '@/ui/Button';

interface Props {
	list: {
		id: string;
		area: string;
		status: 'checked' | 'working' | 'done';
		rows: number;
		good: number;
		bad: number;
		added: number;
		doubles: number;
		problems: { row: number; name: string; problem: string }[];
	};
}
const count = (n: number) => `${n.toLocaleString('en')} ${n === 1 ? 'farmer' : 'farmers'}`;

export default function ListResult({ list }: Props) {
	const [busy, setBusy] = useState(false);
	useEffect(() => {
		if (list.status !== 'working') return;
		const timer = setInterval(() => router.reload({ only: ['list'] }), 2000);
		return () => clearInterval(timer);
	}, [list.status]);
	const title = {
		checked: `${count(list.good)} can be added`,
		working: 'Adding the farmers',
		done: `${count(list.added)} added`,
	}[list.status];

	return (
		<Office title={title} lead={`Your list for ${list.area}, with ${list.rows.toLocaleString('en')} rows.`}>
			{list.status === 'working' && (
				<div
					role="status"
					className="mb-7 flex items-center gap-4 rounded-3xl bg-maize p-6 text-xl font-semibold"
				>
					<LoaderCircle size={32} aria-hidden="true" className="flex-none motion-safe:animate-spin" />
					{list.added.toLocaleString('en')} so far. You can leave this page, we go on.
				</div>
			)}
			{list.status === 'done' && (
				<div className="mb-7 rounded-3xl bg-spinach p-7 text-white">
					<Check size={48} strokeWidth={3} aria-hidden="true" />
					<p className="mt-2 text-xl">
						{list.doubles === 0
							? 'Nobody was here twice.'
							: `${count(list.doubles)} ${list.doubles === 1 ? 'was' : 'were'} here already, so we did not add them again.`}
					</p>
					<p className="mt-1 text-xl">Next: ask each farmer the four questions.</p>
					<Link
						href="/hq/farmers?show=ask"
						className="mt-5 inline-flex min-h-14 items-center rounded-xl bg-white px-6 text-lg font-semibold text-soil"
					>
						Show who to ask
					</Link>
				</div>
			)}
			{list.problems.length > 0 && (
				<section className="mb-7">
					<h2 className="flex items-center gap-2.5 text-2xl">
						<TriangleAlert size={27} aria-hidden="true" className="flex-none text-tomato" />
						{list.bad === 1 ? 'One row has' : `${list.bad.toLocaleString('en')} rows have`} a mistake
					</h2>
					<p className="mt-1 mb-3 text-lg">
						Repair {list.bad === 1 ? 'it' : 'them'} in your list and bring it again. Nobody is added twice.
					</p>
					<ul>
						{list.problems.map((one) => (
							<li
								key={one.row}
								className="grid grid-cols-[72px_1fr] gap-x-4 border-line border-b py-3 text-lg"
							>
								<span className="font-semibold text-soil-soft">Row {one.row}</span>
								<span>
									{one.name && <strong className="block">{one.name}</strong>}
									{one.problem}
								</span>
							</li>
						))}
					</ul>
					{list.bad > list.problems.length && (
						<p className="mt-3 text-lg">These are the first {list.problems.length}.</p>
					)}
				</section>
			)}
			{list.status === 'checked' && (
				<div className="flex flex-wrap gap-3">
					{list.good > 0 && (
						<Button
							large
							busy={busy}
							onClick={() => {
								setBusy(true);
								router.post(
									`/hq/farmers/list/${list.id}`,
									{},
									{ preserveScroll: true, onFinish: () => setBusy(false) },
								);
							}}
						>
							Add {count(list.good)}
						</Button>
					)}
					<Link
						href="/hq/farmers/list"
						className="inline-flex min-h-15 items-center rounded-xl border-2 border-soil px-6 text-xl font-semibold hover:bg-mist"
					>
						Choose another list
					</Link>
				</div>
			)}
		</Office>
	);
}
