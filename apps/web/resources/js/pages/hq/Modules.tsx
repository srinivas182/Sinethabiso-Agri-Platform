import { router } from '@inertiajs/react';
import { Link2, ShieldCheck } from 'lucide-react';
import { useState } from 'react';
import { Office } from '@/layouts/Office';
import { iconFor } from '@/lib/icons';
import { type Product, products } from '@/lib/products';
import { Button } from '@/ui/Button';
import { Panel } from '@/ui/Panel';
import { Status } from '@/ui/Status';

export interface ModuleRow {
	key: string;
	name: string;
	description: string;
	product: Product;
	icon: string;
	ready: boolean;
	on: boolean;
	sprint: number;
	extension: boolean;
	needs: string[];
	alsoChanges: string[];
}

export const list = (names: string[]) =>
	names.length < 2 ? names.join('') : `${names.slice(0, -1).join(', ')} and ${names.at(-1)}`;

export default function Modules({ modules }: { modules: ModuleRow[] }) {
	const [asked, setAsked] = useState<ModuleRow | null>(null);
	const [busy, setBusy] = useState(false);
	const [problem, setProblem] = useState<string | null>(null);

	const change = (module: ModuleRow) => {
		setBusy(true);
		router.put(
			`/hq/modules/${module.key}`,
			{ on: !module.on },
			{
				preserveScroll: true,
				onSuccess: () => setAsked(null),
				onError: (errors) => setProblem(errors.module ?? 'That did not work. Try again.'),
				onFinish: () => setBusy(false),
			},
		);
	};
	// Nothing surprising happens: switching on alone needs no question.
	const press = (module: ModuleRow) => {
		setProblem(null);
		if (!module.on && module.alsoChanges.length === 0) change(module);
		else setAsked(module);
	};

	const ready = modules.filter((module) => module.ready);
	const building = modules.filter((module) => !module.ready);

	return (
		<Office title="Modules" lead="Use only what you need. Switching a module off never erases its data.">
			{problem && !asked && (
				<p
					role="alert"
					className="mb-5 rounded-2xl bg-tomato-soft px-5 py-4 text-lg font-semibold text-tomato-dark"
				>
					{problem}
				</p>
			)}
			<section>
				<h2 className="mb-4 text-2xl">Ready to use</h2>
				<ul className="grid gap-3">
					{ready.map((module) => {
						const Icon = iconFor(module.icon);
						return (
							<li
								key={module.key}
								className="flex flex-wrap items-center gap-x-5 gap-y-4 rounded-3xl border-2 border-line p-5"
							>
								<span
									className={`grid size-14 flex-none place-items-center rounded-2xl ${products[module.product].tile}`}
								>
									<Icon size={28} strokeWidth={2.2} aria-hidden="true" />
								</span>
								<div className="min-w-48 flex-1">
									<h3 className="text-xl">{module.name}</h3>
									<p className="mt-0.5 text-lg">{module.description}</p>
									{module.extension && <p className="mt-1 text-soil-soft">Made only for you</p>}
								</div>
								<button
									type="button"
									role="switch"
									aria-checked={module.on}
									aria-label={module.name}
									disabled={busy}
									onClick={() => press(module)}
									className={`flex min-h-12 w-27 items-center gap-2.5 rounded-full p-1.5 text-lg font-bold transition-colors ${module.on ? 'flex-row-reverse bg-spinach text-white' : 'bg-line text-soil'}`}
								>
									<span className="size-9 flex-none rounded-full bg-white shadow" />
									<span className="flex-1 text-center">{module.on ? 'On' : 'Off'}</span>
								</button>
							</li>
						);
					})}
				</ul>
			</section>

			<section className="mt-12">
				<h2 className="text-2xl">Being built</h2>
				<p className="mt-1 mb-4 text-lg text-soil-soft">They appear above as soon as they are tested.</p>
				<ul className="grid gap-x-10 md:grid-cols-2">
					{building.map((module) => {
						const Icon = iconFor(module.icon);
						return (
							<li key={module.key} className="flex items-start gap-4 border-b border-line py-4">
								<span
									className={`grid size-11 flex-none place-items-center rounded-xl ${products[module.product].tile}`}
								>
									<Icon size={22} strokeWidth={2.2} aria-hidden="true" />
								</span>
								<div className="min-w-0 flex-1">
									<div className="flex flex-wrap items-center justify-between gap-x-3 gap-y-1.5">
										<h3 className="text-lg">{module.name}</h3>
										<Status kind="wait">{`Sprint ${module.sprint}`}</Status>
									</div>
									<p>{module.description}</p>
									{module.needs.length > 0 && (
										<p className="mt-1 flex items-start gap-1.5 text-soil-soft">
											<Link2 size={17} aria-hidden="true" className="mt-1 flex-none" />
											Needs {list(module.needs)}
										</p>
									)}
								</div>
							</li>
						);
					})}
				</ul>
			</section>

			{asked && (
				<Panel
					title={asked.on ? `Switch off ${asked.name}?` : `Switch on ${asked.name}?`}
					onClose={() => setAsked(null)}
				>
					{asked.alsoChanges.length > 0 && (
						<p className="text-lg">
							{asked.on ? 'These stop too: ' : 'These start too: '}
							<strong>{list(asked.alsoChanges)}</strong>.
						</p>
					)}
					{asked.on && (
						<p className="mt-3 flex items-start gap-3 rounded-2xl bg-spinach-soft p-4 text-lg">
							<ShieldCheck size={26} className="mt-0.5 flex-none text-spinach" aria-hidden="true" />
							People cannot open it any more. All its data stays, and comes back when you switch it on.
						</p>
					)}
					{problem && (
						<p role="alert" className="mt-3 text-lg font-semibold text-tomato-dark">
							{problem}
						</p>
					)}
					<div className="mt-6 flex flex-col gap-3 sm:flex-row-reverse">
						<Button large tone={asked.on ? 'danger' : 'main'} busy={busy} onClick={() => change(asked)}>
							{asked.on ? 'Switch off' : 'Switch on'}
						</Button>
						<Button large tone="quiet" onClick={() => setAsked(null)}>
							Go back
						</Button>
					</div>
				</Panel>
			)}
		</Office>
	);
}
