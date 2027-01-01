import { Link, router, useForm } from '@inertiajs/react';
import { ChevronRight, Plus, Users } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { Office } from '@/layouts/Office';
import { type Area, type Level, levels } from '@/lib/roles';
import { Button } from '@/ui/Button';
import { Field } from '@/ui/Field';
import { Panel } from '@/ui/Panel';
import { Status } from '@/ui/Status';

interface Props {
	area: Area;
	line: Area[];
	below: (Area & { inside: number; people: number })[];
	levelBelow: Level | null;
	suggestions: string[];
}
const counted = (n: number, level: Level) => `${n} ${n === 1 ? levels[level].one : levels[level].many}`;
const next: Partial<Record<Level, Level>> = { nation: 'province', province: 'region', region: 'ward' };

function AddAreas({
	area,
	level,
	start,
	onClose,
}: {
	area: Area;
	level: Level;
	start: string;
	onClose: () => void;
}) {
	const form = useForm({ names: start });
	const amount = form.data.names.split('\n').filter((name) => name.trim()).length;
	const send = (event: FormEvent) => {
		event.preventDefault();
		form.post(`/hq/areas/${area.id}`, { preserveScroll: true, onSuccess: onClose });
	};
	return (
		<Panel title={`Add ${levels[level].many} in ${area.name}`} onClose={onClose}>
			<form onSubmit={send} noValidate>
				<label htmlFor="names" className="mb-2 block text-lg">
					One name on each line. You can paste a whole list from a spreadsheet.
				</label>
				<textarea
					id="names"
					rows={9}
					value={form.data.names}
					onChange={(event) => form.setData('names', event.target.value)}
					aria-invalid={form.errors.names ? true : undefined}
					className="w-full rounded-xl border-2 border-soil-soft p-4 text-lg leading-relaxed"
				/>
				{form.errors.names && (
					<p role="alert" className="mt-2 font-semibold text-tomato-dark">
						{form.errors.names}
					</p>
				)}
				<Button type="submit" large busy={form.processing} disabled={amount === 0} className="mt-4">
					{form.processing ? 'One moment' : amount === 0 ? 'Add' : `Add ${counted(amount, level)}`}
				</Button>
			</form>
		</Panel>
	);
}

function ChangeArea({ area, onClose }: { area: Area; onClose: () => void }) {
	const form = useForm({ name: area.name });
	const [problem, setProblem] = useState('');
	const send = (event: FormEvent) => {
		event.preventDefault();
		form.put(`/hq/areas/${area.id}`, { preserveScroll: true, onSuccess: onClose });
	};
	return (
		<Panel title={area.name} onClose={onClose}>
			<form onSubmit={send} noValidate className="grid gap-5">
				<Field
					label="Name"
					value={form.data.name}
					onChange={(event) => form.setData('name', event.target.value)}
					error={form.errors.name}
				/>
				<Button type="submit" className="min-h-13 justify-self-start" busy={form.processing}>
					Save the name
				</Button>
			</form>
			{area.level !== 'nation' && (
				<div className="mt-7 border-line border-t-2 pt-5">
					<p className="mb-3 text-lg">
						{area.closed
							? 'This area is closed. Its history is still here.'
							: 'A closed area takes no new work. Nothing is erased.'}
					</p>
					{problem && (
						<p role="alert" className="mb-3 font-semibold text-tomato-dark">
							{problem}
						</p>
					)}
					<Button
						tone="quiet"
						className="min-h-13"
						onClick={() =>
							router.put(
								`/hq/areas/${area.id}`,
								{ closed: !area.closed },
								{
									preserveScroll: true,
									onSuccess: onClose,
									onError: (errors) => setProblem(Object.values(errors)[0] ?? ''),
								},
							)
						}
					>
						{area.closed ? 'Open it again' : 'Close this area'}
					</Button>
				</div>
			)}
		</Panel>
	);
}

export default function Areas({ area, line, below, levelBelow, suggestions }: Props) {
	const [open, setOpen] = useState<'add' | 'change' | null>(null);
	const inner = levelBelow ? next[levelBelow] : undefined;
	return (
		<Office
			title={area.name}
			lead={levelBelow ? `${counted(below.length, levelBelow)} here.` : 'This is a ward, the smallest area.'}
		>
			<nav aria-label="Where you are" className="-mt-3 mb-5 flex flex-wrap items-center text-lg">
				{line.slice(0, -1).map((one) => (
					<span key={one.id} className="flex items-center">
						<Link
							href={`/hq/areas/${one.id}`}
							className="flex min-h-11 items-center px-1 font-semibold underline underline-offset-4"
						>
							{one.name}
						</Link>
						<ChevronRight size={20} aria-hidden="true" />
					</span>
				))}
				{line.length > 1 && <span className="px-1">{area.name}</span>}
			</nav>
			<div className="mb-6 flex flex-wrap gap-3">
				{levelBelow && !area.closed && (
					<Button large icon={Plus} onClick={() => setOpen('add')}>
						Add {levels[levelBelow].many}
					</Button>
				)}
				<Button large tone="quiet" onClick={() => setOpen('change')}>
					Change
				</Button>
				{area.closed && <Status kind="none">Closed</Status>}
			</div>
			{suggestions.length > 0 && (
				<div className="flex flex-wrap items-center justify-between gap-4 rounded-3xl bg-maize p-6">
					<div>
						<h2 className="text-2xl">Start with the 9 provinces?</h2>
						<p className="mt-1 text-lg">You can take out the ones you do not need.</p>
					</div>
					<Button large tone="strong" onClick={() => setOpen('add')}>
						Show me the list
					</Button>
				</div>
			)}
			<ul className="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
				{below.map((one) => (
					<li key={one.id}>
						<Link
							href={`/hq/areas/${one.id}`}
							className={`furrows flex min-h-36 flex-col rounded-3xl p-5 ${one.closed ? 'bg-line' : 'bg-spinach-soft hover:bg-[#c3e8d1]'}`}
						>
							<h2 className="flex items-start justify-between gap-2 text-2xl">
								{one.name}
								<ChevronRight size={26} aria-hidden="true" className="flex-none" />
							</h2>
							<p className="mt-auto flex flex-wrap gap-x-5 pt-4 text-lg">
								{one.closed ? (
									'Closed'
								) : (
									<>
										{inner && <span>{counted(one.inside, inner)}</span>}
										<span className="flex items-center gap-1.5">
											<Users size={20} aria-hidden="true" />
											{one.people} {one.people === 1 ? 'person' : 'people'}
										</span>
									</>
								)}
							</p>
						</Link>
					</li>
				))}
			</ul>
			<Link
				href={`/hq/people?area=${area.id}`}
				className="mt-7 inline-flex min-h-12 items-center gap-2.5 text-lg font-semibold underline underline-offset-4"
			>
				<Users size={22} aria-hidden="true" />
				Who works in {area.name}
			</Link>
			{open === 'add' && levelBelow && (
				<AddAreas
					area={area}
					level={levelBelow}
					start={suggestions.join('\n')}
					onClose={() => setOpen(null)}
				/>
			)}
			{open === 'change' && <ChangeArea area={area} onClose={() => setOpen(null)} />}
		</Office>
	);
}
