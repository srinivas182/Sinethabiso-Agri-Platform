import { Link, router } from '@inertiajs/react';
import { ChevronRight, Plus } from 'lucide-react';
import { useState } from 'react';
import { Office } from '@/layouts/Office';
import { type Run, rand, runStates } from '@/lib/money';
import { number, shortDay } from '@/lib/nursery';
import { Button } from '@/ui/Button';
import { Field } from '@/ui/Field';
import { MoneyTabs } from '@/ui/MoneyTabs';
import { Panel } from '@/ui/Panel';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';

export interface Sum {
	owed: number;
	farmers: number;
	no_way: number;
	no_price: number;
	on_way: number;
	month: number;
	year: number;
	failed: number;
	oldest: string | null;
}

/** The money of the farmers as one picture: what waits, what is on its way, what is paid. */
export function Flow({ sum }: { sum: Sum }) {
	const parts = [
		['scale', 'Earned, not paid yet', sum.owed, 'bg-maize'],
		['pair', 'On its way', sum.on_way, 'bg-water text-white'],
		['money', 'Paid in the last 30 days', sum.month, 'bg-spinach text-white'],
	] as const;
	return (
		<ol className="mb-8 grid grid-cols-1 gap-3 md:grid-cols-3">
			{parts.map(([picture, name, cents, look]) => (
				<li key={name} className={`flex items-center gap-4 rounded-[28px] p-5 ${look}`}>
					<span className="grid size-18 flex-none place-items-center rounded-full bg-white">
						<Picture name={picture} size={50} />
					</span>
					<span className="min-w-0 leading-tight">
						<span className="block text-lg">{name}</span>
						<strong className="text-[28px] whitespace-nowrap tabular-nums">{rand(cents)}</strong>
					</span>
				</li>
			))}
		</ol>
	);
}

export default function Index({
	sum,
	runs,
	areas,
	asks,
	questions,
	service,
	example,
	today,
	can,
}: {
	sum: Sum;
	runs: Run[];
	areas: { id: string; name: string; level: string }[];
	asks: number;
	questions: number;
	/** A licensed service is connected that can pay. */
	service: boolean;
	example: boolean;
	today: string;
	can: { prepare: boolean };
}) {
	const [form, setForm] = useState<{ name: string; area: string; until: string; how: string } | null>(null);
	const [errors, setErrors] = useState<Record<string, string>>({});
	const waits = runs.find((one) => one.state === 'asks');
	return (
		<Office
			title="Payments"
			lead={
				waits
					? `"${waits.name}" waits for a second person.`
					: sum.owed > 0
						? `${number(sum.farmers)} ${sum.farmers === 1 ? 'farmer waits' : 'farmers wait'} for ${rand(sum.owed)}.`
						: 'Every farmer is paid.'
			}
		>
			<MoneyTabs at="lists" />
			<Flow sum={sum} />
			{example && (
				<p className="mb-6 rounded-2xl bg-maize-soft p-4 text-lg font-semibold">
					This is an example. No money moves.
				</p>
			)}
			{(asks > 0 || questions > 0 || sum.no_way > 0 || sum.no_price > 0) && (
				<ul className="mb-8 grid grid-cols-1 gap-3 md:grid-cols-2">
					{(
						[
							[
								asks,
								'/hq/money/prices',
								asks === 1 ? 'new price waits for a yes' : 'new prices wait for a yes',
							],
							[
								questions,
								'/hq/money/questions',
								questions === 1 ? 'farmer asks about a payment' : 'farmers ask about a payment',
							],
							[
								sum.no_way,
								'/hq/money/ways',
								sum.no_way === 1 ? 'farmer has no bank details' : 'farmers have no bank details',
							],
							[
								sum.no_price,
								'/hq/money/prices',
								sum.no_price === 1 ? 'slip has no price' : 'slips have no price',
							],
						] as const
					)
						.filter(([n]) => n > 0)
						.map(([n, href, text]) => (
							<li key={text}>
								<Link
									href={href}
									className="flex min-h-16 items-center gap-4 rounded-3xl border-2 border-line p-4 text-lg hover:border-soil"
								>
									<strong className="text-[28px] leading-none">{number(n)}</strong>
									<span className="flex-1 leading-snug">{text}</span>
									<ChevronRight size={24} aria-hidden="true" />
								</Link>
							</li>
						))}
				</ul>
			)}
			{can.prepare && (
				<div className="mb-8">
					<Button
						large
						icon={Plus}
						onClick={() =>
							setForm({
								name: `Payment of ${shortDay(today)}`,
								area: areas[0]?.id ?? '',
								until: today,
								how: service ? 'service' : 'file',
							})
						}
					>
						Prepare a payment
					</Button>
				</div>
			)}
			<h2 className="mb-3 text-2xl">Lists</h2>
			{runs.length === 0 && <p className="rounded-3xl bg-mist p-6 text-lg">Nobody was paid yet.</p>}
			<ul className="grid gap-3">
				{runs.map((one) => (
					<li key={one.id}>
						<Link
							href={`/hq/money/runs/${one.id}`}
							className="flex flex-wrap items-center gap-x-5 gap-y-2 rounded-3xl border-2 border-line p-5 hover:border-soil"
						>
							<span className="min-w-0 flex-1 basis-56 text-lg leading-snug">
								<strong className="block text-xl">{one.name}</strong>
								{`${one.area}, ${number(one.farmers)} ${one.farmers === 1 ? 'farmer' : 'farmers'}, by ${one.by}`}
							</span>
							<strong className="text-2xl whitespace-nowrap tabular-nums">{rand(one.net)}</strong>
							<Status kind={runStates[one.state][0]}>{runStates[one.state][1]}</Status>
						</Link>
					</li>
				))}
			</ul>
			{form && (
				<Panel title="Who is paid?" onClose={() => setForm(null)}>
					<form
						className="grid gap-5"
						onSubmit={(event) => {
							event.preventDefault();
							router.post('/hq/money/runs', form, { onError: setErrors });
						}}
					>
						{errors.work && (
							<p role="alert" className="rounded-2xl bg-tomato-soft p-4 text-lg font-semibold">
								{errors.work}
							</p>
						)}
						<Field
							label="Name of the list"
							value={form.name}
							onChange={(event) => setForm({ ...form, name: event.target.value })}
							error={errors.name}
						/>
						<label className="grid gap-1.5 text-lg font-semibold">
							Farmers of
							<select
								value={form.area}
								onChange={(event) => setForm({ ...form, area: event.target.value })}
								className="min-h-14 w-full rounded-xl border-2 border-soil-soft bg-white px-3 font-normal"
							>
								{areas.map((one) => (
									<option key={one.id} value={one.id}>
										{one.name}
									</option>
								))}
							</select>
						</label>
						<Field
							label="Food weighed until"
							type="date"
							max={today}
							value={form.until}
							onChange={(event) => setForm({ ...form, until: event.target.value })}
							error={errors.until}
						/>
						<fieldset className="grid gap-2">
							<legend className="mb-1.5 text-lg font-semibold">How?</legend>
							{(
								[
									['service', example ? 'The example service' : 'The service that pays'],
									['file', 'A file for the bank'],
								] as const
							)
								.filter(([key]) => key === 'file' || service)
								.map(([key, text]) => (
									<label
										key={key}
										className={`flex min-h-14 items-center gap-3 rounded-2xl border-3 px-4 text-lg font-semibold ${form.how === key ? 'border-spinach bg-spinach-soft' : 'border-line'}`}
									>
										<input
											type="radio"
											name="how"
											checked={form.how === key}
											onChange={() => setForm({ ...form, how: key })}
											className="size-5"
										/>
										{text}
									</label>
								))}
						</fieldset>
						<Button type="submit" large>
							Add it up
						</Button>
						<p className="text-lg">Nobody is paid yet. First a second person looks at the list.</p>
					</form>
				</Panel>
			)}
		</Office>
	);
}
