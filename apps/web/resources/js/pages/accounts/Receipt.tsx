import { usePage } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import { Office } from '@/layouts/Office';
import { rand } from '@/lib/money';
import { shortDay } from '@/lib/nursery';
import { Button } from '@/ui/Button';
import type { IncomeRow } from './Income';

/** A bill until the money is there, and a receipt after that. It is no tax invoice. */
export default function Receipt({ income }: { income: IncomeRow }) {
	const name = usePage<{ brand?: { name?: string } }>().props.brand?.name ?? 'Tshala';
	const paid = income.state === 'paid';
	return (
		<Office title={paid ? 'Receipt' : 'Bill'} lead={`For ${income.who}`}>
			<div className="mb-6 print:hidden">
				<Button large icon={Printer} onClick={() => window.print()}>
					Print
				</Button>
			</div>
			<article className="max-w-xl rounded-[28px] border-2 border-line p-6 text-lg print:border-0 print:p-0">
				<p className="text-2xl font-bold">{name}</p>
				<p className="mb-5">{`${paid ? 'Receipt' : 'Bill'} ${income.number}, ${shortDay(income.day, true)}`}</p>
				<h2 className="text-[26px]">{income.who}</h2>
				<p>{income.what}</p>
				<p className="my-4 text-[46px] leading-none font-bold tabular-nums">{rand(income.cents)}</p>
				<p className="font-semibold">
					{paid
						? `Paid. It was in the bank on ${shortDay(income.banked ?? income.day, true)}. Thank you.`
						: `Please write ${income.number} on the payment.`}
				</p>
				<p className="mt-4">This is not a tax invoice.</p>
			</article>
		</Office>
	);
}
