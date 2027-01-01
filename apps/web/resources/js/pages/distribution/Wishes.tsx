import { Link, router } from '@inertiajs/react';
import { Check, Send } from 'lucide-react';
import { useState } from 'react';
import type { PictureName } from '@/art/art';
import { Office } from '@/layouts/Office';
import type { Thing } from '@/lib/giving';
import { number, shortDay } from '@/lib/nursery';
import { Button } from '@/ui/Button';
import { GivingTabs } from '@/ui/GivingTabs';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';

interface Row extends Thing {
	week: string;
	asked: number;
	farmers: number;
	/** What the nursery plans for already. */
	known: number;
}

/** What the farmers of a ward wish for. One press, and the nursery plans for it. */
export default function Wishes({
	wards,
	ward,
	wishes,
	goal,
	bad,
	can,
}: {
	wards: { id: string; name: string }[];
	ward: { id: string; name: string } | null;
	wishes: Row[];
	goal: { name: string; picture: PictureName; plants: number; until: string }[];
	bad: { id: string; name: string; phone: string | null; what: string; got: number }[];
	can: { send: boolean };
}) {
	const [numbers, setNumbers] = useState<Record<string, string>>({});
	const [problem, setProblem] = useState('');
	const open = wishes.filter((one) => one.asked > one.known).length;
	return (
		<Office
			title={`Wishes${ward ? ` of ${ward.name}` : ''}`}
			lead={
				wishes.length === 0
					? 'Nobody wished for plants yet. The field officer writes it down at the farm.'
					: open === 0
						? 'The nursery knows about all of them.'
						: `The nursery does not know about ${open} of them yet.`
			}
		>
			<GivingTabs at="wishes" />
			{wards.length > 1 && (
				<label className="mb-6 flex flex-wrap items-center gap-3 text-lg font-semibold">
					Ward
					<select
						value={ward?.id ?? ''}
						onChange={(event) => router.get('/hq/giving/wishes', { ward: event.target.value })}
						className="min-h-12 min-w-0 rounded-xl border-2 border-soil-soft bg-white px-3 font-normal"
					>
						{wards.map((one) => (
							<option key={one.id} value={one.id}>
								{one.name}
							</option>
						))}
					</select>
				</label>
			)}
			{bad.length > 0 && (
				<section className="mb-8 rounded-[32px] bg-tomato p-5 text-white sm:p-7">
					<h2 className="text-2xl">Go to these farmers first</h2>
					<p className="mt-1 mb-4 text-lg">
						The nursery stopped the plants that they got. They should not plant them or give them away.
					</p>
					<ul className="grid grid-cols-1 gap-2 md:grid-cols-2">
						{bad.map((one) => (
							<li key={one.id + one.what} className="rounded-2xl bg-white px-4 py-3 text-lg text-soil">
								<Link href={`/hq/farmers/${one.id}`} className="font-bold underline underline-offset-4">
									{one.name}
								</Link>
								<span className="block">
									{[`${number(one.got)} ${one.what.toLowerCase()}`, one.phone].filter(Boolean).join(', ')}
								</span>
							</li>
						))}
					</ul>
				</section>
			)}
			{problem && (
				<p role="alert" className="mb-5 rounded-2xl bg-tomato-soft p-4 text-lg font-semibold">
					{problem}
				</p>
			)}
			<ul className="grid grid-cols-1 gap-4 lg:grid-cols-2">
				{wishes.map((one) => {
					const key = one.key + one.week;
					const known = one.asked <= one.known;
					return (
						<li
							key={key}
							className={`flex flex-wrap items-center gap-4 rounded-[28px] p-5 ${known ? 'bg-spinach-soft' : 'bg-maize-soft'}`}
						>
							<span className="grid size-19 flex-none place-items-center rounded-2xl bg-white">
								<Picture name={one.picture} size={56} />
							</span>
							<span className="min-w-40 flex-1 leading-snug">
								<strong className="block text-xl">{`${number(one.asked)} ${one.name.toLowerCase()}`}</strong>
								<span className="block text-lg">{`Week of ${shortDay(one.week)}`}</span>
								<span className="block text-lg">
									{`${one.farmers} ${one.farmers === 1 ? 'farmer' : 'farmers'}`}
								</span>
							</span>
							{known ? (
								<Status kind="good">In the plan</Status>
							) : (
								can.send && (
									<div className="flex w-full flex-wrap items-end gap-3">
										<label className="grid flex-1 gap-1 font-semibold">
											Plants to ask for
											<input
												inputMode="numeric"
												value={numbers[key] ?? String(one.asked)}
												onChange={(event) =>
													setNumbers({ ...numbers, [key]: event.target.value.replace(/\D/g, '') })
												}
												className="min-h-15 w-full min-w-24 rounded-xl border-2 border-soil-soft bg-white px-3 text-xl"
											/>
										</label>
										<Button
											large
											icon={Send}
											aria-label={`Ask the nursery for ${one.name.toLowerCase()}, week of ${shortDay(one.week)}`}
											onClick={() =>
												router.post(
													'/hq/giving/wishes',
													{
														ward: ward?.id,
														thing: one.key,
														week: one.week,
														plants: numbers[key] ?? one.asked,
													},
													{
														preserveScroll: true,
														onSuccess: () => setProblem(''),
														onError: (errors) => setProblem(Object.values(errors)[0] ?? ''),
													},
												)
											}
										>
											Ask the nursery
										</Button>
									</div>
								)
							)}
						</li>
					);
				})}
			</ul>
			{goal.length > 0 && (
				<section className="mt-10">
					<h2 className="text-2xl">What the plan needs</h2>
					<p className="mt-1 mb-4 text-lg">
						Counted from the kilos in the plan and how many farmers live here. Only a hint.
					</p>
					<ul className="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
						{goal.map((one) => (
							<li key={one.name} className="flex items-center gap-4 rounded-3xl border-2 border-line p-4">
								<Picture name={one.picture} size={48} />
								<span className="text-lg leading-snug">
									<strong className="block text-xl">{`About ${number(one.plants)} plants`}</strong>
									{`${one.name}, until ${shortDay(one.until)}`}
								</span>
							</li>
						))}
					</ul>
				</section>
			)}
			{wishes.length === 0 && (
				<div className="grid place-items-center rounded-[32px] bg-mist p-12">
					<Picture name="tray" size={130} />
				</div>
			)}
			{open === 0 && wishes.length > 0 && (
				<p className="mt-6 flex items-center gap-3 text-lg">
					<Check size={26} strokeWidth={3} aria-hidden="true" className="text-spinach" />
					When the plants are strong, the nursery shares them out.
				</p>
			)}
		</Office>
	);
}
