import { router } from '@inertiajs/react';
import { Camera } from 'lucide-react';
import { useState } from 'react';

/** Food with a real photo sells better. */
export function PhotoForBuyers({ number }: { number: string }) {
	const [problem, setProblem] = useState('');
	const [busy, setBusy] = useState(false);
	return (
		<div className="print:hidden">
			<label className="flex min-h-15 cursor-pointer items-center justify-center gap-3 rounded-2xl border-3 border-dashed border-soil bg-white px-4 text-lg font-semibold has-focus-visible:outline-3 has-focus-visible:outline-water">
				<Camera size={26} aria-hidden="true" className="flex-none" />
				{busy ? 'One moment' : 'Photo for the buyers'}
				<input
					type="file"
					accept="image/*"
					capture="environment"
					className="sr-only"
					onChange={(event) => {
						const photo = event.target.files?.[0];
						if (photo)
							router.post(
								`/hq/market/loads/${number}/photo`,
								{ photo },
								{
									preserveScroll: true,
									onStart: () => setBusy(true),
									onFinish: () => setBusy(false),
									onSuccess: () => setProblem(''),
									onError: (errors) => setProblem(Object.values(errors)[0] ?? ''),
								},
							);
					}}
				/>
			</label>
			{problem && (
				<p role="alert" className="mt-2 font-semibold text-tomato-dark">
					{problem}
				</p>
			)}
		</div>
	);
}
