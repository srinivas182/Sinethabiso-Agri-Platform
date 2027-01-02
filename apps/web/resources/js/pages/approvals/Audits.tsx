import { Link, router } from '@inertiajs/react';
import { ArrowRight, Plus } from 'lucide-react';
import { useState } from 'react';
import { Office } from '@/layouts/Office';
import { number, shortDay } from '@/lib/nursery';
import type { Area } from '@/lib/roles';
import { type Point, type Proof, pointStates } from '@/lib/yes';
import { Button } from '@/ui/Button';
import { Field } from '@/ui/Field';
import { Panel } from '@/ui/Panel';
import { Picture } from '@/ui/Picture';
import { ProofBand } from '@/ui/ProofBand';
import { AreaChooser } from '@/ui/RoleAndArea';
import { Status } from '@/ui/Status';
import { YesTabs } from '@/ui/YesTabs';

interface Row {
	id: string;
	name: string;
	area: string;
	from: string;
	to: string;
	open: boolean;
	by: string;
	closed: string | null;
	items: number;
	seen: number;
	wrong: number;
	findings: number;
	todo: number;
}

function Ring({ part }: { part: number }) {
	const round = 2 * Math.PI * 30;
	return (
		<svg viewBox="0 0 72 72" className="size-18 flex-none -rotate-90" aria-hidden="true">
			<circle cx="36" cy="36" r="30" fill="none" strokeWidth="11" className="stroke-white" />
			<circle
				cx="36"
				cy="36"
				r="30"
				fill="none"
				strokeWidth="11"
				strokeLinecap="round"
				strokeDasharray={`${round * part} ${round}`}
				className={part > 0 ? 'stroke-spinach' : 'stroke-transparent'}
			/>
		</svg>
	);
}

/** The room of the auditor. Here people ask and look, and nothing of the work of others changes. */
export default function Audits({
	audits,
	open,
	odd,
	seals,
	can,
	nation,
	from,
	today,
}: {
	audits: Row[];
	open: Point[];
	odd: number;
	seals: Proof;
	can: boolean;
	nation: { id: string; name: string };
	from: string;
	today: string;
}) {
	const [form, setForm] = useState<{ name: string; from: string; to: string } | null>(null);
	const [area, setArea] = useState<Pick<Area, 'id' | 'name'> | null>(nation);
	const [errors, setErrors] = useState<Record<string, string>>({});
	const late = open.filter((one) => one.late).length;
	const answered = open.filter((one) => one.state === 'answered').length;
	return (
		<Office
			title="Audit"
			lead={
				answered > 0
					? `${answered} ${answered === 1 ? 'answer waits' : 'answers wait'} for the auditor.`
					: late > 0
						? `${late} ${late === 1 ? 'answer is' : 'answers are'} late.`
						: 'The auditor looks, asks and writes, and changes nothing.'
			}
		>
			<YesTabs at="audit" />
			<div className="grid gap-7">
				<ProofBand proof={seals} small />
				{can && (
					<div className="flex flex-wrap gap-3">
						<Button large icon={Plus} onClick={() => setForm({ name: '', from, to: today })}>
							Start an audit
						</Button>
						<Link
							href="/hq/audit/odd"
							className="inline-flex min-h-15 items-center gap-3 rounded-xl border-2 border-soil px-5 text-xl font-semibold hover:bg-mist"
						>
							<Picture name="lens" size={34} />
							{odd === 0
								? 'Nothing is unusual'
								: `${number(odd)} ${odd === 1 ? 'thing is' : 'things are'} not usual`}
						</Link>
					</div>
				)}
				{audits.length === 0 ? (
					<div className="grid place-items-center gap-3 rounded-[28px] bg-mist p-10 text-center">
						<Picture name="lens" size={100} />
						<p className="text-xl font-semibold">There is no audit yet.</p>
					</div>
				) : (
					<ul aria-label="Audits" className="grid grid-cols-1 gap-4 lg:grid-cols-2">
						{audits.map((one) => (
							<li key={one.id}>
								<Link
									href={`/hq/audit/${one.id}`}
									className={`flex h-full flex-wrap items-center gap-x-5 gap-y-3 rounded-[28px] p-5 text-lg leading-snug hover:outline-3 hover:outline-soil ${one.open ? 'bg-water-soft' : 'bg-mist'}`}
								>
									<Ring part={one.items === 0 ? 0 : one.seen / one.items} />
									<span className="min-w-0 flex-1 basis-44">
										<strong className="block text-xl break-words">{one.name}</strong>
										{`${one.area}, ${shortDay(one.from)} to ${shortDay(one.to)}`}
										<span className="block">
											{one.items === 0
												? 'Nothing chosen yet'
												: `${number(one.seen)} of ${number(one.items)} seen, ${number(one.wrong)} not right`}
										</span>
										<span className="mt-2 flex flex-wrap gap-2">
											<Status kind={one.open ? 'wait' : 'good'}>
												{one.open ? 'Goes on' : `Report of ${shortDay(one.closed ?? one.to)}`}
											</Status>
											{one.todo > 0 && <Status kind="bad">{`${one.todo} still to do`}</Status>}
										</span>
									</span>
								</Link>
							</li>
						))}
					</ul>
				)}
				{open.length > 0 && (
					<section aria-labelledby="open">
						<h2 id="open" className="mb-2 text-2xl">
							Open questions
						</h2>
						<ul>
							{open.map((one) => (
								<li key={one.id} className="border-b border-line">
									<Link
										href={`/hq/audit/points/${one.id}`}
										className="flex min-h-16 flex-wrap items-center gap-x-4 gap-y-1 py-3 text-lg hover:bg-mist"
									>
										<span className="min-w-0 flex-1 basis-52 leading-snug">
											<strong className="block">{one.title}</strong>
											{`${one.to}, until ${shortDay(one.due)}`}
										</span>
										<Status kind={one.late ? 'bad' : pointStates[one.state][0]}>
											{one.late ? 'Late' : pointStates[one.state][1]}
										</Status>
										<ArrowRight size={22} aria-hidden="true" />
									</Link>
								</li>
							))}
						</ul>
					</section>
				)}
			</div>
			{form && (
				<Panel title="Start an audit" onClose={() => setForm(null)}>
					<form
						className="grid gap-5"
						onSubmit={(event) => {
							event.preventDefault();
							router.post('/hq/audit', { ...form, area: area?.id ?? '' }, { onError: setErrors });
						}}
					>
						<Field
							label="What is it about?"
							placeholder="Payments in spring"
							value={form.name}
							onChange={(event) => setForm({ ...form, name: event.target.value })}
							error={errors.name}
						/>
						<div className="grid gap-4 sm:grid-cols-2">
							<Field
								label="From"
								type="date"
								max={today}
								value={form.from}
								onChange={(event) => setForm({ ...form, from: event.target.value })}
								error={errors.from}
							/>
							<Field
								label="To"
								type="date"
								max={today}
								value={form.to}
								onChange={(event) => setForm({ ...form, to: event.target.value })}
								error={errors.to}
							/>
						</div>
						<fieldset>
							<legend className="mb-2 text-lg font-semibold">Where?</legend>
							<AreaChooser
								starts={[{ ...nation, level: 'nation' }]}
								smallest="ward"
								chosen={area}
								onChoose={setArea}
							/>
							{errors.area && (
								<p role="alert" className="font-semibold text-tomato-dark">
									{errors.area}
								</p>
							)}
						</fieldset>
						<Button type="submit" large>
							Start
						</Button>
					</form>
				</Panel>
			)}
		</Office>
	);
}
