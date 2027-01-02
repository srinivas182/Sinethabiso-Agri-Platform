import { Link, router, useForm, usePage } from '@inertiajs/react';
import { KeyRound, Plug, RefreshCw, Trash2 } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { Office } from '@/layouts/Office';
import { iconFor } from '@/lib/icons';
import { Button } from '@/ui/Button';
import { Field } from '@/ui/Field';
import { Panel } from '@/ui/Panel';
import { Status, type StatusKind } from '@/ui/Status';

interface ProviderField {
	name: string;
	label: string;
	help: string;
	secret: boolean;
	filled: boolean;
}

export interface ProviderRow {
	key: string;
	name: string;
	group: string;
	purpose: string;
	icon: string;
	ready: boolean;
	sprint: number | null;
	fields: ProviderField[];
	status: 'empty' | 'untested' | 'works' | 'fails';
	message: string | null;
}

const states: Record<ProviderRow['status'], { kind: StatusKind; text: string }> = {
	empty: { kind: 'none', text: 'Not connected' },
	untested: { kind: 'wait', text: 'Not tested' },
	works: { kind: 'good', text: 'Works' },
	fails: { kind: 'bad', text: 'Needs help' },
};

const colours: Record<string, string> = {
	Messages: 'bg-beetroot text-white',
	Money: 'bg-tomato text-white',
	Farm: 'bg-spinach text-white',
};

function Keys({ provider, onClose }: { provider: ProviderRow; onClose: () => void }) {
	const form = useForm<Record<string, string>>(
		Object.fromEntries(provider.fields.map((field) => [field.name, ''])),
	);
	const [erase, setErase] = useState(false);
	const saved = provider.status !== 'empty';

	const send = (event: FormEvent) => {
		event.preventDefault();
		form.put(`/hq/integrations/${provider.key}`, {
			preserveScroll: true,
			onSuccess: (page) => {
				const now = (page.props as unknown as { providers: ProviderRow[] }).providers.find(
					(row) => row.key === provider.key,
				);
				form.reset();
				if (now?.status === 'works') onClose();
			},
		});
	};

	if (erase) {
		return (
			<Panel title={`Erase the keys of ${provider.name}?`} onClose={onClose}>
				<p className="text-lg">
					{provider.name} stops at once. To use it again, you need to write the keys again.
				</p>
				<div className="mt-6 flex flex-col gap-3 sm:flex-row-reverse">
					<Button
						large
						tone="danger"
						onClick={() =>
							router.delete(`/hq/integrations/${provider.key}`, { preserveScroll: true, onSuccess: onClose })
						}
					>
						Erase the keys
					</Button>
					<Button large tone="quiet" onClick={() => setErase(false)}>
						Go back
					</Button>
				</div>
			</Panel>
		);
	}

	return (
		<Panel title={`Connect ${provider.name}`} onClose={onClose}>
			<form onSubmit={send} className="grid gap-5" noValidate>
				{provider.status === 'fails' && !form.isDirty && (
					<p role="alert" className="rounded-2xl bg-tomato-soft p-4 text-lg font-semibold text-tomato-dark">
						{provider.message}
					</p>
				)}
				{provider.fields.map((field) => (
					<Field
						key={field.name}
						label={field.label}
						help={field.help}
						secret={field.secret}
						autoComplete="off"
						spellCheck={false}
						placeholder={field.filled ? 'Saved. Write here to change it' : ''}
						value={form.data[field.name] ?? ''}
						onChange={(event) => form.setData(field.name, event.target.value)}
						error={form.errors[field.name]}
					/>
				))}
				<Button type="submit" large icon={Plug} busy={form.processing}>
					{form.processing ? 'Testing the connection' : 'Save and test'}
				</Button>
				{saved && (
					<div className="flex flex-wrap gap-3">
						<Button
							tone="quiet"
							icon={RefreshCw}
							onClick={() =>
								router.post(
									`/hq/integrations/${provider.key}/test`,
									{},
									{ preserveScroll: true, onSuccess: onClose },
								)
							}
						>
							Test again
						</Button>
						<Button tone="quiet" icon={Trash2} onClick={() => setErase(true)}>
							Erase the keys
						</Button>
					</div>
				)}
			</form>
		</Panel>
	);
}

export default function Integrations({ providers }: { providers: ProviderRow[] }) {
	const [open, setOpen] = useState<string | null>(null);
	const groups = [...new Set(providers.map((provider) => provider.group))];
	const partners = usePage<{ modulesOn: string[] }>().props.modulesOn.includes('partners');
	const current = providers.find((provider) => provider.key === open);

	return (
		<Office title="Integrations" lead="Connect outside services. Write the key, and we test it at once.">
			<p className="mb-9 flex items-start gap-3 rounded-2xl bg-mist p-4 text-lg">
				<KeyRound size={26} className="mt-0.5 flex-none text-spinach" aria-hidden="true" />
				Keys are locked away on the server. Nobody can read them here again, not even you.
			</p>
			{partners && (
				<Link
					href="/hq/integrations/partners"
					className="mb-9 flex flex-wrap items-center gap-4 rounded-3xl bg-maize p-5 text-lg leading-snug hover:outline-3 hover:outline-soil"
				>
					<span className="grid size-13 flex-none place-items-center rounded-2xl bg-soil text-white">
						<Plug size={26} aria-hidden="true" />
					</span>
					<span className="min-w-0 flex-1 basis-52">
						<strong className="block text-xl">Systems of partners</strong>
						The other way round: a supermarket or a program reads our market and orders, with its own key.
					</span>
				</Link>
			)}
			<div className="grid gap-11">
				{groups.map((group) => (
					<section key={group}>
						<h2 className="mb-4 text-2xl">{group}</h2>
						<ul className="grid gap-3 md:grid-cols-2">
							{providers
								.filter((provider) => provider.group === group)
								.map((provider) => {
									const Icon = iconFor(provider.icon);
									const state = states[provider.status];
									return (
										<li
											key={provider.key}
											className={`flex flex-col rounded-3xl p-5 ${provider.ready ? 'border-2 border-line' : 'border-2 border-dashed border-line'}`}
										>
											<div className="flex items-start gap-4">
												<span
													className={`grid size-13 flex-none place-items-center rounded-2xl ${colours[group]}`}
												>
													<Icon size={26} strokeWidth={2.2} aria-hidden="true" />
												</span>
												<div className="min-w-0 flex-1">
													<div className="flex flex-wrap items-center justify-between gap-2">
														<h3 className="text-xl">{provider.name}</h3>
														{provider.ready ? (
															<Status kind={state.kind}>{state.text}</Status>
														) : (
															<Status kind="wait">{`Sprint ${provider.sprint}`}</Status>
														)}
													</div>
													<p className="mt-1 text-lg">{provider.purpose}</p>
													{provider.status === 'fails' && (
														<p className="mt-2 font-semibold text-tomato-dark">{provider.message}</p>
													)}
												</div>
											</div>
											{provider.ready && (
												<div className="mt-auto flex justify-end pt-4">
													<Button
														tone={provider.status === 'works' ? 'quiet' : 'main'}
														onClick={() => setOpen(provider.key)}
														aria-label={`${provider.status === 'empty' ? 'Connect' : 'Change'} ${provider.name}`}
													>
														{provider.status === 'empty' ? 'Connect' : 'Change'}
													</Button>
												</div>
											)}
										</li>
									);
								})}
						</ul>
					</section>
				))}
			</div>
			{current && <Keys provider={current} onClose={() => setOpen(null)} />}
		</Office>
	);
}
