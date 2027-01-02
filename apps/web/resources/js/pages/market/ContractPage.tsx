import { Link, router } from '@inertiajs/react';
import { ArrowLeft, Ban, Check } from 'lucide-react';
import { useState } from 'react';
import { Office } from '@/layouts/Office';
import { contractStates, weekdays } from '@/lib/market';
import { rand, toCents } from '@/lib/money';
import { number, shortDay } from '@/lib/nursery';
import { exact } from '@/lib/weighing';
import { Button } from '@/ui/Button';
import { Field } from '@/ui/Field';
import { GradeMark } from '@/ui/GradeMark';
import { Problem } from '@/ui/MarketParts';
import { Panel } from '@/ui/Panel';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';
import type { ContractRow } from './ContractList';

/** One promise, and the one question that counts: does enough grow for it? */
export default function ContractPage({
	contract,
	weeks,
	known,
	farm,
	now,
	parts,
	can,
}: {
	contract: ContractRow & {
		note: string | null;
		by: string;
		setBy: string | null;
		agreedBy: string | null;
		buyerBy: string | null;
		why: string | null;
		said: string | null;
		times: number;
	};
	weeks: { week: string; comes: number; promised: number }[];
	known: string;
	farm: number | null;
	now: number | null;
	parts: { name: string; amount: number; brought: number }[];
	can: boolean;
}) {
	const [price, setPrice] = useState(
		contract.cents ? (contract.cents / 100).toFixed(2).replace('.', ',') : '',
	);
	const [open, setOpen] = useState(false);
	const [why, setWhy] = useState('');
	const [errors, setErrors] = useState<Record<string, string>>({});
	const [kind, word] = contractStates[contract.state].office;
	const top = Math.max(1, ...weeks.map((one) => Math.max(one.comes, one.promised + contract.amount)));
	const short = weeks.filter((one) => one.comes < one.promised + contract.amount).length;
	const cents = toCents(price);
	const live = contract.state !== 'refused' && contract.state !== 'ended';
	return (
		<Office
			title={`${contract.buyer}, ${exact(contract.amount, contract.unit)} ${contract.name.toLowerCase()} each week`}
			lead={
				!live
					? `This contract is over. ${contract.why ?? ''}`
					: weeks.length === 0
						? 'It starts later than we can see.'
						: short === 0
							? 'Enough grows in every week that we can see.'
							: `In ${short} of ${weeks.length} weeks too little grows for it.`
			}
		>
			<Link
				href="/hq/market/contracts"
				className="mb-5 inline-flex min-h-11 items-center gap-2 font-semibold underline underline-offset-4"
			>
				<ArrowLeft size={20} aria-hidden="true" />
				Contracts
			</Link>
			<Problem text={errors.work} />
			<div className="grid grid-cols-1 items-start gap-8 xl:grid-cols-[1fr_340px]">
				<div className="grid min-w-0 gap-9">
					{weeks.length > 0 && (
						<section aria-labelledby="grows">
							<h2 id="grows" className="mb-4 text-2xl">
								Does enough grow?
							</h2>
							<ol className="grid gap-2">
								{weeks.map((one) => {
									const need = one.promised + contract.amount;
									const ok = one.comes >= need;
									return (
										<li key={one.week} className="flex items-center gap-3 text-lg">
											<span className="w-16 flex-none">{shortDay(one.week)}</span>
											<span className="relative h-9 min-w-0 flex-1 rounded-lg bg-mist" aria-hidden="true">
												<span
													className={`absolute inset-y-0 left-0 rounded-lg ${ok ? 'bg-spinach' : 'bg-tomato'}`}
													style={{ width: `${(one.comes / top) * 100}%` }}
												/>
												<span
													className="absolute -inset-y-1 w-1.5 rounded-full bg-soil ring-2 ring-white"
													style={{ left: `calc(${(need / top) * 100}% - 3px)` }}
												/>
											</span>
											<span className="w-28 flex-none text-right leading-tight tabular-nums sm:w-44">
												<strong>{number(one.comes)}</strong>
												{` of ${number(need)}`}
											</span>
										</li>
									);
								})}
							</ol>
							<p className="mt-3 text-lg leading-snug">
								{`The bar is what grows, all grades together. The line is what we promised, this contract too. We can see until ${shortDay(known, true)}. Weeks with a red bar need more planting.`}
							</p>
						</section>
					)}
					{parts.length > 0 && (
						<section aria-labelledby="who">
							<h2 id="who" className="mb-4 text-2xl">
								Who brings how much
							</h2>
							<ul className="grid grid-cols-1 gap-3 sm:grid-cols-2">
								{parts.map((one) => (
									<li key={one.name} className="rounded-3xl bg-mist p-4 text-lg">
										<strong className="block text-xl">{one.name}</strong>
										{`${exact(one.amount, contract.unit)} each week. ${exact(one.brought, contract.unit)} until now.`}
									</li>
								))}
							</ul>
						</section>
					)}
				</div>
				<aside aria-label="The contract" className="grid gap-4 rounded-[30px] bg-mist p-5 text-lg">
					<div className="flex items-center gap-3">
						<Picture name={contract.picture} size={60} />
						<GradeMark grade={contract.grade} size={42} />
						<Status kind={kind}>{word}</Status>
					</div>
					<p className="leading-snug">
						{`Each ${weekdays[contract.weekday - 1]} from ${shortDay(contract.from)} to ${shortDay(contract.to, true)}, ${contract.times} times. To ${contract.place}.`}
					</p>
					{contract.note && <p>{`"${contract.note}"`}</p>}
					{contract.cents !== null && (
						<p>
							<strong className="block text-[34px] leading-none tabular-nums">{rand(contract.cents)}</strong>
							{`for one. Together ${rand(contract.cents * contract.whole)}`}
						</p>
					)}
					{contract.why && live && <p className="font-semibold">{`Not agreed: ${contract.why}`}</p>}
					{can && ['wanted', 'asks', 'offered'].includes(contract.state) && (
						<form
							className="grid gap-3 rounded-3xl bg-white p-4"
							onSubmit={(event) => {
								event.preventDefault();
								router.post(
									`/hq/market/contracts/${contract.id}/price`,
									{ cents },
									{ preserveScroll: true, onError: setErrors, onSuccess: () => setErrors({}) },
								);
							}}
						>
							<Field
								label={`Rand for one ${contract.unit === 'eggs' ? 'egg' : 'kg'}`}
								inputMode="decimal"
								placeholder="0,00"
								value={price}
								onChange={(event) => setPrice(event.target.value)}
								error={errors.cents}
								help={[
									now !== null && `The shop takes ${rand(now)}.`,
									farm !== null &&
										(cents !== null && cents > 0 && cents <= farm
											? `Careful: the farmer gets ${rand(farm)}. Nothing is left.`
											: `The farmer gets ${rand(farm)}.`),
								]
									.filter(Boolean)
									.join(' ')}
							/>
							<Button type="submit" large icon={Check}>
								{contract.cents === null ? 'Offer this price' : 'Change the price'}
							</Button>
						</form>
					)}
					<dl className="grid gap-1 leading-snug">
						{(
							[
								['Asked by', contract.by],
								['Price by', contract.setBy],
								['Agreed by', contract.agreedBy],
								['Yes of the buyer', contract.buyerBy],
							] as const
						)
							.filter(([, who]) => who)
							.map(([name, who]) => (
								<div key={name} className="flex justify-between gap-3">
									<dt>{name}</dt>
									<dd className="font-semibold">{who}</dd>
								</div>
							))}
					</dl>
					{can && live && (
						<Button
							tone="quiet"
							icon={Ban}
							onClick={() => {
								setErrors({});
								setOpen(true);
							}}
						>
							{contract.state === 'agreed' ? 'End the contract' : 'We cannot do this'}
						</Button>
					)}
				</aside>
			</div>
			{open && (
				<Panel title="End this contract?" onClose={() => setOpen(false)}>
					<form
						className="grid gap-5"
						onSubmit={(event) => {
							event.preventDefault();
							router.post(
								`/hq/market/contracts/${contract.id}/end`,
								{ why },
								{ onError: setErrors, onSuccess: () => setOpen(false) },
							);
						}}
					>
						<p className="text-lg">What is booked already still comes. Call the buyer first.</p>
						<Field
							label="Why? The buyer reads this."
							value={why}
							onChange={(event) => setWhy(event.target.value)}
							error={errors.why ?? errors.work}
						/>
						<Button type="submit" large tone="danger">
							End it
						</Button>
					</form>
				</Panel>
			)}
		</Office>
	);
}
