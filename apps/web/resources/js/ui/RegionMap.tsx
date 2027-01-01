import { ArrowDown, Check, Eye, TriangleAlert } from 'lucide-react';
import { useState } from 'react';

const looks = {
	good: { field: 'bg-spinach text-white', icon: Check },
	watch: { field: 'bg-maize text-soil', icon: Eye },
	bad: { field: 'bg-tomato text-white', icon: TriangleAlert },
} as const;

/** Tonnes, percent of the plan, and the state. Example numbers for the website. */
const columns: { number: number; tonnes: number; percent: number; state: keyof typeof looks }[][] = [
	[
		{ number: 1, tonnes: 34.1, percent: 103, state: 'good' },
		{ number: 2, tonnes: 31.1, percent: 107, state: 'good' },
		{ number: 3, tonnes: 31.2, percent: 104, state: 'good' },
	],
	[
		{ number: 4, tonnes: 48.2, percent: 107, state: 'good' },
		{ number: 5, tonnes: 41, percent: 105, state: 'good' },
		{ number: 6, tonnes: 32.6, percent: 96, state: 'watch' },
	],
	[
		{ number: 7, tonnes: 45.7, percent: 88, state: 'bad' },
		{ number: 8, tonnes: 38.5, percent: 101, state: 'good' },
	],
	[
		{ number: 9, tonnes: 44.6, percent: 109, state: 'good' },
		{ number: 10, tonnes: 36.4, percent: 107, state: 'good' },
		{ number: 11, tonnes: 29.2, percent: 104, state: 'good' },
	],
];
const reasons = {
	good: ['fine'],
	watch: ['watch.1', 'watch.2'],
	bad: ['bad.1', 'bad.2', 'bad.3'],
} as const;

/** Regions as fields. Size is the harvest; colour, sign and word are the state. Touch one to see why. */
export function RegionMap({ t }: { t: (key: string, blanks?: Record<string, string | number>) => string }) {
	const [chosen, setChosen] = useState(7);
	const region = columns.flat().find((one) => one.number === chosen);
	if (!region) return null;
	const Sign = looks[region.state].icon;
	return (
		<div className="grid gap-5 lg:grid-cols-[1fr_380px]">
			<div className="grid grid-cols-2 gap-2.5 sm:grid-cols-4 lg:h-[500px]">
				{columns.map((column, n) => (
					// A small phone shows two columns, so that the reason stays near the finger.
					<div
						key={column[0]?.number}
						className={`flex-col gap-2.5 ${n === 0 || n === 3 ? 'hidden sm:flex' : 'flex'}`}
					>
						{column.map(({ number, tonnes, percent, state }) => {
							const Icon = looks[state].icon;
							return (
								<button
									key={number}
									type="button"
									aria-pressed={number === chosen}
									onClick={() => setChosen(number)}
									style={{ flexGrow: tonnes }}
									className={`furrows flex min-h-33 flex-col items-start rounded-2xl p-3.5 text-left leading-snug outline-offset-3 ${looks[state].field} ${number === chosen ? 'outline-4 outline-soil' : ''}`}
								>
									<span className="text-lg font-bold">{t('site.office.region', { number })}</span>
									<span className="tabular-nums">{tonnes.toFixed(1)} t</span>
									<span className="mt-auto flex items-center gap-1.5 pt-2 font-semibold">
										<Icon size={18} strokeWidth={2.8} aria-hidden="true" className="flex-none" />
										{t(`site.office.${state}`)}
									</span>
									<span className="sr-only">{t('site.office.plan', { percent })}</span>
								</button>
							);
						})}
					</div>
				))}
			</div>
			<div
				aria-live="polite"
				className="order-first min-h-[400px] rounded-3xl bg-soil p-7 text-white sm:min-h-0 lg:order-last"
			>
				<p className="flex items-center gap-2.5 text-xl font-semibold">
					<Sign size={24} strokeWidth={2.6} aria-hidden="true" className="text-maize" />
					{t('site.office.region', { number: region.number })}
				</p>
				<p className="mt-4 text-5xl font-bold tracking-tight tabular-nums">
					{t('site.office.plan', { percent: region.percent })}
				</p>
				{region.state !== 'good' && <h3 className="mt-8 text-2xl text-maize">{t('site.office.why')}</h3>}
				<ol className="mt-3 grid gap-1 text-lg">
					{reasons[region.state].map((reason, step) => (
						<li key={reason}>
							{step > 0 && <ArrowDown size={22} className="my-1.5 text-maize" aria-hidden="true" />}
							{t(`site.office.${reason}`)}
						</li>
					))}
				</ol>
			</div>
		</div>
	);
}
