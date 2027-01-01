import { Printer } from 'lucide-react';
import { Office } from '@/layouts/Office';
import { kinds, type Payment, rand, states } from '@/lib/money';
import { shortDay } from '@/lib/nursery';
import { Button } from '@/ui/Button';
import { Line } from '@/ui/MoneyParts';
import { Status } from '@/ui/Status';

/** The paper for the farmer. Every rand has a slip. */
export default function Slip({
	payment,
	farmer,
	example,
	agreed,
}: {
	payment: Payment;
	farmer: { name: string; number: string; ward: string };
	example: boolean;
	agreed: string | null;
}) {
	return (
		<Office title="Payment slip" lead={`For ${farmer.name}`}>
			<div className="mb-6 print:hidden">
				<Button large icon={Printer} onClick={() => window.print()}>
					Print
				</Button>
			</div>
			<article className="max-w-xl rounded-[28px] border-2 border-line p-6 print:border-0 print:p-0">
				{example && <p className="mb-3 text-lg font-bold">EXAMPLE. No money moved.</p>}
				<p className="text-lg">{`${farmer.number}, ${farmer.ward}`}</p>
				<h2 className="text-[28px]">{farmer.name}</h2>
				<div className="my-4 flex flex-wrap items-center gap-4">
					<strong className="text-[46px] leading-none tabular-nums">{rand(payment.net)}</strong>
					<Status kind={states[payment.state][0]}>{states[payment.state][1]}</Status>
				</div>
				<p className="text-lg">
					{`${shortDay(payment.day, true)}, ${kinds[payment.kind].name.toLowerCase()} that ends with ${payment.last}`}
				</p>
				<ul className="mt-3">
					{payment.lines.map((one) => (
						<Line key={one.slip} one={one} />
					))}
				</ul>
				<dl className="mt-3 grid gap-2 text-xl">
					<div className="flex justify-between">
						<dt>Food</dt>
						<dd className="tabular-nums">{rand(payment.gross)}</dd>
					</div>
					{payment.backs.map((one) => (
						<div key={one.id} className="flex justify-between">
							<dt>{`Pays back: ${one.what}`}</dt>
							<dd className="tabular-nums">{rand(-one.cents)}</dd>
						</div>
					))}
					<div className="flex justify-between border-t-3 border-soil pt-2 font-bold">
						<dt>Gets</dt>
						<dd className="tabular-nums">{rand(payment.net)}</dd>
					</div>
				</dl>
				<p className="mt-5 text-lg">
					{`${payment.number}${agreed ? `. Agreed by ${agreed}` : ''}. Not right? Tell your field officer. We never ask for your PIN.`}
				</p>
			</article>
		</Office>
	);
}
