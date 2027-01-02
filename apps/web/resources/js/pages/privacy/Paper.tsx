import { Link } from '@inertiajs/react';
import { Printer } from 'lucide-react';
import { longDay, type Paper as PaperData } from '@/lib/privacy';
import { Button } from '@/ui/Button';
import { Logo } from '@/ui/Logo';
import { Picture } from '@/ui/Picture';

/** What we know, on paper, for a farmer without a phone. */
export default function Paper({
	name,
	number,
	paper,
	back,
	regulator,
}: {
	name: string;
	number: string;
	paper: PaperData;
	back: string;
	regulator: string;
}) {
	return (
		<main className="mx-auto max-w-3xl p-5 pb-12 text-lg print:max-w-none print:p-0 print:text-[11pt]">
			<div className="mb-6 flex flex-wrap gap-3 print:hidden">
				<Button large icon={Printer} onClick={() => window.print()}>
					Print
				</Button>
				<Link
					href={back}
					className="grid min-h-15 place-items-center rounded-xl border-2 border-soil px-6 text-xl font-semibold"
				>
					Back
				</Link>
			</div>
			<Logo />
			<h1 className="mt-5 text-4xl">{`What we know about ${name}`}</h1>
			<p className="mt-1 text-xl">{`Card ${number}, ${longDay(paper.day)}`}</p>
			{paper.parts.map((part) => (
				<section key={part.key} className="mt-6 break-inside-avoid-page">
					<h2 className="flex items-center gap-3 text-2xl">
						<Picture name={part.picture} size={36} />
						{part.name}
					</h2>
					<ul className="mt-2 grid gap-1.5 break-words">
						{part.lines.map((line, n) => (
							// biome-ignore lint/suspicious/noArrayIndexKey: two lines can say the same
							<li key={n} className="border-b border-line pb-1.5">
								{line}
							</li>
						))}
						{part.more && <li className="font-semibold">There is more. Ask the privacy officer.</li>}
					</ul>
				</section>
			))}
			<section className="mt-8 rounded-2xl bg-mist p-5 leading-snug">
				<strong>Is something wrong? Tell your field officer. It costs nothing.</strong>
				{paper.officer.name && <p>{`Privacy officer: ${paper.officer.name}, ${paper.officer.contact}`}</p>}
				<p>{`Not happy with our answer? ${regulator}`}</p>
			</section>
		</main>
	);
}
