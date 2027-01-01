import { Link } from '@inertiajs/react';
import { Office } from '@/layouts/Office';
import { shortDay } from '@/lib/crops';
import { abouts, states, type Visit } from '@/lib/wards';
import { Face } from '@/ui/Face';
import { Picture } from '@/ui/Picture';

interface Props {
	visits: (Visit & { farmer: { id: string; name: string; face: number } })[];
	next: string | null;
	help: boolean;
}

export default function Index({ visits, next, help }: Props) {
	return (
		<Office
			title="Visits"
			lead={
				visits.length === 0
					? 'No visit was written down yet.'
					: `The last one was at ${visits[0]?.farmer.name}, by ${visits[0]?.by}.`
			}
		>
			<nav aria-label="Visits" className="mb-6 flex flex-wrap gap-2.5">
				{(
					[
						['/hq/visits', 'All', !help],
						['/hq/visits?show=help', 'Needs help', help],
					] as const
				).map(([href, name, on]) => (
					<Link
						key={href}
						href={href}
						aria-current={on ? 'page' : undefined}
						className={`flex min-h-13 items-center rounded-xl px-5 text-lg font-semibold ${on ? 'bg-soil text-white' : 'bg-mist'}`}
					>
						{name}
					</Link>
				))}
			</nav>
			{visits.length === 0 && (
				<div className="grid place-items-center rounded-3xl bg-mist p-10">
					<Picture name="boots" size={130} />
				</div>
			)}
			<ul className="grid gap-3 lg:grid-cols-2">
				{visits.map((one) => (
					<li key={one.id} className={`rounded-3xl p-4 ${states[one.state].look}`}>
						<div className="flex items-center gap-3.5">
							<Face face={one.farmer.face} size={54} />
							<div className="min-w-0 flex-1 leading-tight">
								<Link
									href={`/hq/farmers/${one.farmer.id}`}
									className="inline-flex min-h-10 items-center text-xl font-bold underline underline-offset-4"
								>
									{one.farmer.name}
								</Link>
								<p className="text-lg">
									{one.by}, {shortDay(one.day)}
								</p>
							</div>
							<span className="grid justify-items-center gap-1 text-center font-semibold leading-tight">
								<Picture name={states[one.state].picture} size={48} />
								{states[one.state].name}
							</span>
						</div>
						{one.note && <p className="mt-2 text-lg">“{one.note}”</p>}
						{(one.about.length > 0 || one.next || one.card) && (
							<p className="mt-1 text-lg">
								{[
									one.about.map((key) => abouts[key]?.name).join(', '),
									one.next && `Comes again on ${shortDay(one.next)}`,
									one.card && 'The farmer showed the card',
								]
									.filter(Boolean)
									.join('. ')}
							</p>
						)}
					</li>
				))}
			</ul>
			{next && (
				<Link
					href={next}
					className="mt-6 flex min-h-14 w-fit items-center rounded-xl bg-soil px-6 text-lg font-semibold text-white"
				>
					Older visits
				</Link>
			)}
		</Office>
	);
}
