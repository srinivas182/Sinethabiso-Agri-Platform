import { Head } from '@inertiajs/react';
import { CircleCheck, CircleX } from 'lucide-react';
import { Logo } from '@/ui/Logo';

export default function Check({
	number,
	lesson,
	month,
}: {
	number: string;
	lesson: string | null;
	month: string | null;
}) {
	const Icon = lesson ? CircleCheck : CircleX;
	return (
		<main className="grid min-h-dvh content-start gap-8 bg-maize p-6">
			<Head title={`Certificate ${number}`} />
			<Logo size={30} />
			<section className="mx-auto w-full max-w-lg rounded-[32px] bg-white p-8 text-center">
				<Icon
					size={92}
					strokeWidth={2.2}
					aria-hidden="true"
					className={`mx-auto ${lesson ? 'text-spinach' : 'text-tomato'}`}
				/>
				<h1 className="mt-4 text-3xl">
					{lesson ? 'This certificate is real' : 'We do not know this certificate'}
				</h1>
				<p className="mt-3 text-xl font-bold tabular-nums">{number}</p>
				{lesson ? (
					<p className="mt-2 text-xl">
						{lesson}, {month}
					</p>
				) : (
					<p className="mt-2 text-xl">Look at the number on the paper again.</p>
				)}
				<p className="mt-5 text-lg text-soil-soft">We never show whose certificate it is.</p>
			</section>
		</main>
	);
}
