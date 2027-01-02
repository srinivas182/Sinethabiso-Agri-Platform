import { Link, router } from '@inertiajs/react';
import { Clock, LogOut, Smartphone, Trash2 } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Office } from '@/layouts/Office';
import { longDay } from '@/lib/privacy';
import { ago } from '@/lib/yes';
import { Button } from '@/ui/Button';
import { Lines } from '@/ui/HelperTabs';
import { Panel } from '@/ui/Panel';
import { Status, type StatusKind } from '@/ui/Status';

interface Props {
	look: { id: string; until: string; why: string; over: boolean };
	facts: {
		name: string;
		role: string;
		language: string;
		phoneEnd: string | null;
		blocked: boolean;
		signedIn: string | null;
		second: boolean;
		messages: boolean | null;
		farmer: string | null;
		phones: { id: string; name: string; seen: string; version: string | null; closing: boolean }[];
		sms: { day: string; state: string }[];
	} | null;
	privacy: boolean;
}
const smsWords: Record<string, [StatusKind, string]> = {
	arrived: ['good', 'Arrived'],
	delivered: ['good', 'Arrived'],
	sent: ['wait', 'Sent'],
	failed: ['bad', 'Did not arrive'],
};

/** Two on one day can look the same. */
const keyOf = (one: { day: string; state: string }, n: number) => `${one.day} ${one.state} ${n}`;
const Sms = ({ one }: { one: { day: string; state: string } }) => (
	<li className="flex items-center justify-between border-b border-line py-3 text-lg last:border-0">
		{longDay(one.day)}
		<Status kind={(smsWords[one.state] ?? ['none', ''])[0]}>
			{(smsWords[one.state] ?? ['none', 'On its way'])[1]}
		</Status>
	</li>
);

/** For half an hour: why does it not work? */
export default function Look({ look, facts, privacy }: Props) {
	const [now, setNow] = useState(() => Date.now());
	const [wrong, setWrong] = useState(false);
	const [words, setWords] = useState('');
	const [problem, setProblem] = useState('');
	useEffect(() => {
		const clock = setInterval(() => setNow(Date.now()), 15_000);
		return () => clearInterval(clock);
	}, []);
	const minutes = Math.max(0, Math.ceil((new Date(look.until).getTime() - now) / 60_000));
	if (!facts || minutes === 0)
		return (
			<Office title="The time is over" lead="Ask the person again, if you still need to look.">
				<Link
					href="/hq/support"
					className="inline-flex min-h-15 items-center rounded-xl bg-spinach px-6 text-xl font-semibold text-white"
				>
					Back to the calls
				</Link>
			</Office>
		);
	const post = (path: string) =>
		router.post(`/hq/support/looks/${look.id}/${path}`, {}, { preserveScroll: true });
	const line = (name: string, kind: StatusKind, text: string) => (
		<li className="flex flex-wrap items-center justify-between gap-2 border-b border-line py-3 text-lg last:border-0">
			<span className="font-semibold">{name}</span>
			<Status kind={kind}>{text}</Status>
		</li>
	);
	return (
		<Office title={facts.name} lead={`${facts.role}. You look because: ${look.why}`}>
			<p className="mb-6 inline-flex items-center gap-2.5 rounded-2xl bg-maize px-4 py-3 text-xl font-semibold">
				<Clock size={26} aria-hidden="true" />
				{`${minutes} ${minutes === 1 ? 'minute' : 'minutes'} left`}
			</p>
			<div className="grid items-start gap-6 lg:grid-cols-2">
				<section className="rounded-[30px] border-2 border-line p-5">
					<h2 className="text-2xl">Sign in</h2>
					<ul className="mt-2">
						{line('Account', facts.blocked ? 'bad' : 'good', facts.blocked ? 'Closed by a manager' : 'Open')}
						{line(
							'Phone number',
							facts.phoneEnd ? 'good' : 'bad',
							facts.phoneEnd ? `Ends with ${facts.phoneEnd}` : 'None',
						)}
						{line(
							'Last time',
							facts.signedIn ? 'good' : 'wait',
							facts.signedIn ? ago(facts.signedIn) : 'Never signed in',
						)}
						{facts.messages !== null &&
							line(
								'SMS with news',
								facts.messages ? 'good' : 'none',
								facts.messages ? 'Said yes' : 'Said no',
							)}
					</ul>
					<Button
						tone="quiet"
						icon={LogOut}
						className="mt-4 min-h-13 text-lg"
						onClick={() => post('sign-out')}
					>
						Sign out everywhere
					</Button>
				</section>
				<section className="rounded-[30px] border-2 border-line p-5">
					<h2 className="text-2xl">Phones with the field app</h2>
					{facts.phones.length === 0 && <p className="mt-2 text-lg">None.</p>}
					<ul className="mt-2 grid gap-3">
						{facts.phones.map((one) => (
							<li key={one.id} className="rounded-2xl bg-mist p-4 text-lg leading-snug">
								<div className="flex flex-wrap items-center gap-3">
									<Smartphone size={30} aria-hidden="true" />
									<span className="min-w-0 flex-1 basis-36">
										<strong className="block">{one.name}</strong>
										{`Seen ${ago(one.seen)}${one.version ? `, version ${one.version}` : ''}`}
									</span>
									{one.closing ? (
										<Status kind="wait">Erases itself</Status>
									) : (
										<Button tone="danger" icon={Trash2} onClick={() => post(`phones/${one.id}`)}>
											It is lost
										</Button>
									)}
								</div>
							</li>
						))}
					</ul>
				</section>
				{facts.sms.length > 0 && (
					<section className="rounded-[30px] border-2 border-line p-5">
						<h2 className="text-2xl">The last SMS</h2>
						<ul className="mt-2">
							{facts.sms.map((one, n) => (
								<Sms key={keyOf(one, n)} one={one} />
							))}
						</ul>
					</section>
				)}
				{facts.farmer && privacy && (
					<section className="rounded-[30px] bg-beetroot-soft p-5">
						<h2 className="text-2xl">Is something wrong in the data?</h2>
						<p className="mt-1.5 text-lg leading-snug">
							You change nothing yourself. The ward puts it right, and the farmer hears back.
						</p>
						<Button tone="strong" className="mt-4 min-h-13 text-lg" onClick={() => setWrong(true)}>
							Write it down for the ward
						</Button>
					</section>
				)}
			</div>
			{wrong && (
				<Panel title="What is wrong?" onClose={() => setWrong(false)}>
					<form
						className="grid gap-4"
						onSubmit={(event) => {
							event.preventDefault();
							router.post(
								`/hq/support/looks/${look.id}/correct`,
								{ words },
								{ onSuccess: () => setWrong(false), onError: (errors) => setProblem(errors.words ?? '') },
							);
						}}
					>
						<Lines
							label="In the words of the person"
							most={500}
							value={words}
							onChange={setWords}
							error={problem}
						/>
						<Button type="submit" large>
							Send it to the ward
						</Button>
					</form>
				</Panel>
			)}
		</Office>
	);
}
