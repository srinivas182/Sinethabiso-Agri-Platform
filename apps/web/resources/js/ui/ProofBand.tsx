import { ShieldCheck, TriangleAlert } from 'lucide-react';
import { number } from '@/lib/nursery';
import { ago, moment, type Proof, short } from '@/lib/yes';
import { Picture } from './Picture';

/** Did anybody touch the change history? One sentence, one colour. */
export function ProofBand({ proof, small }: { proof: Proof; small?: boolean }) {
	const bad = proof.broken.length > 0;
	return (
		<section
			aria-label="Proof"
			className={`flex flex-wrap items-center gap-x-5 gap-y-3 rounded-[28px] p-5 sm:flex-nowrap sm:p-6 ${bad ? 'bg-tomato-soft' : proof.sum ? 'bg-spinach-soft' : 'bg-mist'}`}
		>
			<span className="grid size-20 flex-none place-items-center rounded-full bg-white">
				<Picture name="chain" size={56} />
			</span>
			<div className="min-w-0 flex-1 basis-56 text-lg leading-snug">
				<h2 className="flex items-center gap-2 text-xl sm:text-2xl">
					{bad ? (
						<TriangleAlert size={28} aria-hidden="true" className="flex-none text-tomato-dark" />
					) : (
						<ShieldCheck size={28} aria-hidden="true" className="flex-none text-spinach-dark" />
					)}
					{bad
						? 'Somebody touched the change history'
						: proof.sum
							? 'Nobody touched the change history'
							: 'The first seal comes in some minutes'}
				</h2>
				{proof.sum && (
					<p className="mt-1">
						{`${number(proof.lines)} lines are sealed.`}
						{proof.unchecked > 0
							? ' Some of them are read again just now.'
							: proof.checked && ` All of them were read again ${ago(proof.checked)}.`}
					</p>
				)}
				{proof.broken.map((one) => (
					<p key={one.from} className="mt-1 font-semibold">
						{`${one.why}, between ${moment(one.from)} and ${moment(one.to)}.`}
					</p>
				))}
				{!small && proof.sum && (
					<p className="mt-3">
						Write this number down, or print it. Nobody can change it on your paper:
						<strong className="mt-1 block font-mono text-lg break-words tabular-nums">
							{short(proof.sum)}
						</strong>
					</p>
				)}
			</div>
		</section>
	);
}
