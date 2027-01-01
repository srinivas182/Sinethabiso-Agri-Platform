import { Link, router } from '@inertiajs/react';
import { ArrowLeft, Check, Plus, Trash2, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import { Office } from '@/layouts/Office';
import { deaths, much, type Plants, type Thing, type Wish, weeksFrom } from '@/lib/giving';
import { shortDay } from '@/lib/nursery';
import { Button } from '@/ui/Button';
import { Field } from '@/ui/Field';
import { Panel } from '@/ui/Panel';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';

const select = 'min-h-14 w-full rounded-xl border-2 border-soil-soft bg-white px-3 text-lg font-normal';

/** Wishes of one farmer, what comes, and what became of it. */
export default function Farm({
	farmer,
	wishes,
	plants,
	things,
	before,
	today,
	can,
}: {
	farmer: { id: string; name: string; number: string };
	wishes: Wish[];
	plants: Plants[];
	things: Thing[];
	/** How many she planted the last time. */
	before: Record<string, number>;
	today: string;
	can: { write: boolean };
}) {
	const weeks = weeksFrom(today, 16);
	const [form, setForm] = useState<{ thing: string; week: string; asked: string } | null>(null);
	const [gone, setGone] = useState<{ one: Plants; plants: string; why: string } | null>(null);
	const [errors, setErrors] = useState<Record<string, string>>({});
	const of = (key: string) => things.find((one) => one.key === key);
	const options = (done?: () => void) => ({
		preserveScroll: true,
		onError: setErrors,
		onSuccess: () => {
			setErrors({});
			done?.();
		},
	});
	const month = form ? Number(form.week.slice(5, 7)) : 0;
	const chosen = form ? of(form.thing) : undefined;
	return (
		<Office title={`Plants for ${farmer.name}`} lead={farmer.number}>
			<Link
				href={`/hq/farmers/${farmer.id}`}
				className="mb-6 inline-flex min-h-12 items-center gap-2 text-lg font-semibold underline underline-offset-4"
			>
				<ArrowLeft size={22} aria-hidden="true" />
				{farmer.name}
			</Link>
			{errors.work && (
				<p role="alert" className="mb-5 rounded-2xl bg-tomato-soft p-4 text-lg font-semibold">
					{errors.work}
				</p>
			)}
			{can.write && (
				<div className="mb-8">
					<Button
						large
						icon={Plus}
						onClick={() =>
							setForm({
								thing: things[0]?.key ?? '',
								week: weeks[5] ?? today,
								asked: String(before[things[0]?.key ?? ''] ?? ''),
							})
						}
					>
						Write down a wish
					</Button>
				</div>
			)}
			{wishes.length > 0 && (
				<section className="mb-10">
					<h2 className="mb-3 text-2xl">Wishes</h2>
					<ul className="grid grid-cols-1 gap-3 md:grid-cols-2">
						{wishes.map((one) => {
							const thing = of(one.thing);
							return (
								<li key={one.id} className="flex items-center gap-4 rounded-3xl bg-maize-soft p-4">
									<Picture name={thing?.picture ?? 'crate'} size={52} />
									<span className="flex-1 text-lg leading-snug">
										<strong className="block text-xl">{thing?.name}</strong>
										{`${much(one.asked, thing?.unit ?? 'pieces')}, week of ${shortDay(one.week)}`}
									</span>
									{can.write && (
										<button
											type="button"
											aria-label={`Take the wish for ${thing?.name.toLowerCase()} away`}
											onClick={() => router.delete(`/hq/giving/wishes/${one.id}`, options())}
											className="grid size-12 flex-none place-items-center rounded-xl hover:bg-white"
										>
											<Trash2 size={22} aria-hidden="true" />
										</button>
									)}
								</li>
							);
						})}
					</ul>
				</section>
			)}
			<section>
				<h2 className="mb-3 text-2xl">What came</h2>
				{plants.length === 0 && <p className="rounded-3xl bg-mist p-6 text-lg">Nothing yet.</p>}
				<ul className="grid grid-cols-1 gap-4 md:grid-cols-2">
					{plants.map((one) => (
						<li
							key={one.id}
							className={`rounded-[28px] border-2 p-5 ${one.stopped ? 'border-tomato bg-tomato-soft' : 'border-line'}`}
						>
							<div className="flex items-center gap-4">
								<Picture name={one.picture} size={62} />
								<div className="min-w-0 flex-1 text-lg leading-snug">
									<h3 className="text-xl">{`${much(one.amount, one.unit)}, ${one.name.toLowerCase()}`}</h3>
									<p>
										{one.state === 'given'
											? `Since ${shortDay(one.day ?? today)}`
											: one.day
												? [`Comes ${shortDay(one.day)}`, one.time, one.place].filter(Boolean).join(', ')
												: 'Waits for a car'}
									</p>
								</div>
							</div>
							{one.stopped && (
								<p className="mt-3 flex gap-2 text-lg font-semibold text-tomato-dark">
									<TriangleAlert size={24} aria-hidden="true" className="flex-none" />
									Something may be wrong with these plants. Go there, and keep them apart.
								</p>
							)}
							<div className="mt-3 flex flex-wrap items-center gap-2.5">
								{one.planted && <Status kind="good">{`Planted ${shortDay(one.planted)}`}</Status>}
								{one.died !== null && (
									<Status kind={one.died * 5 > one.amount ? 'bad' : 'good'}>{`${one.died} died`}</Status>
								)}
								{can.write && one.plant && one.state === 'given' && !one.planted && !one.stopped && (
									<Button
										icon={Check}
										aria-label={`The ${one.name.toLowerCase()} is planted`}
										onClick={() =>
											router.post(`/hq/giving/plants/${one.id}/planted`, { day: today }, options())
										}
									>
										Planted today
									</Button>
								)}
								{can.write && one.plant && one.state === 'given' && (
									<Button
										tone="quiet"
										aria-label={`How many ${one.name.toLowerCase()} died?`}
										onClick={() => setGone({ one, plants: String(one.died ?? ''), why: '' })}
									>
										How many died?
									</Button>
								)}
							</div>
						</li>
					))}
				</ul>
			</section>
			{form && (
				<Panel title="Which plants?" onClose={() => setForm(null)}>
					<form
						className="grid gap-5"
						onSubmit={(event) => {
							event.preventDefault();
							router.post(
								`/hq/farmers/${farmer.id}/plants`,
								form,
								options(() => setForm(null)),
							);
						}}
					>
						<div className="grid grid-cols-3 gap-2">
							{things.map((one) => (
								<button
									key={one.key}
									type="button"
									aria-pressed={form.thing === one.key}
									onClick={() =>
										setForm({ ...form, thing: one.key, asked: String(before[one.key] ?? form.asked) })
									}
									className={`flex min-h-22 flex-col items-center justify-center rounded-2xl border-3 p-1 text-center leading-tight font-semibold ${form.thing === one.key ? 'border-spinach bg-spinach-soft' : 'border-line'}`}
								>
									<Picture name={one.picture} size={42} />
									{one.name}
								</button>
							))}
						</div>
						<label className="grid gap-1.5 text-lg font-semibold">
							When? The week of
							<select
								value={form.week}
								onChange={(event) => setForm({ ...form, week: event.target.value })}
								className={select}
							>
								{weeks.map((one) => (
									<option key={one} value={one}>
										{shortDay(one, true)}
									</option>
								))}
							</select>
						</label>
						{chosen?.months && chosen.months.length > 0 && !chosen.months.includes(month) && (
							<p className="flex gap-2 rounded-2xl bg-maize-soft p-3 text-lg">
								<TriangleAlert size={24} aria-hidden="true" className="flex-none" />
								{`That is not a good month to plant ${chosen.name.toLowerCase()}.`}
							</p>
						)}
						<Field
							label="How many?"
							inputMode="numeric"
							value={form.asked}
							onChange={(event) => setForm({ ...form, asked: event.target.value.replace(/\D/g, '') })}
							error={errors.asked ?? errors.thing}
							help={before[form.thing] ? `The last time it was ${before[form.thing]}.` : undefined}
						/>
						<Button type="submit" large icon={Check}>
							Save the wish
						</Button>
					</form>
				</Panel>
			)}
			{gone && (
				<Panel title="How many died?" onClose={() => setGone(null)}>
					<form
						className="grid gap-5"
						onSubmit={(event) => {
							event.preventDefault();
							router.post(
								`/hq/giving/plants/${gone.one.id}/died`,
								{ plants: gone.plants, why: gone.why || null },
								options(() => setGone(null)),
							);
						}}
					>
						<Field
							label="Plants"
							inputMode="numeric"
							value={gone.plants}
							onChange={(event) => setGone({ ...gone, plants: event.target.value.replace(/\D/g, '') })}
							error={errors.plants ?? errors.work}
							help={`Of ${gone.one.amount}. 0 is a good answer too.`}
						/>
						{gone.plants !== '0' && (
							<div className="grid grid-cols-3 gap-2">
								{Object.entries(deaths).map(([key, one]) => (
									<button
										key={key}
										type="button"
										aria-pressed={gone.why === key}
										onClick={() => setGone({ ...gone, why: key })}
										className={`flex min-h-22 flex-col items-center justify-center rounded-2xl border-3 p-1 font-semibold ${gone.why === key ? 'border-spinach bg-spinach-soft' : 'border-line'}`}
									>
										<Picture name={one.picture} size={42} />
										{one.name}
									</button>
								))}
							</div>
						)}
						{errors.why && (
							<p role="alert" className="font-semibold text-tomato-dark">
								{errors.why}
							</p>
						)}
						<Button type="submit" large icon={Check}>
							Save
						</Button>
					</form>
				</Panel>
			)}
		</Office>
	);
}
