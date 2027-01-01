import { Link, usePage } from '@inertiajs/react';
import { Check, Plus } from 'lucide-react';
import { type ReactNode, useState } from 'react';
import { type PictureName, pictures } from '@/art/art';
import { kindNames, kindPictures } from '@/lib/farmers';
import { months } from '@/lib/training';
import { Picture } from './Picture';

/** Days, lessons and advice. Each person only sees what is for them. */
export function TrainingTabs() {
	const { props, url } = usePage<{ may: string[] }>();
	const path = url.split('?')[0] ?? '';
	const office = props.may.includes('farmers.see') || props.may.includes('training.write');
	const tabs = [
		office && ['/hq/training', 'Training days'],
		['/hq/training/lessons', 'Lessons'],
		props.may.includes('lessons.manage') && ['/hq/training/advice', 'Advice'],
	].filter(Boolean) as [string, string][];
	if (tabs.length < 2) return null;
	return (
		<nav aria-label="Training" className="mb-6 flex flex-wrap gap-2.5">
			{tabs.map(([href, name]) => (
				<Link
					key={href}
					href={href}
					aria-current={path === href ? 'page' : undefined}
					className={`inline-flex min-h-12 items-center rounded-xl px-5 text-lg font-semibold ${path === href ? 'bg-soil text-white' : 'bg-mist hover:bg-line'}`}
				>
					{name}
				</Link>
			))}
		</nav>
	);
}

export function PlusLink({ href, children }: { href: string; children: ReactNode }) {
	return (
		<Link
			href={href}
			className="inline-flex min-h-16 items-center justify-center gap-2.5 rounded-2xl bg-main px-7 text-xl font-semibold text-on-main hover:bg-main-dark hover:text-white"
		>
			<Plus size={28} strokeWidth={2.8} aria-hidden="true" />
			{children}
		</Link>
	);
}

/** Every drawing, to choose one. */
export function PictureChooser({
	label,
	value,
	onChange,
}: {
	label: string;
	value: PictureName;
	onChange: (name: PictureName) => void;
}) {
	const [open, setOpen] = useState(false);
	return (
		<div className="relative flex-none">
			<button
				type="button"
				aria-label={`${label}: choose a picture`}
				aria-expanded={open}
				onClick={() => setOpen(!open)}
				className="grid size-20 place-items-center rounded-2xl border-2 border-soil-soft bg-white"
			>
				<Picture name={value} size={58} />
			</button>
			{open && (
				<div className="absolute z-20 mt-2 grid max-h-72 w-66 grid-cols-4 gap-1 overflow-y-auto rounded-2xl border-2 border-soil bg-white p-1.5">
					{(Object.keys(pictures) as PictureName[]).map((name) => (
						<button
							key={name}
							type="button"
							aria-label={name}
							aria-pressed={name === value}
							onClick={() => {
								onChange(name);
								setOpen(false);
							}}
							className={`grid size-14 place-items-center rounded-xl ${name === value ? 'bg-maize' : 'hover:bg-mist'}`}
						>
							<Picture name={name} size={44} />
						</button>
					))}
				</div>
			)}
		</div>
	);
}

function Chips<T extends string | number>({
	legend,
	empty,
	all,
	chosen,
	onChange,
	show,
}: {
	legend: string;
	empty: string;
	all: T[];
	chosen: T[];
	onChange: (chosen: T[]) => void;
	show: (one: T) => ReactNode;
}) {
	return (
		<fieldset>
			<legend className="mb-2 text-lg font-semibold">
				{legend} <span className="font-normal">{chosen.length === 0 && `(${empty})`}</span>
			</legend>
			<div className="flex flex-wrap gap-2">
				{all.map((one) => {
					const on = chosen.includes(one);
					return (
						<label
							key={one}
							className={`inline-flex min-h-12 cursor-pointer items-center gap-2 rounded-xl border-2 px-3 font-semibold has-focus-visible:outline-3 has-focus-visible:outline-water ${on ? 'border-spinach bg-spinach-soft' : 'border-line bg-white'}`}
						>
							<input
								type="checkbox"
								checked={on}
								onChange={() => onChange(on ? chosen.filter((other) => other !== one) : [...chosen, one])}
								className="sr-only"
							/>
							{on && <Check size={18} strokeWidth={3.2} aria-hidden="true" />}
							{show(one)}
						</label>
					);
				})}
			</div>
		</fieldset>
	);
}

export const FarmChips = ({
	kinds,
	chosen,
	onChange,
}: {
	kinds: string[];
	chosen: string[];
	onChange: (farms: string[]) => void;
}) => (
	<Chips
		legend="For farmers with"
		empty="everybody"
		all={kinds}
		chosen={chosen}
		onChange={onChange}
		show={(kind) => (
			<>
				<Picture name={kindPictures[kind] ?? 'spinach'} size={28} />
				{kindNames[kind]}
			</>
		)}
	/>
);
export const MonthChips = ({
	chosen,
	onChange,
	legend = 'In these months',
	empty = 'the whole year',
}: {
	legend?: string;
	empty?: string;
	chosen: number[];
	onChange: (months: number[]) => void;
}) => (
	<Chips
		legend={legend}
		empty={empty}
		all={months.map((_, n) => n + 1)}
		chosen={chosen}
		onChange={onChange}
		show={(month) => months[month - 1]}
	/>
);
