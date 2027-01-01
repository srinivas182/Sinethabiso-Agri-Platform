import { Check, Minus, Plus } from 'lucide-react';
import { kindPictures } from '@/lib/farmers';
import { Face } from './Face';
import { Picture } from './Picture';

/** Touch every picture that fits. */
export function KindChooser({
	kinds,
	chosen,
	name,
	onChange,
}: {
	kinds: string[];
	chosen: string[];
	name: (kind: string) => string;
	onChange: (kinds: string[]) => void;
}) {
	return (
		<div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
			{kinds.map((kind) => {
				const on = chosen.includes(kind);
				return (
					<label
						key={kind}
						className="relative flex min-h-38 cursor-pointer flex-col items-center justify-center gap-2 rounded-3xl border-4 border-line p-2 text-center font-field text-lg font-bold leading-tight has-checked:border-spinach has-checked:bg-spinach-soft has-focus-visible:outline-3 has-focus-visible:outline-water has-focus-visible:outline-offset-3"
					>
						<input
							type="checkbox"
							checked={on}
							onChange={() => onChange(on ? chosen.filter((one) => one !== kind) : [...chosen, kind])}
							className="absolute inset-0 cursor-pointer opacity-0"
						/>
						<Picture name={kindPictures[kind] ?? 'spinach'} size={74} />
						{name(kind)}
						{on && (
							<span className="absolute top-2 right-2 grid size-8 place-items-center rounded-full bg-spinach text-white">
								<Check size={20} strokeWidth={3.4} aria-hidden="true" />
							</span>
						)}
					</label>
				);
			})}
		</div>
	);
}

export function FaceChooser({
	amount,
	chosen,
	onChoose,
}: {
	amount: number;
	chosen: number;
	onChoose: (face: number) => void;
}) {
	return (
		<div className="flex flex-wrap gap-3">
			{Array.from({ length: amount }, (_, n) => n).map((n) => (
				<button
					key={n}
					type="button"
					aria-pressed={chosen === n}
					aria-label={`Face ${n + 1}`}
					onClick={() => onChoose(n)}
					className={`rounded-full border-4 p-0.5 ${chosen === n ? 'border-soil' : 'border-transparent'}`}
				>
					<Face face={n} size={66} />
				</button>
			))}
		</div>
	);
}

/** A number with minus and plus, so that nobody has to open a keyboard. */
export function Stepper({
	label,
	value,
	onChange,
}: {
	label: string;
	value: number | null;
	onChange: (value: number) => void;
}) {
	const round = 'grid size-14 flex-none place-items-center rounded-full bg-mist disabled:opacity-40';
	return (
		<fieldset className="flex items-center gap-3">
			<legend className="sr-only">{label}</legend>
			<span aria-hidden="true" className="min-w-24 flex-1 text-lg font-semibold">
				{label}
			</span>
			<button
				type="button"
				aria-label={`${label}: one less`}
				disabled={!value}
				onClick={() => onChange(Math.max(0, (value ?? 0) - 1))}
				className={round}
			>
				<Minus size={26} strokeWidth={2.8} aria-hidden="true" />
			</button>
			<output className="w-9 text-center text-3xl font-bold tabular-nums">{value ?? 0}</output>
			<button
				type="button"
				aria-label={`${label}: one more`}
				onClick={() => onChange(Math.min(50, (value ?? 0) + 1))}
				className={round}
			>
				<Plus size={26} strokeWidth={2.8} aria-hidden="true" />
			</button>
		</fieldset>
	);
}
