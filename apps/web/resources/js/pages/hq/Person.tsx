import { Link, router, useForm } from '@inertiajs/react';
import {
	ArrowLeft,
	Ban,
	Copy,
	KeyRound,
	LockOpen,
	Mail,
	Pencil,
	Phone,
	Plus,
	ShieldCheck,
	ShieldOff,
	X,
} from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { Office } from '@/layouts/Office';
import { happenings } from '@/lib/history';
import { products } from '@/lib/products';
import { type Area, type Role, roleIcons } from '@/lib/roles';
import { Button } from '@/ui/Button';
import { Field } from '@/ui/Field';
import { Panel } from '@/ui/Panel';
import { type PhoneRow, Phones } from '@/ui/Phones';
import { AreaChooser, RoleChooser } from '@/ui/RoleAndArea';
import { Status } from '@/ui/Status';

interface Props {
	person: {
		id: string;
		name: string;
		phone: string | null;
		email: string | null;
		owner: boolean;
		blocked: string | null;
		isBlocked: boolean;
		secondStep: boolean;
		needsSecondStep: boolean;
		lastSignIn: string | null;
		me: boolean;
		sharesPhone: boolean;
	};
	assignments: { id: string; role: Role | null; until: string | null; line: string[]; canTake: boolean }[];
	phones: PhoneRow[];
	canManage: boolean;
	canGive: boolean;
	invite: string | null;
	history:
		| {
				id: string;
				at: string;
				who: string;
				action: string;
				subject: string;
				reason: string | null;
				details: Record<string, string> | null;
		  }[]
		| null;
	roles: Role[];
	starts: Area[];
}
const day = new Intl.DateTimeFormat('en-ZA', { day: 'numeric', month: 'long', year: 'numeric' });
const time = new Intl.DateTimeFormat('en-ZA', {
	day: 'numeric',
	month: 'short',
	hour: '2-digit',
	minute: '2-digit',
});

function GiveRole({
	id,
	name,
	roles,
	starts,
	onClose,
}: {
	id: string;
	name: string;
	roles: Role[];
	starts: Area[];
	onClose: () => void;
}) {
	const form = useForm({ role: '', area: '', until: '' });
	const [area, setArea] = useState<Area | null>(null);
	const [step, setStep] = useState(0);
	const role = roles.find((one) => one.key === form.data.role);
	return (
		<Panel title={step === 0 ? `What will ${name} do?` : 'Where?'} onClose={onClose}>
			{step === 0 || !role ? (
				<RoleChooser
					roles={roles}
					chosen={form.data.role}
					onChoose={(key) => {
						form.setData('role', key);
						setArea(null);
						setStep(1);
					}}
				/>
			) : (
				<div className="grid gap-6">
					<AreaChooser
						starts={starts}
						smallest={role.level}
						chosen={area}
						onChoose={(next) => {
							setArea(next);
							form.setData('area', next?.id ?? '');
						}}
					/>
					<Field
						label="Last day, if it is for a short time"
						type="date"
						value={form.data.until}
						onChange={(event) => form.setData('until', event.target.value)}
						error={form.errors.until}
					/>
					{(form.errors.role || form.errors.area) && (
						<p
							role="alert"
							className="rounded-xl bg-tomato-soft px-4 py-3 text-lg font-semibold text-tomato-dark"
						>
							{form.errors.role ?? form.errors.area}
						</p>
					)}
					<div className="flex flex-wrap gap-3">
						<Button tone="quiet" icon={ArrowLeft} className="min-h-13" onClick={() => setStep(0)}>
							Back
						</Button>
						<Button
							className="min-h-13"
							busy={form.processing}
							disabled={!area}
							onClick={() =>
								form.post(`/hq/people/${id}/roles`, { preserveScroll: true, onSuccess: onClose })
							}
						>
							{area ? `${role.name} in ${area.name}` : 'Choose an area'}
						</Button>
					</div>
				</div>
			)}
		</Panel>
	);
}

/** A change that hurts asks for a reason, and says what will happen. */
function WithReason({
	id,
	what,
	title,
	text,
	button,
	onClose,
}: {
	id: string;
	what: string;
	title: string;
	text: string;
	button: string;
	onClose: () => void;
}) {
	const form = useForm({ do: what, reason: '' });
	const send = (event: FormEvent) => {
		event.preventDefault();
		form.put(`/hq/people/${id}`, { preserveScroll: true, onSuccess: onClose });
	};
	return (
		<Panel title={title} onClose={onClose}>
			<form onSubmit={send} noValidate className="grid gap-5">
				<p className="text-lg">{text}</p>
				<Field
					label="Why?"
					value={form.data.reason}
					onChange={(event) => form.setData('reason', event.target.value)}
					error={form.errors.reason}
					help="It stays in the change history."
				/>
				<div className="flex flex-wrap gap-3">
					<Button type="submit" tone="danger" className="min-h-13" busy={form.processing}>
						{button}
					</Button>
					<Button tone="quiet" className="min-h-13" onClick={onClose}>
						Not now
					</Button>
				</div>
			</form>
		</Panel>
	);
}

export default function Person({
	person,
	assignments,
	phones,
	canManage,
	canGive,
	invite,
	history,
	roles,
	starts,
}: Props) {
	const [open, setOpen] = useState<'role' | 'block' | 'second' | null>(null);
	const [taking, setTaking] = useState<Props['assignments'][number] | null>(null);
	const [copied, setCopied] = useState(false);
	const [problem, setProblem] = useState('');
	const act = (what: string) => router.put(`/hq/people/${person.id}`, { do: what }, { preserveScroll: true });

	return (
		<Office title={person.name}>
			<Link
				href="/hq/people"
				className="-mt-3 mb-5 flex min-h-11 w-fit items-center gap-2 font-semibold underline underline-offset-4"
			>
				<ArrowLeft size={20} aria-hidden="true" />
				All people
			</Link>
			{person.isBlocked && (
				<div className="mb-6 flex flex-wrap items-center justify-between gap-4 rounded-3xl bg-tomato-soft p-6">
					<div>
						<h2 className="text-2xl text-tomato-dark">Blocked. {person.name} cannot sign in</h2>
						<p className="mt-1 text-lg">{person.blocked}</p>
					</div>
					{canManage && (
						<Button icon={LockOpen} tone="strong" className="min-h-13" onClick={() => act('unblock')}>
							Let them in again
						</Button>
					)}
				</div>
			)}
			{invite && (
				<div className="mb-6 rounded-3xl bg-maize p-6">
					<h2 className="text-2xl">Send this link to {person.name}</h2>
					<p className="mt-1 mb-4 text-lg">
						They choose a password with it. It works once, for 7 days, and we show it only now.
					</p>
					<div className="flex flex-wrap gap-3">
						<code className="min-w-0 flex-1 basis-64 rounded-xl bg-white px-4 py-3.5 font-sans break-all">
							{invite}
						</code>
						<Button
							tone="strong"
							icon={Copy}
							className="min-h-13"
							onClick={() => navigator.clipboard?.writeText(invite).then(() => setCopied(true))}
						>
							{copied ? 'Copied' : 'Copy the link'}
						</Button>
					</div>
				</div>
			)}
			<div className="grid gap-x-14 gap-y-9 lg:grid-cols-[1.5fr_1fr]">
				<section>
					<div className="mb-3 flex flex-wrap items-center justify-between gap-3">
						<h2 className="text-2xl">Roles</h2>
						{canGive && !person.isBlocked && (
							<Button icon={Plus} onClick={() => setOpen('role')}>
								Give a role
							</Button>
						)}
					</div>
					{person.owner && (
						<p className="mb-3 rounded-2xl bg-mist px-5 py-4 text-lg">Owner of this platform.</p>
					)}
					{assignments.length === 0 && !person.owner && (
						<p className="rounded-2xl bg-mist px-5 py-4 text-lg">
							No role. {person.name} sees nothing after the sign-in.
						</p>
					)}
					<ul className="grid gap-3">
						{assignments.map((one) => {
							if (!one.role) return null;
							const Icon = roleIcons[one.role.key];
							return (
								<li key={one.id} className="flex items-center gap-4 rounded-2xl border-2 border-line p-4">
									<span
										className={`grid size-14 flex-none place-items-center rounded-2xl ${products[one.role.product].tile}`}
									>
										{Icon && <Icon size={29} aria-hidden="true" />}
									</span>
									<div className="min-w-0 flex-1 leading-snug">
										<h3 className="text-xl">{one.role.name}</h3>
										<p className="text-lg">{one.line.join(', ')}</p>
										{one.until && <p className="font-semibold">Until {day.format(new Date(one.until))}</p>}
									</div>
									{one.canTake && (
										<button
											type="button"
											onClick={() => {
												setProblem('');
												setTaking(one);
											}}
											aria-label={`Take away ${one.role.name}`}
											className="grid size-12 flex-none place-items-center rounded-xl hover:bg-mist"
										>
											<X size={24} aria-hidden="true" />
										</button>
									)}
								</li>
							);
						})}
					</ul>
				</section>
				<section>
					<h2 className="mb-3 text-2xl">Sign-in</h2>
					<ul className="grid gap-3 text-lg">
						{person.phone && (
							<li className="flex gap-3">
								<Phone size={23} aria-hidden="true" className="mt-0.5 flex-none" />
								<span>
									{person.phone}
									{person.sharesPhone && (
										<span className="block text-soil-soft">Shared with somebody else here</span>
									)}
								</span>
							</li>
						)}
						{person.email && (
							<li className="flex gap-3 break-all">
								<Mail size={23} aria-hidden="true" className="mt-0.5 flex-none" />
								{person.email}
							</li>
						)}
						<li className="flex items-center gap-3">
							<ShieldCheck size={23} aria-hidden="true" className="flex-none" />
							<span className="flex flex-wrap items-center gap-2">
								Second step
								<Status kind={person.secondStep ? 'good' : person.needsSecondStep ? 'wait' : 'none'}>
									{person.secondStep ? 'On' : person.needsSecondStep ? 'At the next sign-in' : 'Not needed'}
								</Status>
							</span>
						</li>
					</ul>
					<p className="mt-3 text-soil-soft">
						{person.lastSignIn
							? `Last here ${time.format(new Date(person.lastSignIn))}`
							: 'Never signed in yet'}
					</p>
					{canManage && (
						<div className="mt-5 flex flex-wrap gap-2.5">
							{person.email && !person.isBlocked && (
								<Button tone="quiet" icon={KeyRound} onClick={() => act('invite')}>
									New password link
								</Button>
							)}
							{person.secondStep && (
								<Button tone="quiet" icon={ShieldOff} onClick={() => setOpen('second')}>
									Lost phone
								</Button>
							)}
							{!person.isBlocked && (
								<Button tone="quiet" icon={Ban} onClick={() => setOpen('block')}>
									Block
								</Button>
							)}
						</div>
					)}
				</section>
				{phones.length > 0 && <Phones person={person.id} phones={phones} canErase={canManage || person.me} />}
				{history && (
					<section className="lg:col-span-2">
						<h2 className="mb-1 text-2xl">What happened</h2>
						<ol>
							{history.map((entry) => {
								const word = happenings[entry.action] ?? {
									icon: Pencil,
									look: 'bg-soil text-white',
									text: (s: string) => `changed ${s}`,
								};
								const Icon = word.icon;
								return (
									<li key={entry.id} className="flex items-center gap-4 border-line border-b py-3">
										<span className={`grid size-10 flex-none place-items-center rounded-full ${word.look}`}>
											<Icon size={20} aria-hidden="true" />
										</span>
										<p className="min-w-0 flex-1 text-lg leading-snug">
											<strong>{entry.who}</strong> {word.text(entry.subject)}
											{entry.details?.role && `: ${entry.details.role}, ${entry.details.area}`}
											{entry.reason && <span className="block text-soil-soft">{entry.reason}</span>}
										</p>
										<time dateTime={entry.at} className="text-right tabular-nums">
											{time.format(new Date(entry.at))}
										</time>
									</li>
								);
							})}
						</ol>
					</section>
				)}
			</div>
			{open === 'role' && (
				<GiveRole
					id={person.id}
					name={person.name}
					roles={roles}
					starts={starts}
					onClose={() => setOpen(null)}
				/>
			)}
			{open === 'block' && (
				<WithReason
					id={person.id}
					what="block"
					title={`Block ${person.name}?`}
					text={`${person.name} is signed out on every phone at once. Nothing is erased.`}
					button="Block"
					onClose={() => setOpen(null)}
				/>
			)}
			{open === 'second' && (
				<WithReason
					id={person.id}
					what="second-step-off"
					title="Did they lose the phone?"
					text={`First call ${person.name} on a number you know, and hear the voice. Then they set up a new second step at the next sign-in.`}
					button="Clear the second step"
					onClose={() => setOpen(null)}
				/>
			)}
			{taking?.role && (
				<Panel title={`Take away ${taking.role.name}?`} onClose={() => setTaking(null)}>
					<p className="mb-5 text-lg">
						{person.name} can then no longer work as {taking.role.name} in {taking.line.at(-1)}.
					</p>
					{problem && (
						<p role="alert" className="mb-4 font-semibold text-tomato-dark">
							{problem}
						</p>
					)}
					<div className="flex flex-wrap gap-3">
						<Button
							tone="danger"
							className="min-h-13"
							onClick={() =>
								router.delete(`/hq/people/${person.id}/roles/${taking.id}`, {
									preserveScroll: true,
									onSuccess: () => setTaking(null),
									onError: (errors) => setProblem(Object.values(errors)[0] ?? ''),
								})
							}
						>
							Take it away
						</Button>
						<Button tone="quiet" className="min-h-13" onClick={() => setTaking(null)}>
							Keep it
						</Button>
					</div>
				</Panel>
			)}
		</Office>
	);
}
