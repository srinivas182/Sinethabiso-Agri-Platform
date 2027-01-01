import { Link, router } from '@inertiajs/react';
import { LogOut, ShieldCheck } from 'lucide-react';
import { Office } from '@/layouts/Office';
import { Button } from '@/ui/Button';
import { type PhoneRow, Phones } from '@/ui/Phones';
import { Status } from '@/ui/Status';

interface Props {
	person: {
		name: string;
		email: string | null;
		phone: string | null;
		language: string;
		secondStep: boolean;
		spare: number;
	};
	id: string;
	phones: PhoneRow[];
	languages: Record<string, string>;
	visits: { id: string; at: string; from: string | null }[];
}
const time = new Intl.DateTimeFormat('en-ZA', {
	weekday: 'long',
	day: 'numeric',
	month: 'long',
	hour: '2-digit',
	minute: '2-digit',
});
const part = 'border-line border-t-2 py-7';

export default function Me({ person, id, phones, languages, visits }: Props) {
	return (
		<Office title={person.name} lead={[person.phone, person.email].filter(Boolean).join(', ')}>
			<div className="max-w-3xl">
				<section className={`${part} flex flex-wrap items-center justify-between gap-4`}>
					<div>
						<div className="flex flex-wrap items-center gap-3">
							<h2 className="text-2xl">Second step</h2>
							<Status kind={person.secondStep ? 'good' : 'none'}>{person.secondStep ? 'On' : 'Off'}</Status>
						</div>
						<p className="mt-1 text-lg">
							{person.secondStep
								? `You have ${person.spare} spare codes left.`
								: 'Keeps a thief out who took over your phone number.'}
						</p>
					</div>
					{!person.secondStep && (
						<Link
							href="/second-step"
							className="inline-flex min-h-12 items-center gap-2.5 rounded-xl bg-main px-5 text-lg font-semibold text-on-main"
						>
							<ShieldCheck size={22} aria-hidden="true" />
							Turn it on
						</Link>
					)}
				</section>
				<section className={part}>
					<label className="block w-fit text-2xl font-bold tracking-tight">
						Language
						<select
							value={person.language}
							onChange={(event) =>
								router.post('/language', { language: event.target.value }, { preserveScroll: true })
							}
							className="mt-2 block min-h-14 rounded-xl border-2 border-soil-soft bg-white px-4 font-field text-lg font-normal tracking-normal"
						>
							{Object.entries(languages).map(([code, name]) => (
								<option key={code} value={code}>
									{name}
								</option>
							))}
						</select>
					</label>
				</section>
				{phones.length > 0 && (
					<div className={part}>
						<Phones person={id} phones={phones} canErase />
					</div>
				)}
				<section className={part}>
					<h2 className="text-2xl">Your last visits</h2>
					<ul className="mt-2">
						{visits.map((visit) => (
							<li key={visit.id} className="flex flex-wrap justify-between gap-x-4 py-2 text-lg">
								<time dateTime={visit.at}>{time.format(new Date(visit.at))}</time>
								<span className="text-soil-soft">{visit.from}</span>
							</li>
						))}
					</ul>
					<p className="mt-3 mb-4 text-lg">
						Was one of them not you? Sign out everywhere else, then tell your manager.
					</p>
					<Button
						tone="quiet"
						icon={LogOut}
						onClick={() => router.post('/me/sign-out-elsewhere', {}, { preserveScroll: true })}
					>
						Sign out everywhere else
					</Button>
				</section>
			</div>
		</Office>
	);
}
