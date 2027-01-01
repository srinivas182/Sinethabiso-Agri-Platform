import { Link, router } from '@inertiajs/react';
import { ArrowRight, Check, X } from 'lucide-react';
import { useState } from 'react';
import { Office } from '@/layouts/Office';
import { type PotKey, pots as potTexts } from '@/lib/accounts';
import { rand, toCents } from '@/lib/money';
import { shortDay } from '@/lib/nursery';
import { AccountsTabs } from '@/ui/AccountsTabs';
import { Button } from '@/ui/Button';
import { selectLook } from '@/ui/Choose';
import { Field } from '@/ui/Field';
import { Panel } from '@/ui/Panel';
import { Pot } from '@/ui/Pot';
import { Status } from '@/ui/Status';

interface PotData {
	key: PotKey;
	name: string;
	/** What the book says is in the bank. */
	bank: number;
	owed: number;
	due: number;
	/** Fees that the bank took from farmers. */
	putback: number;
	account: {
		id: string;
		name: string;
		last: string;
		balance: number | null;
		on: string | null;
		open: number;
	} | null;
}
interface Move {
	id: string;
	from: PotKey;
	to: PotKey;
	cents: number;
	reason: string;
	state: 'asks' | 'agreed' | 'refused';
	by: string;
	agreed: string | null;
	done: boolean;
	mine: boolean;
}
const owes: Record<PotKey, string> = {
	farmers: 'Owed to farmers',
	income: '',
	costs: 'Still to be paid',
	duties: 'Owed to others',
};

/** Four pots that never mix. Each has its own bank account, its own colour, and its own rules. */
export default function Pots({
	pots,
	moves,
	can,
}: {
	pots: PotData[];
	moves: Move[];
	can: { manage: boolean; approve: boolean };
}) {
	const [form, setForm] = useState<{ from: string; to: string; cents: string; reason: string } | null>(null);
	const [ask, setAsk] = useState<{ one: Move; yes: boolean; text: string } | null>(null);
	const [errors, setErrors] = useState<Record<string, string>>({});
	const has = (one: PotData) => one.account?.balance ?? one.bank;
	const most = Math.max(1, ...pots.map(has));
	const open = pots.reduce((all, one) => all + (one.account?.open ?? 0), 0);
	const back = pots.find((one) => one.putback > 0);
	const options = {
		preserveScroll: true,
		onError: setErrors,
		onSuccess: () => {
			setForm(null);
			setAsk(null);
			setErrors({});
		},
	};
	return (
		<Office
			title="Accounts"
			lead={
				back
					? `The bank took ${rand(back.putback)} from farmer money. Put it back today.`
					: open > 0
						? `${open} ${open === 1 ? 'line of the bank needs' : 'lines of the bank need'} you.`
						: 'Every line of the bank is explained.'
			}
		>
			<AccountsTabs at="pots" />
			<ul className="mb-9 grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
				{pots.map((one) => {
					const text = potTexts[one.key];
					const differs =
						one.account?.balance != null && one.account.open === 0 && one.account.balance !== one.bank;
					return (
						<li
							key={one.key}
							aria-label={one.name}
							className={`flex flex-col rounded-[32px] p-5 ${text.soft}`}
						>
							<div className="mb-3 grid place-items-center">
								<Pot pot={one.key} full={has(one) / most} />
							</div>
							<h2 className="text-[23px]">{one.name}</h2>
							<p className="text-[30px] leading-tight font-bold whitespace-nowrap tabular-nums">
								{rand(has(one))}
							</p>
							<p className="mb-3 text-lg leading-snug">
								{one.account?.on
									? `in the bank on ${shortDay(one.account.on)}`
									: one.account
										? 'by our book. No statement yet'
										: 'by our book. No bank account yet'}
							</p>
							<dl className="mt-auto grid gap-1 text-lg">
								{one.owed > 0 && owes[one.key] && (
									<div className="flex justify-between gap-2">
										<dt>{owes[one.key]}</dt>
										<dd className="font-bold whitespace-nowrap tabular-nums">{rand(one.owed)}</dd>
									</div>
								)}
								{one.due > 0 && (
									<div className="flex justify-between gap-2">
										<dt>Still comes</dt>
										<dd className="font-bold whitespace-nowrap tabular-nums">{rand(one.due)}</dd>
									</div>
								)}
								{one.putback > 0 && (
									<div className="flex justify-between gap-2 font-bold text-tomato-dark">
										<dt>Put back</dt>
										<dd className="whitespace-nowrap tabular-nums">{rand(one.putback)}</dd>
									</div>
								)}
							</dl>
							<p className="mt-3 flex flex-wrap gap-2">
								{one.account && one.account.open > 0 && (
									<Link
										href={`/hq/accounts/bank?account=${one.account.id}`}
										className="inline-flex min-h-11 items-center"
									>
										<Status kind="wait">{`${one.account.open} ${one.account.open === 1 ? 'line needs' : 'lines need'} you`}</Status>
									</Link>
								)}
								{differs && <Status kind="bad">{`Book says ${rand(one.bank)}`}</Status>}
								{one.account?.balance != null && one.account.open === 0 && !differs && (
									<Status kind="good">Book and bank agree</Status>
								)}
							</p>
							<p className="mt-3 text-base leading-snug">{text.say}</p>
						</li>
					);
				})}
			</ul>
			<section>
				<div className="mb-4 flex flex-wrap items-center justify-between gap-3">
					<h2 className="text-2xl">From one pot to another</h2>
					{can.manage && (
						<Button
							icon={ArrowRight}
							large
							onClick={() => setForm({ from: 'income', to: 'farmers', cents: '', reason: '' })}
						>
							Move money
						</Button>
					)}
				</div>
				{moves.length === 0 && (
					<p className="rounded-3xl bg-mist p-6 text-lg">
						Nothing was moved yet. It always needs a reason and a second person.
					</p>
				)}
				<ul className="grid grid-cols-1 gap-3 lg:grid-cols-2">
					{moves.map((one) => (
						<li
							key={one.id}
							className={`rounded-3xl p-5 ${one.state === 'asks' ? 'bg-maize-soft' : 'border-2 border-line'}`}
						>
							<p className="flex flex-wrap items-center gap-2 text-lg font-semibold">
								{potTexts[one.from].name}
								<ArrowRight size={20} aria-label="to" />
								{potTexts[one.to].name}
								<strong className="ml-auto text-2xl whitespace-nowrap tabular-nums">{rand(one.cents)}</strong>
							</p>
							<p className="mb-2 text-lg leading-snug">{`${one.reason}. By ${one.by}`}</p>
							{one.state === 'asks' ? (
								can.approve && !one.mine ? (
									<div className="grid grid-cols-2 gap-2">
										<Button large icon={Check} onClick={() => setAsk({ one, yes: true, text: '' })}>
											Yes
										</Button>
										<Button large tone="quiet" icon={X} onClick={() => setAsk({ one, yes: false, text: '' })}>
											No
										</Button>
									</div>
								) : (
									<Status kind="wait">Waits for a second person</Status>
								)
							) : (
								<Status kind={one.state === 'refused' ? 'bad' : one.done ? 'good' : 'wait'}>
									{one.state === 'refused'
										? `No, says ${one.agreed}`
										: one.done
											? 'Seen in the bank'
											: 'Agreed. Send it at the bank'}
								</Status>
							)}
						</li>
					))}
				</ul>
			</section>
			{form && (
				<Panel title="Move money" onClose={() => setForm(null)}>
					<form
						className="grid gap-5"
						onSubmit={(event) => {
							event.preventDefault();
							router.post('/hq/accounts/moves', { ...form, cents: toCents(form.cents) }, options);
						}}
					>
						{(['from', 'to'] as const).map((side) => (
							<label key={side} className="grid gap-1.5 text-lg font-semibold">
								{side === 'from' ? 'From' : 'To'}
								<select
									value={form[side]}
									onChange={(event) => setForm({ ...form, [side]: event.target.value })}
									className={selectLook}
								>
									{pots
										.filter((one) => side === 'to' || one.key !== 'farmers')
										.map((one) => (
											<option key={one.key} value={one.key}>
												{one.name}
											</option>
										))}
								</select>
							</label>
						))}
						<Field
							label="How many rand?"
							inputMode="decimal"
							value={form.cents}
							onChange={(event) => setForm({ ...form, cents: event.target.value })}
							error={errors.cents}
						/>
						<Field
							label="Why?"
							value={form.reason}
							onChange={(event) => setForm({ ...form, reason: event.target.value })}
							error={errors.reason ?? errors.work}
						/>
						<Button type="submit" large icon={Check}>
							Ask the second person
						</Button>
						<p className="text-lg">Farmer money never goes into another pot.</p>
					</form>
				</Panel>
			)}
			{ask && (
				<Panel
					title={ask.yes ? `Move ${rand(ask.one.cents)}?` : 'Why not?'}
					onClose={() => {
						setAsk(null);
						setErrors({});
					}}
				>
					<form
						className="grid gap-5"
						onSubmit={(event) => {
							event.preventDefault();
							router.post(
								`/hq/accounts/moves/${ask.one.id}`,
								ask.yes ? { yes: true, code: ask.text } : { yes: false, why: ask.text },
								options,
							);
						}}
					>
						<Field
							label={ask.yes ? 'The 6 numbers from the app on your phone' : 'In a few words'}
							inputMode={ask.yes ? 'numeric' : undefined}
							autoComplete="off"
							value={ask.text}
							onChange={(event) => setAsk({ ...ask, text: event.target.value })}
							error={errors.code ?? errors.why ?? errors.work}
						/>
						<Button type="submit" large tone={ask.yes ? 'main' : 'danger'}>
							{ask.yes ? 'Yes, move it' : 'Say no'}
						</Button>
					</form>
				</Panel>
			)}
		</Office>
	);
}
