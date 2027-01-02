import { useId } from 'react';

/** Some sentences. */
export function Words({
	label,
	value,
	onChange,
	error,
	rows = 4,
}: {
	label: string;
	value: string;
	onChange: (value: string) => void;
	error?: string;
	rows?: number;
}) {
	const id = useId();
	return (
		<div>
			<label htmlFor={id} className="mb-1.5 block text-lg font-semibold">
				{label}
			</label>
			<textarea
				id={id}
				rows={rows}
				value={value}
				onChange={(event) => onChange(event.target.value)}
				aria-invalid={error ? true : undefined}
				className={`w-full rounded-xl border-2 bg-white p-4 text-lg ${error ? 'border-tomato' : 'border-soil-soft'}`}
			/>
			{error && (
				<p role="alert" className="mt-1 text-lg font-semibold text-tomato-dark">
					{error}
				</p>
			)}
		</div>
	);
}
