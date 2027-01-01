import { Link, router } from '@inertiajs/react';
import { Check, ChevronRight, PenLine, Phone, Settings } from 'lucide-react';
import { Office } from '@/layouts/Office';
import { count, type MessageRow, messageStates, type Topics, when } from '@/lib/messages';
import { Button } from '@/ui/Button';
import { Face } from '@/ui/Face';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';

interface Props {
	messages: (MessageRow & { check: boolean })[];
	next: string | null;
	replies: {
		id: string;
		words: string;
		at: string;
		farmer: { id: string; name: string; phone: string | null; face: number } | null;
	}[];
	used: number;
	limit: number;
	topics: Topics;
	service: string | null;
	example: boolean;
	can: { setup: boolean };
}

export default function Index({
	messages,
	next,
	replies,
	used,
	limit,
	topics,
	service,
	example,
	can,
}: Props) {
	const checks = messages.filter((one) => one.check);
	return (
		<Office
			title="Messages"
			lead={
				!service
					? 'SMS is not connected yet. Nothing can go out.'
					: checks.length > 0
						? `${count(checks.length, 'message waits', 'messages wait')} for your yes.`
						: replies.length > 0
							? `${count(replies.length, 'farmer waits', 'farmers wait')} for an answer.`
							: 'Write once, and every farmer who said yes gets an SMS.'
			}
		>
			{example && (
				<p className="mb-5">
					<Status kind="none">Example, nothing is really sent</Status>
				</p>
			)}
			<div className="mb-8 flex flex-wrap items-center gap-3">
				<Link
					href="/hq/messages/new"
					className="inline-flex min-h-15 items-center gap-3 rounded-xl bg-spinach px-6 text-xl font-semibold text-white"
				>
					<PenLine size={26} aria-hidden="true" />
					Write a message
				</Link>
				{can.setup && (
					<Link
						href="/hq/messages/setup"
						className="inline-flex min-h-15 items-center gap-3 rounded-xl border-2 border-soil px-5 text-lg font-semibold"
					>
						<Settings size={22} aria-hidden="true" />
						Limit and price
					</Link>
				)}
			</div>
			{replies.length > 0 && (
				<section className="mb-9">
					<h2 className="mb-3 text-2xl">Farmers answered</h2>
					<ul className="grid gap-3 md:grid-cols-2">
						{replies.map((one) => (
							<li key={one.id} className="rounded-3xl bg-maize-soft p-4">
								<div className="flex items-center gap-3">
									<Face face={one.farmer?.face ?? 0} size={52} />
									<p className="min-w-0 leading-tight">
										{one.farmer ? (
											<Link
												href={`/hq/farmers/${one.farmer.id}`}
												className="inline-flex min-h-11 items-center text-xl font-bold underline underline-offset-4"
											>
												{one.farmer.name}
											</Link>
										) : (
											<strong className="text-xl">Unknown phone</strong>
										)}
										<span className="block">{when(one.at)}</span>
									</p>
								</div>
								<p className="mt-3 text-xl">“{one.words}”</p>
								<div className="mt-4 flex flex-wrap gap-2.5">
									{one.farmer?.phone && (
										<a
											href={`tel:${one.farmer.phone}`}
											className="inline-flex min-h-13 items-center gap-2.5 rounded-xl bg-soil px-5 text-lg font-semibold text-white"
										>
											<Phone size={22} aria-hidden="true" />
											Call
										</a>
									)}
									<Button
										tone="quiet"
										icon={Check}
										className="min-h-13 text-lg"
										onClick={() =>
											router.post(`/hq/messages/replies/${one.id}/done`, {}, { preserveScroll: true })
										}
									>
										Done
									</Button>
								</div>
							</li>
						))}
					</ul>
				</section>
			)}
			<div className="grid grid-cols-1 items-start gap-8 lg:grid-cols-[1fr_280px]">
				<section className="min-w-0">
					<h2 className="mb-3 text-2xl">What was written</h2>
					{messages.length === 0 && (
						<p className="rounded-3xl bg-mist p-6 text-lg">Nobody wrote a message yet.</p>
					)}
					<ul className="grid grid-cols-1 gap-3">
						{messages.map((one) => (
							<li key={one.id}>
								<Link
									href={`/hq/messages/${one.id}`}
									className={`flex items-start gap-4 rounded-3xl border-2 p-4 ${one.check ? 'border-maize bg-maize-soft' : 'border-line'}`}
								>
									<span className="grid size-14 flex-none place-items-center rounded-2xl bg-mist">
										<Picture name={topics[one.topic]?.picture ?? 'call'} size={40} />
									</span>
									<span className="min-w-0 flex-1">
										<strong className="block text-lg leading-snug">{one.texts.en}</strong>
										<span className="mt-1 block">
											{count(one.people, 'phone', 'phones')} in {one.area}. {one.by}, {when(one.at)}
										</span>
										<span className="mt-2 inline-block">
											<Status kind={messageStates[one.state].kind}>
												{one.check ? 'Your yes is needed' : messageStates[one.state].name}
											</Status>
										</span>
									</span>
									<ChevronRight size={26} aria-hidden="true" className="mt-3 flex-none" />
								</Link>
							</li>
						))}
					</ul>
					{next && (
						<Link
							href={next}
							className="mt-4 inline-flex min-h-13 items-center rounded-xl border-2 border-soil px-6 text-lg font-semibold"
						>
							Older ones
						</Link>
					)}
				</section>
				<section className="rounded-3xl border-2 border-line p-5">
					<h2 className="text-xl">SMS this month</h2>
					<p className="mt-1 text-[32px] font-bold tabular-nums">{used.toLocaleString('en-ZA')}</p>
					<p>of {limit.toLocaleString('en-ZA')}</p>
					<div className="mt-2 h-4 rounded-full bg-mist">
						<div
							className={`h-4 rounded-full ${used >= limit ? 'bg-tomato' : 'bg-spinach'}`}
							style={{ width: `${Math.min(100, (used / Math.max(1, limit)) * 100)}%` }}
						/>
					</div>
				</section>
			</div>
		</Office>
	);
}
