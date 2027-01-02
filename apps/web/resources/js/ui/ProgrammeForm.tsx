import { router } from '@inertiajs/react';
import { Check, Search } from 'lucide-react';
import { useState } from 'react';
import type { ProgrammeForm as Form, Programme } from '@/lib/funders';
import { Button } from './Button';
import { Field } from './Field';

const goals = [
	['farmers', 'Farmers reached'],
	['women', 'Women, of 100'],
	['young', 'Younger than 35, of 100'],
	['trained', 'Heard a lesson, of 100'],
	['kg', 'Kilos of food'],
	['paid', 'Rand paid to farmers'],
] as const;

/** Name, time, places and what was agreed. */
export function ProgrammeForm({
	form,
	programme,
	areaIds = [],
	peopleIds = [],
	onDone,
}: {
	form: Form;
	programme?: Programme;
	areaIds?: string[];
	peopleIds?: string[];
	onDone?: () => void;
}) {
	const [data, setData] = useState({
		name: programme?.name ?? '',
		funder: programme?.funder ?? '',
		about: programme?.about ?? '',
		from: programme?.from ?? '',
		to: programme?.to ?? '',
		areas: areaIds,
		people: peopleIds,
		closed: programme?.closed ?? false,
	});
	const [wanted, setWanted] = useState<Record<string, string>>(
		Object.fromEntries(Object.entries(programme?.goals ?? {}).map(([key, n]) => [key, String(n)])),
	);
	const [errors, setErrors] = useState<Record<string, string>>({});
	const [look, setLook] = useState('');
	const first = (start: string) => Object.entries(errors).find(([key]) => key.startsWith(start))?.[1];
	const turn = (list: string[], id: string) =>
		list.includes(id) ? list.filter((one) => one !== id) : [...list, id];
	const shown = form.areas
		.filter((one) => data.areas.includes(one.id) || one.name.toLowerCase().includes(look.toLowerCase()))
		.slice(0, 40);
	return (
		<form
			className="grid gap-5"
			onSubmit={(event) => {
				event.preventDefault();
				const all = {
					...data,
					about: data.about || null,
					goals: Object.fromEntries(Object.entries(wanted).filter(([, n]) => n !== '')),
				};
				const then = { onError: setErrors, onSuccess: onDone };
				if (programme) router.put(`/hq/funders/${programme.id}`, all, { ...then, preserveScroll: true });
				else router.post('/hq/funders', all, then);
			}}
		>
			<Field
				label="Name of the programme"
				value={data.name}
				onChange={(event) => setData({ ...data, name: event.target.value })}
				error={errors.name}
			/>
			<Field
				label="Who pays for it?"
				value={data.funder}
				onChange={(event) => setData({ ...data, funder: event.target.value })}
				error={errors.funder}
			/>
			<Field
				label="What is it about?"
				value={data.about}
				onChange={(event) => setData({ ...data, about: event.target.value })}
				error={errors.about}
				help="One sentence for the first page."
			/>
			<div className="grid gap-5 sm:grid-cols-2">
				<Field
					label="First day"
					type="date"
					value={data.from}
					onChange={(event) => setData({ ...data, from: event.target.value })}
					error={errors.from}
				/>
				<Field
					label="Last day"
					type="date"
					value={data.to}
					onChange={(event) => setData({ ...data, to: event.target.value })}
					error={errors.to}
				/>
			</div>
			<fieldset>
				<legend className="mb-2 text-lg font-semibold">Where?</legend>
				{form.areas.length > 12 && (
					<label className="relative mb-3 block">
						<span className="sr-only">Look for a place</span>
						<Search size={22} aria-hidden="true" className="absolute top-1/2 left-4 -translate-y-1/2" />
						<input
							value={look}
							onChange={(event) => setLook(event.target.value)}
							className="min-h-13 w-full rounded-xl border-2 border-soil-soft pl-12 text-lg"
						/>
					</label>
				)}
				<div className="flex flex-wrap gap-2">
					{shown.map((one) => {
						const on = data.areas.includes(one.id);
						return (
							<button
								key={one.id}
								type="button"
								aria-pressed={on}
								onClick={() => setData({ ...data, areas: turn(data.areas, one.id) })}
								className={`min-h-12 rounded-xl border-2 px-3.5 text-lg font-semibold ${on ? 'border-soil bg-soil text-white' : 'border-line'}`}
							>
								{one.name}
							</button>
						);
					})}
				</div>
				{first('areas') && (
					<p role="alert" className="mt-2 font-semibold text-tomato-dark">
						{first('areas')}
					</p>
				)}
			</fieldset>
			<fieldset className="grid grid-cols-1 gap-4 min-[420px]:grid-cols-2">
				<legend className="mb-2 text-lg font-semibold">What was agreed? Leave empty what was not</legend>
				{goals.map(([key, name]) => (
					<Field
						key={key}
						label={name}
						inputMode="numeric"
						value={wanted[key] ?? ''}
						onChange={(event) => setWanted({ ...wanted, [key]: event.target.value.replace(/\D/g, '') })}
						error={errors[`goals.${key}`]}
					/>
				))}
			</fieldset>
			{form.people.length > 0 && (
				<fieldset>
					<legend className="mb-2 text-lg font-semibold">Who may sign in and look?</legend>
					<div className="flex flex-wrap gap-2">
						{form.people.map((one) => {
							const on = data.people.includes(one.id);
							return (
								<button
									key={one.id}
									type="button"
									aria-pressed={on}
									onClick={() => setData({ ...data, people: turn(data.people, one.id) })}
									className={`min-h-12 rounded-xl border-2 px-3.5 text-lg font-semibold ${on ? 'border-soil bg-soil text-white' : 'border-line'}`}
								>
									{one.name}
								</button>
							);
						})}
					</div>
				</fieldset>
			)}
			<Button type="submit" large icon={Check}>
				Save
			</Button>
		</form>
	);
}
