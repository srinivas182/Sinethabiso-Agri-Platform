import { router } from '@inertiajs/react';
import { Lock, ShieldCheck } from 'lucide-react';
import { useState } from 'react';
import { Office } from '@/layouts/Office';
import { products } from '@/lib/products';
import { type Role, roleIcons } from '@/lib/roles';
import { Button } from '@/ui/Button';
import { Panel } from '@/ui/Panel';
import { Status } from '@/ui/Status';

interface Props {
	roles: (Role & { people: number })[];
	abilities: Record<string, [string, string]>;
	locked: string[];
}

function ChangeRole({
	role,
	abilities,
	locked,
	onClose,
}: {
	role: Role;
	abilities: Props['abilities'];
	locked: string[];
	onClose: () => void;
}) {
	const [on, setOn] = useState(role.abilities);
	const [problem, setProblem] = useState('');
	const groups = [...new Set(Object.values(abilities).map(([group]) => group))];
	const save = (data: { standard: true } | { abilities: string[] }) =>
		router.put(`/hq/roles/${role.key}`, data, {
			preserveScroll: true,
			onSuccess: onClose,
			onError: (errors) => setProblem(Object.values(errors)[0] ?? ''),
		});
	return (
		<Panel title={`A ${role.name} may`} onClose={onClose}>
			<div className="grid gap-5">
				{groups.map((group) => (
					<fieldset key={group}>
						<legend className="mb-1 font-semibold text-soil-soft">{group}</legend>
						{Object.entries(abilities)
							.filter(([, [in_]]) => in_ === group)
							.map(([key, [, words]]) => {
								const fixed = locked.includes(key);
								return (
									<label
										key={key}
										className={`flex min-h-12 items-center gap-3.5 text-lg ${fixed ? 'text-soil-soft' : 'cursor-pointer'}`}
									>
										<input
											type="checkbox"
											checked={on.includes(key)}
											disabled={fixed}
											onChange={(event) => {
												setProblem('');
												setOn(event.target.checked ? [...on, key] : on.filter((one) => one !== key));
											}}
											className="size-7 flex-none accent-soil"
										/>
										<span className="flex-1 leading-snug">{words}</span>
										{fixed && (
											<span className="flex items-center gap-1.5">
												<Lock size={18} aria-hidden="true" />
												Fixed
											</span>
										)}
									</label>
								);
							})}
					</fieldset>
				))}
			</div>
			<div className="sticky -bottom-6 -mx-6 mt-4 bg-white px-6 py-4 sm:-bottom-8">
				{problem && (
					<p role="alert" className="mb-3 rounded-xl bg-tomato-soft px-4 py-3 font-semibold text-tomato-dark">
						{problem}
					</p>
				)}
				<div className="flex flex-wrap gap-3">
					<Button className="min-h-13" onClick={() => save({ abilities: on })}>
						Save
					</Button>
					{role.changed && (
						<Button tone="quiet" className="min-h-13" onClick={() => save({ standard: true })}>
							Back to the standard
						</Button>
					)}
				</div>
			</div>
		</Panel>
	);
}

export default function Roles({ roles, abilities, locked }: Props) {
	const [open, setOpen] = useState<Role | null>(null);
	return (
		<Office
			title="Roles"
			lead="24 roles are ready. Touch one to change what it may do. Money always needs two people."
		>
			<ul className="grid gap-3 md:grid-cols-2">
				{roles.map((role) => {
					const Icon = roleIcons[role.key];
					return (
						<li key={role.key}>
							<button
								type="button"
								onClick={() => setOpen(role)}
								className="flex min-h-26 w-full items-center gap-4 rounded-2xl border-2 border-line p-4 text-left hover:bg-mist"
							>
								<span
									className={`grid size-14 flex-none place-items-center rounded-2xl ${products[role.product].tile}`}
								>
									{Icon && <Icon size={29} aria-hidden="true" />}
								</span>
								<span className="min-w-0 flex-1 leading-snug">
									<span className="flex flex-wrap items-center gap-x-2.5 gap-y-1 text-xl font-bold tracking-tight">
										{role.name}
										{role.changed && <Status kind="wait">Changed</Status>}
									</span>
									<span className="block text-lg">{role.sentence}</span>
									<span className="mt-0.5 flex flex-wrap gap-x-4 text-soil-soft">
										{role.people === 1 ? '1 person' : `${role.people} people`}
										{role.sensitive && (
											<span className="flex items-center gap-1.5">
												<ShieldCheck size={17} aria-hidden="true" />
												Second step
											</span>
										)}
									</span>
								</span>
							</button>
						</li>
					);
				})}
			</ul>
			{open && <ChangeRole role={open} abilities={abilities} locked={locked} onClose={() => setOpen(null)} />}
		</Office>
	);
}
