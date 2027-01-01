import { Link, router } from '@inertiajs/react';
import { ChevronRight, CircleCheck } from 'lucide-react';
import { useState } from 'react';
import type { PictureName } from '@/art/art';
import { Office } from '@/layouts/Office';
import { when } from '@/lib/messages';
import { Picture } from '@/ui/Picture';

interface One {
	id: string;
	kind: string;
	tone: 'bad' | 'wait';
	picture: PictureName;
	title: string;
	text: string;
	href: string;
	at: string;
	seen: boolean;
	gone: string | null;
}
interface Props {
	open: One[];
	solved: One[];
	choice: { email: 'now' | 'day' | 'no'; sms: boolean };
	ways: { email: boolean; phone: boolean; mailReady: boolean; smsReady: boolean };
}
const tones = { bad: 'bg-tomato text-white', wait: 'bg-maize' };

export default function Index({ open, solved, choice: saved, ways }: Props) {
	// The button moves at once, also when the network is slow.
	const [choice, setChoice] = useState(saved);
	const fresh = open.filter((one) => !one.seen).length;
	const save = (now: Partial<Props['choice']>) => {
		const next = { ...choice, ...now };
		setChoice(next);
		router.put('/hq/alerts', next, { preserveScroll: true, onError: () => setChoice(saved) });
	};
	return (
		<Office
			title="Alerts"
			lead={
				open.length === 0
					? 'Nothing needs you now.'
					: fresh > 0
						? `${fresh === 1 ? 'One thing is' : `${fresh} things are`} new. The worst is on top.`
						: `${open.length === 1 ? 'One thing is' : `${open.length} things are`} still open.`
			}
		>
			<div className="grid grid-cols-1 items-start gap-9 lg:grid-cols-[1fr_330px]">
				<div className="min-w-0">
					{open.length === 0 && (
						<div className="flex items-center gap-5 rounded-[28px] bg-spinach-soft p-7">
							<Picture name="glad" size={92} />
							<p className="text-2xl font-bold leading-snug">
								All is well. We tell you when something changes.
							</p>
						</div>
					)}
					<ul className="grid gap-3">
						{open.map((one) => (
							<li key={one.id}>
								<Link
									href={one.href}
									className={`flex min-h-22 items-center gap-3 sm:gap-4 rounded-3xl p-4 ${tones[one.tone]}`}
								>
									<span className="grid size-13 flex-none place-items-center rounded-2xl bg-white sm:size-16">
										<Picture name={one.picture} size={42} />
									</span>
									<span className="min-w-0 flex-1 leading-tight">
										<strong className="block text-xl">
											{!one.seen && <span className="sr-only">New: </span>}
											{one.title}
										</strong>
										<span className="mt-0.5 block text-lg">{one.text}</span>
										<span className="mt-1 block">
											{!one.seen && <strong>New. </strong>}Since {when(one.at)}
										</span>
									</span>
									<ChevronRight size={28} aria-hidden="true" className="flex-none" />
								</Link>
							</li>
						))}
					</ul>
					{solved.length > 0 && (
						<section className="mt-9">
							<h2 className="mb-3 text-2xl">Solved this week</h2>
							<ul className="grid gap-2">
								{solved.map((one) => (
									<li key={one.id} className="flex items-center gap-3 rounded-2xl bg-mist p-3.5 text-lg">
										<CircleCheck size={24} aria-hidden="true" className="flex-none text-spinach" />
										<s>{one.title}</s>
									</li>
								))}
							</ul>
						</section>
					)}
				</div>
				<section className="rounded-3xl border-2 border-line p-5">
					<h2 className="text-2xl">Tell me outside of here</h2>
					<fieldset className="mt-4">
						<legend className="mb-2 text-lg font-semibold">By email</legend>
						<div className="grid gap-2">
							{(
								[
									['day', 'Each morning, all in one letter'],
									['now', 'Bad things at once, the rest in the morning'],
									['no', 'No email'],
								] as const
							).map(([key, name]) => (
								<label
									key={key}
									className="flex min-h-14 cursor-pointer items-center gap-3 rounded-xl border-2 border-line px-3.5 py-2 text-lg leading-tight has-checked:border-spinach has-checked:bg-spinach-soft"
								>
									<input
										type="radio"
										name="email"
										checked={choice.email === key}
										disabled={!ways.email}
										onChange={() => save({ email: key })}
										className="size-6 flex-none accent-spinach"
									/>
									{name}
								</label>
							))}
						</div>
						{!ways.email && <p className="mt-2">We have no email address of you.</p>}
						{ways.email && !ways.mailReady && <p className="mt-2">Email is not connected yet.</p>}
					</fieldset>
					<label className="mt-5 flex min-h-16 cursor-pointer items-center gap-3 rounded-xl border-2 border-line px-3.5 py-2 text-lg leading-tight has-checked:border-spinach has-checked:bg-spinach-soft">
						<input
							type="checkbox"
							checked={choice.sms}
							disabled={!ways.phone}
							onChange={(event) => save({ sms: event.target.checked })}
							className="size-7 flex-none accent-spinach"
						/>
						<span>
							<strong className="block">SMS for bad things</strong>
							At most 3 in a day, never at night
						</span>
					</label>
					{!ways.phone && <p className="mt-2">We have no phone number of you.</p>}
					{ways.phone && !ways.smsReady && <p className="mt-2">SMS is not connected yet.</p>}
				</section>
			</div>
		</Office>
	);
}
