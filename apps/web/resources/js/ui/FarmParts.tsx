import { router } from '@inertiajs/react';
import { Camera, Check } from 'lucide-react';
import { type ReactNode, useState } from 'react';

/** Shows the first problem of an answer, and closes when it is saved. */
export function useSend(onClose: () => void) {
	const [errors, setErrors] = useState<Record<string, string>>({});
	const [busy, setBusy] = useState(false);
	const send = (url: string, data: Record<string, unknown>, method: 'post' | 'put' = 'post') =>
		router[method](url, data as never, {
			preserveScroll: true,
			forceFormData: Object.values(data).some((one) => one instanceof File),
			onStart: () => setBusy(true),
			onFinish: () => setBusy(false),
			onSuccess: onClose,
			onError: setErrors,
		});
	return { errors, busy, send };
}
export const Choice = ({
	on,
	onClick,
	children,
	label,
}: {
	on: boolean;
	onClick: () => void;
	children: ReactNode;
	label?: string;
}) => (
	<button
		type="button"
		aria-pressed={on}
		aria-label={label}
		onClick={onClick}
		className={`flex min-h-28 flex-col items-center justify-center gap-1.5 rounded-3xl border-4 p-2 text-center font-bold leading-tight ${on ? 'border-spinach bg-spinach-soft' : 'border-line bg-white'}`}
	>
		{children}
	</button>
);

/** One touch opens the camera. */
export const PhotoButton = ({
	photo,
	onChange,
	children,
}: {
	photo: File | null;
	onChange: (photo: File | null) => void;
	children: string;
}) => (
	<label className="flex min-h-14 cursor-pointer items-center justify-center gap-3 rounded-xl bg-soil px-4 text-lg font-semibold text-white has-focus-visible:outline-3 has-focus-visible:outline-water">
		{photo ? <Check size={24} aria-hidden="true" /> : <Camera size={24} aria-hidden="true" />}
		{photo ? 'The photo is ready' : children}
		<input
			type="file"
			accept="image/*"
			capture="environment"
			className="sr-only"
			onChange={(event) => onChange(event.target.files?.[0] ?? null)}
		/>
	</label>
);
