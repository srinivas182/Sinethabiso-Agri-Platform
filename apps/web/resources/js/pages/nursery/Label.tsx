import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { useState } from 'react';
import type { PictureName } from '@/art/art';
import { shortDay } from '@/lib/nursery';
import { Button } from '@/ui/Button';
import { Picture } from '@/ui/Picture';

/** Labels for an ordinary printer: 10 on a page. The code opens what everybody may know about these plants. */
export default function Label({
	batch,
	nursery,
	code,
}: {
	batch: {
		id: string;
		code: string;
		name: string;
		picture: PictureName;
		variety: string | null;
		sown: string | null;
		ready: string;
		trays: number;
	};
	nursery: string;
	code: string;
}) {
	const [pages, setPages] = useState(1);
	return (
		<main className="min-h-dvh bg-mist p-5 print:bg-white print:p-0">
			<Head title={`Labels ${batch.code}`} />
			<div className="mx-auto max-w-3xl print:hidden">
				<h1 className="text-3xl">Labels for the trays</h1>
				<p className="mt-2 text-lg">
					{`${batch.trays} trays. One page has 10 labels. Cover them with tape, then water does no harm.`}
				</p>
				<div className="my-5 flex flex-wrap items-end gap-3">
					<Link
						href={`/hq/nursery/batches/${batch.id}`}
						className="inline-flex min-h-15 items-center gap-2.5 rounded-xl border-2 border-soil bg-white px-6 text-xl font-semibold"
					>
						<ArrowLeft size={24} aria-hidden="true" />
						Back
					</Link>
					<label className="grid gap-1 font-semibold">
						Pages
						<input
							type="number"
							min={1}
							max={50}
							value={pages}
							onChange={(event) => setPages(Math.min(50, Math.max(1, Number(event.target.value) || 1)))}
							className="min-h-15 w-24 rounded-xl border-2 border-soil-soft bg-white px-3 text-xl"
						/>
					</label>
					<Button large icon={Printer} onClick={() => window.print()}>
						Print
					</Button>
				</div>
			</div>
			<ul
				aria-label="Labels"
				className="mx-auto grid max-w-3xl grid-cols-1 gap-3 sm:grid-cols-2 print:max-w-none print:grid-cols-2 print:gap-[4mm]"
			>
				{Array.from({ length: pages * 10 }, (_, n) => (
					<li
						// biome-ignore lint/suspicious/noArrayIndexKey: all labels are the same
						key={n}
						aria-hidden={n > 0}
						className={`flex items-center gap-3 rounded-2xl border-2 border-soil bg-white p-3 [print-color-adjust:exact] print:h-[50mm] print:break-inside-avoid ${n > 3 ? 'max-sm:hidden print:flex' : ''}`}
					>
						<img src={code} alt={`Code of ${batch.code}`} className="w-28 flex-none print:w-[38mm]" />
						<div className="min-w-0 leading-tight">
							<Picture name={batch.picture} size={40} />
							<p className="text-xl font-bold">{batch.name}</p>
							{batch.variety && <p>{batch.variety}</p>}
							<p>{batch.sown ? `Sown ${shortDay(batch.sown)}` : 'Not sown yet'}</p>
							<p className="font-bold tabular-nums">{batch.code}</p>
							<p className="text-sm">{nursery}</p>
						</div>
					</li>
				))}
			</ul>
		</main>
	);
}
