import { Link, router } from '@inertiajs/react';
import { Check, LoaderCircle, MessageCircleQuestion } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { PictureName } from '@/art/art';
import { Office } from '@/layouts/Office';
import type { Trail } from '@/lib/yes';
import { AskPanel } from '@/ui/AskPanel';
import { Button } from '@/ui/Button';
import { Field } from '@/ui/Field';
import { Pages } from '@/ui/Pages';
import { Panel } from '@/ui/Panel';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';
import { TrailView } from '@/ui/TrailView';
import { YesTabs } from '@/ui/YesTabs';

interface Thing {
	id: string;
	picture: PictureName;
	title: string;
	why: string;
	area: string;
	href: string | null;
	kind: string | null;
	about: string | null;
	state: 'open' | 'fine' | 'asked';
	note: string | null;
	by: string | null;
}

/** What is not usual. Each one says why it is here, and that it can have a good reason. */
export default function Odd({
	things,
	next,
	before,
	show,
	due,
	today,
}: {
	things: Thing[];
	next: string | null;
	before: string | null;
	show: 'open' | 'done';
	due: string;
	today: string;
}) {
	const [fine, setFine] = useState<Thing | null>(null);
	const [ask, setAsk] = useState<Thing | null>(null);
	const [look, setLook] = useState<Thing | null>(null);
	const [trail, setTrail] = useState<Trail | 'gone' | null>(null);
	const [note, setNote] = useState('');
	const [error, setError] = useState<string>();
	useEffect(() => {
		setTrail(null);
		if (!look) return;
		fetch(`/hq/audit/trail/${look.kind}/${look.about}`, { headers: { Accept: 'application/json' } })
			.then((answer) => (answer.ok ? answer.json() : { trail: 'gone' }))
			.then((json: { trail: Trail | 'gone' }) => setTrail(json.trail))
			.catch(() => setTrail('gone'));
	}, [look]);
	return (
		<Office title="Not usual" lead="These are questions, and not mistakes. Most of them have a good reason.">
			<YesTabs at="odd" />
			<nav aria-label="Show" className="mb-5 flex flex-wrap gap-2">
				{(
					[
						['open', 'To look at'],
						['done', 'Looked at'],
					] as const
				).map(([key, name]) => (
					<Link
						key={key}
						href={`/hq/audit/odd?show=${key}`}
						aria-current={show === key ? 'page' : undefined}
						className={`flex min-h-11 items-center rounded-xl border-2 px-4 text-lg font-semibold ${show === key ? 'border-soil bg-maize' : 'border-line'}`}
					>
						{name}
					</Link>
				))}
			</nav>
			{things.length === 0 && (
				<div className="grid place-items-center gap-3 rounded-[28px] bg-spinach-soft p-10 text-center">
					<Picture name="glad" size={100} />
					<p className="text-xl font-semibold">
						{show === 'open' ? 'Everything is as usual.' : 'Nothing here yet.'}
					</p>
				</div>
			)}
			<ul className="grid grid-cols-1 gap-4">
				{things.map((one) => (
					<li
						key={one.id}
						aria-label={one.title}
						className="flex flex-wrap items-center gap-x-5 gap-y-4 rounded-[28px] border-2 border-line p-5"
					>
						<Picture name={one.picture} size={62} />
						<div className="min-w-0 flex-1 basis-64 text-lg leading-snug">
							<h2 className="text-xl">{one.title}</h2>
							<p className="mt-1">{one.why}</p>
							<p className="mt-1 text-soil-soft">{one.area}</p>
							{one.state !== 'open' && (
								<p className="mt-2 flex flex-wrap items-center gap-2">
									<Status kind={one.state === 'fine' ? 'good' : 'wait'}>
										{one.state === 'fine' ? 'There is a reason' : 'Somebody was asked'}
									</Status>
									{[one.note, one.by].filter(Boolean).join(', ')}
								</p>
							)}
						</div>
						<div className="flex w-full flex-wrap gap-2 lg:w-auto">
							{one.kind && one.about && (
								<Button tone="quiet" className="min-h-12 text-lg" onClick={() => setLook(one)}>
									Look
								</Button>
							)}
							{one.state === 'open' && (
								<>
									<Button
										tone="quiet"
										icon={MessageCircleQuestion}
										className="min-h-12 text-lg"
										onClick={() => setAsk(one)}
									>
										Ask
									</Button>
									<Button icon={Check} className="min-h-12 text-lg" onClick={() => setFine(one)}>
										There is a reason
									</Button>
								</>
							)}
						</div>
					</li>
				))}
			</ul>
			<Pages before={before} next={next} />
			{fine && (
				<Panel title="What is the reason?" onClose={() => setFine(null)}>
					<form
						className="grid gap-5"
						onSubmit={(event) => {
							event.preventDefault();
							router.post(
								`/hq/audit/odd/${fine.id}`,
								{ note },
								{
									preserveScroll: true,
									onError: (all) => setError(all.note ?? all.work),
									onSuccess: () => {
										setFine(null);
										setNote('');
										setError(undefined);
									},
								},
							);
						}}
					>
						<p className="text-lg">{fine.title}</p>
						<Field
							label="The reason"
							value={note}
							onChange={(event) => setNote(event.target.value)}
							error={error}
						/>
						<Button type="submit" large icon={Check}>
							Save
						</Button>
					</form>
				</Panel>
			)}
			{ask && (
				<AskPanel
					start={{
						what: 'proof',
						odd: ask.id,
						kind: ask.kind,
						about: ask.about,
						title: ask.title.slice(0, 150),
					}}
					due={due}
					today={today}
					onClose={() => setAsk(null)}
				/>
			)}
			{look && (
				<Panel
					title={trail && trail !== 'gone' ? trail.title : 'The newest of them'}
					onClose={() => setLook(null)}
				>
					{trail === null ? (
						<p role="status" className="flex items-center gap-3 text-lg">
							<LoaderCircle size={24} aria-hidden="true" className="motion-safe:animate-spin" /> One moment
						</p>
					) : trail === 'gone' ? (
						<p className="text-lg">This is not there any more.</p>
					) : (
						<TrailView trail={trail} />
					)}
				</Panel>
			)}
		</Office>
	);
}
