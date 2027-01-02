import { Link, router } from '@inertiajs/react';
import { ArrowRight, Check, Phone, TriangleAlert, Undo2, UserX, X } from 'lucide-react';
import { useState } from 'react';
import type { PictureName } from '@/art/art';
import { Office } from '@/layouts/Office';
import { type Ask, askKinds, askStates, left, longDay } from '@/lib/privacy';
import { Button } from '@/ui/Button';
import { Lines } from '@/ui/HelperTabs';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';

interface Props {
	ask: Ask;
	farmer: { id: string; name: string; phone: string | null; ward: string; page: boolean } | null;
	reasons: string[];
	rights: { all: boolean };
	wait: number;
	parts: {
		name: string;
		picture: PictureName;
		goes: string | null;
		stays: string | null;
		why: string | null;
		years: number | null;
	}[];
	own: boolean;
}

/** One request: who, what, until when, and the answer. */
export default function Show({ ask, farmer, reasons, rights, wait, parts, own }: Props) {
	const [answer, setAnswer] = useState('');
	const [problem, setProblem] = useState('');
	const [no, setNo] = useState(false);
	const open = ask.state === 'open' || ask.state === 'agreed';
	const send = (what: string) =>
		router.post(
			`/hq/privacy/${ask.id}`,
			{ what, answer: answer || null },
			{ onError: (errors) => setProblem(errors.answer ?? '') },
		);
	const erase = ask.kind === 'erase';
	return (
		<Office
			title={farmer?.name ?? ask.number}
			lead={`${askKinds[ask.kind].name}. ${ask.state === 'open' ? `${left(ask.left)}.` : ''}`}
		>
			<div className="grid items-start gap-7 lg:grid-cols-[3fr_2fr]">
				<div className="grid grid-cols-1 gap-5">
					<section className={`rounded-[30px] p-6 ${askKinds[ask.kind].look}`}>
						<div className="flex flex-wrap items-center gap-5">
							<Picture name={askKinds[ask.kind].picture} size={84} />
							<div className="min-w-0 flex-1 basis-52 text-lg leading-snug">
								<Status kind={askStates[ask.state][0]}>{askStates[ask.state][1]}</Status>
								{ask.words && <p className="mt-2 text-2xl font-semibold">{`“${ask.words}”`}</p>}
								<p className="mt-2">{`${ask.askedBy} asked on ${longDay(ask.at)}. Number ${ask.number}.`}</p>
								{ask.eraseOn && (
									<p className="mt-1 font-semibold">{`It is erased on ${longDay(ask.eraseOn)}.`}</p>
								)}
							</div>
						</div>
					</section>
					{erase && open && (
						<section>
							<h2 className="mb-3 text-2xl">What happens</h2>
							<ul className="grid gap-2.5">
								{parts.map((one) => (
									<li
										key={one.name}
										className="flex flex-wrap items-center gap-4 rounded-3xl border-2 border-line p-4 text-lg leading-snug"
									>
										<Picture name={one.picture} size={44} />
										<div className="min-w-0 flex-1 basis-52">
											<strong className="block">{one.name}</strong>
											{one.goes && <span className="block">{`Goes: ${one.goes}`}</span>}
											{one.stays && (
												<span className="block">
													{`Stays without a name: ${one.stays}${one.years ? `, ${one.years} years` : ''}. ${one.why ?? ''}`}
												</span>
											)}
										</div>
									</li>
								))}
							</ul>
						</section>
					)}
					{ask.answer && (
						<section className="rounded-[30px] bg-mist p-6">
							<h2 className="text-xl">{`${ask.doneBy ?? 'The system'} answered`}</h2>
							<p className="mt-1 text-xl leading-snug">{ask.answer}</p>
						</section>
					)}
				</div>
				{open && (
					<section className="grid gap-4 rounded-[30px] border-2 border-line p-5">
						{farmer && (
							<>
								<p className="text-lg leading-snug">
									<strong className="block text-2xl">{farmer.name}</strong>
									{`${farmer.ward}, card ${ask.card}`}
								</p>
								{farmer.phone && (
									<a
										href={`tel:${farmer.phone}`}
										className="flex min-h-14 items-center justify-center gap-2.5 rounded-xl border-2 border-soil text-xl font-semibold"
									>
										<Phone size={24} aria-hidden="true" />
										{`Call ${farmer.name.split(' ')[0]}`}
									</a>
								)}
								{farmer.page && (
									<Link
										href={`/hq/farmers/${farmer.id}`}
										className="flex min-h-14 items-center justify-center gap-2.5 rounded-xl bg-maize text-xl font-semibold"
									>
										Open the farmer
										<ArrowRight size={24} aria-hidden="true" />
									</Link>
								)}
							</>
						)}
						{reasons.map((one) => (
							<p
								key={one}
								className="flex gap-2.5 rounded-2xl bg-tomato-soft p-4 text-lg leading-snug font-semibold"
							>
								<TriangleAlert size={24} className="flex-none" aria-hidden="true" />
								{one}
							</p>
						))}
						{erase && ask.state === 'open' && !no && rights.all && (
							<>
								<p className="text-lg leading-snug">
									{`Call first: is it really this person? Then agree. It is erased ${wait} days later, and until then the farmer can stay.`}
								</p>
								{own && (
									<p className="text-lg font-semibold">You wrote this request. Somebody else must agree.</p>
								)}
								<Button
									large
									tone="danger"
									icon={UserX}
									disabled={reasons.length > 0 || own}
									onClick={() => send('erase')}
								>
									{`Erase in ${wait} days`}
								</Button>
							</>
						)}
						{(!erase || no) && (
							<form
								className="grid gap-3"
								onSubmit={(event) => {
									event.preventDefault();
									send(no ? 'refuse' : 'done');
								}}
							>
								<Lines
									label={no ? 'Why not?' : 'What did you do?'}
									help="The farmer reads this."
									most={500}
									value={answer}
									onChange={setAnswer}
									error={problem}
								/>
								<Button type="submit" large icon={no ? X : Check} tone={no ? 'danger' : 'main'}>
									{no ? 'Say no' : 'It is done'}
								</Button>
							</form>
						)}
						{problem && erase && !no && (
							<p role="alert" className="text-lg font-semibold text-tomato-dark">
								{problem}
							</p>
						)}
						<div className="flex flex-wrap gap-3">
							{rights.all && (
								<Button tone="quiet" onClick={() => setNo(!no)}>
									{no ? 'Go back' : 'We cannot do this'}
								</Button>
							)}
							<Button tone="quiet" icon={Undo2} onClick={() => send('taken')}>
								The farmer took it back
							</Button>
						</div>
					</section>
				)}
			</div>
		</Office>
	);
}
