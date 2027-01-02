import { router } from '@inertiajs/react';
import { Check, Copy, ExternalLink, Pencil, Server, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import { Office } from '@/layouts/Office';
import { type Channels, type Customer as CustomerData, size, states, took } from '@/lib/platform';
import { longDay } from '@/lib/privacy';
import { ago, moment } from '@/lib/yes';
import { Button } from '@/ui/Button';
import { Field } from '@/ui/Field';
import { Panel } from '@/ui/Panel';
import { Status } from '@/ui/Status';
import { ChannelChooser } from './Customers';

const parts: Record<string, string> = {
	database: 'Database',
	memory: 'Fast memory',
	files: 'Files and photos',
	worker: 'Background jobs',
	clock: 'Clock',
	modules: 'Modules',
};
interface Props {
	customer: CustomerData & { checks: { key: string; ok: boolean }[]; hold: string | null; modules: string[] };
	installs: {
		id: string;
		version: string;
		result: 'done' | 'back' | 'refused';
		why: string | null;
		at: string;
	}[];
	command: string | null;
	channels: Channels;
}

/** One customer: what its server said the last time. Nothing about people. */
export default function Customer({ customer, installs, command, channels }: Props) {
	const [open, setOpen] = useState<'change' | 'code' | 'stop' | null>(null);
	const [copied, setCopied] = useState(false);
	const [channel, setChannel] = useState(customer.channel);
	const [contact, setContact] = useState(customer.contact ?? '');
	const close = () => setOpen(null);
	const state = states[customer.state];
	const never = customer.seen === null;
	return (
		<Office
			title={customer.name}
			lead={
				customer.trouble[0] ??
				(customer.state === 'new'
					? 'This server did not call us yet.'
					: customer.state === 'stopped'
						? 'This customer left.'
						: `Everything works. Version ${customer.version}.`)
			}
		>
			{command && (
				<section aria-label="Install" className="mb-7 rounded-[30px] bg-maize p-6">
					<h2 className="text-2xl">Three steps, and it runs</h2>
					<ol className="mt-3 grid gap-3 text-lg leading-snug">
						<li>
							<strong>1. </strong>A new server with Ubuntu 24.04, 2 processors and 4 GB memory.
						</li>
						<li>
							<strong>2. </strong>
							{`The address ${customer.address} points to it.`}
						</li>
						<li>
							<strong>3. </strong>Paste this there. We show it only once, and it works for seven days.
							<code className="mt-2 block rounded-xl bg-white p-3 text-base break-all">{command}</code>
						</li>
					</ol>
					<Button
						tone="strong"
						large
						icon={Copy}
						className="mt-4"
						onClick={() => void navigator.clipboard.writeText(command).then(() => setCopied(true))}
					>
						{copied ? 'Copied' : 'Copy'}
					</Button>
				</section>
			)}
			{customer.trouble.length > 1 && (
				<ul className="mb-7 grid gap-2">
					{customer.trouble.slice(1).map((one) => (
						<li key={one} className="flex gap-3 rounded-2xl bg-tomato-soft p-4 text-lg font-semibold">
							<TriangleAlert className="flex-none" aria-hidden="true" />
							{one}
						</li>
					))}
				</ul>
			)}
			<div className="mb-8 flex flex-wrap items-center gap-3">
				<Status kind={state.kind}>{state.word}</Status>
				<a
					href={`https://${customer.address}`}
					target="_blank"
					rel="noreferrer"
					className="inline-flex min-h-12 items-center gap-2 text-lg font-semibold break-all underline underline-offset-4"
				>
					{customer.address}
					<ExternalLink size={20} className="flex-none" aria-hidden="true" />
				</a>
				{customer.contact && <span className="text-lg">{customer.contact}</span>}
			</div>
			{!never && (
				<div className="grid grid-cols-1 items-start gap-5 lg:grid-cols-2">
					<section className="rounded-[30px] bg-mist p-6">
						<h2 className="text-2xl">Parts</h2>
						<ul className="mt-3 grid gap-2.5 min-[420px]:grid-cols-2">
							{customer.checks.map((one) => (
								<li
									key={one.key}
									className={`flex min-h-13 items-center gap-3 rounded-2xl px-4 text-lg font-semibold ${one.ok ? 'bg-white' : 'bg-tomato text-white'}`}
								>
									{one.ok ? (
										<Check size={22} strokeWidth={3} className="flex-none text-spinach" aria-label="Works" />
									) : (
										<TriangleAlert size={22} className="flex-none" aria-label="Does not work" />
									)}
									{parts[one.key] ?? one.key}
								</li>
							))}
						</ul>
						<p className="mt-4 text-lg">{`Called us ${ago(customer.seen ?? '')}.${customer.freeGb === null ? '' : ` ${customer.freeGb} GB are free.`}`}</p>
					</section>
					<section className="grid gap-4 rounded-[30px] bg-mist p-6 text-lg leading-snug">
						<h2 className="text-2xl">Backup</h2>
						{customer.backup ? (
							<p>
								<strong className="block text-3xl">{ago(customer.backup.at)}</strong>
								{`${size(customer.backup.mb)}. ${customer.backup.elsewhere ? 'A copy lies in another place.' : 'Only on the same server.'}`}
							</p>
						) : (
							<p className="font-semibold">There is none yet.</p>
						)}
						{customer.practice && (
							<p>
								<strong className="block text-xl">
									{customer.practice.ok ? 'The practice worked' : 'The practice did not work'}
								</strong>
								{`${ago(customer.practice.at)}, in ${took(customer.practice.seconds)}`}
							</p>
						)}
					</section>
					<section className="rounded-[30px] border-2 border-line p-6">
						<h2 className="text-2xl">Versions</h2>
						{customer.hold && (
							<p className="mt-2 text-lg font-semibold">{`Wants no update until ${longDay(customer.hold)}.`}</p>
						)}
						<ul aria-label="Versions" className="mt-2">
							{installs.map((one) => (
								<li
									key={one.id}
									className="flex flex-wrap items-center justify-between gap-2 border-b border-line py-3 text-lg last:border-0"
								>
									<span>
										<strong>{one.version}</strong>
										{`, ${moment(one.at)}`}
										{one.why && <span className="block">{one.why}</span>}
									</span>
									<Status kind={one.result === 'done' ? 'good' : 'bad'}>
										{one.result === 'done' ? 'Went well' : one.result === 'back' ? 'Went back' : 'Not put in'}
									</Status>
								</li>
							))}
							{installs.length === 0 && <li className="py-3 text-lg">None yet.</li>}
						</ul>
					</section>
					<section className="rounded-[30px] border-2 border-line p-6">
						<h2 className="text-2xl">{`${customer.modules.length} modules`}</h2>
						<ul className="mt-3 flex flex-wrap gap-2">
							{customer.modules.map((one) => (
								<li key={one} className="rounded-xl bg-mist px-3.5 py-2 text-lg">
									{one}
								</li>
							))}
						</ul>
					</section>
				</div>
			)}
			{customer.state !== 'stopped' && (
				<div className="mt-8 flex flex-wrap gap-3">
					<Button large tone="quiet" icon={Pencil} onClick={() => setOpen('change')}>
						Change
					</Button>
					<Button large tone="quiet" icon={Server} onClick={() => setOpen('code')}>
						{never ? 'Show how to install' : 'Move to a new server'}
					</Button>
					<Button large tone="quiet" onClick={() => setOpen('stop')}>
						The customer leaves
					</Button>
				</div>
			)}
			{open === 'change' && (
				<Panel title="Change" onClose={close}>
					<form
						className="grid gap-5"
						onSubmit={(event) => {
							event.preventDefault();
							router.put(`/hq/customers/${customer.id}`, { channel, contact }, { onSuccess: close });
						}}
					>
						<ChannelChooser channels={channels} value={channel} onChange={setChannel} />
						<Field
							label="Who do we call?"
							value={contact}
							onChange={(event) => setContact(event.target.value)}
						/>
						<Button type="submit" large icon={Check}>
							Save
						</Button>
					</form>
				</Panel>
			)}
			{open === 'code' && (
				<Panel title={never ? 'Install' : 'A new server'} onClose={close}>
					<p className="text-xl leading-snug">
						{never
							? 'You get one line to paste on the server. A line that was made before ends now.'
							: 'You get one line for the new server. The old server gets no updates any more as soon as the new one calls. Then bring back the newest backup there.'}
					</p>
					<Button
						large
						icon={Server}
						onClick={() => router.post(`/hq/customers/${customer.id}/code`, {}, { onSuccess: close })}
					>
						Make the line
					</Button>
				</Panel>
			)}
			{open === 'stop' && (
				<Panel title="The customer leaves?" onClose={close}>
					<p className="text-xl leading-snug">
						The platform of the customer goes on, with all its data. It gets no updates from us any more.
					</p>
					<Button
						large
						tone="danger"
						onClick={() => router.post(`/hq/customers/${customer.id}/stop`, {}, { onSuccess: close })}
					>
						Yes, no more updates
					</Button>
				</Panel>
			)}
		</Office>
	);
}
