import { Link } from '@inertiajs/react';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import { Office } from '@/layouts/Office';
import { type ContractState, contractStates, type SellGrade, weekdays } from '@/lib/market';
import { rand } from '@/lib/money';
import { shortDay } from '@/lib/nursery';
import { exact } from '@/lib/weighing';
import { Button } from '@/ui/Button';
import { selectLook } from '@/ui/Choose';
import { GradeMark } from '@/ui/GradeMark';
import { ContractForm, MarketTabs, type WantProduct } from '@/ui/MarketParts';
import { Pages } from '@/ui/Pages';
import { Panel } from '@/ui/Panel';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';

export interface ContractRow {
	id: string;
	number: string;
	buyer: string;
	place: string;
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
	whole: number;
	brought: number;
}

/** What we promised for months. What needs a person stands first. */
export default function ContractList({
	show,
	contracts,
	next,
	before,
	short,
	buyers,
	products,
	first,
	can,
}: {
	show: 'open' | 'old';
	contracts: ContractRow[];
	next: string | null;
	before: string | null;
	short: { day: string; name: string; unit: string; missing: number } | null;
	buyers: { id: string; name: string }[];
	products: WantProduct[];
	first: string;
	can: boolean;
}) {
	const [open, setOpen] = useState(false);
	const [buyer, setBuyer] = useState('');
	const wanted = contracts.filter((one) => one.state === 'wanted').length;
	return (
		<Office
			title="Contracts"
			lead={
				wanted > 0
					? `${wanted} ${wanted === 1 ? 'buyer waits' : 'buyers wait'} for a price.`
					: short
						? `In the week of ${short.day} too little ${short.name} grows for what we promised.`
						: 'What grows is enough for what we promised.'
			}
		>
			<MarketTabs at="contracts" />
			{short && (
				<p className="mb-6 flex items-center gap-4 rounded-3xl bg-maize p-4 text-lg leading-snug">
					<Picture name="sun" size={52} />
					<span>
						<strong className="block text-xl">{`${short.missing} ${short.unit} ${short.name} are missing in the week of ${short.day}.`}</strong>
						Ask the wards if more can be planted, or tell the buyer early.
					</span>
				</p>
			)}
			<div className="mb-6 flex flex-wrap items-center gap-2">
				{(
					[
						['open', 'Open'],
						['old', 'Old'],
					] as const
				).map(([key, name]) => (
					<Link
						key={key}
						href={`/hq/market/contracts?show=${key}`}
						aria-current={show === key ? 'page' : undefined}
						className={`flex min-h-11 items-center rounded-xl border-2 px-4 text-lg font-semibold ${show === key ? 'border-soil bg-maize' : 'border-line'}`}
					>
						{name}
					</Link>
				))}
				{can && (
					<Button large icon={Plus} className="sm:ml-auto" onClick={() => setOpen(true)}>
						New contract
					</Button>
				)}
			</div>
			{contracts.length === 0 && (
				<p className="rounded-3xl bg-mist p-6 text-lg">There is no contract here.</p>
			)}
			<ul aria-label="Contracts" className="grid gap-3">
				{contracts.map((one) => {
					const [kind, word] = contractStates[one.state].office;
					return (
						<li key={one.id}>
							<Link
								href={`/hq/market/contracts/${one.id}`}
								className={`flex flex-wrap items-center gap-x-5 gap-y-3 rounded-3xl border-2 p-4 hover:border-soil ${one.state === 'wanted' ? 'border-maize bg-maize-soft' : 'border-line'}`}
							>
								<Picture name={one.picture} size={54} />
								<GradeMark grade={one.grade} size={36} />
								<span className="min-w-0 flex-1 basis-56 text-lg leading-snug">
									<strong className="block text-xl">{one.buyer}</strong>
									{`${exact(one.amount, one.unit)} ${one.name.toLowerCase()} each ${weekdays[one.weekday - 1]}, ${shortDay(one.from)} to ${shortDay(one.to, true)}`}
								</span>
								{one.state === 'agreed' && (
									<span className="w-44">
										<span className="block h-4 overflow-hidden rounded-full bg-mist" aria-hidden="true">
											<span
												className="block h-full bg-spinach"
												style={{ width: `${Math.min(100, (one.brought / Math.max(1, one.whole)) * 100)}%` }}
											/>
										</span>
										<span className="tabular-nums">{`${exact(one.brought, one.unit)} of ${exact(one.whole, one.unit)}`}</span>
									</span>
								)}
								<strong className="text-xl tabular-nums">{one.cents === null ? '' : rand(one.cents)}</strong>
								<Status kind={kind}>{word}</Status>
							</Link>
						</li>
					);
				})}
			</ul>
			<Pages before={before} next={next} />
			{open && (
				<Panel title="What does the buyer need for months?" onClose={() => setOpen(false)}>
					<ContractForm
						products={products}
						places={[]}
						first={first}
						url="/hq/market/contracts"
						more={{ buyer }}
						onDone={() => setOpen(false)}
					>
						<label className="text-lg font-semibold">
							Who buys?
							<select
								value={buyer}
								onChange={(event) => setBuyer(event.target.value)}
								className={`mt-1.5 ${selectLook}`}
							>
								<option value="">Choose</option>
								{buyers.map((one) => (
									<option key={one.id} value={one.id}>
										{one.name}
									</option>
								))}
							</select>
						</label>
					</ContractForm>
				</Panel>
			)}
		</Office>
	);
}
