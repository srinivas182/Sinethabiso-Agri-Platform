import { X } from 'lucide-react';
import { type ReactNode, useEffect, useId, useRef } from 'react';

/** A question or a small task in front of the page. From below on a phone, in the middle on a computer. */
export function Panel({
	title,
	onClose,
	children,
}: {
	title: string;
	onClose: () => void;
	children: ReactNode;
}) {
	const ref = useRef<HTMLDialogElement>(null);
	const id = useId();
	useEffect(() => {
		const dialog = ref.current;
		dialog?.showModal?.();
		return () => dialog?.close?.();
	}, []);
	return (
		<dialog
			ref={ref}
			aria-labelledby={id}
			onCancel={(event) => {
				event.preventDefault();
				onClose();
			}}
			className="mx-auto mt-auto mb-0 w-full max-w-none rounded-t-3xl p-6 text-soil sm:my-auto sm:max-w-lg sm:rounded-3xl sm:p-8"
		>
			<div className="mb-4 flex items-start justify-between gap-4">
				<h2 id={id} className="text-2xl">
					{title}
				</h2>
				<button
					type="button"
					onClick={onClose}
					aria-label="Close"
					className="-mt-1.5 -mr-2 grid size-11 flex-none place-items-center rounded-xl hover:bg-mist"
				>
					<X size={24} aria-hidden="true" />
				</button>
			</div>
			{children}
		</dialog>
	);
}
