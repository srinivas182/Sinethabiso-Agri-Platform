import { Link, router } from '@inertiajs/react';
import { Check, Plus } from 'lucide-react';
import { useState } from 'react';
import { Office } from '@/layouts/Office';
import { incomeKinds } from '@/lib/accounts';
import { rand, toCents } from '@/lib/money';
import { shortDay } from '@/lib/nursery';
import { AccountsTabs } from '@/ui/AccountsTabs';
import { Button } from '@/ui/Button';
import { ChoosePicture, selectLook } from '@/ui/Choose';
import { Field } from '@/ui/Field';
import { Pages } from '@/ui/Pages';
import { Panel } from '@/ui/Panel';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';

export interface IncomeRow {
	id: string;
	number: string;
	kind: string;
	who: string;
	what: string;
	cents: number;
	day: string;
	area: string;
	state: 'open' | 'paid';
	banked: string | null;
	by: string;
}

export default function Income({
	incomes,
	next,
	before,
	due,
	year,
	areas,
	today,
	can,
}: {
	incomes: IncomeRow[];
	next: string | null;
	before: string | null;
	due: number;
	year: number;
	areas: { id: string; name: string }[];
	today: string;
	can: { manage: boolean };
}) {
	const [form, setForm] = useState<Record<'kind' | 'who' | 'what' | 'cents' | 'day' | 'area', string> | null>(
		null,
	);
	const [back, setBack] = useState<{ one: IncomeRow; why: string } | null>(null);
	const [errors, setErrors] = useState<Record<string, string>>({});
	const options = {
		preserveScroll: true,
		onError: setErrors,
		onSuccess: () => {
			setForm(null);
			setBack(null);
			setErrors({});
		},
	};
	return (
		<Office
			title="Income"
			lead={
				due > 0
					? `${rand(due)} still comes. ${rand(year)} came in one year.`
					: `${rand(year)} came in one year.`
			}
		>
			<AccountsTabs at="income" />
			{can.manage && (
				<div className="mb-7">
					<Button
						large
						icon={Plus}
						onClick={() =>
							setForm({ kind: 'sale', who: '', what: '', cents: '', day: today, area: areas[0]?.id ?? '' })
						}
					>
						Write down income
					</Button>
				</div>
			)}
			{incomes.length === 0 && <p className="rounded-3xl bg-mist p-6 text-lg">Nothing came in yet.</p>}
			<ul className="grid grid-cols-1 gap-3">
				{incomes.map((one) => (
					<li
						key={one.id}
						className="flex flex-wrap items-center gap-x-4 gap-y-2 rounded-3xl border-2 border-line p-4"
					>
						<Picture name={incomeKinds[one.kind]?.picture ?? 'receipt'} size={50} />
						<span className="min-w-0 flex-1 basis-48 text-lg leading-snug">
							<strong className="block text-xl">{one.who}</strong>
							{`${one.what}, ${shortDay(one.day)}, ${one.number}`}
						</span>
						<strong className="text-2xl whitespace-nowrap tabular-nums">{rand(one.cents)}</strong>
						<Status kind={one.state === 'paid' ? 'good' : 'wait'}>
							{one.state === 'paid' ? 'Seen in the bank' : 'Not paid yet'}
						</Status>
						<Link
							href={`/hq/accounts/income/${one.id}`}
							className="grid min-h-11 min-w-11 place-items-center font-semibold underline underline-offset-4"
						>
							{one.state === 'paid' ? 'Receipt' : 'Bill'}
							<span className="sr-only">{` for ${one.who}`}</span>
						</Link>
						{can.manage && one.state === 'open' && (
							<button
								type="button"
								aria-label={`Take back what ${one.who} owes`}
								onClick={() => setBack({ one, why: '' })}
								className="min-h-11 font-semibold underline underline-offset-4"
							>
								Take back
							</button>
						)}
					</li>
				))}
			</ul>
			<Pages before={before} next={next} />
			{form && (
				<Panel title="Who pays us?" onClose={() => setForm(null)}>
					<form
						className="grid gap-5"
						onSubmit={(event) => {
							event.preventDefault();
							router.post('/hq/accounts/income', { ...form, cents: toCents(form.cents) }, options);
						}}
					>
						<ChoosePicture
							label="What is it?"
							all={incomeKinds}
							value={form.kind}
							onChange={(kind) => setForm({ ...form, kind })}
							error={errors.kind}
						/>
						{(
							[
								['who', 'Who?'],
								['what', 'For what?'],
								['cents', 'How many rand?'],
							] as const
						).map(([key, label]) => (
							<Field
								key={key}
								label={label}
								inputMode={key === 'cents' ? 'decimal' : undefined}
								value={form[key]}
								onChange={(event) => setForm({ ...form, [key]: event.target.value })}
								error={errors[key]}
							/>
						))}
						<Field
							label="Which day?"
							type="date"
							max={today}
							value={form.day}
							onChange={(event) => setForm({ ...form, day: event.target.value })}
							error={errors.day}
						/>
						<label className="grid gap-1.5 text-lg font-semibold">
							For which area?
							<select
								value={form.area}
								onChange={(event) => setForm({ ...form, area: event.target.value })}
								className={selectLook}
							>
								{areas.map((one) => (
									<option key={one.id} value={one.id}>
										{one.name}
									</option>
								))}
							</select>
						</label>
						{errors.work && (
							<p role="alert" className="text-lg font-semibold text-tomato-dark">
								{errors.work}
							</p>
						)}
						<Button type="submit" large icon={Check}>
							Save
						</Button>
						<p className="text-lg">
							Ask the buyer to write our number on the payment. Then it fits by itself.
						</p>
					</form>
				</Panel>
			)}
			{back && (
				<Panel title="Take it back" onClose={() => setBack(null)}>
					<form
						className="grid gap-5"
						onSubmit={(event) => {
							event.preventDefault();
							router.post(`/hq/accounts/income/${back.one.id}/back`, { why: back.why }, options);
						}}
					>
						<Field
							label="Why?"
							value={back.why}
							onChange={(event) => setBack({ ...back, why: event.target.value })}
							error={errors.why ?? errors.work}
						/>
						<Button type="submit" large tone="danger">
							Take it back
						</Button>
					</form>
				</Panel>
			)}
		</Office>
	);
}
