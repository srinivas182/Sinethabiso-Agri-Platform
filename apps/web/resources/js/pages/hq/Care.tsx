import { router } from '@inertiajs/react';
import { ArchiveRestore, CircleArrowUp, Clock, DatabaseBackup, Hand, TriangleAlert } from 'lucide-react';
import type { ReactNode } from 'react';
import { Office } from '@/layouts/Office';
import { size, took } from '@/lib/platform';
import { longDay } from '@/lib/privacy';
import { ago, moment } from '@/lib/yes';
import { Button } from '@/ui/Button';
import { selectLook } from '@/ui/Choose';
import { Status } from '@/ui/Status';

interface Props {
	version: string;
	build: string;
	note: {
		at?: string;
		hq_at?: string | null;
		free_gb?: number;
		backup?: { at: string; mb: number; elsewhere: boolean };
		practice?: { at: string; ok: boolean; seconds: number; from: string; proof: { tables?: number } };
		last?: { number: number; result: 'done' | 'back' | 'refused'; at: string };
		news?: { version: string; notes: string[]; urgent: boolean } | null;
		restored?: { at: string; backup: string };
	};
	wish: { from: number; hold: string | null; now: boolean };
	go: 'now' | 'window' | 'hold' | 'later';
	most: number;
}
const old = (at: string | undefined, hours: number) => !at || Date.now() - Date.parse(at) > hours * 3_600_000;
const hour = (n: number) => `${String(n % 24).padStart(2, '0')}:00`;

/** What runs, what comes, and if the backup can be read. */
export default function Care({ version, build, note, wish, go, most }: Props) {
	const nobody = !note.at;
	const noBackup = old(note.backup?.at, 30);
	const badTry = note.practice !== undefined && !note.practice.ok;
	const news = note.news ?? null;
	const send = (data: Record<string, string | number>) =>
		router.post('/hq/care', data, { preserveScroll: true });
	return (
		<Office
			title={
				nobody
					? 'No caretaker yet'
					: badTry
						? 'A backup could not be read'
						: noBackup
							? 'The backup is too old'
							: news
								? 'A new version is ready'
								: 'Everything is safe'
			}
			lead={
				nobody
					? 'The installer puts it on the server. It makes the backups and the updates.'
					: `Version ${version} runs here. The caretaker was here ${ago(note.at ?? '')}.`
			}
		>
			{news && (
				<section className="mb-7 grid items-center gap-6 rounded-[34px] bg-maize p-6 sm:p-8 lg:grid-cols-[1fr_auto]">
					<div>
						<h2 className="text-3xl">{`Version ${news.version}`}</h2>
						<ul className="mt-3 grid gap-2 text-xl leading-snug">
							{news.notes.map((one) => (
								<li key={one} className="flex gap-3">
									<span className="mt-2.5 size-2.5 flex-none rounded-full bg-soil" />
									{one}
								</li>
							))}
						</ul>
						<p className="mt-4 text-lg">
							{wish.now
								? 'It starts in a few minutes. The pages stop for some seconds.'
								: go === 'hold' && wish.hold
									? `It waits until ${longDay(wish.hold)}, as you wanted.`
									: news.urgent
										? 'This one is urgent, and comes by itself in a few minutes.'
										: `It comes by itself between ${hour(wish.from)} and ${hour(wish.from + 3)}. Before that, a backup is made.`}
						</p>
					</div>
					{!wish.now && (
						<div className="flex flex-wrap gap-3 lg:grid">
							<Button large tone="strong" icon={CircleArrowUp} onClick={() => send({ what: 'now' })}>
								Put it in now
							</Button>
							{go !== 'hold' && (
								<Button large tone="quiet" icon={Hand} onClick={() => send({ what: 'hold', days: 7 })}>
									Wait a week
								</Button>
							)}
						</div>
					)}
				</section>
			)}
			<div className="grid grid-cols-1 gap-5 lg:grid-cols-3">
				<Box
					icon={<DatabaseBackup size={34} aria-hidden="true" />}
					title="Last backup"
					good={!noBackup && note.backup?.elsewhere === true}
					word={noBackup ? 'Too old' : note.backup?.elsewhere ? 'Good' : 'Only here'}
				>
					{note.backup ? (
						<>
							<strong className="block text-3xl">{ago(note.backup.at)}</strong>
							{`${size(note.backup.mb)}, locked. `}
							{note.backup.elsewhere
								? 'A copy lies in another place.'
								: 'It lies only on this server. When the server breaks, it is gone too.'}
						</>
					) : (
						'There is none yet.'
					)}
				</Box>
				<Box
					icon={<ArchiveRestore size={34} aria-hidden="true" />}
					title="Last practice"
					good={note.practice?.ok === true && !old(note.practice.at, 240)}
					word={note.practice === undefined ? 'Not yet' : note.practice.ok ? 'It works' : 'Did not work'}
				>
					{note.practice ? (
						<>
							<strong className="block text-3xl">{ago(note.practice.at)}</strong>
							{note.practice.ok
								? `The whole backup was opened, read and looked at in ${took(note.practice.seconds)}. All ${note.practice.proof.tables ?? ''} tables were there.`
								: 'The backup could not be read. Call our team.'}
						</>
					) : (
						'Once a week a backup is opened for a try.'
					)}
				</Box>
				<Box
					icon={<CircleArrowUp size={34} aria-hidden="true" />}
					title="Last update"
					good={note.last?.result !== 'back' && note.last?.result !== 'refused'}
					word={
						note.last === undefined
							? 'None yet'
							: note.last.result === 'done'
								? 'Went well'
								: note.last.result === 'back'
									? 'Went back'
									: 'Not put in'
					}
				>
					{note.last ? (
						<>
							<strong className="block text-3xl">{ago(note.last.at)}</strong>
							{note.last.result === 'done'
								? 'Every part worked afterwards.'
								: note.last.result === 'back'
									? 'The new version did not work, so the old one came back by itself. Nothing is lost.'
									: 'Something was not right, so nothing was changed.'}
						</>
					) : (
						'Updates come by themselves, and only when they are signed.'
					)}
				</Box>
			</div>
			<section className="mt-8 grid gap-6 rounded-[30px] border-2 border-line p-6 lg:grid-cols-2">
				<label className="grid gap-2 text-lg font-semibold">
					<span className="flex items-center gap-2.5">
						<Clock size={24} aria-hidden="true" />
						When may an update come?
					</span>
					<select
						value={wish.from}
						onChange={(event) => send({ what: 'hour', hour: Number(event.target.value) })}
						className={selectLook}
					>
						{Array.from({ length: 24 }, (_, n) => n).map((n) => (
							<option key={n} value={n}>{`Between ${hour(n)} and ${hour(n + 3)}`}</option>
						))}
					</select>
				</label>
				<div className="grid content-start gap-3">
					<p className="flex items-center gap-2.5 text-lg font-semibold">
						<Hand size={24} aria-hidden="true" />
						{go === 'hold' && wish.hold
							? `Updates wait until ${longDay(wish.hold)}`
							: 'A busy week? Updates can wait'}
					</p>
					{go === 'hold' ? (
						<Button
							tone="quiet"
							className="min-h-13 justify-self-start text-lg"
							onClick={() => send({ what: 'hold', days: 0 })}
						>
							Let them come again
						</Button>
					) : (
						<div className="flex flex-wrap gap-2.5">
							{[7, most].map((days) => (
								<Button
									key={days}
									tone="quiet"
									className="min-h-13 text-lg"
									onClick={() => send({ what: 'hold', days })}
								>
									{`Wait ${days / 7 === 1 ? 'a week' : 'two weeks'}`}
								</Button>
							))}
						</div>
					)}
				</div>
			</section>
			{note.free_gb !== undefined && note.free_gb < 5 && (
				<p className="mt-6 flex gap-3 rounded-2xl bg-tomato-soft p-4 text-lg font-semibold">
					<TriangleAlert className="flex-none" aria-hidden="true" />
					{`Only ${note.free_gb} GB are free on the server.`}
				</p>
			)}
			{note.restored && (
				<p className="mt-6 text-lg">{`The platform was put back to a backup on ${moment(note.restored.at)}.`}</p>
			)}
			<p className="mt-6 text-soil-soft">
				{`Build ${build}${note.hq_at ? `. Our team heard from this server ${ago(note.hq_at)}` : ''}. Our team never sees farmers or numbers of farmers.`}
			</p>
		</Office>
	);
}

function Box({
	icon,
	title,
	good,
	word,
	children,
}: {
	icon: ReactNode;
	title: string;
	good: boolean;
	word: string;
	children: ReactNode;
}) {
	return (
		<section
			className={`rounded-[30px] p-6 text-lg leading-snug ${good ? 'bg-spinach-soft' : 'bg-maize-soft'}`}
		>
			<div className="mb-4 flex flex-wrap items-center justify-between gap-2">
				<h2 className="flex items-center gap-3 text-xl">
					{icon}
					{title}
				</h2>
				<Status kind={good ? 'good' : 'wait'}>{word}</Status>
			</div>
			{children}
		</section>
	);
}
