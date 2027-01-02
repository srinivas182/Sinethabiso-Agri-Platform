import { Head, Link, router } from '@inertiajs/react';
import { Check } from 'lucide-react';
import { useState } from 'react';
import { rand } from '@/lib/money';
import { Button } from '@/ui/Button';
import { Picture } from '@/ui/Picture';

/** Stands where the page of a licensed service will be. It says so, so that nobody thinks that money moved. */
export default function PayExample({
	id,
	cents,
	number,
	order,
	paid,
}: {
	id: string;
	cents: number;
	number: string;
	order: string;
	paid: boolean;
}) {
	const [busy, setBusy] = useState(false);
	return (
		<main className="grid min-h-dvh place-items-center bg-water-soft p-4">
			<Head title="Pay, an example" />
			<section className="grid w-full max-w-md justify-items-center gap-4 rounded-[32px] bg-white p-7 text-center">
				<p className="w-full rounded-2xl bg-maize p-3 text-lg font-bold">
					This is an example. No money moves.
				</p>
				<Picture name="money" size={96} />
				<h1 className="text-2xl">{`Order ${number}`}</h1>
				<p className="text-[52px] leading-none font-bold tabular-nums">{rand(cents)}</p>
				{paid ? (
					<p className="text-xl font-semibold">It is paid already.</p>
				) : (
					<Button
						large
						icon={Check}
						busy={busy}
						className="w-full"
						onClick={() =>
							router.post(
								`/shop/pay/${id}`,
								{},
								{ onStart: () => setBusy(true), onFinish: () => setBusy(false) },
							)
						}
					>
						Pay as an example
					</Button>
				)}
				<Link
					href={`/shop/orders/${order}`}
					className="inline-flex min-h-12 items-center text-lg font-semibold underline underline-offset-4"
				>
					Back to the order
				</Link>
			</section>
		</main>
	);
}
