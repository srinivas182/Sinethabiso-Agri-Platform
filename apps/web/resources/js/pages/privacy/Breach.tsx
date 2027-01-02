import { router } from '@inertiajs/react';
import { Check, Copy, ExternalLink } from 'lucide-react';
import { useState } from 'react';
import { Office } from '@/layouts/Office';
import type { Officer } from '@/lib/privacy';
import { moment } from '@/lib/yes';
import { Button } from '@/ui/Button';
import { Lines } from '@/ui/HelperTabs';
import type { BreachData } from './Breaches';

const steps = {
	stopped: ['Stop it', 'Close the account, change the password, ask for the list back.', 'What did you do?'],
	regulator: [
		'Tell the Information Regulator',
		'The law says: as soon as reasonably possible, also when you do not know everything yet.',
		'The number from the portal',
	],
	told: [
		'Tell the people',
		'In their language: what happened, what it can mean, and what they can do.',
		'How did you tell them?',
	],
	learned: ['Learn from it', 'What changes, so that it does not happen again?', 'What changed?'],
} as const;

/** Four steps, and a clock. */
export default function Breach({
	breach,
	officer,
	portal,
}: {
	breach: BreachData;
	officer: Officer;
	portal: string;
}) {
	const now = breach.steps.find((one) => !one.at)?.key;
	const [words, setWords] = useState('');
	const [problem, setProblem] = useState('');
	const [copied, setCopied] = useState(false);
	const reported = !!breach.steps[1]?.at;
	const report = `${breach.title}\n${breach.what}\nData: ${breach.data.join(', ')}\nPeople: ${breach.people}\nFound: ${moment(breach.found)}\n${breach.steps[0]?.words ? `What we did: ${breach.steps[0].words}\n` : ''}Contact: ${officer.name ?? ''} ${officer.contact ?? ''}`;
	return (
		<Office title={breach.title} lead={breach.closed ? 'This is closed.' : breach.what}>
			<div
				className={`mb-7 flex flex-wrap items-center gap-x-8 gap-y-2 rounded-[30px] p-6 ${reported ? 'bg-spinach-soft' : 'bg-tomato text-white'}`}
			>
				<p className="text-[clamp(44px,10vw,76px)] leading-none font-bold tabular-nums">{`${breach.hours} h`}</p>
				<p className="min-w-0 flex-1 basis-52 text-xl leading-snug font-semibold">
					{reported
						? 'So long it took until the regulator knew.'
						: 'since somebody saw it. The regulator does not know yet.'}
				</p>
			</div>
			<ol className="grid gap-4">
				{breach.steps.map((step, n) => {
					const [title, text, label] = steps[step.key];
					const here = step.key === now;
					return (
						<li
							key={step.key}
							aria-label={title}
							className={`rounded-[28px] p-5 ${step.at ? 'bg-spinach-soft' : here ? 'border-3 border-soil' : 'bg-mist'}`}
						>
							<div className="flex items-start gap-4">
								<span
									className={`grid size-11 flex-none place-items-center rounded-full text-xl font-bold ${step.at ? 'bg-spinach text-white' : 'bg-white'}`}
								>
									{step.at ? <Check size={26} strokeWidth={3} aria-label="Done" /> : n + 1}
								</span>
								<div className="min-w-0 flex-1 text-lg leading-snug">
									<h2 className="text-2xl">{title}</h2>
									<p className="mt-1">{step.words ?? text}</p>
									{step.at && <p className="mt-1">{moment(step.at)}</p>}
								</div>
							</div>
							{here && (
								<form
									className="mt-4 grid gap-3"
									onSubmit={(event) => {
										event.preventDefault();
										router.post(
											`/hq/privacy/breaches/${breach.id}/${step.key}`,
											{ words },
											{
												preserveScroll: true,
												onSuccess: () => {
													setWords('');
													setProblem('');
												},
												onError: (errors) => setProblem(errors.words ?? ''),
											},
										);
									}}
								>
									{step.key === 'regulator' && (
										<div className="flex flex-wrap gap-3">
											<a
												href={portal}
												target="_blank"
												rel="noreferrer"
												className="inline-flex min-h-14 items-center gap-2.5 rounded-xl bg-soil px-5 text-lg font-semibold text-white"
											>
												<ExternalLink size={22} aria-hidden="true" />
												Open the portal
											</a>
											<Button
												tone="quiet"
												icon={Copy}
												className="min-h-14 text-lg"
												onClick={() => void navigator.clipboard.writeText(report).then(() => setCopied(true))}
											>
												{copied ? 'Copied' : 'Copy the words for it'}
											</Button>
										</div>
									)}
									<Lines
										label={label}
										most={step.key === 'regulator' ? 60 : 1000}
										value={words}
										onChange={setWords}
										error={problem}
									/>
									<Button type="submit" large icon={Check}>
										Done
									</Button>
								</form>
							)}
						</li>
					);
				})}
			</ol>
		</Office>
	);
}
