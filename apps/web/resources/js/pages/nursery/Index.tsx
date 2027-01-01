import { router } from '@inertiajs/react';
import { Check, Droplets, Plus, Trash2 } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { Office } from '@/layouts/Office';
import { type Batch, type Job, kinds, type Lot, number, type Place, type Spray, say } from '@/lib/nursery';
import { Button } from '@/ui/Button';
import { Field } from '@/ui/Field';
import { NurseryTabs, TrayOf, WorkPanel } from '@/ui/NurseryParts';
import { Panel } from '@/ui/Panel';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';

const select = 'min-h-14 w-full rounded-xl border-2 border-soil-soft bg-white px-3 text-lg font-normal';

function NewNursery({ regions, onClose }: { regions: { id: string; name: string }[]; onClose: () => void }) {
	const [data, setData] = useState({ name: '', area: regions[0]?.id ?? '' });
	const [errors, setErrors] = useState<Record<string, string>>({});
	return (
		<Panel title="New nursery" onClose={onClose}>
			<form
				className="grid gap-5"
				onSubmit={(event: FormEvent) => {
					event.preventDefault();
					router.post('/hq/nursery', data, { onSuccess: onClose, onError: setErrors });
				}}
			>
				<Field
					label="Name of the nursery"
					value={data.name}
					onChange={(event) => setData({ ...data, name: event.target.value })}
					error={errors.name}
				/>
				<label className="grid gap-1.5 text-lg font-semibold">
					It grows for
					<select
						value={data.area}
						onChange={(event) => setData({ ...data, area: event.target.value })}
						className={select}
					>
						{regions.map((one) => (
							<option key={one.id} value={one.id}>
								{one.name}
							</option>
						))}
					</select>
				</label>
				<Button type="submit" large icon={Check}>
					Save the nursery
				</Button>
			</form>
		</Panel>
	);
}

function NewPlace({ nursery, onClose }: { nursery: string; onClose: () => void }) {
	const [data, setData] = useState({ name: '', kind: 'tunnel' as Place['kind'], trays: '' });
	const [errors, setErrors] = useState<Record<string, string>>({});
	return (
		<Panel title="New place" onClose={onClose}>
			<form
				className="grid gap-5"
				onSubmit={(event) => {
					event.preventDefault();
					router.post(`/hq/nursery/${nursery}/places`, data, {
						preserveScroll: true,
						onSuccess: onClose,
						onError: setErrors,
					});
				}}
			>
				<Field
					label="Name, like Tunnel 1"
					value={data.name}
					onChange={(event) => setData({ ...data, name: event.target.value })}
					error={errors.name}
				/>
				<fieldset>
					<legend className="mb-2 text-lg font-semibold">What is it?</legend>
					<div className="grid grid-cols-2 gap-2.5">
						{Object.entries(kinds).map(([key, one]) => (
							<button
								key={key}
								type="button"
								aria-pressed={data.kind === key}
								onClick={() => setData({ ...data, kind: key as Place['kind'] })}
								className={`flex min-h-24 flex-col items-center justify-center gap-1 rounded-2xl border-3 p-2 leading-tight font-semibold ${data.kind === key ? 'border-spinach bg-spinach-soft' : 'border-line'}`}
							>
								<Picture name={one.picture} size={44} />
								{one.name}
							</button>
						))}
					</div>
				</fieldset>
				<Field
					label="How many trays fit?"
					inputMode="numeric"
					value={data.trays}
					onChange={(event) => setData({ ...data, trays: event.target.value.replace(/\D/g, '') })}
					error={errors.trays}
				/>
				<Button type="submit" large icon={Check}>
					Save the place
				</Button>
			</form>
		</Panel>
	);
}

export default function Index({
	nurseries,
	nursery,
	jobs,
	batches,
	places,
	lots,
	sprays,
	regions,
	today,
	can,
}: {
	nurseries: { id: string; name: string }[];
	nursery: { id: string; name: string; area: string } | null;
	jobs: Job[];
	batches: Batch[];
	places: Place[];
	lots: Lot[];
	sprays: Spray[];
	regions: { id: string; name: string }[];
	today: string;
	can: { work: boolean; plan: boolean; release: boolean };
}) {
	const [open, setOpen] = useState<Job | null>(null);
	const [form, setForm] = useState<'nursery' | 'place' | null>(null);
	const [problem, setProblem] = useState('');
	const batchOf = (id: string | null) => batches.find((one) => one.id === id);
	const placeOf = (id: string | null) => places.find((one) => one.id === id);
	const alive = batches.filter((one) => one.state !== 'planned').reduce((all, one) => all + one.alive, 0);
	const late = jobs.filter((one) => one.late > 0).length;
	const openBatch = batchOf(open?.batch ?? null);
	return (
		<Office
			title={nursery?.name ?? 'Nursery'}
			lead={
				!nursery
					? 'No nursery here yet.'
					: jobs.length === 0
						? 'Everything is done for today.'
						: `${jobs.length} ${jobs.length === 1 ? 'job' : 'jobs'} today${late > 0 ? `. ${late} ${late === 1 ? 'is' : 'are'} late` : ''}.`
			}
		>
			<NurseryTabs at="today" nurseries={nurseries} nursery={nursery?.id} />
			{problem && (
				<p role="alert" className="mb-5 rounded-2xl bg-tomato-soft p-4 text-lg font-semibold">
					{problem}
				</p>
			)}
			{jobs.length > 0 && (
				<ol aria-label="Jobs of today" className="grid grid-cols-1 gap-3 lg:grid-cols-2">
					{jobs.map((job) => {
						const words = say(job, batchOf(job.batch), placeOf(job.place));
						return (
							<li
								key={`${job.kind}${job.batch ?? job.place}${job.step}`}
								className={`flex flex-wrap items-center gap-4 rounded-[28px] p-4 ${job.kind === 'water' ? 'bg-water-soft' : 'bg-maize-soft'}`}
							>
								<span className="grid size-19 flex-none place-items-center rounded-2xl bg-white">
									<Picture name={words.picture} size={56} />
								</span>
								<span className="min-w-36 flex-1 leading-snug">
									<strong className="block text-xl">{words.title}</strong>
									<span className="block text-lg">{words.text}</span>
									{job.late > 0 && (
										<span className="mt-1.5 block">
											<Status kind="bad">{`${job.late} ${job.late === 1 ? 'day' : 'days'} late`}</Status>
										</span>
									)}
								</span>
								{can.work && (
									<Button
										large
										tone={job.kind === 'water' ? 'strong' : 'main'}
										icon={job.kind === 'water' ? Droplets : Check}
										aria-label={`${words.go}: ${words.title}`}
										onClick={() =>
											job.kind === 'water'
												? router.post(
														'/hq/nursery/do/water',
														{ of: job.place, day: today },
														{
															preserveScroll: true,
															onSuccess: () => setProblem(''),
															onError: (errors) => setProblem(Object.values(errors)[0] ?? ''),
														},
													)
												: setOpen(job)
										}
									>
										{words.go}
									</Button>
								)}
							</li>
						);
					})}
				</ol>
			)}
			{nursery && jobs.length === 0 && places.length > 0 && (
				<div className="flex flex-wrap items-center gap-5 rounded-[28px] bg-spinach-soft p-6">
					<Picture name="star" size={84} />
					<p className="text-xl">Nothing to do now. New jobs come by themselves.</p>
				</div>
			)}

			{nursery && (
				<section className="mt-11">
					<div className="mb-4 flex flex-wrap items-end justify-between gap-3">
						<div>
							<h2 className="text-2xl">What stands where</h2>
							<p className="text-lg">{`${number(alive)} plants for ${nursery.area}`}</p>
						</div>
						{can.plan && (
							<Button tone="quiet" icon={Plus} onClick={() => setForm('place')}>
								New place
							</Button>
						)}
					</div>
					{places.length === 0 && (
						<p className="rounded-3xl bg-mist p-6 text-lg">
							Write down the places first, like a tunnel or the field outside.
						</p>
					)}
					<ul className="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
						{places.map((place) => {
							const here = batches.filter((one) => one.place === place.id);
							const used = here.reduce((all, one) => all + one.trays, 0);
							const unit = here.length > 0 && here.every((one) => one.way.cells === 1) ? 'bags' : 'trays';
							const over = place.trays !== null && used > place.trays;
							return (
								<li key={place.id} className="flex flex-col rounded-[28px] border-2 border-line p-4">
									<div className="flex items-center gap-3">
										<Picture name={kinds[place.kind].picture} size={46} />
										<div className="min-w-0 flex-1 leading-tight">
											<h3 className="text-xl">{place.name}</h3>
											<p>{kinds[place.kind].name}</p>
										</div>
										{can.plan && here.length === 0 && (
											<button
												type="button"
												aria-label={`Take ${place.name} away`}
												onClick={() =>
													router.delete(`/hq/nursery/places/${place.id}`, { preserveScroll: true })
												}
												className="grid size-11 flex-none place-items-center rounded-xl hover:bg-mist"
											>
												<Trash2 size={20} aria-hidden="true" />
											</button>
										)}
									</div>
									{here.length === 0 ? (
										<p className="my-4 grid flex-1 place-items-center rounded-2xl bg-mist p-6 text-lg">
											Empty
										</p>
									) : (
										<ul className="my-4 grid flex-1 grid-cols-2 content-start gap-2.5">
											{here.slice(0, 6).map((one) => (
												<li key={one.id}>
													<a
														href={`/hq/nursery/batches/${one.id}`}
														onClick={(event) => {
															event.preventDefault();
															router.get(`/hq/nursery/batches/${one.id}`);
														}}
														className="block rounded-2xl bg-mist px-2.5 pt-3 pb-2 text-center leading-tight hover:outline-3 hover:outline-soil"
													>
														<TrayOf one={one} today={today} />
														<span className="mt-1 block font-semibold">{one.name}</span>
													</a>
												</li>
											))}
										</ul>
									)}
									{here.length > 6 && <p className="mb-2">{`and ${here.length - 6} more`}</p>}
									{place.trays !== null && (
										<>
											<div className="h-4 overflow-hidden rounded-full bg-line">
												<div
													className={`h-full rounded-full ${over ? 'bg-tomato' : 'bg-spinach'}`}
													style={{ width: `${Math.min(100, (used / place.trays) * 100)}%` }}
												/>
											</div>
											<p className="mt-1.5">
												{over
													? `Too full: ${number(used)} of ${number(place.trays)} ${unit}`
													: `${number(used)} of ${number(place.trays)} ${unit}`}
											</p>
										</>
									)}
								</li>
							);
						})}
					</ul>
				</section>
			)}
			{regions.length > 0 && can.plan && (
				<Button className="mt-9" tone="quiet" large icon={Plus} onClick={() => setForm('nursery')}>
					New nursery
				</Button>
			)}

			{open && openBatch && open.kind !== 'water' && (
				<WorkPanel
					about={open.kind === 'harden' ? 'move' : open.kind}
					batch={openBatch}
					step={open.step}
					places={places}
					lots={lots}
					sprays={sprays}
					today={today}
					onClose={() => setOpen(null)}
				/>
			)}
			{form === 'nursery' && <NewNursery regions={regions} onClose={() => setForm(null)} />}
			{form === 'place' && nursery && <NewPlace nursery={nursery.id} onClose={() => setForm(null)} />}
		</Office>
	);
}
