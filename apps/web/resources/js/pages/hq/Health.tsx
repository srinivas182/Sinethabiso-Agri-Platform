import { router } from '@inertiajs/react';
import { Check, RefreshCw, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import { Office } from '@/layouts/Office';
import { Button } from '@/ui/Button';

interface Props {
	checks: { key: string; name: string; ok: boolean; text: string; todo: string | null }[];
	version: string;
	build: string;
}

export default function Health({ checks, version, build }: Props) {
	const [busy, setBusy] = useState(false);
	const broken = checks.filter((check) => !check.ok);
	const sorted = [...broken, ...checks.filter((check) => check.ok)];

	return (
		<Office
			title={broken.length === 0 ? 'All parts work' : `${broken.length} of ${checks.length} need help`}
			lead="We looked just now."
		>
			<ul className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
				{sorted.map((check) => (
					<li
						key={check.key}
						className={`flex min-h-44 flex-col rounded-3xl p-6 ${check.ok ? 'bg-spinach-soft' : 'bg-tomato text-white'}`}
					>
						<span
							className={`grid size-12 place-items-center rounded-full ${check.ok ? 'bg-spinach text-white' : 'bg-white text-tomato'}`}
						>
							{check.ok ? (
								<Check size={28} strokeWidth={3} aria-label="Works" />
							) : (
								<TriangleAlert size={26} strokeWidth={2.6} aria-label="Needs help" />
							)}
						</span>
						<h2 className="mt-4 text-2xl">{check.name}</h2>
						<p className="mt-1 text-lg">{check.text}</p>
						{check.todo && <p className="mt-1 text-lg font-bold">{check.todo}</p>}
					</li>
				))}
			</ul>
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
