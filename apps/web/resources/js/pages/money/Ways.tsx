import { Link, router } from '@inertiajs/react';
import { Check, Phone, TriangleAlert, X } from 'lucide-react';
import { useState } from 'react';
import { Office } from '@/layouts/Office';
import { kinds, type Way } from '@/lib/money';
import { Button } from '@/ui/Button';
import { Face } from '@/ui/Face';
import { Field } from '@/ui/Field';
import { wayText } from '@/ui/MoneyParts';
import { MoneyTabs } from '@/ui/MoneyTabs';
import { Panel } from '@/ui/Panel';
import { Picture } from '@/ui/Picture';

interface Person {
	id: string;
	name: string;
	number: string;
	face: number;
	phone: string | null;
}
type Ask = Way & { holder: string | null; others: number; old: Way | null; mine: boolean; farmer: Person };

/** New bank details of a ward, looked at by a second person. And who cannot be paid. */
export default function Ways({
	wards,
	ward,
	asks,
	none,
}: {
	wards: { id: string; name: string; asks: number; none: number }[];
	ward: { id: string; name: string } | null;
	asks: Ask[];
	none: Person[];
}) {
	const [no, setNo] = useState<{ one: Ask; why: string } | null>(null);
	const [errors, setErrors] = useState<Record<string, string>>({});
	const decide = (one: Ask, yes: boolean, why = '') =>
		router.post(
			`/hq/money/ways/${one.id}`,
			{ yes, why },
			{
				preserveScroll: true,
				onError: setErrors,
				onSuccess: () => {
					setNo(null);
					setErrors({});
				},
			},
		);
	const call = (one: Person) =>
		one.phone && (
			<a
				href={`tel:${one.phone}`}
				aria-label={`Call ${one.name}`}
				className="grid size-13 flex-none place-items-center rounded-full bg-soil text-white"
			>
				<Phone size={24} aria-hidden="true" />
			</a>
		);
	return (
		<Office
			title="Bank details"
			lead={
				asks.length > 0
					? `Call the farmer first, and ask if the numbers are right.`
					: none.length > 0
						? `${none.length} ${none.length === 1 ? 'farmer' : 'farmers'} in ${ward?.name} earned money, and nobody knows where to send it.`
						: 'Everybody who earned money can be paid.'
			}
		>
			<MoneyTabs at="ways" />
			{wards.length > 1 && (
				<label className="mb-6 flex flex-wrap items-center gap-3 text-lg font-semibold">
					Ward
					<select
						value={ward?.id ?? ''}
						onChange={(event) => router.get('/hq/money/ways', { ward: event.target.value })}
						className="min-h-12 min-w-0 rounded-xl border-2 border-soil-soft bg-white px-3 font-normal"
					>
						{ward && !wards.some((one) => one.id === ward.id) && <option value={ward.id}>{ward.name}</option>}
						{wards.map((one) => (
							<option key={one.id} value={one.id}>
								{`${one.name} (${one.asks + one.none})`}
							</option>
						))}
					</select>
				</label>
			)}
			{errors.work && !no && (
				<p role="alert" className="mb-5 rounded-2xl bg-tomato-soft p-4 text-lg font-semibold">
					{errors.work}
				</p>
			)}
			{asks.length > 0 && (
				<section className="mb-10">
					<h2 className="mb-3 text-2xl">{`New in ${ward?.name}`}</h2>
					<ul className="grid grid-cols-1 gap-4 lg:grid-cols-2">
						{asks.map((one) => (
							<li
								key={one.id}
								aria-label={one.farmer.name}
								className="grid gap-4 rounded-[28px] bg-maize-soft p-5"
							>
								<div className="flex items-center gap-4">
									<Face face={one.farmer.face} size={60} />
									<div className="min-w-0 flex-1 text-lg leading-tight">
										<h3 className="text-xl">{one.farmer.name}</h3>
										{one.farmer.number}
									</div>
									{call(one.farmer)}
								</div>
								<div className="flex items-center gap-4 rounded-3xl bg-white p-4 text-lg leading-snug">
									<Picture name={kinds[one.kind].picture} size={54} />
									<p>
										<strong className="block text-xl">{wayText(one)}</strong>
										{one.holder && `Name on the card: ${one.holder}`}
										<span className="block">{`Written by ${one.asked}`}</span>
									</p>
								</div>
								{one.old && <p className="text-lg">{`Until now: ${wayText(one.old)}`}</p>}
								{one.others > 0 && (
									<p className="flex gap-2 text-lg font-semibold">
										<TriangleAlert size={24} aria-hidden="true" className="flex-none" />
										{`${one.others} other ${one.others === 1 ? 'farmer has' : 'farmers have'} the same one. Is that a family?`}
									</p>
								)}
								{one.holder && one.holder.trim().toLowerCase() !== one.farmer.name.trim().toLowerCase() && (
									<p className="flex gap-2 text-lg font-semibold">
										<TriangleAlert size={24} aria-hidden="true" className="flex-none" />
										The name on the card is another one.
									</p>
								)}
								{one.mine ? (
									<p className="text-lg">You wrote this. Another person looks at it.</p>
								) : (
									<div className="grid grid-cols-2 gap-2">
										<Button
											large
											icon={Check}
											aria-label={`The details of ${one.farmer.name} are right`}
											onClick={() => decide(one, true)}
										>
											It is right
										</Button>
										<Button
											large
											tone="quiet"
											icon={X}
											aria-label={`The details of ${one.farmer.name} are wrong`}
											onClick={() => setNo({ one, why: '' })}
										>
											No
										</Button>
									</div>
								)}
							</li>
						))}
					</ul>
				</section>
			)}
			{none.length > 0 && (
				<section>
					<h2 className="mb-3 text-2xl">Cannot be paid yet</h2>
					<ul className="grid grid-cols-1 gap-3 lg:grid-cols-2">
						{none.map((one) => (
							<li key={one.id} className="flex items-center gap-4 rounded-3xl border-2 border-line p-4">
								<Link href={`/hq/farmers/${one.id}/money`} className="flex min-w-0 flex-1 items-center gap-4">
									<Face face={one.face} size={56} />
									<span className="min-w-0 text-lg leading-tight">
										<strong className="block text-xl underline underline-offset-4">{one.name}</strong>
										{one.number}
									</span>
								</Link>
								{call(one)}
							</li>
						))}
					</ul>
				</section>
			)}
			{no && (
				<Panel title="What is wrong?" onClose={() => setNo(null)}>
					<form
						className="grid gap-5"
						onSubmit={(event) => {
							event.preventDefault();
							decide(no.one, false, no.why);
						}}
					>
						<Field
							label="In a few words"
							value={no.why}
							onChange={(event) => setNo({ ...no, why: event.target.value })}
							error={errors.why ?? errors.work}
						/>
						<Button type="submit" large tone="danger">
							Do not use it
						</Button>
					</form>
				</Panel>
			)}
		</Office>
	);
}
