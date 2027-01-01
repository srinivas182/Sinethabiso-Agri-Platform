import { Link, router } from '@inertiajs/react';
import { Check, ChevronRight, Clock, FileText, Mail, Phone, Printer, Table } from 'lucide-react';
import { useState } from 'react';
import { Office } from '@/layouts/Office';
import { shortDay } from '@/lib/crops';
import { monthName, type WardState } from '@/lib/wards';
import { Button } from '@/ui/Button';
import { WardSign } from '@/ui/WardTabs';

interface Props {
	week: string;
	counts: { wards: number; sent: number; new: number };
	wards: {
		id: string;
		name: string;
		report: string | null;
		state: WardState | null;
		good: string | null;
		need: string | null;
		by: string | null;
		readBy: string | null;
		manager: { name: string; phone: string | null } | null;
		mine: boolean;
	}[];
	kept: { id: string; every: string; from_on: string; to_on: string; name: string }[];
	orders: string[];
	area: { id: string; name: string } | null;
	mail: { ready: boolean; address: string | null };
}
const button =
	'inline-flex min-h-13 items-center gap-2.5 rounded-xl border-2 border-soil px-5 text-lg font-semibold';

export default function Index({ week, counts, wards, kept, orders: saved, area, mail }: Props) {
	// The box is ticked at once, also when the network is slow.
	const [orders, setOrders] = useState(saved);
	const mine = wards.find((one) => one.mine);
	const missing = counts.wards - counts.sent;
	const one = counts.wards === 1 ? wards[0] : undefined;
	return (
		<Office
			title="Reports"
			lead={
				mine
					? `The week of ${mine.name} is ready for you. Look, add a few words, and send it.`
					: one
						? 'The week is sent.'
						: missing === 0
							? 'Every ward sent its week.'
							: `${missing === 1 ? 'One ward' : `${missing} wards`} of ${counts.wards} did not send the week yet.`
			}
		>
			{mine && (
				<Link
					href={`/hq/reports/week/${mine.id}`}
					className="mb-9 flex min-h-24 items-center gap-5 rounded-[28px] bg-maize p-6"
				>
					<FileText size={46} aria-hidden="true" className="flex-none" />
					<span className="min-w-0 flex-1">
						<strong className="block text-2xl leading-tight">Send the week of {mine.name}</strong>
						<span className="text-lg">From {shortDay(week)}. It takes two minutes</span>
					</span>
					<ChevronRight size={32} aria-hidden="true" className="flex-none" />
				</Link>
			)}
			<div className="grid grid-cols-1 items-start gap-9 lg:grid-cols-[1fr_340px]">
				<section className="min-w-0">
					<h2 className="text-2xl">The week from {shortDay(week)}</h2>
					{counts.wards > 1 && (
						<div className="mt-3 mb-5">
							<div className="h-5 overflow-hidden rounded-full bg-maize">
								<div
									className="h-5 bg-spinach"
									style={{ width: `${(counts.sent / Math.max(1, counts.wards)) * 100}%` }}
								/>
							</div>
							<p className="mt-1.5 text-lg">
								<strong>{counts.sent}</strong> of {counts.wards} sent
								{counts.new > 0 && `, ${counts.new} not read yet`}
							</p>
						</div>
					)}
					<ul className="mt-3 grid gap-3">
						{wards.map((ward) =>
							ward.report ? (
								<li key={ward.id}>
									<Link
										href={`/hq/reports/week/${ward.id}`}
										className={`flex items-center gap-4 rounded-3xl border-2 p-4 ${ward.readBy ? 'border-line' : 'border-water bg-water-soft'}`}
									>
										<span className="min-w-0 flex-1">
											<span className="flex flex-wrap items-center gap-2.5">
												<strong className="text-xl">{ward.name}</strong>
												{ward.state && <WardSign state={ward.state} />}
											</span>
											{ward.need && (
												<span className="mt-1.5 block text-lg">
													<strong>Needs:</strong> {ward.need}
												</span>
											)}
											<span className="mt-1 block">
												{ward.by}
												{ward.readBy ? `. Read by ${ward.readBy}` : '. Not read yet'}
											</span>
										</span>
										<ChevronRight size={26} aria-hidden="true" className="flex-none" />
									</Link>
								</li>
							) : (
								<li key={ward.id} className="flex flex-wrap items-center gap-4 rounded-3xl bg-maize-soft p-4">
									<Clock size={30} aria-hidden="true" className="flex-none" />
									<span className="min-w-0 flex-1 basis-40">
										<strong className="block text-xl">{ward.name}</strong>
										<span className="text-lg">
											Not sent{ward.manager ? `. ${ward.manager.name} leads it` : '. Nobody leads this ward'}
										</span>
									</span>
									{ward.manager?.phone && !ward.mine && (
										<a
											href={`tel:${ward.manager.phone}`}
											className="inline-flex min-h-13 items-center gap-2.5 rounded-xl bg-soil px-5 text-lg font-semibold text-white"
										>
											<Phone size={21} aria-hidden="true" />
											Call
										</a>
									)}
								</li>
							),
						)}
					</ul>
					{wards.length === 0 && (
						<p className="rounded-3xl bg-mist p-6 text-lg">There are no wards here yet.</p>
					)}
					{counts.wards > wards.length && (
						<p className="mt-3 text-lg">And {counts.wards - wards.length} more wards.</p>
					)}
				</section>
				{area && (
					<div className="grid min-w-0 gap-6">
						<section className="rounded-3xl border-2 border-line p-5">
							<h2 className="text-2xl">{area.name} now</h2>
							<div className="mt-3 grid gap-2.5">
								<Link href={`/hq/today/${area.id}/report`} className={button}>
									<Printer size={21} aria-hidden="true" />
									One page to print
								</Link>
								<a href={`/hq/today/${area.id}/table.csv`} className={button}>
									<Table size={21} aria-hidden="true" />
									List for a spreadsheet
								</a>
							</div>
						</section>
						<section className="rounded-3xl border-2 border-line p-5">
							<h2 className="flex items-center gap-2.5 text-2xl">
								<Mail size={25} aria-hidden="true" />
								By email
							</h2>
							<p className="mt-1 text-lg">
								{mail.address ? `To ${mail.address}` : 'We have no email address of you.'}
							</p>
							<div className="mt-3 grid gap-2">
								{(
									[
										['week', 'Each Monday'],
										['month', 'On the first of the month'],
										['quarter', 'Every three months'],
									] as const
								).map(([key, name]) => (
									<label
										key={key}
										className="flex min-h-14 cursor-pointer items-center gap-3 rounded-xl border-2 border-line px-3.5 text-lg has-checked:border-spinach has-checked:bg-spinach-soft"
									>
										<input
											type="checkbox"
											checked={orders.includes(key)}
											disabled={!mail.address}
											onChange={(event) => {
												const on = event.target.checked;
												setOrders(on ? [...orders, key] : orders.filter((it) => it !== key));
												router.put(
													`/hq/reports/orders/${area.id}`,
													{ every: key, on },
													{ preserveScroll: true, onError: () => setOrders(saved) },
												);
											}}
											className="size-7 flex-none accent-spinach"
										/>
										{name}
									</label>
								))}
							</div>
							{!mail.ready && <p className="mt-3">Email is not connected yet. Your choice is kept.</p>}
							<a
								href={`/hq/reports/letter/${area.id}`}
								className="mt-2 inline-flex min-h-11 items-center font-semibold underline underline-offset-4"
							>
								See how the letter looks
							</a>
						</section>
						<section className="rounded-3xl border-2 border-line p-5">
							<h2 className="text-2xl">Months and quarters</h2>
							{kept.length === 0 ? (
								<p className="mt-2 text-lg">The first one is made on the first day of the next month.</p>
							) : (
								<ul className="mt-2 grid">
									{kept.map((row) => (
										<li key={row.id}>
											<Link
												href={`/hq/reports/kept/${row.id}`}
												className="flex min-h-13 items-center gap-2.5 text-lg font-semibold underline underline-offset-4"
											>
												<Check size={20} aria-hidden="true" className="flex-none text-spinach" />
												{row.every === 'month'
													? monthName(row.from_on)
													: `${monthName(row.from_on)} to ${monthName(row.to_on)}`}
											</Link>
										</li>
									))}
								</ul>
							)}
						</section>
					</div>
				)}
			</div>
			{!area && one?.report && (
				<Button
					tone="quiet"
					className="mt-6 min-h-13 text-lg"
					onClick={() => router.visit(`/hq/reports/week/${one.id}`)}
				>
					Look at it again
				</Button>
			)}
		</Office>
	);
}
