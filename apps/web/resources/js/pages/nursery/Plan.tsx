import { router } from '@inertiajs/react';
import { BookOpen, Check, Eye, Pencil, Plus, Sprout } from 'lucide-react';
import { useState } from 'react';
import type { PictureName } from '@/art/art';
import { Office } from '@/layouts/Office';
import { type Numbers, number, shortDay, trays } from '@/lib/nursery';
import { Button } from '@/ui/Button';
import { Field } from '@/ui/Field';
import { NurseryTabs } from '@/ui/NurseryParts';
import { Panel } from '@/ui/Panel';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';

interface Sow {
	week: string;
	day: string;
	late: boolean;
	ready: string;
	trays: number;
	seeds: number;
	plants: number;
}
interface Crop {
	crop: string;
	name: string;
	picture: PictureName;
	open: boolean;
	needed: number;
	missing: number;
	weeks: { week: string; plants: number; there: number }[];
	sow: Sow[];
	seeds: number;
}
interface Way extends Numbers {
	id: string;
	crop: string;
	name: string;
	picture: PictureName;
	open: boolean;
	checkedBy: string | null;
}
interface Need {
	id: string;
	area: string;
	areaName: string;
	crop: string;
	name: string;
	picture: PictureName;
	week: string;
	plants: number;
	by: string;
}
const select = 'min-h-14 w-full rounded-xl border-2 border-soil-soft bg-white px-3 text-lg font-normal';
const asks: [Exclude<keyof Numbers, 'steps'>, string][] = [
	['cells', 'Plants in one tray'],
	['sprout_days', 'Days until they come up'],
	['sprout_percent', 'How many of 100 come up'],
	['ready_days', 'Days until they can leave'],
	['harden_days', 'Of these, days outside'],
	['hold_days', 'Days they stay good after that'],
	['feed_every', 'Feed every so many days'],
];

function WayForm({ way, onClose }: { way: Way; onClose: () => void }) {
	const [data, setData] = useState(
		Object.fromEntries(asks.map(([key]) => [key, String(way[key] ?? '')])) as Record<string, string>,
	);
	const [errors, setErrors] = useState<Record<string, string>>({});
	return (
		<Panel title={`How ${way.name.toLowerCase()} grows`} onClose={onClose}>
			<form
				className="grid gap-4"
				onSubmit={(event) => {
					event.preventDefault();
					router.put(`/hq/nursery/ways/${way.id}`, data, {
						preserveScroll: true,
						onSuccess: onClose,
						onError: setErrors,
					});
				}}
			>
				{asks.map(([key, label]) => (
					<Field
						key={key}
						label={label}
						inputMode="numeric"
						value={data[key] ?? ''}
						onChange={(event) => setData({ ...data, [key]: event.target.value.replace(/\D/g, '') })}
						error={errors[key]}
					/>
				))}
				<p>Batches that grow already keep their old numbers.</p>
				<Button type="submit" large icon={Check}>
					Save as a draft
				</Button>
			</form>
		</Panel>
	);
}

export default function Plan({
	nurseries,
	nursery,
	crops,
	needs,
	wards,
	ways,
	weeks,
	can,
}: {
	nurseries: { id: string; name: string }[];
	nursery: { id: string; name: string; area: string } | null;
	crops: Crop[];
	needs: Need[];
	wards: { id: string; name: string }[];
	ways: Way[];
	weeks: string[];
	today: string;
	can: { plan: boolean };
}) {
	const [form, setForm] = useState<{ area: string; crop: string; week: string; plants: string } | null>(null);
	const [way, setWay] = useState<Way | null>(null);
	const [opening, setOpening] = useState<Way | null>(null);
	const [checkedBy, setCheckedBy] = useState('');
	const [errors, setErrors] = useState<Record<string, string>>({});
	const sow = crops
		.flatMap((one) => one.sow.map((it) => ({ ...it, of: one })))
		.sort((a, b) => a.day.localeCompare(b.day));
	const drafts = ways.filter((one) => !one.open).length;
	const empty = { area: wards[0]?.id ?? '', crop: ways[0]?.crop ?? '', week: weeks[6] ?? '', plants: '' };
	return (
		<Office
			title="Plan"
			lead={
				crops.length === 0
					? 'Write down what the wards need. We count back to the day of sowing.'
					: sow.length === 0
						? crops.some((one) => one.missing > 0)
							? 'Everything is sown or in the plan. Some of it comes too late for its week.'
							: 'Everything that is needed is sown or in the plan.'
						: `${sow.length} ${sow.length === 1 ? 'sowing is' : 'sowings are'} missing in the plan.`
			}
		>
			<NurseryTabs at="plan" nurseries={nurseries} nursery={nursery?.id} />
			{errors.work && (
				<p role="alert" className="mb-5 rounded-2xl bg-tomato-soft p-4 text-lg font-semibold">
					{errors.work}
				</p>
			)}
			{sow.length > 0 && (
				<section className="mb-10">
					<h2 className="mb-3 text-2xl">Put this in the plan</h2>
					<ul className="grid grid-cols-1 gap-3 lg:grid-cols-2">
						{sow.map((one) => (
							<li
								key={one.of.crop + one.week}
								className={`flex flex-wrap items-center gap-4 rounded-[28px] p-4 ${one.late ? 'bg-tomato-soft' : 'bg-maize-soft'}`}
							>
								<span className="grid size-19 flex-none place-items-center rounded-2xl bg-white">
									<Picture name={one.of.picture} size={56} />
								</span>
								<span className="min-w-40 flex-1 leading-snug">
									<strong className="block text-xl">
										{`${trays(one.trays, ways.find((it) => it.crop === one.of.crop)?.cells)} of ${one.of.name.toLowerCase()}`}
									</strong>
									<span className="block text-lg">
										{one.late
											? `Sow today. Ready ${shortDay(one.ready, true)}, too late for ${shortDay(one.week)}`
											: `Sow ${shortDay(one.day)} for the week of ${shortDay(one.week)}`}
									</span>
									<span className="block">
										{`${number(one.plants)} plants are missing. ${number(one.seeds)} seeds, ${number(one.of.seeds)} in the store`}
									</span>
								</span>
								{can.plan && nursery && (
									<Button
										large
										icon={Plus}
										aria-label={`Add ${one.trays} trays of ${one.of.name.toLowerCase()} to the plan`}
										onClick={() =>
											router.post(
												`/hq/nursery/${nursery.id}/batches`,
												{ crop: one.of.crop, trays: one.trays, day: one.day },
												{ preserveScroll: true, onError: setErrors, onSuccess: () => setErrors({}) },
											)
										}
									>
										Add
									</Button>
								)}
							</li>
						))}
					</ul>
				</section>
			)}

			<section className="mb-10">
				<div className="mb-3 flex flex-wrap items-center justify-between gap-3">
					<h2 className="text-2xl">What the wards need</h2>
					{can.plan && wards.length > 0 && ways.length > 0 && (
						<Button icon={Plus} tone="strong" onClick={() => setForm(empty)}>
							A ward needs plants
						</Button>
					)}
				</div>
				{needs.length === 0 ? (
					<p className="rounded-3xl bg-mist p-6 text-lg">Nothing is written down yet.</p>
				) : (
					<>
						<ul className="mb-5 grid grid-cols-1 gap-3 lg:grid-cols-2">
							{crops
								.filter((one) => one.weeks.length > 0)
								.map((one) => {
									const most = Math.max(...one.weeks.map((it) => it.plants));
									return (
										<li key={one.crop} className="min-w-0 rounded-[28px] border-2 border-line p-4">
											<div className="flex flex-wrap items-center gap-3">
												<Picture name={one.picture} size={42} />
												<h3 className="min-w-0 flex-1 text-xl">{one.name}</h3>
												{one.missing > 0 ? (
													<Status kind="bad">{`${number(one.missing)} missing`}</Status>
												) : (
													<Status kind="good">Enough</Status>
												)}
											</div>
											<ul className="mt-4 flex items-end gap-2">
												{one.weeks.slice(0, 8).map((it) => (
													<li key={it.week} className="min-w-0 max-w-20 flex-1 text-center leading-tight">
														<span className="text-sm font-semibold tabular-nums">
															{it.plants >= 1000 ? `${Math.round(it.plants / 100) / 10}k` : it.plants}
														</span>
														<span
															className="relative mt-1 block overflow-hidden rounded-t-lg bg-tomato"
															style={{ height: 20 + (it.plants / most) * 84 }}
															title={`${number(it.there)} of ${number(it.plants)}`}
														>
															<span
																className="absolute inset-x-0 bottom-0 bg-spinach"
																style={{ height: `${(it.there / it.plants) * 100}%` }}
															/>
														</span>
														<span className="text-sm">{shortDay(it.week)}</span>
													</li>
												))}
											</ul>
											<p className="mt-2">
												{`${number(one.needed - one.missing)} of ${number(one.needed)} plants are there, grow or are planned`}
											</p>
										</li>
									);
								})}
						</ul>
						<ul className="grid gap-1.5">
							{needs.map((one) => (
								<li
									key={one.id}
									className="flex flex-wrap items-center gap-x-4 gap-y-1 rounded-2xl bg-mist px-4 py-2 text-lg"
								>
									<Picture name={one.picture} size={34} />
									<strong>{one.areaName}</strong>
									<span className="min-w-36 flex-1">
										{`${number(one.plants)} ${one.name.toLowerCase()}, week of ${shortDay(one.week)}`}
									</span>
									{can.plan && (
										<button
											type="button"
											aria-label={`Change ${one.name.toLowerCase()} for ${one.areaName}, ${shortDay(one.week)}`}
											onClick={() =>
												setForm({
													area: one.area,
													crop: one.crop,
													week: one.week,
													plants: String(one.plants),
												})
											}
											className="grid size-11 flex-none place-items-center rounded-xl hover:bg-white"
										>
											<Pencil size={20} aria-hidden="true" />
										</button>
									)}
								</li>
							))}
						</ul>
					</>
				)}
			</section>

			<section>
				<h2 className="text-2xl">Growing times</h2>
				<p className="mt-1 mb-4 text-lg">
					{drafts > 0
						? `${drafts} ${drafts === 1 ? 'is a draft' : 'are drafts'}. Somebody who knows nurseries reads the numbers first.`
						: 'The plan counts with these numbers.'}
				</p>
				{ways.length === 0 && can.plan && (
					<Button
						large
						tone="quiet"
						icon={BookOpen}
						onClick={() => router.post('/hq/nursery/ways/start', {}, { preserveScroll: true })}
					>
						Start with 7 ready crops
					</Button>
				)}
				<ul className="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-3">
					{ways.map((one) => (
						<li key={one.id} className="flex flex-col rounded-[28px] border-2 border-line p-4">
							<div className="flex items-center gap-3">
								<Picture name={one.picture} size={46} />
								<h3 className="min-w-0 flex-1 text-xl">{one.name}</h3>
								<Status kind={one.open ? 'good' : 'wait'}>{one.open ? 'Open' : 'Draft'}</Status>
							</div>
							<p className="my-3 text-lg leading-snug">
								{one.ready_days > 120
									? `Ready after ${Math.round(one.ready_days / 30)} months, with ${one.steps.length} steps of work.`
									: `Up in ${one.sprout_days} days, ready in ${one.ready_days}. ${one.cells} in a tray.`}{' '}
								{`${one.sprout_percent} of 100 come up.`}
							</p>
							{can.plan && (
								<div className="mt-auto flex flex-wrap gap-2">
									<Button
										tone="quiet"
										icon={Pencil}
										onClick={() => setWay(one)}
										aria-label={`Change ${one.name}`}
									>
										Change
									</Button>
									{!one.open && (
										<Button icon={Eye} onClick={() => setOpening(one)} aria-label={`Open ${one.name}`}>
											Open
										</Button>
									)}
								</div>
							)}
						</li>
					))}
				</ul>
			</section>

			{form && (
				<Panel title="A ward needs plants" onClose={() => setForm(null)}>
					<form
						className="grid gap-5"
						onSubmit={(event) => {
							event.preventDefault();
							router.post('/hq/nursery/needs', form, {
								preserveScroll: true,
								onSuccess: () => setForm(null),
								onError: setErrors,
							});
						}}
					>
						<label className="grid gap-1.5 text-lg font-semibold">
							Ward
							<select
								value={form.area}
								onChange={(event) => setForm({ ...form, area: event.target.value })}
								className={select}
							>
								{wards.map((one) => (
									<option key={one.id} value={one.id}>
										{one.name}
									</option>
								))}
							</select>
						</label>
						<fieldset>
							<legend className="mb-2 text-lg font-semibold">Plants of</legend>
							<div className="grid grid-cols-3 gap-2">
								{ways.map((one) => (
									<button
										key={one.id}
										type="button"
										aria-pressed={form.crop === one.crop}
										onClick={() => setForm({ ...form, crop: one.crop })}
										className={`flex min-h-22 flex-col items-center justify-center rounded-2xl border-3 p-1 font-semibold ${form.crop === one.crop ? 'border-spinach bg-spinach-soft' : 'border-line'}`}
									>
										<Picture name={one.picture} size={42} />
										{one.name}
									</button>
								))}
							</div>
						</fieldset>
						<label className="grid gap-1.5 text-lg font-semibold">
							In the week of
							<select
								value={form.week}
								onChange={(event) => setForm({ ...form, week: event.target.value })}
								className={select}
							>
								{[...new Set([...weeks, form.week])].map((one) => (
									<option key={one} value={one}>
										{shortDay(one, true)}
									</option>
								))}
							</select>
						</label>
						<Field
							label="How many plants?"
							inputMode="numeric"
							value={form.plants}
							onChange={(event) => setForm({ ...form, plants: event.target.value.replace(/\D/g, '') })}
							error={errors.plants}
							help="0 takes it away."
						/>
						<Button type="submit" large icon={Sprout}>
							Save
						</Button>
					</form>
				</Panel>
			)}
			{way && <WayForm way={way} onClose={() => setWay(null)} />}
			{opening && (
				<Panel title={`Who checked ${opening.name.toLowerCase()}?`} onClose={() => setOpening(null)}>
					<form
						className="grid gap-4"
						onSubmit={(event) => {
							event.preventDefault();
							router.put(
								`/hq/nursery/ways/${opening.id}/open`,
								{ checkedBy },
								{ preserveScroll: true, onSuccess: () => setOpening(null), onError: setErrors },
							);
						}}
					>
						<p className="text-lg">The day of every sowing is counted with these numbers.</p>
						<Field
							label="Name of a person who knows nurseries"
							value={checkedBy}
							onChange={(event) => setCheckedBy(event.target.value)}
							error={errors.checkedBy}
						/>
						<Button type="submit" large icon={Eye}>
							Open
						</Button>
					</form>
				</Panel>
			)}
		</Office>
	);
}
