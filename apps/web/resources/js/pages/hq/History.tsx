import { Link, router } from '@inertiajs/react';
import { Check, Download, Pencil, RefreshCw, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import { Office } from '@/layouts/Office';
import { happenings } from '@/lib/history';
import { moment, type Proof } from '@/lib/yes';
import { Button } from '@/ui/Button';
import { Field } from '@/ui/Field';
import { Panel } from '@/ui/Panel';
import { ProofBand } from '@/ui/ProofBand';

interface Entry {
	id: string;
	at: string;
	who: string;
	action: string;
	subject: string;
	reason: string | null;
}

const day = new Intl.DateTimeFormat('en-ZA', { weekday: 'long', day: 'numeric', month: 'long' });
const time = new Intl.DateTimeFormat('en-ZA', { hour: '2-digit', minute: '2-digit' });

export default function History({
	entries,
	older,
	newer,
	proof,
	today,
	known,
}: {
	entries: Entry[];
	older: string | null;
	newer: string | null;
	proof: Proof;
	today: string;
	known: { ok: boolean; at: string | null } | null;
}) {
	const [open, setOpen] = useState<'known' | 'file' | null>(null);
	const [sum, setSum] = useState('');
	const [from, setFrom] = useState(`${today.slice(0, 8)}01`);
	const [to, setTo] = useState(today);
	const days = [...new Set(entries.map((entry) => day.format(new Date(entry.at))))];
	return (
		<Office title="Change history" lead="Who changed what, and when. Nobody can change or delete it.">
			<div className="mb-8 grid gap-4">
				<ProofBand proof={proof} />
				<div className="flex flex-wrap gap-2 print:hidden">
					<Button
						tone="quiet"
						icon={RefreshCw}
						className="min-h-12 text-lg"
						onClick={() => router.post('/hq/history/check', {}, { preserveScroll: true })}
					>
						Read all again
					</Button>
					<Button tone="quiet" icon={Check} className="min-h-12 text-lg" onClick={() => setOpen('known')}>
						I have an old number
					</Button>
					<Button tone="quiet" icon={Download} className="min-h-12 text-lg" onClick={() => setOpen('file')}>
						File for the auditor
					</Button>
				</div>
			</div>
			{open === 'known' && (
				<Panel title="Is your number still true?" onClose={() => setOpen(null)}>
					<form
						className="grid gap-5"
						onSubmit={(event) => {
							event.preventDefault();
							router.post('/hq/history/known', { sum }, { preserveScroll: true, preserveState: true });
						}}
					>
						<Field
							label="The number that you kept"
							value={sum}
							onChange={(event) => setSum(event.target.value)}
							autoComplete="off"
							help="The first 16 letters and numbers are enough."
						/>
						{known && (
							<p
								role="status"
								className={`flex items-center gap-3 rounded-2xl p-4 text-lg font-semibold ${known.ok ? 'bg-spinach-soft' : 'bg-tomato-soft'}`}
							>
								{known.ok ? (
									<Check size={26} strokeWidth={3} aria-hidden="true" className="flex-none" />
								) : (
									<TriangleAlert size={26} aria-hidden="true" className="flex-none" />
								)}
								{known.ok && known.at
									? `Yes. It is from ${moment(known.at)}, and everything before it is still the same.`
									: 'We do not know this number. Look at it again. If it is written right, somebody changed the history.'}
							</p>
						)}
						<Button type="submit" large>
							Look
						</Button>
					</form>
				</Panel>
			)}
			{open === 'file' && (
				<Panel title="File for the auditor" onClose={() => setOpen(null)}>
					<div className="grid gap-5">
						<Field
							label="From"
							type="date"
							max={today}
							value={from}
							onChange={(event) => setFrom(event.target.value)}
						/>
						<Field
							label="To"
							type="date"
							max={today}
							value={to}
							onChange={(event) => setTo(event.target.value)}
						/>
						<p className="text-lg">A table with every line and its print, for at most 31 days.</p>
						<a
							href={`/hq/history/export?${new URLSearchParams({ from, to })}`}
							className="inline-flex min-h-15 items-center justify-center gap-2.5 rounded-xl bg-main px-6 text-xl font-semibold text-on-main hover:bg-main-dark"
						>
							<Download size={26} aria-hidden="true" />
							Get the file
						</a>
					</div>
				</Panel>
			)}
			{entries.length === 0 && <p className="rounded-3xl bg-mist p-8 text-xl">Nothing has changed yet.</p>}
			{days.map((name) => (
				<section key={name} className="mb-9">
					<h2 className="mb-2 text-xl">{name}</h2>
					<ol>
						{entries
							.filter((entry) => day.format(new Date(entry.at)) === name)
							.map((entry) => {
								const word = happenings[entry.action] ?? {
									icon: Pencil,
									look: 'bg-soil text-white',
									text: (s: string) => `changed ${s}`,
								};
								const Icon = word.icon;
								return (
									<li key={entry.id} className="flex items-center gap-4 border-b border-line py-3.5">
										<span className={`grid size-11 flex-none place-items-center rounded-full ${word.look}`}>
											<Icon size={21} strokeWidth={2.3} aria-hidden="true" />
										</span>
										<p className="min-w-0 flex-1 text-lg leading-snug">
											<strong>{entry.who}</strong> {word.text(entry.subject)}
											{entry.reason && <span className="block text-soil-soft">{entry.reason}</span>}
										</p>
										<time dateTime={entry.at} className="font-semibold tabular-nums">
											{time.format(new Date(entry.at))}
										</time>
									</li>
								);
							})}
					</ol>
				</section>
			))}
			<nav aria-label="Pages" className="flex gap-3">
				{newer && (
					<Link
						href={newer}
						className="inline-flex min-h-12 items-center rounded-xl border-2 border-soil px-6 font-semibold"
					>
						Newer
					</Link>
				)}
				{older && (
					<Link
						href={older}
						className="inline-flex min-h-12 items-center rounded-xl border-2 border-soil px-6 font-semibold"
					>
						Older
					</Link>
				)}
			</nav>
		</Office>
	);
}
