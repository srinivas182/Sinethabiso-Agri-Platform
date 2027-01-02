import { Link, router } from '@inertiajs/react';
import { Check, LifeBuoy, RefreshCw, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import { Office } from '@/layouts/Office';
import { ago } from '@/lib/yes';
import { Button } from '@/ui/Button';

interface Props {
	checks: { key: string; name: string; ok: boolean; text: string; todo: string | null }[];
	places: {
		faults: { place: string; n: number; at: string }[];
		slow: { place: string; n: number; ms: number }[];
	};
	version: string;
	build: string;
}

export default function Health({ checks, places, version, build }: Props) {
	const [busy, setBusy] = useState(false);
	const broken = checks.filter((check) => !check.ok);
	const sorted = [...broken, ...checks.filter((check) => check.ok)];

	return (
		<Office
			title={
				broken.length === 0
					? 'All parts work'
					: `${broken.length} of ${checks.length} ${broken.length === 1 ? 'needs' : 'need'} help`
			}
			lead="We looked just now. Every ten minutes the platform looks by itself, and writes to the owner when something stays wrong."
		>
			<ul aria-label="Parts" className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
				{sorted.map((check) => (
					<li
						key={check.key}
						className={`flex flex-col rounded-3xl p-6 ${check.ok ? 'bg-spinach-soft' : 'bg-tomato text-white'}`}
					>
						<div className="flex items-center gap-3.5">
							<span
								className={`grid size-12 flex-none place-items-center rounded-full ${check.ok ? 'bg-spinach text-white' : 'bg-white text-tomato'}`}
							>
								{check.ok ? (
									<Check size={28} strokeWidth={3} aria-label="Works" />
								) : (
									<TriangleAlert size={26} strokeWidth={2.6} aria-label="Needs help" />
								)}
							</span>
							<h2 className="text-2xl">{check.name}</h2>
						</div>
						<p className="mt-3 text-lg">{check.text}</p>
						{check.todo && <p className="mt-1 text-lg font-bold">{check.todo}</p>}
					</li>
				))}
			</ul>
			<Link
				href="/hq/bad-days"
				className="mt-5 flex flex-wrap items-center gap-5 rounded-3xl bg-maize p-6 text-lg leading-snug"
			>
				<LifeBuoy size={46} aria-hidden="true" className="flex-none" />
				<span className="min-w-0 flex-1 basis-56">
					<strong className="block text-2xl">A bad day? What to do first</strong>
					The server is dead, a key is stolen, data leaked. Print it now, and not on that day.
				</span>
			</Link>
			{(places.faults.length > 0 || places.slow.length > 0) && (
				<section className="mt-8 grid grid-cols-1 gap-6 lg:grid-cols-2">
					{places.faults.length > 0 && (
						<div className="min-w-0">
							<h2 className="mb-3 text-2xl">Where faults happened</h2>
							<ul aria-label="Faults" className="grid grid-cols-1 gap-2">
								{places.faults.map((one) => (
									<li key={one.place} className="rounded-2xl bg-mist p-4 text-lg leading-snug">
										<strong className="block [overflow-wrap:anywhere]">{one.place}</strong>
										{`${one.n} ${one.n === 1 ? 'time' : 'times'}, last ${ago(one.at)}`}
									</li>
								))}
							</ul>
						</div>
					)}
					{places.slow.length > 0 && (
						<div className="min-w-0">
							<h2 className="mb-3 text-2xl">Slow pages</h2>
							<ul aria-label="Slow pages" className="grid grid-cols-1 gap-2">
								{places.slow.map((one) => (
									<li key={one.place} className="rounded-2xl bg-mist p-4 text-lg leading-snug">
										<strong className="block [overflow-wrap:anywhere]">{one.place}</strong>
										{`${one.n} ${one.n === 1 ? 'time' : 'times'}, up to ${(one.ms / 1000).toFixed(1)} seconds`}
									</li>
								))}
							</ul>
						</div>
					)}
				</section>
			)}
			<div className="mt-7 flex flex-wrap items-center gap-5">
				<Button
					icon={RefreshCw}
					tone="strong"
					busy={busy}
					onClick={() => router.reload({ onStart: () => setBusy(true), onFinish: () => setBusy(false) })}
				>
					Look again
				</Button>
				<p className="text-soil-soft">
					Version {version}, build {build}
				</p>
			</div>
		</Office>
	);
}
