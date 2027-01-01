import { Link, router } from '@inertiajs/react';
import { Check, ChevronRight, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import type { PictureName } from '@/art/art';
import { Office } from '@/layouts/Office';
import { type Kind, some } from '@/lib/animals';
import { kilos, shortDay } from '@/lib/crops';
import { Button } from '@/ui/Button';
import { useSend } from '@/ui/FarmParts';
import { Field } from '@/ui/Field';
import { HarvestTabs } from '@/ui/HarvestTabs';
import { Panel } from '@/ui/Panel';
import { Picture } from '@/ui/Picture';

interface Alarm {
	id: string;
	ward: string;
	about: 'birds' | 'fish';
	farms: number;
	write: boolean;
}

function CloseForm({ alarm, onClose }: { alarm: Alarm; onClose: () => void }) {
	const { errors, busy, send } = useSend(onClose);
	const [done, setDone] = useState('');
	return (
		<Panel title={`Alarm in ${alarm.ward}`} onClose={onClose}>
			<form
				className="grid gap-5"
				onSubmit={(event) => {
					event.preventDefault();
					send(`/hq/animals/alarms/${alarm.id}/close`, { done });
				}}
			>
				<p className="text-lg">Close it only when somebody who knows animals looked at the farms.</p>
				<Field
					label="What was done?"
					placeholder="The state vet took samples"
					value={done}
					onChange={(event) => setDone(event.target.value)}
					error={errors.done}
				/>
				<Button type="submit" large icon={Check} busy={busy}>
					Close the alarm
				</Button>
			</form>
		</Panel>
	);
}

export default function Outlook({
	weeks,
	kinds,
	kind,
	wards,
	problems,
	alarms,
}: {
	weeks: { week: string; amount: number }[];
	kinds: { id: string; name: string; picture: PictureName; type: Kind['type']; amount: number; kg: number }[];
	kind: string | null;
	wards: { id: string; name: string; amount: number }[];
	problems: number;
	alarms: Alarm[];
}) {
	const [closing, setClosing] = useState<Alarm | null>(null);
	const chosen = kinds.find((one) => one.id === kind);
	const most = Math.max(1, ...weeks.map((one) => one.amount));
	const best = weeks.find((one) => one.amount === most);
	const amount = (count: number) => some(count, chosen?.type ?? 'eggs');
	return (
		<Office
			title="Eggs, birds and fish"
			lead={
				alarms.length > 0
					? `Many animals die in ${alarms.map((one) => one.ward).join(' and ')}. Act today.`
					: !chosen
						? 'We expect nothing in the next 8 weeks. Are all animals written down?'
						: `${amount(chosen.amount)}${chosen.type === 'eggs' ? '' : ` (${kilos(chosen.kg)})`} in 8 weeks from ${chosen.name.toLowerCase()}.`
			}
		>
			<HarvestTabs at="livestock" />
			{alarms.map((one) => (
				<section key={one.id} role="alert" className="mb-5 rounded-3xl bg-tomato p-6 text-white">
					<h2 className="flex items-center gap-4 text-2xl">
						<TriangleAlert size={40} aria-hidden="true" className="flex-none" />
						{one.ward}: many {one.about} die on {one.farms} farms
					</h2>
					<ul className="mt-3 grid list-disc gap-1 pl-6 text-lg font-semibold">
						<li>Call the animal health office or a vet today.</li>
						<li>
							Nobody carries {one.about === 'birds' ? 'birds, eggs or feed' : 'fish, water or nets'} from farm
							to farm.
						</li>
						<li>Nobody sells or eats sick or dead {one.about}.</li>
					</ul>
					{one.write && (
						<Button tone="quiet" icon={Check} className="mt-4 text-soil" onClick={() => setClosing(one)}>
							This is solved
						</Button>
					)}
				</section>
			))}
			<Link
				href="/hq/animals/problems"
				className={`mb-7 flex min-h-20 items-center gap-4 rounded-3xl p-5 text-xl font-bold ${problems > 0 ? 'bg-maize' : 'bg-spinach-soft'}`}
			>
				{problems > 0 ? (
					<TriangleAlert size={36} aria-hidden="true" className="flex-none" />
				) : (
					<Check size={36} strokeWidth={3} aria-hidden="true" className="flex-none text-spinach" />
				)}
				<span className="flex-1">
					{problems === 0
						? 'No farmer waits for help with animals'
						: `${problems >= 100 ? '100 or more' : problems} ${problems === 1 ? 'farmer waits' : 'farmers wait'} for help with animals`}
				</span>
				<ChevronRight size={28} aria-hidden="true" className="flex-none" />
			</Link>

			<div className="mb-6 flex flex-wrap gap-2.5">
				{kinds.map((one) => (
					<button
						key={one.id}
						type="button"
						aria-pressed={kind === one.id}
						onClick={() =>
							router.get('/hq/animals', { kind: one.id }, { preserveState: true, preserveScroll: true })
						}
						className={`flex min-h-15 items-center gap-2.5 rounded-2xl border-3 px-3.5 text-left leading-tight ${kind === one.id ? 'border-soil bg-maize' : 'border-line bg-white'}`}
					>
						<Picture name={one.picture} size={38} />
						<span>
							<span className="block font-semibold">{one.name}</span>
							<span className="block">{some(one.amount, one.type)}</span>
						</span>
					</button>
				))}
			</div>

			{chosen && (
				<div className="grid gap-9 xl:grid-cols-[3fr_2fr]">
					<section>
						<h2 className="mb-4 text-2xl">By week</h2>
						<ol className="grid gap-2.5">
							{weeks.map((one, n) => (
								<li key={one.week} className="grid grid-cols-[92px_1fr] items-center gap-3">
									<span className="leading-tight">{n === 0 ? 'Rest of this week' : shortDay(one.week)}</span>
									<span className="flex items-center gap-3">
										<span
											aria-hidden="true"
											className={`h-11 rounded-r-xl ${one === best && one.amount > 0 ? 'bg-maize' : 'bg-spinach'}`}
											style={{ width: `${(one.amount / most) * 60}%`, minWidth: 4 }}
										/>
										<span className="whitespace-nowrap text-lg font-bold tabular-nums">
											{one.amount.toLocaleString('en-ZA')}
										</span>
									</span>
								</li>
							))}
						</ol>
					</section>
					<section>
						<h2 className="mb-4 text-2xl">By ward</h2>
						<ol className="grid gap-2">
							{wards.map((one) => (
								<li
									key={one.id}
									className="flex min-h-14 items-center justify-between gap-4 rounded-2xl border-2 border-line px-4 text-lg"
								>
									<span className="font-semibold">{one.name}</span>
									<span className="font-bold tabular-nums">{amount(one.amount)}</span>
								</li>
							))}
						</ol>
					</section>
				</div>
			)}
			<p className="mt-8 max-w-3xl text-lg text-soil-soft">
				This is an estimate. Eggs follow what the hens laid in the last two weeks. Food with medicine in it is
				not counted.
			</p>
			{closing && <CloseForm alarm={closing} onClose={() => setClosing(null)} />}
		</Office>
	);
}
