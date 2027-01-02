import { router } from '@inertiajs/react';
import { Check, FileText, Plus, X } from 'lucide-react';
import { useState } from 'react';
import { Shop } from '@/layouts/Shop';
import { type ContractState, contractStates, food, type SellGrade, weekdays } from '@/lib/market';
import { rand } from '@/lib/money';
import { shortDay } from '@/lib/nursery';
import { exact } from '@/lib/weighing';
import { Button } from '@/ui/Button';
import { GradeMark } from '@/ui/GradeMark';
import { ContractForm, Problem, type WantProduct, WeekTabs } from '@/ui/MarketParts';
import { Panel } from '@/ui/Panel';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';

interface Row {
	id: string;
	number: string;
	name: string;
	picture: WantProduct['picture'];
	unit: 'kg' | 'eggs';
	grade: SellGrade;
	amount: number;
	weekday: number;
	from: string;
	to: string;
	cents: number | null;
	state: ContractState;
	why: string | null;
	said: string | null;
	place: string | null;
	whole: number;
	brought: number;
}

/** Food for months, at a price that does not move. */
export default function Contracts({
	contracts,
	products,
	places,
	open: may,
	first,
}: {
	contracts: Row[];
	products: WantProduct[];
	places: { id: string; name: string }[];
	open: boolean;
	first: string;
}) {
	const [open, setOpen] = useState(false);
	const [errors, setErrors] = useState<Record<string, string>>({});
	const asks = contracts.filter((one) => one.state === 'offered').length;
	return (
		<Shop
			title="Contracts"
			lead={
				asks > 0
					? `${asks === 1 ? 'A price waits' : `${asks} prices wait`} for your answer.`
					: 'The same food each week for months. The price never moves, and farmers can plan.'
			}
		>
			<WeekTabs at="contracts" />
			<Problem text={errors.work} />
			{may && (
				<Button large icon={Plus} className="mb-7 w-full sm:w-auto" onClick={() => setOpen(true)}>
					New contract
				</Button>
			)}
			{contracts.length === 0 && (
				<div className="grid place-items-center gap-3 rounded-[30px] bg-mist p-10 text-center">
					<FileText size={76} strokeWidth={1.6} aria-hidden="true" />
					<p className="max-w-md text-xl font-semibold">
						For a school kitchen or a supermarket: say what you need, and we write a price.
					</p>
				</div>
			)}
			<ul aria-label="Contracts" className="grid grid-cols-1 gap-5 lg:grid-cols-2">
				{contracts.map((one) => {
					const [kind, word] = contractStates[one.state].buyer;
					const name = food(one.name);
					return (
						<li
							key={one.id}
							aria-label={`${name}, ${one.number}`}
							className={`grid content-start gap-4 rounded-[30px] p-5 ${one.state === 'offered' ? 'bg-maize' : one.state === 'agreed' ? 'bg-spinach-soft' : 'bg-mist'}`}
						>
							<div className="flex flex-wrap items-center gap-4">
								<Picture name={one.picture} size={64} />
								<div className="min-w-0 flex-1 basis-40 text-lg leading-snug">
									<h2 className="text-2xl">{`${exact(one.amount, one.unit)} ${one.unit === 'eggs' ? '' : name.toLowerCase()}`}</h2>
									{`each ${weekdays[one.weekday - 1]}, ${shortDay(one.from)} to ${shortDay(one.to, true)}`}
									{one.place && <span className="block">{one.place}</span>}
								</div>
								<GradeMark grade={one.grade} size={42} />
							</div>
							{one.cents !== null && (
								<p className="text-lg">
									<strong className="text-[28px] tabular-nums">{rand(one.cents)}</strong>
									{` for one ${one.unit === 'eggs' ? 'egg' : 'kg'}, about ${rand(one.cents * one.amount)} each week`}
								</p>
							)}
							{(one.state === 'agreed' || one.state === 'ended') && (
								<div>
									<div className="h-5 overflow-hidden rounded-full bg-white">
										<div
											className="h-full rounded-full bg-spinach"
											style={{ width: `${Math.min(100, (one.brought / Math.max(1, one.whole)) * 100)}%` }}
										/>
									</div>
									<p className="mt-1.5 text-lg">{`${exact(one.brought, one.unit)} of ${exact(one.whole, one.unit)} came`}</p>
								</div>
							)}
							{one.said && <p className="text-lg font-semibold">{one.said}</p>}
							{one.why && <p className="text-lg">{one.why}</p>}
							{one.state === 'offered' ? (
								<div className="grid grid-cols-2 gap-2">
									{(
										[
											[true, 'Yes', Check, 'strong'],
											[false, 'No', X, 'quiet'],
										] as const
									).map(([yes, text, icon, tone]) => (
										<Button
											key={text}
											large
											tone={tone}
											icon={icon}
											aria-label={`${text} to the contract for ${name.toLowerCase()}`}
											onClick={() =>
												router.post(
													`/shop/contracts/${one.id}/answer`,
													{ yes },
													{ preserveScroll: true, onError: setErrors },
												)
											}
										>
											{text}
										</Button>
									))}
								</div>
							) : (
								<div className="flex flex-wrap items-center gap-3">
									<Status kind={kind}>{word}</Status>
									<span className="tabular-nums">{one.number}</span>
								</div>
							)}
						</li>
					);
				})}
			</ul>
			{open && (
				<Panel title="What do you need for months?" onClose={() => setOpen(false)}>
					<ContractForm
						products={products}
						places={places}
						first={first}
						url="/shop/contracts"
						onDone={() => setOpen(false)}
					/>
				</Panel>
			)}
		</Shop>
	);
}
