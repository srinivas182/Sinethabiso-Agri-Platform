import { router } from '@inertiajs/react';
import { Download, Lock } from 'lucide-react';
import { useState } from 'react';
import { Office } from '@/layouts/Office';
import { AccountsTabs } from '@/ui/AccountsTabs';
import { Button } from '@/ui/Button';
import { Status } from '@/ui/Status';

interface Month {
	month: string;
	state: 'now' | 'open' | 'asks' | 'closed';
	asked: string | null;
	mine: boolean;
	closed: string | null;
	open: { bank: number; costs: number; before: string | null } | null;
}
const name = (day: string) =>
	new Date(`${day}T12:00:00Z`).toLocaleDateString('en-ZA', {
		month: 'long',
		year: 'numeric',
		timeZone: 'UTC',
	});

/** A month that is closed never changes again. What comes late stands in the month of today. */
export default function Months({
	months,
	can,
}: {
	months: Month[];
	can: { manage: boolean; approve: boolean };
}) {
	const [errors, setErrors] = useState<Record<string, string>>({});
	const options = { preserveScroll: true, onError: setErrors, onSuccess: () => setErrors({}) };
	const first = months.filter((one) => one.state === 'open').at(-1);
	const asks = months.find((one) => one.state === 'asks');
	return (
		<Office
			title="Months"
			lead={
				asks
					? `${name(asks.month)} waits for a second person.`
					: first
						? `${name(first.month)} can be closed next.`
						: 'Every month that is over is closed.'
			}
		>
			<AccountsTabs at="months" />
			{errors.work && (
				<p role="alert" className="mb-5 rounded-2xl bg-tomato-soft p-4 text-lg font-semibold">
					{errors.work}
				</p>
			)}
			<ul className="grid grid-cols-1 gap-3">
				{months.map((one) => {
					const todo = one.open
						? [
								one.open.bank > 0 && `${one.open.bank} lines of the bank are open`,
								one.open.costs > 0 && `${one.open.costs} costs wait for a yes`,
							].filter(Boolean)
						: [];
					return (
						<li
							key={one.month}
							aria-label={name(one.month)}
							className={`flex flex-wrap items-center gap-x-5 gap-y-3 rounded-3xl p-5 ${one.state === 'closed' ? 'bg-spinach-soft' : one.state === 'asks' ? 'bg-maize' : 'border-2 border-line'}`}
						>
							<div className="min-w-0 flex-1 basis-60 text-lg leading-snug">
								<h2 className="text-xl">{name(one.month)}</h2>
								{one.state === 'closed' && `Closed by ${one.closed}, asked by ${one.asked}`}
								{one.state === 'asks' && `${one.asked} says that it is finished`}
								{one.state === 'now' && 'This month still runs'}
								{one.state === 'open' &&
									(todo.length > 0
										? `${todo.join(', ')}`
										: one === first
											? 'Everything is done'
											: 'First close the month before it')}
							</div>
							{one.state === 'closed' && <Status kind="good">Closed</Status>}
							<a
								href={`/hq/accounts/export?month=${one.month}`}
								download
								className="inline-flex min-h-12 items-center gap-2 rounded-xl border-2 border-soil bg-white px-4 text-lg font-semibold"
							>
								<Download size={20} aria-hidden="true" />
								File for the accountant
								<span className="sr-only">{`, ${name(one.month)}`}</span>
							</a>
							{can.manage && one === first && todo.length === 0 && (
								<Button
									large
									icon={Lock}
									onClick={() => router.post('/hq/accounts/months', { month: one.month }, options)}
								>
									This month is finished
								</Button>
							)}
							{can.approve && one.state === 'asks' && !one.mine && (
								<div className="flex flex-wrap gap-2">
									<Button
										large
										tone="strong"
										icon={Lock}
										onClick={() =>
											router.post('/hq/accounts/months/decide', { month: one.month, yes: true }, options)
										}
									>
										Close it
									</Button>
									<Button
										large
										tone="quiet"
										onClick={() =>
											router.post(
												'/hq/accounts/months/decide',
												{ month: one.month, yes: false, why: 'Not finished yet' },
												options,
											)
										}
									>
										Not yet
									</Button>
								</div>
							)}
						</li>
					);
				})}
			</ul>
		</Office>
	);
}
