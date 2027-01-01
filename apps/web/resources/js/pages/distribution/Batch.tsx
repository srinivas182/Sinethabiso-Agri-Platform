import { Link } from '@inertiajs/react';
import { ChevronRight, TriangleAlert } from 'lucide-react';
import type { PictureName } from '@/art/art';
import { Office } from '@/layouts/Office';
import { deaths } from '@/lib/giving';
import { number, shortDay } from '@/lib/nursery';
import { GivingTabs } from '@/ui/GivingTabs';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';

/** From one batch to every field, and what came of it. */
export default function Batch({
	batch,
	sum,
	why,
	told,
	made,
	farms,
	next,
}: {
	batch: {
		id: string;
		code: string;
		name: string;
		picture: PictureName;
		nursery: string;
		stopped: string | null;
	};
	sum: {
		farmers: number;
		got: number;
		broken: number;
		planted: number;
		died: number;
		known: number;
		waits: number;
	};
	why: { why: string; n: number }[];
	told: number;
	made: { id: string; code: string; nursery: string }[];
	farms: {
		id: string;
		farmer: string | null;
		name: string;
		ward: string;
		got: number;
		day: string;
		planted: string | null;
		died: number | null;
	}[];
	next: string | null;
}) {
	const lives = sum.known > 0 ? Math.round((1 - sum.died / sum.known) * 100) : null;
	const steps: [PictureName, string, string][] = [
		['truck', number(sum.got), `plants at ${sum.farmers} ${sum.farmers === 1 ? 'farmer' : 'farmers'}`],
		['plot', number(sum.planted), 'stand in a field'],
		['star', lives === null ? '?' : `${lives} of 100`, 'live after some weeks'],
	];
	return (
		<Office
			title={`Where ${batch.code} went`}
			lead={`${batch.name} from ${batch.nursery}. ${sum.farmers} ${sum.farmers === 1 ? 'farmer has' : 'farmers have'} these plants.`}
		>
			<GivingTabs at="numbers" />
			{batch.stopped && (
				<div className="mb-7 flex flex-wrap items-center gap-4 rounded-[28px] bg-tomato p-5 text-white">
					<TriangleAlert size={44} aria-hidden="true" />
					<p className="min-w-52 flex-1 text-xl leading-snug">
						<strong className="block">{`Stopped on ${shortDay(batch.stopped, true)}`}</strong>
						{`${told} ${told === 1 ? 'farmer hears' : 'farmers hear'} it by SMS. All others see it on the phone of their field officer. Go to them first.`}
					</p>
				</div>
			)}
			<ol className="mb-9 grid grid-cols-1 gap-3 sm:grid-cols-3">
				{steps.map(([picture, big, text]) => (
					<li key={text} className="rounded-[28px] bg-mist p-5">
						<Picture name={picture} size={62} />
						<p className="mt-2 text-3xl font-bold tabular-nums">{big}</p>
						<p className="text-lg">{text}</p>
					</li>
				))}
			</ol>
			{why.length > 0 && (
				<section className="mb-9">
					<h2 className="mb-3 text-2xl">{`Why ${number(sum.died)} died`}</h2>
					<ul className="flex flex-wrap gap-3">
						{why.map((one) => (
							<li
								key={one.why}
								className="flex items-center gap-3 rounded-3xl border-2 border-line px-5 py-3 text-lg"
							>
								<Picture name={deaths[one.why]?.picture ?? 'call'} size={42} />
								<span>
									<strong className="block text-xl">{number(one.n)}</strong>
									{deaths[one.why]?.name}
								</span>
							</li>
						))}
					</ul>
				</section>
			)}
			{made.length > 0 && (
				<section className="mb-9">
					<h2 className="mb-3 text-2xl">Some went to another nursery</h2>
					<ul className="grid gap-2">
						{made.map((one) => (
							<li key={one.id}>
								<Link
									href={`/hq/giving/batch/${one.id}`}
									className="flex min-h-14 items-center gap-4 rounded-2xl bg-maize-soft px-4 text-lg font-semibold"
								>
									<span className="flex-1">{`${one.nursery}, ${one.code}`}</span>
									<ChevronRight size={26} aria-hidden="true" />
								</Link>
							</li>
						))}
					</ul>
				</section>
			)}
			<section>
				<h2 className="mb-3 text-2xl">Every farm</h2>
				{farms.length === 0 && <p className="rounded-3xl bg-mist p-6 text-lg">Nobody has them yet.</p>}
				<ul className="grid gap-1.5">
					{farms.map((one) => (
						<li
							key={one.id}
							className="flex flex-wrap items-center gap-x-4 gap-y-1 rounded-2xl bg-mist px-4 py-2.5 text-lg"
						>
							<span className="min-w-44 flex-1 leading-snug">
								<strong className="block">
									{one.farmer ? (
										<Link href={`/hq/farmers/${one.farmer}`} className="underline underline-offset-4">
											{one.name}
										</Link>
									) : (
										one.name
									)}
								</strong>
								{`${one.ward}, ${number(one.got)} plants on ${shortDay(one.day)}`}
							</span>
							{one.died !== null ? (
								<Status kind={one.died * 5 > one.got ? 'bad' : 'good'}>{`${number(one.died)} died`}</Status>
							) : one.planted ? (
								<Status kind="good">Planted</Status>
							) : (
								<Status kind="wait">Not planted yet</Status>
							)}
						</li>
					))}
				</ul>
				{next && (
					<Link
						href={next}
						className="mt-5 inline-flex min-h-13 items-center rounded-xl border-2 border-soil px-6 text-lg font-semibold"
					>
						More farms
					</Link>
				)}
			</section>
		</Office>
	);
}
