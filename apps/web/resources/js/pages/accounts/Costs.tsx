import { Link, router, usePage } from '@inertiajs/react';
import { Camera, Check, Plus, TriangleAlert, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import { Office } from '@/layouts/Office';
import { type Cost, costKinds, costStates, type Left, leftText, payers } from '@/lib/accounts';
import { rand, toCents } from '@/lib/money';
import { number, shortDay } from '@/lib/nursery';
import { Button } from '@/ui/Button';
import { ChoosePicture, selectLook } from '@/ui/Choose';
import { Field } from '@/ui/Field';
import { Pages } from '@/ui/Pages';
import { Panel } from '@/ui/Panel';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';

type Ask = Cost & { mine: boolean; left: Left };
type Form = {
	kind: string;
	what: string;
	cents: string;
	day: string;
	area: string;
	paid: string;
	photo: File | null;
	duties: boolean;
};

/** What the work costs. A photo of the receipt, a picture, an amount, and that is all. */
export default function Costs({
	asks,
	waits,
	costs,
	next,
	before,
	show,
	areas,
	today,
	limits,
	can,
}: {
	/** The oldest of them. */
	asks: Ask[];
	waits: number;
	costs: (Cost & { own: boolean })[];
	next: string | null;
	before: string | null;
	show: 'asks' | 'all';
	areas: { id: string; name: string }[];
	today: string;
	limits: { alone: number; big: number };
	can: { write: boolean; agree: boolean; duties: boolean; limits: boolean };
}) {
	const rules = usePage<{ modulesOn: string[] }>().props.modulesOn.includes('approvals');
	const [form, setForm] = useState<Form | null>(null);
	const [open, setOpen] = useState<Cost & { own?: boolean }>();
	const [no, setNo] = useState<Ask | null>(null);
	const [edit, setEdit] = useState<{ alone: string; big: string } | null>(null);
	const [why, setWhy] = useState('');
	const [left, setLeft] = useState<Left>(null);
	const [errors, setErrors] = useState<Record<string, string>>({});
	const [busy, setBusy] = useState(false);
	const camera = useRef<HTMLInputElement>(null);
	const close = () => {
		setForm(null);
		setOpen(undefined);
		setNo(null);
		setEdit(null);
		setWhy('');
		setErrors({});
	};
	const options = {
		preserveScroll: true,
		onStart: () => setBusy(true),
		onFinish: () => setBusy(false),
		onError: setErrors,
		onSuccess: close,
	};
	const { area, kind, day } = form ?? { area: '', kind: '', day: '' };
	// While somebody still writes, the page tells what is left.
	useEffect(() => {
		setLeft(null);
		if (!area || !kind || !day) return;
		const stop = new AbortController();
		fetch(`/hq/costs/left?${new URLSearchParams({ area, kind, day })}`, {
			headers: { Accept: 'application/json' },
			signal: stop.signal,
		})
			.then((answer) => (answer.ok ? answer.json() : { left: null }))
			.then((json: { left: Left }) => setLeft(json.left))
			.catch(() => {});
		return () => stop.abort();
	}, [area, kind, day]);
	const cents = form ? (toCents(form.cents) ?? 0) : 0;
	return (
		<Office
			title="Costs"
			lead={
				can.agree && waits > 0
					? `${number(waits)} ${waits === 1 ? 'cost waits' : 'costs wait'} for a yes.`
					: 'Take a photo of the receipt at once. Paper gets lost.'
			}
		>
			{can.write && (
				<div className="mb-7">
					<Button
						large
						icon={Plus}
						onClick={() =>
							setForm({
								kind: '',
								what: '',
								cents: '',
								day: today,
								area: areas[0]?.id ?? '',
								paid: 'company',
								photo: null,
								duties: false,
							})
						}
					>
						Write down a cost
					</Button>
				</div>
			)}
			{can.agree && (
				<nav aria-label="Show" className="mb-5 flex flex-wrap items-center gap-2">
					{(
						[
							['asks', `Wait for a yes (${number(waits)})`],
							['all', 'All costs'],
						] as const
					).map(([key, name]) => (
						<Link
							key={key}
							href={`/hq/costs?show=${key}`}
							aria-current={show === key ? 'page' : undefined}
							className={`flex min-h-12 items-center rounded-xl px-4 text-lg font-semibold ${show === key ? 'bg-soil text-white' : 'bg-mist'}`}
						>
							{name}
						</Link>
					))}
					{rules && (
						<Link
							href="/hq/yes/rules"
							className="flex min-h-12 items-center px-3 text-lg font-semibold underline underline-offset-4"
						>
							Who says yes?
						</Link>
					)}
					{can.limits && !rules && (
						<button
							type="button"
							onClick={() => setEdit({ alone: String(limits.alone / 100), big: String(limits.big / 100) })}
							className="min-h-12 px-3 text-lg font-semibold underline underline-offset-4"
						>
							Change the limits
						</button>
					)}
				</nav>
			)}
			{errors.work && !no && !open && !form && (
				<p role="alert" className="mb-5 rounded-2xl bg-tomato-soft p-4 text-lg font-semibold">
					{errors.work}
				</p>
			)}
			{show === 'asks' && asks.length === 0 && (
				<div className="grid place-items-center gap-3 rounded-[28px] bg-spinach-soft p-8 text-center">
					<Picture name="receipt" size={90} />
					<p className="text-xl font-semibold">Nothing waits for you.</p>
				</div>
			)}
			<ul className="grid grid-cols-1 gap-5 lg:grid-cols-2">
				{asks.map((one) => {
					const say = leftText(one.left, one.cents);
					const over = one.left !== null && one.left.left < one.cents;
					return (
						<li key={one.id} aria-label={one.what} className="overflow-hidden rounded-[28px] bg-maize-soft">
							{one.photo ? (
								<a href={`/hq/costs/${one.id}/photo`} target="_blank" rel="noreferrer">
									<img
										src={`/hq/costs/${one.id}/photo`}
										alt={`Receipt for ${one.what.toLowerCase()}`}
										className="h-56 w-full bg-white object-cover object-top"
									/>
								</a>
							) : (
								<p className="flex min-h-20 items-center gap-3 bg-tomato-soft px-5 text-lg font-semibold">
									<TriangleAlert size={26} aria-hidden="true" className="flex-none" />
									There is no photo of a receipt.
								</p>
							)}
							<div className="grid gap-3 p-5">
								<div className="flex flex-wrap items-center gap-3">
									<Picture name={costKinds[one.kind]?.picture ?? 'receipt'} size={54} />
									<div className="min-w-0 flex-1 basis-40 text-lg leading-snug">
										<h2 className="text-xl">{one.what}</h2>
										{`${one.area}, ${shortDay(one.day)}, by ${one.by}`}
									</div>
									<strong className="text-2xl whitespace-nowrap tabular-nums">{rand(one.cents)}</strong>
								</div>
								{say && (
									<p className={`text-lg leading-snug ${over ? 'font-bold text-tomato-dark' : ''}`}>{say}</p>
								)}
								{one.mine ? (
									<Status kind="wait">
										{one.big ? 'The payment approver decides' : 'Another person decides'}
									</Status>
								) : (
									<div className="grid grid-cols-2 gap-2">
										<Button
											large
											icon={Check}
											busy={busy}
											aria-label={`Yes to ${one.what.toLowerCase()}`}
											onClick={() => router.post(`/hq/costs/${one.id}/decide`, { yes: true }, options)}
										>
											Yes
										</Button>
										<Button
											large
											tone="quiet"
											icon={X}
											aria-label={`No to ${one.what.toLowerCase()}`}
											onClick={() => setNo(one)}
										>
											No
										</Button>
									</div>
								)}
							</div>
						</li>
					);
				})}
			</ul>
			{show === 'all' && (
				<>
					{costs.length === 0 && <p className="rounded-3xl bg-mist p-6 text-lg">No cost yet.</p>}
					<ul className="grid grid-cols-1 gap-3">
						{costs.map((one) => (
							<li key={one.id}>
								<button
									type="button"
									onClick={() => setOpen(one)}
									className="flex w-full flex-wrap items-center gap-x-4 gap-y-2 rounded-3xl border-2 border-line p-4 text-left hover:border-soil"
								>
									<Picture name={costKinds[one.kind]?.picture ?? 'receipt'} size={50} />
									<span className="min-w-0 flex-1 basis-48 text-lg leading-snug">
										<strong className="block text-xl">{one.what}</strong>
										{`${one.area}, ${shortDay(one.day)}, by ${one.by}`}
									</span>
									<strong className="text-2xl whitespace-nowrap tabular-nums">{rand(one.cents)}</strong>
									<Status kind={one.banked ? 'good' : costStates[one.state][0]}>
										{one.banked ? 'Paid' : costStates[one.state][1]}
									</Status>
								</button>
							</li>
						))}
					</ul>
					<Pages before={before} next={next} />
				</>
			)}
			{form && (
				<Panel title="A cost" onClose={close}>
					<form
						className="grid gap-5"
						onSubmit={(event) => {
							event.preventDefault();
							router.post(
								'/hq/costs',
								{ ...form, cents: toCents(form.cents) },
								{ ...options, forceFormData: true },
							);
						}}
					>
						<input
							ref={camera}
							type="file"
							accept="image/*"
							capture="environment"
							aria-label="Photo of the receipt"
							className="sr-only"
							onChange={(event) => setForm({ ...form, photo: event.target.files?.[0] ?? null })}
						/>
						<button
							type="button"
							onClick={() => camera.current?.click()}
							className={`flex min-h-24 items-center justify-center gap-3 rounded-3xl text-xl font-bold ${form.photo ? 'bg-spinach text-white' : 'bg-maize'}`}
						>
							{form.photo ? <Check size={34} aria-hidden="true" /> : <Camera size={34} aria-hidden="true" />}
							{form.photo ? 'The photo is here' : 'Photo of the receipt'}
						</button>
						<Field
							label="How many rand?"
							inputMode="decimal"
							value={form.cents}
							onChange={(event) => setForm({ ...form, cents: event.target.value })}
							error={errors.cents}
						/>
						<ChoosePicture
							label="What is it?"
							all={costKinds}
							value={form.kind}
							onChange={(one) => {
								setErrors({});
								setForm({
									...form,
									kind: one,
									what:
										form.what === '' || form.what === costKinds[form.kind]?.name
											? (costKinds[one]?.name ?? '')
											: form.what,
								});
							}}
							error={errors.kind}
						/>
						<Field
							label="In a few words"
							value={form.what}
							onChange={(event) => setForm({ ...form, what: event.target.value })}
							error={errors.what}
						/>
						{areas.length > 1 && (
							<label className="grid gap-1.5 text-lg font-semibold">
								Where?
								<select
									value={form.area}
									onChange={(event) => setForm({ ...form, area: event.target.value })}
									className={selectLook}
								>
									{areas.map((one) => (
										<option key={one.id} value={one.id}>
											{one.name}
										</option>
									))}
								</select>
							</label>
						)}
						<Field
							label="Which day?"
							type="date"
							max={today}
							value={form.day}
							onChange={(event) => setForm({ ...form, day: event.target.value })}
							error={errors.day}
						/>
						<label className="grid gap-1.5 text-lg font-semibold">
							Who paid?
							<select
								value={form.paid}
								onChange={(event) => setForm({ ...form, paid: event.target.value })}
								className={selectLook}
							>
								{Object.entries(payers).map(([key, name]) => (
									<option key={key} value={key}>
										{name}
									</option>
								))}
							</select>
						</label>
						{can.duties && (
							<label className="flex min-h-12 items-center gap-3 text-lg">
								<input
									type="checkbox"
									checked={form.duties}
									onChange={(event) => setForm({ ...form, duties: event.target.checked })}
									className="size-6"
								/>
								From the pot "Money for others", like tax
							</label>
						)}
						{left && (
							<p
								className={`rounded-2xl p-4 text-lg font-semibold ${left.left < cents ? 'bg-tomato-soft' : 'bg-spinach-soft'}`}
							>
								{leftText(left, cents)}
							</p>
						)}
						{(errors.photo ?? errors.work) && (
							<p role="alert" className="text-lg font-semibold text-tomato-dark">
								{errors.photo ?? errors.work}
							</p>
						)}
						<Button type="submit" large icon={Check} busy={busy}>
							Save
						</Button>
						<p className="text-lg">{`With a photo and up to ${rand(limits.alone)} a day nobody else is needed.`}</p>
					</form>
				</Panel>
			)}
			{open && (
				<Panel title={open.what} onClose={close}>
					<div className="grid gap-3 text-lg">
						{open.photo && (
							<a href={`/hq/costs/${open.id}/photo`} target="_blank" rel="noreferrer">
								<img
									src={`/hq/costs/${open.id}/photo`}
									alt={`Receipt for ${open.what.toLowerCase()}`}
									className="max-h-80 w-full rounded-2xl bg-mist object-contain"
								/>
							</a>
						)}
						<p className="text-3xl font-bold">{rand(open.cents)}</p>
						<p>{`${open.area}, ${shortDay(open.day, true)}, by ${open.by}. ${payers[open.paid]}.`}</p>
						<p>{`${open.number}${open.agreed ? `. Agreed by ${open.agreed}` : ''}${open.banked ? `. The bank paid it on ${shortDay(open.banked)}` : ''}.`}</p>
						{open.why && <p className="rounded-2xl bg-tomato-soft p-3">{open.why}</p>}
						{!open.banked &&
							(open.state === 'asks' || open.state === 'agreed') &&
							(can.duties || (open.own && open.state === 'asks')) && (
								<form
									className="mt-2 grid gap-3"
									onSubmit={(event) => {
										event.preventDefault();
										router.post(`/hq/costs/${open.id}/back`, { why }, options);
									}}
								>
									<Field
										label="Was it a mistake? Why?"
										value={why}
										onChange={(event) => setWhy(event.target.value)}
										error={errors.why ?? errors.work}
									/>
									<Button type="submit" large tone="danger" busy={busy}>
										Take it back
									</Button>
								</form>
							)}
					</div>
				</Panel>
			)}
			{no && (
				<Panel title={`No to ${no.what.toLowerCase()}`} onClose={close}>
					<form
						className="grid gap-5"
						onSubmit={(event) => {
							event.preventDefault();
							router.post(`/hq/costs/${no.id}/decide`, { yes: false, why }, options);
						}}
					>
						<Field
							label="Why not?"
							value={why}
							onChange={(event) => setWhy(event.target.value)}
							error={errors.why ?? errors.work}
						/>
						<Button type="submit" large tone="danger" busy={busy}>
							Say no
						</Button>
					</form>
				</Panel>
			)}
			{edit && (
				<Panel title="When is a second person needed?" onClose={close}>
					<form
						className="grid gap-5"
						onSubmit={(event) => {
							event.preventDefault();
							router.post(
								'/hq/costs/limits',
								{ alone: toCents(edit.alone), big: toCents(edit.big) },
								options,
							);
						}}
					>
						<Field
							label="Up to so many rand a day, nobody"
							inputMode="decimal"
							value={edit.alone}
							onChange={(event) => setEdit({ ...edit, alone: event.target.value })}
							error={errors.alone}
						/>
						<Field
							label="From so many rand on, the payment approver"
							inputMode="decimal"
							value={edit.big}
							onChange={(event) => setEdit({ ...edit, big: event.target.value })}
							error={errors.big}
							help="In between, the manager of the area says yes."
						/>
						<Button type="submit" large icon={Check}>
							Save
						</Button>
					</form>
				</Panel>
			)}
		</Office>
	);
}
