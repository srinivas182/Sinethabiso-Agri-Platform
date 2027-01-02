import { Link, router, usePage } from '@inertiajs/react';
import { Store, Truck } from 'lucide-react';
import { useState } from 'react';
import type { PictureName } from '@/art/art';
import { Office } from '@/layouts/Office';
import { shortDay } from '@/lib/crops';
import { type Grade, total, type Unit } from '@/lib/weighing';
import { Button } from '@/ui/Button';
import { GradeMark } from '@/ui/GradeMark';
import { Picture } from '@/ui/Picture';
import { WeighTabs } from '@/ui/WeighTabs';

interface Ready {
	ward: string;
	wardName: string;
	point: string | null;
	pointName: string;
	product: string;
	name: string;
	picture: PictureName;
	unit: Unit;
	grade: Grade;
	net: number;
	slips: number;
	farms: number;
	oldest: string;
}
export interface LoadData {
	number: string;
	day: string;
	name: string;
	picture: PictureName;
	unit: Unit;
	grade: Grade;
	net: number;
	slips: number;
	farms: number;
	by: string;
}
const farms = (count: number) => `${count} ${count === 1 ? 'farm' : 'farms'}`;

export default function Loads({
	ready,
	loads,
	next,
}: {
	ready: Ready[];
	loads: LoadData[];
	next: string | null;
}) {
	const [problem, setProblem] = useState('');
	// With the market, a load waits for a buyer. Without it, the car is there already.
	const market = usePage<{ modulesOn: string[] }>().props.modulesOn.includes('market');
	const word = market ? 'Offer it at the market' : 'It leaves now';
	return (
		<Office
			title="Loads"
			lead={
				ready.length === 0
					? 'Nothing is ready to leave.'
					: `${ready.length} ${ready.length === 1 ? 'load is' : 'loads are'} ready. One touch gives it a number that leads back to every farm.`
			}
		>
			<WeighTabs at="loads" />
			{problem && (
				<p role="alert" className="mb-5 rounded-3xl bg-tomato p-5 text-xl font-bold text-white">
					{problem}
				</p>
			)}
			<ul className="mb-10 grid gap-3 md:grid-cols-2">
				{ready.map((one) => (
					<li
						key={`${one.ward}${one.point}${one.product}${one.grade}`}
						className="rounded-[30px] bg-maize-soft p-5"
					>
						<div className="flex items-center gap-4">
							<Picture name={one.picture} size={68} />
							<div className="min-w-0 flex-1 leading-tight">
								<h2 className="text-xl">{one.name}</h2>
								<p className="text-2xl font-bold tabular-nums">{total(one.net, one.unit)}</p>
								<p>
									{one.pointName}, {one.wardName}
								</p>
								<p>
									{farms(one.farms)}, from {shortDay(one.oldest)}
								</p>
							</div>
							<GradeMark grade={one.grade} size={52} />
						</div>
						<Button
							large
							icon={market ? Store : Truck}
							className="mt-4 w-full"
							aria-label={`${word}: ${one.name}, grade ${one.grade}, ${one.pointName}`}
							onClick={() =>
								router.post(
									'/hq/weighing/loads',
									{ ward: one.ward, point: one.point, product: one.product, grade: one.grade },
									{ onError: (errors) => setProblem(Object.values(errors)[0] ?? '') },
								)
							}
						>
							{word}
						</Button>
					</li>
				))}
			</ul>
			{loads.length > 0 && (
				<h2 className="mb-3 text-2xl">{market ? 'At the market, or gone' : 'Left already'}</h2>
			)}
			<ul className="grid max-w-3xl gap-2.5">
				{loads.map((one) => (
					<li key={one.number}>
						<Link
							href={`/hq/weighing/loads/${one.number}`}
							className="flex min-h-20 items-center gap-4 rounded-3xl border-2 border-line p-3 leading-tight hover:bg-mist"
						>
							<Picture name={one.picture} size={48} />
							<span className="min-w-0 flex-1">
								<strong className="block text-xl tabular-nums">
									{total(one.net, one.unit)}, {one.name.toLowerCase()}
								</strong>
								<span className="block">
									{shortDay(one.day)}, {farms(one.farms)}
								</span>
								<span className="block text-soil-soft tabular-nums">{one.number}</span>
							</span>
							<GradeMark grade={one.grade} size={44} />
						</Link>
					</li>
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
