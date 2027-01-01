import { router } from '@inertiajs/react';
import { Check, Phone } from 'lucide-react';
import { useState } from 'react';
import { Office } from '@/layouts/Office';
import { fails, type Payment, rand, states } from '@/lib/money';
import { shortDay } from '@/lib/nursery';
import { Button } from '@/ui/Button';
import { Face } from '@/ui/Face';
import { Field } from '@/ui/Field';
import { Line } from '@/ui/MoneyParts';
import { MoneyTabs } from '@/ui/MoneyTabs';
import { Status } from '@/ui/Status';

type Question = Payment & {
	at: string;
	farmer: { name: string; number: string; face: number; ward: string; phone: string | null };
};

export default function Questions({ questions, can }: { questions: Question[]; can: { answer: boolean } }) {
	const [words, setWords] = useState<Record<string, string>>({});
	const [wrong, setWrong] = useState<Record<string, string>>({});
	return (
		<Office
			title="Questions about money"
			lead={
				questions.length === 0
					? 'Nobody asks anything.'
					: 'Call the farmer, and write the answer. The farmer sees it on the phone.'
			}
		>
			<MoneyTabs at="questions" />
			<ul className="grid grid-cols-1 gap-5 lg:grid-cols-2">
				{questions.map((one) => (
					<li
						key={one.number}
						aria-label={one.farmer.name}
						className="rounded-[28px] border-2 border-line p-5"
					>
						<div className="mb-3 flex items-center gap-4">
							<Face face={one.farmer.face} size={60} />
							<div className="min-w-0 flex-1 text-lg leading-tight">
								<h2 className="text-xl">{one.farmer.name}</h2>
								{`${one.farmer.ward}, asked ${shortDay(one.at)}`}
							</div>
							{one.farmer.phone && (
								<a
									href={`tel:${one.farmer.phone}`}
									aria-label={`Call ${one.farmer.name}`}
									className="grid size-13 flex-none place-items-center rounded-full bg-soil text-white"
								>
									<Phone size={24} aria-hidden="true" />
								</a>
							)}
						</div>
						<p className="mb-3 rounded-2xl bg-maize-soft p-4 text-lg font-semibold">{one.asked?.words}</p>
						<div className="flex flex-wrap items-center gap-3">
							<strong className="text-2xl tabular-nums">{rand(one.net)}</strong>
							<Status kind={states[one.state][0]}>{states[one.state][1]}</Status>
							{one.why && <span className="text-lg">{fails[one.why]?.name}</span>}
						</div>
						<ul>
							{one.lines.map((line) => (
								<Line key={line.slip} one={line} />
							))}
						</ul>
						{can.answer && (
							<form
								className="mt-4 grid gap-3"
								onSubmit={(event) => {
									event.preventDefault();
									router.post(
										`/hq/money/slips/${one.number}/answer`,
										{ words: words[one.number] ?? '' },
										{
											preserveScroll: true,
											onError: (errors) => setWrong({ [one.number]: Object.values(errors)[0] ?? '' }),
										},
									);
								}}
							>
								<Field
									label="Your answer"
									value={words[one.number] ?? ''}
									onChange={(event) => setWords({ ...words, [one.number]: event.target.value })}
									error={wrong[one.number]}
								/>
								<Button type="submit" large icon={Check}>
									Send the answer
								</Button>
							</form>
						)}
					</li>
				))}
			</ul>
		</Office>
	);
}
