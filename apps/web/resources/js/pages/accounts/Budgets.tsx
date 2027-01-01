import { Link, router } from '@inertiajs/react';
import { Check, Plus, X } from 'lucide-react';
import { useState } from 'react';
import { Office } from '@/layouts/Office';
import { budgetKinds } from '@/lib/accounts';
import { rand, toCents } from '@/lib/money';
import { AreaLinks } from '@/ui/AreaLinks';
import { Button } from '@/ui/Button';
import { ChoosePicture, selectLook } from '@/ui/Choose';
import { Field } from '@/ui/Field';
import { Panel } from '@/ui/Panel';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';

interface Budget {
	id: string;
	kind: string;
	cents: number;
	used: number;
	by_name: string;
	agreed_by: string | null;
}
interface Ask {
	id: string;
	area: string;
	kind: string;
	cents: number;
	by: string;
	mine: boolean;
}

/** How full, how much, and a line that says how much of the season is over. */
function Bar({ used, cents, time }: { used: number; cents: number; time: number }) {
	const part = cents > 0 ? (used / cents) * 100 : 0;
	const look = part > 100 ? 'bg-tomato' : part >= 80 || part > time + 15 ? 'bg-maize' : 'bg-spinach';
	return (
		<span className="relative block h-9">
			<span className="block h-full overflow-hidden rounded-xl bg-mist ring-2 ring-line">
				<span className={`block h-full ${look}`} style={{ width: `${Math.min(100, part)}%` }} />
			</span>
			{time > 0 && time < 100 && (
				<span
					aria-hidden="true"
					className="absolute -top-1.5 -bottom-1.5 w-1 rounded bg-soil"
					style={{ left: `${time}%` }}
				/>
			)}
		</span>
	);
}
const word = (used: number, cents: number, time: number): ['good' | 'wait' | 'bad', string] => {
	const part = (used / Math.max(1, cents)) * 100;
	if (part > 100) return ['bad', 'Used up'];
	if (part >= 80) return ['wait', 'Nearly used up'];
	return part > time + 15 ? ['wait', 'Faster than the season'] : ['good', 'Fine'];
};

export default function Budgets({
	area,
	line,
	seasons,
	season,
	time,
	budgets,
	below,
	asks,
	can,
}: {
	area: { id: string; name: string; level: string };
	line: { id: string; name: string }[];
	seasons: { key: string; name: string }[];
	season: string;
	/** How many of a hundred parts of the season are over. */
	time: number;
	budgets: Budget[];
	below: { id: string; name: string; cents: number | null; used: number }[];
	asks: Ask[];
	can: { write: boolean };
}) {
	const [form, setForm] = useState<{ kind: string; cents: string } | null>(null);
	const [no, setNo] = useState<{ one: Ask; why: string } | null>(null);
	const [errors, setErrors] = useState<Record<string, string>>({});
	const options = {
		preserveScroll: true,
		onError: setErrors,
		onSuccess: () => {
			setForm(null);
			setNo(null);
			setErrors({});
		},
	};
	const whole = budgets.find((one) => one.kind === '');
	const given = below.reduce((all, one) => all + (one.cents ?? 0), 0);
	const over = [...budgets, ...below].filter((one) => one.cents && one.used > one.cents).length;
	return (
		<Office
			title={`Budget of ${area.name}`}
			lead={
				over > 0
					? `${over} ${over === 1 ? 'budget is' : 'budgets are'} used up.`
					: whole
						? `${rand(Math.max(0, whole.cents - whole.used))} of ${rand(whole.cents)} is left. ${time} of 100 parts of the season are over.`
						: 'There is no budget for everything together yet.'
			}
		>
			<AreaLinks line={line} at={area.id} href={`/hq/budgets?season=${season}`} />
			<div className="mb-7 flex flex-wrap items-end gap-4">
				<label className="grid min-w-0 gap-1.5 text-lg font-semibold">
					Season
					<select
						value={season}
						onChange={(event) => router.get('/hq/budgets', { area: area.id, season: event.target.value })}
						className={selectLook}
					>
						{seasons.map((one) => (
							<option key={one.key} value={one.key}>
								{one.name}
							</option>
						))}
					</select>
				</label>
				{can.write && (
					<Button large icon={Plus} onClick={() => setForm({ kind: '', cents: '' })}>
						Write a budget
					</Button>
				)}
			</div>
			{errors.work && !form && !no && (
				<p role="alert" className="mb-5 rounded-2xl bg-tomato-soft p-4 text-lg font-semibold">
					{errors.work}
				</p>
			)}
			{asks.length > 0 && (
				<section className="mb-9">
					<h2 className="mb-3 text-2xl">Wait for a second person</h2>
					<ul className="grid grid-cols-1 gap-3 lg:grid-cols-2">
						{asks.map((one) => (
							<li
								key={one.id}
								aria-label={`${one.area}, ${budgetKinds[one.kind]?.name}`}
								className="grid gap-3 rounded-3xl bg-maize-soft p-5"
							>
								<div className="flex items-center gap-3">
									<Picture name={budgetKinds[one.kind]?.picture ?? 'money'} size={50} />
									<p className="min-w-0 flex-1 text-lg leading-snug">
										<strong className="block text-xl">{one.area}</strong>
										{`${budgetKinds[one.kind]?.name}, by ${one.by}`}
									</p>
									<strong className="text-2xl whitespace-nowrap tabular-nums">{rand(one.cents)}</strong>
								</div>
								{!one.mine && (
									<div className="grid grid-cols-2 gap-2">
										<Button
											large
											icon={Check}
											aria-label={`Yes to the budget of ${one.area}`}
											onClick={() => router.post(`/hq/budgets/${one.id}`, { yes: true }, options)}
										>
											Yes
										</Button>
										<Button
											large
											tone="quiet"
											icon={X}
											aria-label={`No to the budget of ${one.area}`}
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
			{budgets.length > 0 && (
				<section className="mb-9">
					<h2 className="mb-1 text-2xl">{area.name}</h2>
					{time > 0 && time < 100 && (
						<p className="mb-4 flex items-center gap-2 text-lg">
							<span aria-hidden="true" className="h-6 w-1 rounded bg-soil" />
							This line is today.
						</p>
					)}
					<ul className="grid grid-cols-1 gap-4 lg:grid-cols-2">
						{budgets.map((one) => (
							<li key={one.id} className="rounded-[28px] border-2 border-line p-5">
								<div className="mb-3 flex items-center gap-3">
									<Picture name={budgetKinds[one.kind]?.picture ?? 'money'} size={48} />
									<div className="min-w-0 flex-1 text-lg leading-tight">
										<h3 className="text-xl">{budgetKinds[one.kind]?.name}</h3>
										{`${rand(one.used)} of ${rand(one.cents)}`}
									</div>
									<Status kind={word(one.used, one.cents, time)[0]}>
										{word(one.used, one.cents, time)[1]}
									</Status>
								</div>
								<Bar used={one.used} cents={one.cents} time={time} />
								<p className="mt-3 text-lg">
									{one.used > one.cents
										? `${rand(one.used - one.cents)} too much.`
										: `${rand(one.cents - one.used)} left.`}
								</p>
							</li>
						))}
					</ul>
				</section>
			)}
			{below.length > 0 && (
				<section>
					<h2 className="mb-1 text-2xl">Below it</h2>
					{whole && given > 0 && (
						<p className="mb-4 text-lg">
							{given > whole.cents
								? `Together they got ${rand(given - whole.cents)} more than there is.`
								: `${rand(given)} is given out, and ${rand(whole.cents - given)} is not.`}
						</p>
					)}
					<ul className="grid grid-cols-1 gap-3">
						{below.map((one) => (
							<li key={one.id}>
								<Link
									href={`/hq/budgets?area=${one.id}&season=${season}`}
									className="block rounded-3xl border-2 border-line p-4 hover:border-soil"
								>
									<span className="mb-2 flex flex-wrap items-center justify-between gap-2">
										<strong className="text-xl">{one.name}</strong>
										{one.cents ? (
											<Status kind={word(one.used, one.cents, time)[0]}>
												{word(one.used, one.cents, time)[1]}
											</Status>
										) : (
											<Status kind="none">No budget</Status>
										)}
									</span>
									{!!one.cents && <Bar used={one.used} cents={one.cents} time={time} />}
									<span className="mt-2 block text-lg">
										{one.cents ? `${rand(one.used)} of ${rand(one.cents)}` : `${rand(one.used)} spent`}
									</span>
								</Link>
							</li>
						))}
					</ul>
				</section>
			)}
			{form && (
				<Panel title={`Budget for ${area.name}`} onClose={() => setForm(null)}>
					<form
						className="grid gap-5"
						onSubmit={(event) => {
							event.preventDefault();
							router.post(
								'/hq/budgets',
								{ area: area.id, season, kind: form.kind, cents: toCents(form.cents) },
								options,
							);
						}}
					>
						<p className="text-lg">{seasons.find((one) => one.key === season)?.name}</p>
						<Field
							label="How many rand?"
							inputMode="decimal"
							value={form.cents}
							onChange={(event) => setForm({ ...form, cents: event.target.value })}
							error={errors.cents ?? errors.work}
						/>
						<ChoosePicture
							label="For what?"
							all={budgetKinds}
							value={form.kind}
							onChange={(kind) => setForm({ ...form, kind })}
							error={errors.kind}
						/>
						<Button type="submit" large icon={Check}>
							Ask the second person
						</Button>
					</form>
				</Panel>
			)}
			{no && (
				<Panel title="Why not?" onClose={() => setNo(null)}>
					<form
						className="grid gap-5"
						onSubmit={(event) => {
							event.preventDefault();
							router.post(`/hq/budgets/${no.one.id}`, { yes: false, why: no.why }, options);
						}}
					>
						<Field
							label="In a few words"
							value={no.why}
							onChange={(event) => setNo({ ...no, why: event.target.value })}
							error={errors.why ?? errors.work}
						/>
						<Button type="submit" large tone="danger">
							Say no
						</Button>
					</form>
				</Panel>
			)}
		</Office>
	);
}
