import type { PictureName } from '@/art/art';
import { Picture } from './Picture';

export const selectLook =
	'min-h-14 w-full min-w-0 rounded-xl border-2 border-soil-soft bg-white px-3 text-lg font-normal';

/** One of some pictures. */
export function ChoosePicture({
	all,
	value,
	onChange,
	label,
	error,
}: {
	all: Record<string, { name: string; picture: PictureName }>;
	value: string;
	onChange: (key: string) => void;
	label: string;
	error?: string;
}) {
	return (
		<fieldset>
			<legend className="mb-2 text-lg font-semibold">{label}</legend>
			<div className="grid grid-cols-2 gap-2 min-[400px]:grid-cols-3">
				{Object.entries(all).map(([key, one]) => (
					<button
						key={key}
						type="button"
						aria-pressed={value === key}
						onClick={() => onChange(key)}
						className={`flex min-h-22 min-w-0 flex-col items-center justify-center gap-1 rounded-2xl border-3 p-1 text-center leading-tight font-semibold ${value === key ? 'border-spinach bg-spinach-soft' : 'border-line'}`}
					>
						<Picture name={one.picture} size={42} />
						{one.name}
					</button>
				))}
			</div>
			{error && (
				<p role="alert" className="mt-2 text-lg font-semibold text-tomato-dark">
					{error}
				</p>
			)}
		</fieldset>
	);
}
