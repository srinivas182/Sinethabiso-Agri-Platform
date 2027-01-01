import { Link } from '@inertiajs/react';
import { Check, Pencil, Printer, Scale, Send } from 'lucide-react';
import { useState } from 'react';
import { Office } from '@/layouts/Office';
import { shortDay } from '@/lib/crops';
import { type Change, exact, numberIn, reasons, type Slip as SlipData, stateOf } from '@/lib/weighing';
import { Button } from '@/ui/Button';
import { ChangeCard } from '@/ui/ChangeCard';
import { useSend } from '@/ui/FarmParts';
import { Field } from '@/ui/Field';
import { GradeMark } from '@/ui/GradeMark';
import { Logo } from '@/ui/Logo';
import { Panel } from '@/ui/Panel';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';

type Full = SlipData & { crates: number[]; tare: number; graded: string | null; photo: string | null };
interface Props {
	slip: Full;
	farmer: { id: string; name: string; number: string; area: string };
	point: string | null;
	changes: (Change & { decide: boolean })[];
	code: string;
	link: string;
	fresh: boolean;
	can: { ask: boolean; weigh: boolean };
}

function AskForm({ slip, onClose }: { slip: Full; onClose: () => void }) {
	const { errors, busy, send } = useSend(onClose);
	const [kind, setKind] = useState<'weight' | 'cancel'>('weight');
	const [now, setNow] = useState('');
	const [why, setWhy] = useState('');
	return (
		<Panel title="What is wrong?" onClose={onClose}>
			<form
				className="grid gap-5"
				onSubmit={(event) => {
					event.preventDefault();
					send(`/hq/weighing/slips/${slip.number}/change`, {
						kind,
						why,
						now: kind === 'weight' ? numberIn(now) || null : null,
					});
				}}
			>
				<div className="grid grid-cols-2 gap-2.5">
					{(
						[
							['weight', 'The weight'],
							['cancel', 'The whole slip'],
						] as const
					).map(([key, name]) => (
						<button
							key={key}
							type="button"
							aria-pressed={kind === key}
							onClick={() => setKind(key)}
							className={`min-h-14 rounded-xl border-2 text-lg font-semibold ${kind === key ? 'border-soil bg-soil text-white' : 'border-line'}`}
						>
							{name}
						</button>
					))}
				</div>
				{kind === 'weight' && (
					<Field
						label={
							slip.unit === 'eggs'
								? 'How many eggs is it really?'
								: 'How many kg is it really, without crates?'
						}
						inputMode="decimal"
						value={now}
						onChange={(event) => setNow(event.target.value)}
						error={errors.now}
					/>
				)}
				<Field
					label="Why? In a few words"
					value={why}
					maxLength={300}
					onChange={(event) => setWhy(event.target.value)}
					error={errors.why}
				/>
				<p className="text-lg">Another person decides. The old weight stays on the slip.</p>
				<Button type="submit" large icon={Send} busy={busy}>
					Send
				</Button>
			</form>
		</Panel>
	);
}

export default function Slip({ slip, farmer, point, changes, code, link, fresh, can }: Props) {
	const [asking, setAsking] = useState(false);
	const [look, word] = stateOf(slip);
	const words = `Tshala slip ${slip.number}: ${exact(slip.net, slip.unit)} ${slip.name.en}, ${shortDay(slip.day)}. Check it: ${link}`;
	return (
		<Office
			title={fresh ? 'The slip is ready' : 'Slip'}
			lead={
				slip.hold
					? `Refused: there is ${slip.hold.why} on it until ${shortDay(slip.hold.until)}. Put it apart.`
					: `${exact(slip.net, slip.unit)} of ${slip.name.en?.toLowerCase()} from ${farmer.name}.`
			}
		>
			<div className="grid items-start gap-8 lg:grid-cols-[380px_1fr] print:block">
				<section
					aria-label="Slip"
					className="mx-auto w-full max-w-[380px] overflow-hidden rounded-[28px] border-2 border-line bg-white [print-color-adjust:exact] print:max-w-[72mm] print:rounded-none print:border-0"
				>
					<div className="bg-menu px-5 py-3">
						<Logo look="white" size={22} />
					</div>
					<div className="grid justify-items-center gap-1 px-5 py-5 text-center">
						<Picture name={slip.picture} size={84} />
						<p className="text-xl font-bold">{slip.name.en}</p>
						<p
							className={`text-[46px] font-bold leading-none tabular-nums ${slip.state === 'cancelled' ? 'line-through' : ''}`}
						>
							{exact(slip.net, slip.unit)}
						</p>
						{slip.first !== slip.net && (
							<p className="text-lg">
								First written: <s>{exact(slip.first, slip.unit)}</s>
							</p>
						)}
						{slip.unit === 'kg' && (slip.crates.length > 1 || slip.tare > 0) && (
							<p>
								{slip.crates.map((one) => one.toLocaleString('en-ZA')).join(' + ')}
								{slip.tare > 0 && ` − ${slip.crates.length} × ${slip.tare.toLocaleString('en-ZA')}`}
							</p>
						)}
						<div className="my-2 flex items-center gap-3">
							{slip.grade && <GradeMark grade={slip.grade} size={48} />}
							<Status kind={look}>{word}</Status>
						</div>
						{slip.reason && <p className="text-lg font-bold">{reasons[slip.reason]?.name}</p>}
					</div>
					<dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1 border-t-2 border-dashed border-line px-5 py-4 text-lg leading-snug">
						<dt>Farmer</dt>
						<dd className="text-right font-bold">{farmer.name}</dd>
						<dt>Number</dt>
						<dd className="text-right">{farmer.number}</dd>
						<dt>Day</dt>
						<dd className="text-right">
							{new Intl.DateTimeFormat('en-ZA', { dateStyle: 'medium', timeStyle: 'short' }).format(
								new Date(slip.at),
							)}
						</dd>
						<dt>Place</dt>
						<dd className="text-right">{point ?? 'At the farm'}</dd>
						<dt>Weighed by</dt>
						<dd className="text-right">{slip.by}</dd>
						{slip.graded && !slip.hold && (
							<>
								<dt>Graded by</dt>
								<dd className="text-right">{slip.graded}</dd>
							</>
						)}
					</dl>
					<div className="grid justify-items-center gap-2 border-t-2 border-dashed border-line px-5 py-5">
						<img src={code} alt={`Code to check slip ${slip.number}`} className="size-36" />
						<p className="text-lg font-bold tabular-nums">{slip.number}</p>
					</div>
				</section>
				<div className="grid gap-6 print:hidden">
					<div className="flex flex-wrap gap-3">
						{can.weigh && (
							<Link
								href="/hq/weighing/new"
								className="inline-flex min-h-15 items-center gap-2.5 rounded-xl bg-main px-6 text-xl font-semibold text-on-main"
							>
								<Scale size={26} aria-hidden="true" />
								Weigh the next
							</Link>
						)}
						<Button large tone="quiet" icon={Printer} onClick={() => window.print()}>
							Print
						</Button>
						<a
							href={`https://wa.me/?text=${encodeURIComponent(words)}`}
							target="_blank"
							rel="noreferrer"
							className="inline-flex min-h-15 items-center gap-2.5 rounded-xl border-2 border-soil bg-white px-6 text-xl font-semibold"
						>
							<Send size={26} aria-hidden="true" />
							WhatsApp
						</a>
						{can.ask && !changes.some((one) => one.open) && (
							<Button large tone="quiet" icon={Pencil} onClick={() => setAsking(true)}>
								Something is wrong
							</Button>
						)}
					</div>
					{slip.photo && (
						<img
							src={slip.photo}
							alt="What the checker saw"
							className="h-64 w-full max-w-md rounded-3xl bg-mist object-cover"
						/>
					)}
					{slip.lot && (
						<Link
							href={`/hq/weighing/loads/${slip.lot}`}
							className="inline-flex min-h-11 items-center gap-2 text-lg font-semibold underline underline-offset-4"
						>
							<Check size={22} aria-hidden="true" />
							Left with load {slip.lot}
						</Link>
					)}
					{changes.length > 0 && (
						<section>
							<h2 className="mb-3 text-2xl">Changes</h2>
							<ul className="grid gap-3">
								{changes.map((one) => (
									<ChangeCard key={one.id} one={one} unit={slip.unit} decide={one.decide} />
								))}
							</ul>
						</section>
					)}
				</div>
			</div>
			{asking && <AskForm slip={slip} onClose={() => setAsking(false)} />}
		</Office>
	);
}
