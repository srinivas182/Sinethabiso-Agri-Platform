import { Link, router } from '@inertiajs/react';
import { Check, ChevronRight, UserRound } from 'lucide-react';
import { useState } from 'react';
import { Office } from '@/layouts/Office';
import { type Ask, askKinds, askStates, left, type Officer } from '@/lib/privacy';
import { Button } from '@/ui/Button';
import { Field } from '@/ui/Field';
import { Pages } from '@/ui/Pages';
import { Panel } from '@/ui/Panel';
import { Picture } from '@/ui/Picture';
import { PrivacyTabs } from '@/ui/PrivacyTabs';
import { Status } from '@/ui/Status';

interface Props {
	asks: (Ask & { name: string | null })[];
	done: boolean;
	before: string | null;
	next: string | null;
	rights: { all: boolean };
	officer: Officer;
	late: number;
	breaches: number;
}

/** What people asked about their data. What must be answered first stands on top. */
export default function Index({ asks, done, before, next, rights, officer, late, breaches }: Props) {
	const [edit, setEdit] = useState(false);
	const [data, setData] = useState({
		name: officer.name ?? '',
		contact: officer.contact ?? '',
		registered: officer.registered ?? '',
	});
	const [errors, setErrors] = useState<Record<string, string>>({});
	return (
		<Office
			title="Privacy"
			lead={
				late > 0
					? `${late} ${late === 1 ? 'answer is' : 'answers are'} late.`
					: breaches > 0
						? `${breaches} ${breaches === 1 ? 'leak is' : 'leaks are'} still open.`
						: !done && asks.length === 0
							? 'Nobody waits for an answer.'
							: 'The law gives us 30 days. Farmers see their data at once, without asking.'
			}
		>
			<PrivacyTabs at="asks" all={rights.all} />
			{rights.all && (
				<div
					className={`mb-7 flex flex-wrap items-center gap-4 rounded-[28px] p-5 ${officer.registered ? 'bg-spinach-soft' : 'bg-maize-soft'}`}
				>
					<span className="grid size-14 flex-none place-items-center rounded-full bg-white">
						<UserRound size={30} aria-hidden="true" />
					</span>
					<p className="min-w-0 flex-1 basis-56 text-lg leading-snug">
						<strong className="block text-xl">{officer.name ?? 'Who is the privacy officer?'}</strong>
						{officer.registered
							? `${officer.contact}. Registered: ${officer.registered}`
							: 'The law wants this person registered with the Information Regulator.'}
					</p>
					<Button tone="quiet" onClick={() => setEdit(true)}>
						{officer.name ? 'Change' : 'Write it down'}
					</Button>
				</div>
			)}
			<nav aria-label="Show" className="mb-4 flex flex-wrap gap-2">
				{[
					['/hq/privacy', 'Open', !done],
					['/hq/privacy?show=done', 'Answered', done],
				].map(([href, name, on]) => (
					<Link
						key={String(name)}
						href={String(href)}
						aria-current={on ? 'page' : undefined}
						className={`flex min-h-12 items-center rounded-xl px-4 text-lg font-semibold ${on ? 'bg-soil text-white' : 'bg-mist'}`}
					>
						{name}
					</Link>
				))}
			</nav>
			{asks.length === 0 && (
				<div className="flex flex-wrap items-center gap-6 rounded-[32px] bg-spinach-soft p-7">
					<Picture name="glad" size={100} />
					<p className="min-w-0 flex-1 basis-52 text-2xl font-semibold">
						{done ? 'Nothing was asked yet.' : 'Everything is answered.'}
					</p>
				</div>
			)}
			<ul aria-label="Requests" className="grid gap-3">
				{asks.map((one) => (
					<li key={one.id}>
						<Link
							href={`/hq/privacy/${one.id}`}
							className={`flex flex-wrap items-center gap-4 rounded-[28px] p-4 hover:outline-3 hover:outline-soil ${askKinds[one.kind].look}`}
						>
							<Picture name={askKinds[one.kind].picture} size={60} />
							<span className="min-w-0 flex-1 basis-48 text-lg leading-snug">
								<strong className="block text-xl">{one.name ?? one.number}</strong>
								{askKinds[one.kind].name}
								{one.words && <span className="block">{`“${one.words}”`}</span>}
							</span>
							<span className="grid justify-items-end gap-1.5">
								<Status kind={one.state === 'open' && one.left < 0 ? 'bad' : askStates[one.state][0]}>
									{one.state === 'open' ? left(one.left) : askStates[one.state][1]}
								</Status>
							</span>
							<ChevronRight size={26} aria-hidden="true" className="flex-none" />
						</Link>
					</li>
				))}
			</ul>
			<Pages before={before} next={next} />
			{edit && (
				<Panel title="The privacy officer" onClose={() => setEdit(false)}>
					<form
						className="grid gap-5"
						onSubmit={(event) => {
							event.preventDefault();
							router.put('/hq/privacy/officer', data, {
								preserveScroll: true,
								onSuccess: () => setEdit(false),
								onError: setErrors,
							});
						}}
					>
						<Field
							label="Name"
							value={data.name}
							onChange={(event) => setData({ ...data, name: event.target.value })}
							error={errors.name}
						/>
						<Field
							label="Phone or email"
							value={data.contact}
							onChange={(event) => setData({ ...data, contact: event.target.value })}
							error={errors.contact}
							help="Everybody can read this."
						/>
						<Field
							label="Number of the registration"
							value={data.registered}
							onChange={(event) => setData({ ...data, registered: event.target.value })}
							error={errors.registered}
							help="From the portal of the Information Regulator. Leave it empty until you have it."
						/>
						<Button type="submit" large icon={Check}>
							Save
						</Button>
					</form>
				</Panel>
			)}
		</Office>
	);
}
