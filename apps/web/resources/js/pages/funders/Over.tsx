import { Head } from '@inertiajs/react';
import { Logo } from '@/ui/Logo';
import { Picture } from '@/ui/Picture';

export default function Over() {
	return (
		<main className="grid min-h-dvh place-items-center p-6 text-center">
			<Head title="This address is over" />
			<div className="grid justify-items-center gap-4">
				<Logo />
				<Picture name="unsure" size={130} />
				<h1 className="text-4xl">This address opens nothing any more</h1>
				<p className="max-w-md text-xl">Ask the person who sent it for a new one.</p>
			</div>
		</main>
	);
}
