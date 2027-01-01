import { Head, Link, router } from '@inertiajs/react';
import { Maximize, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { below, type LevelPage, wardStates } from '@/lib/wards';
import { MeasureLine, PlanBar, signs } from '@/ui/LevelParts';
import { Logo } from '@/ui/Logo';

/** For a screen that everybody in a room looks at. It asks for news every five minutes. */
export default function Wall(props: LevelPage) {
	const { area, lead, children, plans, measures, values, numbers } = props;
	const [now, setNow] = useState(() => new Date());
	useEffect(() => {
		const clock = setInterval(() => setNow(new Date()), 20_000);
		const news = setInterval(() => router.reload(), 300_000);
		return () => {
			clearInterval(clock);
			clearInterval(news);
		};
	}, []);
	return (
		<main className="flex min-h-dvh flex-col gap-6 bg-deep p-4 text-white sm:p-8">
			<Head title={`${area.name}, for the meeting`} />
			<header className="flex flex-wrap items-center gap-x-6 gap-y-3">
				<Logo look="white" size={30} />
				<p className="text-xl font-semibold">{area.name}</p>
				<p className="text-xl tabular-nums sm:ml-auto">
					{now.toLocaleTimeString('en-ZA', { hour: '2-digit', minute: '2-digit' })}
				</p>
				<button
					type="button"
					aria-label="The whole screen"
					onClick={() => void document.documentElement.requestFullscreen?.()}
					className="grid size-12 place-items-center rounded-xl bg-white/12"
				>
					<Maximize size={22} aria-hidden="true" />
				</button>
				<Link
					href={`/hq/today/${area.id}`}
					aria-label="Close"
					className="grid size-12 place-items-center rounded-xl bg-white/12"
				>
					<X size={24} aria-hidden="true" />
				</Link>
			</header>
			<h1 className="max-w-5xl text-[34px] leading-[1.08] sm:text-[54px]">{lead}</h1>
			<div className="grid flex-1 grid-cols-1 items-start gap-6 xl:grid-cols-3">
				<section>
					<h2 className="mb-3 text-2xl text-maize">The plan</h2>
					{plans.length === 0 && <p className="text-xl">There is no plan for these months yet.</p>}
					<ul className="grid grid-cols-1 gap-3">
						{plans.slice(0, 3).map((one) => (
							<PlanBar key={one.id} plan={one} dark />
						))}
					</ul>
				</section>
				<section>
					<h2 className="mb-3 text-2xl text-maize">The {below[area.level]}</h2>
					<ol className="grid grid-cols-2 gap-3">
						{children.slice(0, 8).map((one) => {
							const Sign = signs[one.state];
							return (
								<li
									key={one.id}
									className={`furrows flex min-h-32 flex-col rounded-3xl p-4 leading-snug ${wardStates[one.state].field}`}
								>
									<strong className="text-2xl">{one.name}</strong>
									<span className="text-lg">{one.farmers.toLocaleString('en-ZA')} farmers</span>
									<span className="mt-auto flex items-center gap-2 pt-2 text-lg font-semibold">
										<Sign size={22} strokeWidth={2.8} aria-hidden="true" className="flex-none" />
										{one.farmers === 0 ? 'Nobody yet' : wardStates[one.state].name}
									</span>
								</li>
							);
						})}
					</ol>
				</section>
				<section>
					<h2 className="mb-3 text-2xl text-maize">How we work</h2>
					<ul className="grid grid-cols-1 gap-3 sm:grid-cols-2">
						{measures.map((one) => (
							<MeasureLine key={one.key} measure={one} one={values.find((it) => it.key === one.key)} dark />
						))}
					</ul>
				</section>
			</div>
			<p className="text-lg">
				{(numbers.farmers ?? 0).toLocaleString('en-ZA')} farmers in{' '}
				{(numbers.wards ?? 0).toLocaleString('en-ZA')} wards. News comes by itself.
			</p>
		</main>
	);
}
