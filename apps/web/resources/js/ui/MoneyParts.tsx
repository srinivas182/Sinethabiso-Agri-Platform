import { Check } from 'lucide-react';
import { useState } from 'react';
import type { PictureName } from '@/art/art';
import { banks, kinds, nearly, type PayKind, type PayLine, rand, type Way } from '@/lib/money';
import { shortDay } from '@/lib/nursery';
import { exact } from '@/lib/weighing';
import { Button } from './Button';
import { Field } from './Field';
import { GradeMark } from './GradeMark';
import { Picture } from './Picture';

/** What this food is worth today, for each grade, before the farmer says yes. */
export function Worth({
	prices,
	net,
	unit,
}: {
	prices: Record<string, number>;
	net: number;
	unit: 'kg' | 'eggs';
}) {
	return (
		<ul
			className="grid w-full max-w-lg grid-cols-3 gap-2"
			aria-label={`What we pay for ${exact(net, unit)} today`}
		>
			{(['A', 'B', 'C'] as const)
				.filter((one) => prices[one])
				.map((one) => (
					<li key={one} className="grid justify-items-center gap-1 rounded-3xl bg-white px-1 py-3">
						<GradeMark grade={one} size={42} />
						<strong className="text-[22px] leading-tight whitespace-nowrap tabular-nums max-[420px]:text-[18px]">
							{nearly(net * (prices[one] ?? 0))}
						</strong>
					</li>
				))}
		</ul>
	);
}

/** One slip in a payment: how much, the grade, the price, and the rand. */
export const Line = ({ one }: { one: PayLine }) => (
	<li className="flex items-center gap-3 border-b-2 border-line py-3 last:border-0">
		<Picture name={one.picture} size={46} />
		<span className="min-w-0 flex-1 text-lg leading-snug">
			<strong className="block">{`${one.product}, ${exact(one.net, one.unit)}`}</strong>
			{`${shortDay(one.day)}, grade ${one.grade}, ${rand(one.price)} each`}
		</span>
		<strong className="text-xl whitespace-nowrap tabular-nums">{rand(one.cents)}</strong>
	</li>
);

export const wayText = (one: Pick<Way, 'kind' | 'bank' | 'last'>) =>
	`${one.bank ?? kinds[one.kind].name}, ends with ${one.last}`;

/** Where the money goes. Three pictures, and then only what is needed. */
export function WayForm({
	name,
	phone,
	errors,
	onSave,
}: {
	name: string;
	phone?: string | null;
	errors: Record<string, string>;
	onSave: (data: { kind: PayKind; bank: string | null; number: string; holder: string | null }) => void;
}) {
	const [kind, setKind] = useState<PayKind>('bank');
	const [bank, setBank] = useState('');
	const [number, setNumber] = useState('');
	const [holder, setHolder] = useState(name);
	return (
		<form
			className="grid gap-5"
			onSubmit={(event) => {
				event.preventDefault();
				onSave({
					kind,
					bank: kind === 'bank' ? bank : null,
					number,
					holder: kind === 'bank' ? holder : null,
				});
			}}
		>
			<div className="grid grid-cols-3 gap-2">
				{(Object.keys(kinds) as PayKind[]).map((one) => (
					<button
						key={one}
						type="button"
						aria-pressed={kind === one}
						onClick={() => {
							setKind(one);
							setNumber(one === 'bank' ? '' : (phone ?? ''));
						}}
						className={`flex min-h-26 flex-col items-center justify-center gap-1 rounded-2xl border-3 p-1 text-center leading-tight font-semibold ${kind === one ? 'border-spinach bg-spinach-soft' : 'border-line'}`}
					>
						<Picture name={kinds[one].picture as PictureName} size={50} />
						{kinds[one].name}
					</button>
				))}
			</div>
			{kind === 'bank' && (
				<label className="grid gap-1.5 text-lg font-semibold">
					Which bank?
					<select
						value={bank}
						onChange={(event) => setBank(event.target.value)}
						className="min-h-14 w-full rounded-xl border-2 border-soil-soft bg-white px-3 font-normal"
					>
						<option value="">Choose</option>
						{Object.entries(banks).map(([key, one]) => (
							<option key={key} value={key}>
								{one}
							</option>
						))}
					</select>
					{errors.bank && (
						<span role="alert" className="text-tomato-dark">
							{errors.bank}
						</span>
					)}
				</label>
			)}
			<Field
				label={kind === 'bank' ? 'Number of the account' : 'Phone number'}
				inputMode="numeric"
				autoComplete="off"
				value={number}
				onChange={(event) => setNumber(event.target.value)}
				error={errors.number ?? errors.work}
				help={kinds[kind].help}
			/>
			{kind === 'bank' && (
				<Field
					label="Name on the bank card"
					autoComplete="off"
					value={holder}
					onChange={(event) => setHolder(event.target.value)}
					error={errors.holder}
				/>
			)}
			<p className="rounded-2xl bg-maize-soft p-4 text-lg">
				Never ask for a PIN or a card. We do not need it.
			</p>
			<Button type="submit" large icon={Check}>
				Save
			</Button>
		</form>
	);
}
