import { Link, usePage } from '@inertiajs/react';
import { Check } from 'lucide-react';
import { useState } from 'react';
import type { PictureName } from '@/art/art';
import { Office } from '@/layouts/Office';
import { Button } from '@/ui/Button';
import { useSend } from '@/ui/FarmParts';
import { Field } from '@/ui/Field';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';

interface Props {
	service: string | null;
	example: boolean;
	limit: number;
	used: number;
	enough: number;
	unknown: { name: string; picture: PictureName }[];
	crops: {
		name: string;
		picture: PictureName;
		asked: number;
		decided: number;
		agreed: number;
		none: number;
	}[];
	still: number;
}

/** Is it worth it? The officers are the judges. */
export default function Index({ service, example, limit, used, enough, unknown, crops, still }: Props) {
	const { may } = usePage<{ may: string[] }>().props;
	const { errors, busy, send } = useSend(() => undefined);
	const [wanted, setWanted] = useState(String(limit));
	const decided = crops.reduce((sum, one) => sum + one.decided, 0);
	const agreed = crops.reduce((sum, one) => sum + one.agreed, 0);
	return (
		<Office
			title="Photo AI"
			lead={
				!service
					? 'It is not connected yet. Everything works without it.'
					: decided < enough
						? `The officers checked ${decided} of its answers. After ${enough} we can say how good it is.`
						: `The officers agreed with ${Math.round((agreed / decided) * 100)} of 100 answers.`
			}
		>
			{!service && (
				<div className="mb-8 rounded-3xl bg-mist p-6">
					<h2 className="text-2xl">How to start</h2>
					<p className="mt-2 max-w-2xl text-lg">
						Make an account at Kindwise, choose crop.health, and write the key on the page Integrations.
					</p>
					{may.includes('integrations.manage') && (
						<Link
							href="/hq/integrations"
							className="mt-4 inline-flex min-h-13 items-center rounded-xl bg-spinach px-6 text-lg font-semibold text-white"
						>
							Go to Integrations
						</Link>
					)}
				</div>
			)}
			{example && (
				<p className="mb-6">
					<Status kind="none">Example, not real</Status>
				</p>
			)}
			{still > 0 && (
				<p className="mb-6 rounded-2xl bg-maize-soft p-4 text-lg font-semibold">
					{still === 1 ? 'One photo is' : `${still} photos are`} not erased at the service yet. We try again.
				</p>
			)}
			<div className="grid items-start gap-9 lg:grid-cols-[3fr_2fr]">
				<section>
					<h2 className="mb-3 text-2xl">How good is it?</h2>
					{crops.length === 0 && <p className="rounded-3xl bg-mist p-6 text-lg">Nobody asked it yet.</p>}
					<ul className="grid gap-3">
						{crops.map((one) => (
							<li key={one.name} className="flex items-center gap-4 rounded-3xl border-2 border-line p-4">
								<Picture name={one.picture} size={52} />
								<p className="min-w-0 flex-1 text-lg leading-snug">
									<strong className="block text-xl">{one.name}</strong>
									{one.asked} {one.asked === 1 ? 'photo' : 'photos'}, {one.decided} checked
									{one.none > 0 && `, ${one.none} times it was something else`}
								</p>
								<p className="text-right leading-tight">
									<strong className="block text-2xl tabular-nums">
										{one.decided < enough ? '–' : `${Math.round((one.agreed / one.decided) * 100)}%`}
									</strong>
									{one.decided < enough ? 'Too few' : 'agreed'}
								</p>
							</li>
						))}
					</ul>
					{unknown.length > 0 && (
						<>
							<h2 className="mt-8 mb-3 text-2xl">It does not know these</h2>
							<ul className="flex flex-wrap gap-2.5">
								{unknown.map((one) => (
									<li
										key={one.name}
										className="flex min-h-12 items-center gap-2 rounded-2xl bg-mist px-3 text-lg font-semibold"
									>
										<Picture name={one.picture} size={30} />
										{one.name}
									</li>
								))}
							</ul>
							<p className="mt-3 text-lg">For these the officer answers alone, like before.</p>
						</>
					)}
				</section>
				<section className="rounded-3xl border-2 border-line p-5">
					<h2 className="text-2xl">Photos this month</h2>
					<p className="mt-2 text-[34px] font-bold tabular-nums">
						{used.toLocaleString('en-ZA')} <span className="text-xl">of {limit.toLocaleString('en-ZA')}</span>
					</p>
					<div className="mt-2 mb-5 h-4 rounded-full bg-mist">
						<div
							className={`h-4 rounded-full ${used >= limit ? 'bg-tomato' : 'bg-spinach'}`}
							style={{ width: `${Math.min(100, (used / Math.max(1, limit)) * 100)}%` }}
						/>
					</div>
					<form
						className="grid gap-4"
						onSubmit={(event) => {
							event.preventDefault();
							send('/hq/photo-ai/limit', { limit: wanted }, 'put');
						}}
					>
						<Field
							label="At most in a month"
							inputMode="numeric"
							value={wanted}
							onChange={(event) => setWanted(event.target.value)}
							help="Each photo costs money. At this number it stops until the next month."
							error={errors.limit}
						/>
						<Button type="submit" icon={Check} className="min-h-13 text-lg" busy={busy}>
							Save the limit
						</Button>
					</form>
				</section>
			</div>
		</Office>
	);
}
