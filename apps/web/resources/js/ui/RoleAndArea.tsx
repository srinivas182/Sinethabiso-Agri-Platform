import { Check, ChevronRight, LoaderCircle, ShieldCheck } from 'lucide-react';
import { useEffect, useState } from 'react';
import { type Product, products } from '@/lib/products';
import { type Area, levels, order, type Role, roleIcons } from '@/lib/roles';

/** Every role with its picture and one sentence. Nobody has to know what a permission is. */
export function RoleChooser({
	roles,
	chosen,
	onChoose,
}: {
	roles: Role[];
	chosen: string;
	onChoose: (role: string) => void;
}) {
	const groups = [...new Set(roles.map((role) => role.product))];
	return (
		<div className="grid gap-7">
			{groups.map((group: Product) => (
				<fieldset key={group}>
					<legend className="mb-2.5 text-lg font-semibold">
						{group === 'shared' ? 'Office and control' : products[group].name}
					</legend>
					<div className="grid gap-2.5 sm:grid-cols-2">
						{roles
							.filter((role) => role.product === group)
							.map((role) => {
								const Icon = roleIcons[role.key];
								return (
									<label
										key={role.key}
										className="relative flex min-h-20 cursor-pointer items-center gap-3.5 rounded-2xl border-2 border-line p-3 hover:bg-mist has-checked:border-soil has-checked:bg-mist has-focus-visible:outline-3 has-focus-visible:outline-water has-focus-visible:outline-offset-3"
									>
										<input
											type="radio"
											name="role"
											value={role.key}
											checked={chosen === role.key}
											onChange={() => onChoose(role.key)}
											className="absolute inset-0 cursor-pointer opacity-0"
										/>
										<span
											className={`grid size-12 flex-none place-items-center rounded-xl ${products[role.product].tile}`}
										>
											{Icon && <Icon size={25} aria-hidden="true" />}
										</span>
										<span className="flex-1 leading-snug">
											<span className="block text-lg font-semibold">{role.name}</span>
											{role.sentence}
											{role.sensitive && (
												<span className="mt-0.5 flex items-center gap-1.5 text-soil-soft">
													<ShieldCheck size={17} aria-hidden="true" className="flex-none" />
													Signs in with a second step
												</span>
											)}
										</span>
										{chosen === role.key && (
											<Check size={26} strokeWidth={3} aria-hidden="true" className="flex-none" />
										)}
									</label>
								);
							})}
					</div>
				</fieldset>
			))}
		</div>
	);
}

interface Here {
	line: Area[];
	below: Area[];
}

/** From wide to small, one short list at a time. A role that needs a ward can also be given for a whole region. */
export function AreaChooser({
	starts,
	smallest,
	chosen,
	onChoose,
	only: onlyLevel,
}: {
	starts: Pick<Area, 'id' | 'name' | 'level'>[];
	smallest: Role['level'];
	chosen: Pick<Area, 'id' | 'name'> | null;
	onChoose: (area: Area | null) => void;
	/** For a thing that lives in one ward: then a whole region cannot be chosen. */
	only?: Role['level'];
}) {
	const [at, setAt] = useState<string | null>(starts.length === 1 ? (starts[0]?.id ?? null) : null);
	const [here, setHere] = useState<Here | null>(null);
	const [failed, setFailed] = useState(false);

	useEffect(() => {
		if (!at) return setHere(null);
		const stop = new AbortController();
		setFailed(false);
		fetch(`/hq/areas/choose?in=${at}`, { headers: { Accept: 'application/json' }, signal: stop.signal })
			.then((answer) => (answer.ok ? answer.json() : Promise.reject()))
			.then(setHere)
			.catch(() => !stop.signal.aborted && setFailed(true));
		return () => stop.abort();
	}, [at]);

	const now = here?.line.at(-1);
	// A ward manager has one ward: then there is nothing to choose.
	const only = starts.length === 1 && starts[0]?.level === smallest ? now : undefined;
	// biome-ignore lint/correctness/useExhaustiveDependencies: once, when the only area has arrived
	useEffect(() => {
		if (only) onChoose(only);
	}, [only]);
	const fits = (level: Area['level']) =>
		(!onlyLevel || level === onlyLevel) && order.indexOf(level) <= order.indexOf(smallest);
	const startPlaces = starts.map((start) => start.id);
	const firstAllowed = here?.line.findIndex((area) => startPlaces.includes(area.id)) ?? 0;
	const row =
		'flex min-h-14 w-full items-center gap-3 rounded-xl border-2 px-4 text-left text-lg font-semibold hover:bg-mist';

	return (
		<div className="grid gap-4">
			{here && !only && (
				<nav aria-label="Where you are" className="flex flex-wrap items-center gap-1 text-lg">
					{starts.length > 1 && (
						<button
							type="button"
							onClick={() => setAt(null)}
							className="min-h-11 rounded-lg px-2 font-semibold underline underline-offset-4"
						>
							Your areas
						</button>
					)}
					{here.line.slice(Math.max(0, firstAllowed)).map((area, n, line) => (
						<span key={area.id} className="flex items-center gap-1">
							{(n > 0 || starts.length > 1) && <ChevronRight size={20} aria-hidden="true" />}
							<button
								type="button"
								aria-current={n === line.length - 1 ? 'location' : undefined}
								onClick={() => setAt(area.id)}
								className={`min-h-11 rounded-lg px-2 ${n === line.length - 1 ? 'font-bold' : 'underline underline-offset-4'}`}
							>
								{area.name}
							</button>
						</span>
					))}
				</nav>
			)}
			{failed && (
				<p role="alert" className="font-semibold text-tomato-dark">
					The list did not arrive. Look at your network and choose again.
				</p>
			)}
			{at && !here && !failed && (
				<p className="flex items-center gap-3 text-lg">
					<LoaderCircle size={24} aria-hidden="true" className="motion-safe:animate-spin" /> One moment
				</p>
			)}
			{now && fits(now.level) && (
				<button
					type="button"
					aria-pressed={chosen?.id === now.id}
					onClick={() => onChoose(now)}
					className={`${row} ${chosen?.id === now.id ? 'border-soil bg-maize hover:bg-maize' : 'border-soil'}`}
				>
					<span className="flex-1">{now.level === 'ward' ? now.name : `All of ${now.name}`}</span>
					{chosen?.id === now.id && <Check size={26} strokeWidth={3} aria-hidden="true" />}
				</button>
			)}
			<ul className="grid max-h-[420px] gap-2 overflow-y-auto p-1 sm:grid-cols-2">
				{(at ? (here?.below ?? []) : (starts as Area[]))
					.filter((area) => order.indexOf(area.level) <= order.indexOf(smallest))
					.map((area) => {
						const last = area.level === smallest;
						const on = chosen?.id === area.id;
						return (
							<li key={area.id}>
								<button
									type="button"
									aria-pressed={last ? on : undefined}
									onClick={() => {
										if (last) onChoose(area);
										else {
											onChoose(null);
											setAt(area.id);
										}
									}}
									className={`${row} ${on ? 'border-soil bg-maize hover:bg-maize' : 'border-line'}`}
								>
									<span className="flex-1">{area.name}</span>
									{last ? (
										on && <Check size={26} strokeWidth={3} aria-hidden="true" />
									) : (
										<ChevronRight size={24} aria-hidden="true" />
									)}
								</button>
							</li>
						);
					})}
			</ul>
			{here && here.below.length === 0 && now && now.level !== smallest && (
				<p className="text-soil-soft">
					There are no {levels[order[order.indexOf(now.level) + 1] ?? 'ward'].many} here yet.
				</p>
			)}
		</div>
	);
}
