import { Head } from '@inertiajs/react';
import { Logo } from '@/ui/Logo';
import { Picture } from '@/ui/Picture';

const texts: Record<number, [string, string]> = {
	403: ['This page is not for you', 'Ask the owner of this platform if you need it.'],
	404: ['This page is not here', 'It may be switched off, or the address is not right.'],
	429: ['That was a little fast', 'Wait a minute and try again.'],
	500: ['Something broke on our side', 'Your work is safe. Try again in a few minutes.'],
	503: ['We are working on it', 'The platform comes back in a few minutes.'],
};

export default function Problem({ status }: { status: number }) {
	const [title, text] = texts[status] ?? ['Something went wrong', 'Try again in a few minutes.'];
	return (
		<main className="grid min-h-dvh place-items-center bg-mist p-6 text-center">
			<Head title={title} />
			<div>
				<div className="mx-auto mb-6 grid size-44 place-items-center rounded-full bg-maize">
					<Picture name="tray" size={110} />
				</div>
				<h1 className="text-4xl">{title}</h1>
				<p className="mt-3 mb-8 text-xl">{text}</p>
				<a
					href="/"
					className="inline-flex min-h-14 items-center rounded-xl bg-spinach px-7 text-lg font-semibold text-white"
				>
					Go to the start
				</a>
				<div className="mt-12 flex justify-center">
					<Logo size={22} />
				</div>
			</div>
		</main>
	);
}
