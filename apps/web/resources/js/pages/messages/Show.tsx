import { Link, router } from '@inertiajs/react';
import { ArrowLeft, Check, CircleStop, Play, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Office } from '@/layouts/Office';
import { kindNames } from '@/lib/farmers';
import { count, type MessageRow, messageStates, type Topics, when } from '@/lib/messages';
import { Button } from '@/ui/Button';
import { useSend } from '@/ui/FarmParts';
import { Field } from '@/ui/Field';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';

interface Props {
	message: MessageRow;
	whole: { language: string; words: string }[];
	topics: Topics;
	can: { check: boolean; stop: boolean; goOn: boolean };
}

export default function Show({ message, whole, topics, can }: Props) {
	const [no, setNo] = useState(false);
	const [why, setWhy] = useState('');
	const { errors, busy, send } = useSend(() => setNo(false));
	const { counts } = message;
	const moving = message.state === 'sending' || (message.state === 'done' && (counts.sent ?? 0) > 0);
	useEffect(() => {
		if (!moving) return;
		const timer = setInterval(() => router.reload({ only: ['message', 'can'] }), 5000);
		return () => clearInterval(timer);
	}, [moving]);
	const parts = (
		[
			['arrived', 'Arrived', 'bg-spinach', 'text-white'],
			['sent', 'On the way', 'bg-maize', 'text-soil'],
			['waiting', 'Waiting', 'bg-line', 'text-soil'],
			['failed', 'Did not arrive', 'bg-tomato', 'text-white'],
			['full', 'Had 3 this week, left in peace', 'bg-soil-soft', 'text-white'],
			['no', 'Said no in the meantime', 'bg-soil-soft', 'text-white'],
		] as const
	).filter(([key]) => (counts[key] ?? 0) > 0);
	const all = parts.reduce((sum, [key]) => sum + (counts[key] ?? 0), 0);
	const lead = {
		asks: can.check ? 'Read it, and say yes or no.' : 'Somebody else must say yes before it goes out.',
		ready: `It goes out on ${when(message.goAt)}.`,
		sending: 'It goes out now.',
		done: `${count(counts.arrived ?? 0, 'phone has it', 'phones have it')}.`,
		stopped: message.why ?? 'Stopped.',
		refused: `${message.checkedBy} said no: ${message.why}`,
	}[message.state];
	return (
		<Office title={`${topics[message.topic]?.name ?? 'Message'}, ${message.area}`} lead={lead}>
			<Link
				href="/hq/messages"
				className="-mt-3 mb-5 flex min-h-11 w-fit items-center gap-2 font-semibold underline underline-offset-4"
			>
				<ArrowLeft size={20} aria-hidden="true" />
				All messages
			</Link>
			<p className="mb-6 flex flex-wrap gap-2.5">
				<Status kind={messageStates[message.state].kind}>{messageStates[message.state].name}</Status>
				{message.urgent && <Status kind="bad">Urgent</Status>}
				{message.example && <Status kind="none">Example, nothing is really sent</Status>}
			</p>
			{can.check && (
				<section className="mb-8 rounded-[28px] bg-maize p-6">
					<h2 className="text-2xl">Is this right for {count(message.people, 'phone', 'phones')}?</h2>
					<p className="mt-1 text-lg">
						{message.by} wrote it. It uses {message.parts.toLocaleString('en-ZA')} SMS.
					</p>
					{no ? (
						<form
							className="mt-4 grid max-w-lg gap-4"
							onSubmit={(event) => {
								event.preventDefault();
								send(`/hq/messages/${message.id}/check`, { yes: false, why });
							}}
						>
							<Field
								label="Why not?"
								value={why}
								maxLength={200}
								onChange={(event) => setWhy(event.target.value)}
								error={errors.why}
							/>
							<Button type="submit" tone="danger" large icon={X} busy={busy}>
								Do not send it
							</Button>
						</form>
					) : (
						<div className="mt-4 flex flex-wrap gap-3">
							<Button
								large
								tone="strong"
								icon={Check}
								busy={busy}
								onClick={() => send(`/hq/messages/${message.id}/check`, { yes: true })}
							>
								Yes, send it
							</Button>
							<Button large tone="quiet" icon={X} onClick={() => setNo(true)}>
								No
							</Button>
						</div>
					)}
					{errors.message && (
						<p role="alert" className="mt-3 font-semibold">
							{errors.message}
						</p>
					)}
				</section>
			)}
			<div className="grid grid-cols-1 items-start gap-8 lg:grid-cols-[1fr_1fr]">
				<section className="min-w-0">
					<h2 className="mb-3 text-2xl">What they read</h2>
					<ul className="grid gap-4">
						{whole.map((one) => (
							<li key={one.language}>
								<p className="mb-1 font-semibold">{one.language}</p>
								<p className="whitespace-pre-wrap break-words rounded-3xl rounded-bl-md bg-mist p-5 text-xl leading-snug">
									{one.words}
								</p>
							</li>
						))}
					</ul>
				</section>
				<section className="min-w-0">
					<h2 className="mb-3 flex items-center gap-3 text-2xl">
						<Picture name={topics[message.topic]?.picture ?? 'call'} size={38} />
						{count(message.people, 'phone', 'phones')}
					</h2>
					{all > 0 && (
						<>
							<div className="flex h-7 overflow-hidden rounded-full bg-mist" aria-hidden="true">
								{parts.map(([key, , look]) => (
									<span
										key={key}
										className={look}
										style={{ width: `${((counts[key] ?? 0) / all) * 100}%` }}
									/>
								))}
							</div>
							<ul className="mt-4 grid gap-2">
								{parts.map(([key, name, look, ink]) => (
									<li key={key} className="flex items-center gap-3 text-lg">
										<span
											className={`grid min-h-10 min-w-16 place-items-center rounded-xl px-3 font-bold tabular-nums ${look} ${ink}`}
										>
											{(counts[key] ?? 0).toLocaleString('en-ZA')}
										</span>
										{name}
									</li>
								))}
							</ul>
						</>
					)}
					<dl className="mt-5 grid grid-cols-[auto_1fr] gap-x-5 gap-y-1.5 text-lg">
						<dt>For</dt>
						<dd className="font-semibold">
							{message.farms.length === 0
								? 'Every farmer'
								: message.farms.map((one) => kindNames[one]).join(', ')}
						</dd>
						<dt>Written by</dt>
						<dd className="font-semibold">
							{message.by}, {when(message.at)}
						</dd>
						{message.checkedBy && (
							<>
								<dt>Looked at by</dt>
								<dd className="font-semibold">{message.checkedBy}</dd>
							</>
						)}
					</dl>
					<div className="mt-6 flex flex-wrap gap-3">
						{can.goOn && (
							<Button
								large
								icon={Play}
								busy={busy}
								onClick={() => send(`/hq/messages/${message.id}/go-on`, {})}
							>
								Go on
							</Button>
						)}
						{can.stop && !can.check && (
							<Button
								tone="danger"
								icon={CircleStop}
								className="min-h-13 text-lg"
								busy={busy}
								onClick={() => send(`/hq/messages/${message.id}/stop`, {})}
							>
								Stop it
							</Button>
						)}
					</div>
				</section>
			</div>
		</Office>
	);
}
