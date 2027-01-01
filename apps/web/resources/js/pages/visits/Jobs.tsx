import { Link } from '@inertiajs/react';
import { Check, Phone, Plus, Undo2 } from 'lucide-react';
import { useState } from 'react';
import { Office } from '@/layouts/Office';
import { shortDay } from '@/lib/crops';
import { ago, type Job, jobKinds, jobTitle } from '@/lib/wards';
import { Button } from '@/ui/Button';
import { useSend } from '@/ui/FarmParts';
import { Field } from '@/ui/Field';
import { JobForm } from '@/ui/JobForm';
import { Panel } from '@/ui/Panel';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';

interface Row extends Job {
	ward: string;
	mine: boolean;
	finish: boolean;
	back: boolean;
}
interface Props {
	jobs: Row[];
	next: string | null;
	show: 'open' | 'late' | 'done';
	wards: { id: string; name: string }[];
}

function Done({ job, onClose }: { job: Row; onClose: () => void }) {
	const { errors, busy, send } = useSend(onClose);
	const [answer, setAnswer] = useState('');
	return (
		<Panel title={jobTitle(job)} onClose={onClose}>
			<form
				className="grid gap-5"
				onSubmit={(event) => {
					event.preventDefault();
					send(`/hq/jobs/${job.id}/done`, { answer: answer || null });
				}}
			>
				<Field
					label={job.kind === 'question' ? 'Your answer' : 'How did it go? A few words, if you want'}
					value={answer}
					maxLength={300}
					onChange={(event) => setAnswer(event.target.value)}
					error={errors.answer}
				/>
				<Button type="submit" large icon={Check} busy={busy}>
					{job.kind === 'question' ? 'Send the answer' : 'It is done'}
				</Button>
			</form>
		</Panel>
	);
}

export default function Jobs({ jobs, next, show, wards }: Props) {
	const [adding, setAdding] = useState(false);
	const [done, setDone] = useState<Row | null>(null);
	const { errors, send } = useSend(() => undefined);
	const late = jobs.filter((one) => one.late).length;
	return (
		<Office
			title="Jobs"
			lead={
				show === 'done'
					? 'What was finished in the last 90 days.'
					: jobs.length === 0
						? 'No job is open.'
						: late > 0
							? `${late === 1 ? 'One job is' : `${late} jobs are`} late. Start there.`
							: `Next: ${jobTitle(jobs[0] as Row)}, ${ago(jobs[0]?.due ?? '')}.`
			}
		>
			<div className="mb-6 flex flex-wrap items-center gap-2.5">
				<nav aria-label="Jobs" className="flex flex-wrap gap-2.5">
					{(['open', 'late', 'done'] as const).map((one) => (
						<Link
							key={one}
							href={one === 'open' ? '/hq/jobs' : `/hq/jobs?show=${one}`}
							aria-current={show === one ? 'page' : undefined}
							className={`flex min-h-13 items-center rounded-xl px-5 text-lg font-semibold ${show === one ? 'bg-soil text-white' : 'bg-mist'}`}
						>
							{{ open: 'Open', late: 'Late', done: 'Done' }[one]}
						</Link>
					))}
				</nav>
				{wards.length > 0 && (
					<Button icon={Plus} className="min-h-13 text-lg sm:ml-auto" onClick={() => setAdding(true)}>
						New job
					</Button>
				)}
			</div>
			{errors.answer && !done && (
				<p role="alert" className="mb-4 font-semibold text-tomato-dark">
					{errors.answer}
				</p>
			)}
			{jobs.length === 0 && (
				<div className="grid place-items-center rounded-3xl bg-spinach-soft p-10">
					<Picture name="glad" size={130} />
				</div>
			)}
			<ul className="grid gap-3 lg:grid-cols-2">
				{jobs.map((one) => (
					<li
						key={one.id}
						className={`flex flex-col gap-3 rounded-3xl border-3 p-4 ${one.late ? 'border-tomato' : one.mine && !one.done ? 'border-maize' : 'border-line'}`}
					>
						<div className="flex items-start gap-4">
							<Picture name={jobKinds[one.kind]?.picture ?? 'star'} size={60} />
							<div className="min-w-0 flex-1 text-lg leading-snug">
								<h2 className="text-xl">{jobTitle(one)}</h2>
								{one.farmer && one.words && <p>{one.words}</p>}
								<p>
									<strong>{one.mine ? 'You' : one.for}</strong>, {one.ward}. From {one.by}
								</p>
								{one.answer && <p>“{one.answer}”</p>}
							</div>
						</div>
						<p>
							{one.done ? (
								<Status kind="good">{`Done on ${shortDay(one.done.slice(0, 10))}`}</Status>
							) : (
								<Status
									kind={one.late ? 'bad' : 'wait'}
								>{`${one.late ? 'Late, it was for' : 'Until'} ${shortDay(one.due)}`}</Status>
							)}
						</p>
						{!one.done && (
							<div className="flex flex-wrap gap-2.5">
								{one.finish && (
									<Button icon={Check} className="min-h-12" onClick={() => setDone(one)}>
										{one.kind === 'question' ? 'Answer' : 'Done'}
									</Button>
								)}
								{one.farmer?.phone && (
									<a
										href={`tel:${one.farmer.phone}`}
										className="flex min-h-12 items-center gap-2 rounded-xl bg-soil px-4 font-semibold text-white"
									>
										<Phone size={20} aria-hidden="true" />
										Call the farmer
									</a>
								)}
								{one.back && (
									<Button
										tone="quiet"
										icon={Undo2}
										className="min-h-12"
										onClick={() => send(`/hq/jobs/${one.id}/back`, {})}
									>
										Take back
									</Button>
								)}
							</div>
						)}
					</li>
				))}
			</ul>
			{next && (
				<Link
					href={next}
					className="mt-6 flex min-h-14 w-fit items-center rounded-xl bg-soil px-6 text-lg font-semibold text-white"
				>
					More jobs
				</Link>
			)}
			{adding && <JobForm wards={wards} onClose={() => setAdding(false)} />}
			{done && <Done job={done} onClose={() => setDone(null)} />}
		</Office>
	);
}
