import { Link, usePage } from '@inertiajs/react';
import { ArrowLeft, Phone, Printer } from 'lucide-react';
import { Office } from '@/layouts/Office';
import { shortDay } from '@/lib/crops';
import { exact } from '@/lib/weighing';
import { Button } from '@/ui/Button';
import { GradeMark } from '@/ui/GradeMark';
import { PhotoForBuyers } from '@/ui/PhotoForBuyers';
import { Picture } from '@/ui/Picture';
import type { LoadData } from './Loads';

/** From one crate at a shop back to every farm. */
export default function Load({
	load,
	slips,
	code,
}: {
	load: LoadData & { ward: string; point: string | null };
	slips: {
		number: string;
		day: string;
		net: number;
		farmer: { id: string; name: string; phone: string | null };
	}[];
	code: string;
}) {
	const { modulesOn, may } = usePage<{ modulesOn: string[]; may: string[] }>().props;
	const market =
		modulesOn.includes('market') &&
		['market.write', 'weights.write', 'weights.correct'].some((one) => may.includes(one));
	return (
		<Office
			title={`${exact(load.net, load.unit)}, ${load.name.toLowerCase()}`}
			lead={`From ${load.farms} ${load.farms === 1 ? 'farm' : 'farms'}. It left ${load.point ?? 'the farm'} in ${load.ward} on ${shortDay(load.day)}.`}
		>
			<Link
				href="/hq/weighing/loads"
				className="mb-5 inline-flex min-h-11 items-center gap-2 font-semibold underline underline-offset-4 print:hidden"
			>
				<ArrowLeft size={20} aria-hidden="true" />
				Loads
			</Link>
			<div className="grid items-start gap-8 lg:grid-cols-[300px_1fr]">
				<section
					aria-label="Label of the load"
					className="grid justify-items-center gap-3 rounded-[28px] border-2 border-line p-6 text-center"
				>
					<div className="flex items-center gap-4">
						<Picture name={load.picture} size={72} />
						<GradeMark grade={load.grade} size={62} />
					</div>
					<p className="text-2xl font-bold">
						{exact(load.net, load.unit)}, {load.name.toLowerCase()}
					</p>
					<img src={code} alt={`Code to check load ${load.number}`} className="size-44" />
					<p className="text-lg font-bold tabular-nums">{load.number}</p>
					<Button tone="quiet" icon={Printer} className="print:hidden" onClick={() => window.print()}>
						Print for the crates
					</Button>
					{market && <PhotoForBuyers number={load.number} />}
				</section>
				<section className="print:hidden">
					<h2 className="mb-3 text-2xl">The farms</h2>
					<ul className="grid gap-2">
						{slips.map((one) => (
							<li
								key={one.number}
								className="flex min-h-16 flex-wrap items-center gap-x-4 gap-y-1 rounded-2xl border-2 border-line px-4 py-2 text-lg"
							>
								<Link
									href={`/hq/weighing/slips/${one.number}`}
									className="inline-flex min-h-11 flex-1 items-center font-bold underline underline-offset-4"
								>
									{one.farmer.name}
								</Link>
								<span>{shortDay(one.day)}</span>
								<span className="font-bold tabular-nums">{exact(one.net, load.unit)}</span>
								{one.farmer.phone && (
									<a
										href={`tel:${one.farmer.phone}`}
										aria-label={`Call ${one.farmer.name}`}
										className="grid size-11 flex-none place-items-center rounded-xl bg-soil text-white print:hidden"
									>
										<Phone size={20} aria-hidden="true" />
									</a>
								)}
							</li>
						))}
					</ul>
				</section>
			</div>
		</Office>
	);
}
