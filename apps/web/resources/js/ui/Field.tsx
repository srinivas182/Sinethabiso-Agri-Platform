import { Eye, EyeOff, TriangleAlert } from 'lucide-react';
import { type InputHTMLAttributes, useId, useState } from 'react';

interface Props extends InputHTMLAttributes<HTMLInputElement> {
	label: string;
	help?: string;
	error?: string;
	secret?: boolean;
}

/** One question with its answer. The help and the problem are read aloud together with the question. */
export function Field({ label, help, error, secret, ...input }: Props) {
	const id = useId();
	const [shown, setShown] = useState(false);
	const Icon = shown ? EyeOff : Eye;
	return (
		<div>
			<label htmlFor={id} className="mb-1.5 block text-lg font-semibold">
				{label}
			</label>
			<div className="relative">
				<input
					{...input}
					id={id}
					type={secret && !shown ? 'password' : secret ? 'text' : input.type}
					aria-invalid={error ? true : undefined}
					aria-describedby={`${id}-help`}
					className={`min-h-14 w-full rounded-xl border-2 bg-white px-4 text-lg placeholder:text-soil-soft ${secret ? 'pr-14' : ''} ${error ? 'border-tomato' : 'border-soil-soft'}`}
				/>
				{secret && (
					<button
						type="button"
						onClick={() => setShown(!shown)}
						aria-label={shown ? 'Hide what I write' : 'Show what I write'}
						className="absolute inset-y-1 right-1 grid w-12 place-items-center rounded-lg text-soil-soft hover:bg-mist"
					>
						<Icon size={22} aria-hidden="true" />
					</button>
				)}
			</div>
			<div id={`${id}-help`}>
				{error ? (
					<p role="alert" className="mt-2 flex gap-2 font-semibold text-tomato-dark">
						<TriangleAlert size={20} aria-hidden="true" className="mt-0.5 flex-none" />
						{error}
					</p>
				) : (
					help && <p className="mt-1.5 text-soil-soft">{help}</p>
				)}
			</div>
		</div>
	);
}
