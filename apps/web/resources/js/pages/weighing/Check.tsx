import { Head } from '@inertiajs/react';
import { CircleCheck, CircleX, Clock } from 'lucide-react';
import type { PictureName } from '@/art/art';
import { shortDay } from '@/lib/crops';
import { exact, type Grade, type Slip, type Unit } from '@/lib/weighing';
import { GradeMark } from '@/ui/GradeMark';
import { Logo } from '@/ui/Logo';
import { Picture } from '@/ui/Picture';

/** Anybody with the code sees what it is, and nobody sees whose it is. */
export default function Check({
	number,
	load,
	found,
	facts,
}: {
	number: string;
	load: boolean;
	/** What we know about a load: sprays, or that it was stopped. */
	facts: { key: string; picture: PictureName; title: string; text: string; ok: boolean }[];
	found: {
		name: string;
		picture: PictureName;
		unit: Unit;
		net: number;
		grade: Grade | null;
		day: string;
		ward: string;
		state: Slip['state'];
		farms: number | null;
	} | null;
}) {
	const thing = load ? 'load' : 'slip';
	const stopped = facts.find((one) => one.key === 'stopped');
	const bad = !found || !!stopped || found.state === 'cancelled' || found.state === 'refused';
	const Icon = bad ? CircleX : found.state === 'waiting' ? Clock : CircleCheck;
	const title = !found
		? 'We do not know this number'
		: stopped
			? 'Do not eat or sell this food'
			: {
					good: `This ${thing} is real`,
					waiting: 'This slip is real. It waits for a grade',
					refused: 'This food was refused. Do not buy or eat it',
					cancelled: 'This slip was cancelled',
				}[found.state];
	return (
		<main className="grid min-h-dvh content-start gap-8 bg-maize p-6">
			<Head title={`Check ${number}`} />
			<Logo size={30} />
			<section className="mx-auto w-full max-w-lg rounded-[32px] bg-white p-4 py-7 text-center sm:p-7">
				<Icon
					size={92}
					strokeWidth={2.2}
					aria-hidden="true"
					className={`mx-auto ${bad ? 'text-tomato' : found.state === 'waiting' ? 'text-water' : 'text-spinach'}`}
				/>
				<h1 className="mt-4 text-3xl">{title}</h1>
				{found ? (
					<>
						<div className="mt-6 flex items-center justify-center gap-4">
							<Picture name={found.picture} size={84} />
							{found.grade && <GradeMark grade={found.grade} size={66} />}
						</div>
						<p className="mt-3 text-4xl font-bold tabular-nums">{exact(found.net, found.unit)}</p>
						<p className="text-xl">{found.name}</p>
						<p className="mt-2 text-xl">
							{shortDay(found.day)}, {found.ward}
							{found.farms && `, ${found.farms} ${found.farms === 1 ? 'farm' : 'farms'}`}
						</p>
						{facts.length > 0 && (
							<ul aria-label="What we know" className="mt-6 grid gap-2.5 text-left">
								{facts.map((one) => (
									<li
										key={one.key + one.title}
										className={`flex items-center gap-2.5 rounded-2xl p-3 text-lg leading-snug sm:gap-4 ${one.ok ? 'bg-spinach-soft' : 'bg-tomato-soft'}`}
									>
										<Picture name={one.picture} size={46} />
										<span className="min-w-0 flex-1">
											<strong className="block">{one.title}</strong>
											{one.text}
										</span>
										{one.ok ? (
											<CircleCheck size={28} aria-label="Good" className="flex-none text-spinach" />
										) : (
											<CircleX size={28} aria-label="Not good" className="flex-none text-tomato" />
										)}
									</li>
								))}
							</ul>
						)}
					</>
				) : (
					<p className="mt-2 text-xl">Look at the number on the paper again.</p>
				)}
				<p className="mt-4 text-lg font-bold tabular-nums">{number}</p>
				<p className="mt-4 text-lg text-soil-soft">We never show whose it is.</p>
			</section>
		</main>
	);
}
