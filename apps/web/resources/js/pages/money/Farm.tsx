import { Link, router } from '@inertiajs/react';
import { ArrowLeft, Check, Pencil, Plus } from 'lucide-react';
import { useState } from 'react';
import { Office } from '@/layouts/Office';
import { type FarmerMoney, fails, kinds, rand, states } from '@/lib/money';
import { shortDay } from '@/lib/nursery';
import { Button } from '@/ui/Button';
import { Field } from '@/ui/Field';
import { Line, WayForm, wayText } from '@/ui/MoneyParts';
import { Panel } from '@/ui/Panel';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';

const none: FarmerMoney = { owed: 0, year: 0, payments: [], way: null, next: null, backs: [] };

/** The money of one farmer, for the officer and the finance manager. */
export default function Farm({
	farmer,
	money,
	can,
}: {
	farmer: { id: string; name: string; number: string };
	money: FarmerMoney | null;
	can: { write: boolean; back: boolean };
}) {
	const { owed, year, payments, way, next, backs } = money ?? none;
	const [open, setOpen] = useState<'way' | 'back' | null>(null);
	const [back, setBack] = useState({ what: '', rand: '', part: 20 });
	const [errors, setErrors] = useState<Record<string, string>>({});
	const options = {
		preserveScroll: true,
		onError: setErrors,
		onSuccess: () => {
			setOpen(null);
			setErrors({});
		},
	};
	const at = `/hq/farmers/${farmer.id}/money`;
	return (
		<Office
			title={`Money of ${farmer.name}`}
			lead={
				!way && !next
					? 'Nobody knows where to send the money. Ask today.'
					: owed > 0
						? `${rand(owed)} waits for the next payment.`
						: 'Everything is paid.'
			}
		>
			<Link
				href={`/hq/farmers/${farmer.id}`}
				className="mb-6 inline-flex min-h-12 items-center gap-2 text-lg font-semibold underline underline-offset-4"
			>
				<ArrowLeft size={22} aria-hidden="true" />
				{farmer.name}
			</Link>
			<div className="mb-8 grid grid-cols-1 gap-4 md:grid-cols-2">
				<section className="grid content-start gap-3 rounded-[28px] bg-mist p-5">
					<h2 className="text-2xl">Where it goes</h2>
					{way && (
						<p className="flex items-center gap-4 text-xl font-semibold">
							<Picture name={kinds[way.kind].picture} size={56} />
							{wayText(way)}
						</p>
					)}
					{next && (
						<div className="grid justify-items-start gap-2 rounded-2xl bg-white p-4 text-lg">
							<strong>{wayText(next)}</strong>
							<Status kind="wait">
								{next.state === 'asks' ? 'A second person looks at it' : `From ${shortDay(next.from ?? '')}`}
							</Status>
						</div>
					)}
					{can.write && (
						<Button
							large
							tone={way ? 'quiet' : 'main'}
							icon={way ? Pencil : Plus}
							onClick={() => setOpen('way')}
						>
							{way || next ? 'Change it' : 'Write down where'}
						</Button>
					)}
				</section>
				<section className="grid content-start gap-3 rounded-[28px] bg-spinach-soft p-5">
					<h2 className="text-2xl">Paid in 12 months</h2>
					<p className="text-[38px] leading-none font-bold tabular-nums">{rand(year)}</p>
					{backs.map((one) => (
						<div key={one.id} className="grid justify-items-start gap-2 rounded-2xl bg-white p-4 text-lg">
							<strong>{`Pays back: ${one.what}`}</strong>
							{`${rand(one.left)} of ${rand(one.cents)} left, ${one.part} of each 100 rand`}
							{one.state === 'asks' && <Status kind="wait">The farmer did not say yes yet</Status>}
							{can.back && (
								<Button
									tone="quiet"
									aria-label={`Take nothing more off for ${one.what.toLowerCase()}`}
									onClick={() => router.post(`/hq/money/back/${one.id}/stop`, {}, options)}
								>
									Take nothing more off
								</Button>
							)}
						</div>
					))}
					{can.back && (
						<Button large tone="quiet" icon={Plus} onClick={() => setOpen('back')}>
							Something to pay back
						</Button>
					)}
				</section>
			</div>
			<h2 className="mb-3 text-2xl">Payments</h2>
			{payments.length === 0 && <p className="rounded-3xl bg-mist p-6 text-lg">Nothing was paid yet.</p>}
			<ul className="grid grid-cols-1 gap-4 lg:grid-cols-2">
				{payments.map((one) => (
					<li key={one.number} className="rounded-[28px] border-2 border-line p-5">
						<div className="flex flex-wrap items-center justify-between gap-2">
							<strong className="text-[26px] tabular-nums">{rand(one.net)}</strong>
							<Status kind={states[one.state][0]}>{states[one.state][1]}</Status>
						</div>
						<p className="text-lg">{shortDay(one.day)}</p>
						{one.why && (
							<p className="mt-2 rounded-2xl bg-tomato-soft p-3 text-lg">
								<strong>{`${fails[one.why]?.name}. `}</strong>
								{fails[one.why]?.todo}
							</p>
						)}
						{one.asked && (
							<p className="mt-2 rounded-2xl bg-maize-soft p-3 text-lg">
								{one.asked.answer ? `${one.asked.by}: ${one.asked.answer}` : 'The farmer asked about this.'}
							</p>
						)}
						<ul>
							{one.lines.map((line) => (
								<Line key={line.slip} one={line} />
							))}
							{one.backs.map((it) => (
								<li key={it.id} className="flex justify-between gap-3 py-3 text-lg">
									<span>{`Pays back: ${it.what}`}</span>
									<strong className="whitespace-nowrap">{rand(-it.cents)}</strong>
								</li>
							))}
						</ul>
					</li>
				))}
			</ul>
			{open === 'way' && (
				<Panel title="Where does the money go?" onClose={() => setOpen(null)}>
					<WayForm
						name={farmer.name}
						errors={errors}
						onSave={(data) => router.post(`${at}/way`, data, options)}
					/>
				</Panel>
			)}
			{open === 'back' && (
				<Panel title="Something to pay back" onClose={() => setOpen(null)}>
					<form
						className="grid gap-5"
						onSubmit={(event) => {
							event.preventDefault();
							router.post(`${at}/back`, { ...back, rand: back.rand.replace(',', '.') }, options);
						}}
					>
						<Field
							label="What is it for?"
							value={back.what}
							onChange={(event) => setBack({ ...back, what: event.target.value })}
							error={errors.what}
						/>
						<Field
							label="How many rand?"
							inputMode="decimal"
							value={back.rand}
							onChange={(event) => setBack({ ...back, rand: event.target.value })}
							error={errors.rand}
						/>
						<fieldset className="grid grid-cols-4 gap-2">
							<legend className="mb-2 text-lg font-semibold">How much of each 100 rand?</legend>
							{[10, 20, 30, 50].map((one) => (
								<button
									key={one}
									type="button"
									aria-pressed={back.part === one}
									onClick={() => setBack({ ...back, part: one })}
									className={`min-h-16 rounded-2xl border-3 text-xl font-bold ${back.part === one ? 'border-spinach bg-spinach-soft' : 'border-line'}`}
								>
									{`R ${one}`}
								</button>
							))}
						</fieldset>
						{(errors.part ?? errors.work) && (
							<p role="alert" className="text-lg font-semibold text-tomato-dark">
								{errors.part ?? errors.work}
							</p>
						)}
						<p className="text-lg">Nothing is taken off before the farmer says yes.</p>
						<Button type="submit" large icon={Check}>
							Ask the farmer
						</Button>
					</form>
				</Panel>
			)}
		</Office>
	);
}
