import { Head } from '@inertiajs/react';
import { CircleCheck, CircleX, Clock } from 'lucide-react';
import type { PictureName } from '@/art/art';
import { type State, shortDay } from '@/lib/nursery';
import { Logo } from '@/ui/Logo';
import { Picture } from '@/ui/Picture';

/** The label on a tray. A farmer sees if these plants were checked, and until when she should plant them. */
export default function Plants({
	code,
	found,
}: {
	code: string;
	found: {
		name: string;
		picture: PictureName;
		variety: string | null;
		state: State;
		sown: string | null;
		checked: string | null;
		plantBefore: string | null;
		old: boolean;
		safe: string | null;
		region: string;
	} | null;
}) {
	const good = found?.state === 'ready' && !found.old;
	const grows = found?.state === 'planned' || found?.state === 'growing';
	const Icon = good ? CircleCheck : grows ? Clock : CircleX;
	const title = !found
		? 'We do not know this number'
		: good
			? 'Checked and strong'
			: grows
				? 'Still in the nursery'
				: found.state === 'ready'
					? 'These plants are too old'
					: 'Do not plant these';
	const rows: [string, string][] = !found
		? []
		: [
				...(found.plantBefore && !found.old
					? ([['Plant before', shortDay(found.plantBefore, true)]] as [string, string][])
					: []),
				...(found.checked ? ([['Checked on', shortDay(found.checked, true)]] as [string, string][]) : []),
				...(found.safe ? ([['Spray on it until', shortDay(found.safe, true)]] as [string, string][]) : []),
				...(found.sown ? ([['Sown on', shortDay(found.sown, true)]] as [string, string][]) : []),
				['Grown for', found.region],
			];
	return (
		<main className="grid min-h-dvh content-start gap-8 bg-maize p-6">
			<Head title={`Plants ${code}`} />
			<Logo size={30} />
			<section className="mx-auto w-full max-w-lg rounded-[32px] bg-white p-7 text-center">
				<Icon
					size={92}
					strokeWidth={2.2}
					aria-hidden="true"
					className={`mx-auto ${good ? 'text-spinach' : grows ? 'text-water' : 'text-tomato'}`}
				/>
				<h1 className="mt-4 text-3xl">{title}</h1>
				{found ? (
					<>
						<div className="mt-6 grid place-items-center">
							<Picture name={found.picture} size={104} />
						</div>
						<p className="mt-2 text-2xl font-bold">{found.name}</p>
						{found.variety && <p className="text-xl">{found.variety}</p>}
						<dl className="mt-5 grid gap-2.5 text-left text-xl">
							{rows.map(([name, value], n) => (
								<div
									key={name}
									className={`flex flex-wrap justify-between gap-x-4 rounded-2xl px-4 py-3 ${n === 0 && found.plantBefore ? 'bg-spinach-soft' : 'bg-mist'}`}
								>
									<dt>{name}</dt>
									<dd className="font-bold">{value}</dd>
								</div>
							))}
						</dl>
					</>
				) : (
					<p className="mt-3 text-xl">Look at the label again, or ask who gave you the plants.</p>
				)}
				<p className="mt-5 text-lg font-semibold tabular-nums">{code}</p>
			</section>
		</main>
	);
}
