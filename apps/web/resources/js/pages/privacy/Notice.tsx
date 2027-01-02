import { Head, Link } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import type { PictureName } from '@/art/art';
import type { Officer } from '@/lib/privacy';
import { Logo } from '@/ui/Logo';
import { Picture } from '@/ui/Picture';

interface Props {
	name: string;
	officer: Officer;
	regulator: string;
	days: number;
	services: { key: string; name: string; gets: string; for: string; where: string }[];
	parts: { name: string; picture: PictureName; stays: string | null; years: number | null }[];
	home: boolean;
}

/** For everybody, in words that everybody knows. */
export default function Notice({ name, officer, regulator, days, services, parts, home }: Props) {
	return (
		<main className="min-h-dvh pb-14 text-lg leading-snug">
			<Head title="Privacy" />
			<header className="bg-water px-5 py-7 text-white">
				<div className="mx-auto max-w-4xl">
					<div className="flex items-center gap-3">
						<Link
							href={home ? '/home' : '/'}
							aria-label="Back"
							className="-ml-3 grid size-13 place-items-center rounded-full"
						>
							<ArrowLeft size={30} aria-hidden="true" />
						</Link>
						<Logo look="white" />
					</div>
					<h1 className="mt-7 text-[clamp(34px,8vw,64px)]">Your data is yours</h1>
					<p className="mt-3 max-w-2xl text-xl">
						{`This is what ${name} knows, who gets it, and what you can ask for. It costs nothing.`}
					</p>
				</div>
			</header>
			<div className="mx-auto max-w-4xl px-5">
				<h2 className="mt-9 mb-4 text-3xl">You can always</h2>
				<ul className="grid grid-cols-1 gap-3 min-[420px]:grid-cols-2 lg:grid-cols-4">
					{(
						[
							['lens', 'See it', 'At once, on your page or on paper'],
							['unsure', 'Correct it', `We answer within ${days} days`],
							['sad', 'Stop it', 'Each question has a yes and a no'],
							['forget', 'Be forgotten', 'We erase who you are'],
						] as const
					).map(([picture, title, text]) => (
						<li key={title} className="rounded-[28px] bg-maize-soft p-5">
							<Picture name={picture} size={66} />
							<strong className="mt-2 block text-2xl">{title}</strong>
							{text}
						</li>
					))}
				</ul>
				<h2 className="mt-10 mb-4 text-3xl">What we know about a farmer</h2>
				<ul className="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
					{parts.map((one) => (
						<li key={one.name} className="flex items-center gap-3.5 rounded-3xl bg-mist p-4">
							<Picture name={one.picture} size={46} />
							<span className="min-w-0 flex-1">
								<strong className="block text-xl">{one.name}</strong>
								{one.stays
									? `After you leave, this stays without your name: ${one.stays}${one.years ? `, ${one.years} years` : ''}`
									: 'Goes when you want to be forgotten'}
							</span>
						</li>
					))}
				</ul>
				<h2 className="mt-10 mb-4 text-3xl">Who else gets something</h2>
				<ul className="grid gap-2.5">
					{services.map((one) => (
						<li key={one.key} className="rounded-3xl bg-water-soft p-5">
							<strong className="block text-xl">{one.name}</strong>
							{`${one.gets}. ${one.for}. ${one.where}.`}
						</li>
					))}
				</ul>
				<h2 className="mt-10 mb-4 text-3xl">Talk to a person</h2>
				<div className="rounded-[28px] border-3 border-soil p-5">
					{officer.name ? (
						<p className="text-xl">
							<strong>{officer.name}</strong>
							{`, privacy officer, ${officer.contact}`}
						</p>
					) : (
						<p className="text-xl font-semibold">Ask your field officer.</p>
					)}
					<p className="mt-2">{`Are you not happy with our answer? You can go to the ${regulator}`}</p>
				</div>
			</div>
		</main>
	);
}
