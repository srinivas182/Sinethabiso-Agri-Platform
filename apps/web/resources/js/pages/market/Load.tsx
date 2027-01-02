import { Link, router, usePage } from '@inertiajs/react';
import { ArrowLeft, Ban, Phone } from 'lucide-react';
import { useState } from 'react';
import { Office } from '@/layouts/Office';
import { type OfferData, type OrderData, stand } from '@/lib/market';
import { shortDay } from '@/lib/nursery';
import { exact } from '@/lib/weighing';
import { Button } from '@/ui/Button';
import { Field } from '@/ui/Field';
import { GradeMark } from '@/ui/GradeMark';
import { FoodPhoto } from '@/ui/MarketParts';
import { Panel } from '@/ui/Panel';
import { PhotoForBuyers } from '@/ui/PhotoForBuyers';

const ends = {
	open: 'It can be sold.',
	sold: 'Everything is sold.',
	given: 'The rest was given away.',
	thrown: 'The rest was thrown away.',
	stopped: 'Stopped. Nobody may eat it.',
};

/** One load at the market, and everybody who has some of it. */
export default function Load({
	offer,
	who,
}: {
	offer: OfferData;
	who: {
		id: string;
		number: string;
		day: string;
		state: OrderData['state'];
		name: string;
		phone: string;
		amount: number;
	}[];
}) {
	const may = usePage<{ may: string[] }>().props.may.includes('market.write');
	const [open, setOpen] = useState(false);
	const [why, setWhy] = useState('');
	const [errors, setErrors] = useState<Record<string, string>>({});
	const stopped = offer.state === 'stopped';
	return (
		<Office
			title={`${offer.name}, ${offer.number}`}
			lead={
				stopped
					? who.length === 0
						? 'Stopped in time. Nobody has any of it.'
						: `Call ${who.length === 1 ? 'this buyer' : `these ${who.length} buyers`} now. They see a warning too.`
					: ends[offer.state]
			}
		>
			<Link
				href="/hq/market"
				className="mb-5 inline-flex min-h-11 items-center gap-2 font-semibold underline underline-offset-4"
			>
				<ArrowLeft size={20} aria-hidden="true" />
				Food to sell
			</Link>
			<div className="grid items-start gap-7 lg:grid-cols-[320px_1fr]">
				<section
					aria-label="The load"
					className={`overflow-hidden rounded-[28px] text-lg ${stopped ? 'bg-tomato-soft' : 'bg-mist'}`}
				>
					<FoodPhoto
						photo={offer.photo ? offer.number : null}
						picture={offer.picture}
						name={offer.name}
						className="h-44"
					/>
					<div className="grid gap-3 p-5">
						<p className="flex items-center gap-3 text-2xl font-bold">
							<GradeMark grade={offer.grade} size={42} />
							{exact(offer.total, offer.unit)}
						</p>
						<p>{`${exact(offer.left, offer.unit)} are left.`}</p>
						<p>{`From ${offer.farms} ${offer.farms === 1 ? 'farm' : 'farms'} in ${offer.ward}. Weighed ${shortDay(offer.picked)}, good until ${shortDay(offer.until)}.`}</p>
						<p>{`Fetch it: ${offer.place}.`}</p>
						{offer.why && <p className="font-semibold">{offer.why}</p>}
						{offer.state === 'open' && may && <PhotoForBuyers number={offer.number} />}
						<Link
							href={`/hq/weighing/loads/${offer.number}`}
							className="inline-flex min-h-11 items-center font-semibold underline underline-offset-4"
						>
							From which farms
						</Link>
						{may && !stopped && (
							<Button tone="danger" icon={Ban} onClick={() => setOpen(true)}>
								It is not safe. Stop it
							</Button>
						)}
					</div>
				</section>
				<section aria-labelledby="who">
					<h2 id="who" className="mb-3 text-2xl">
						Who has it
					</h2>
					{who.length === 0 && <p className="rounded-3xl bg-mist p-6 text-lg">Nobody yet.</p>}
					<ul className="grid gap-2.5">
						{who.map((one) => (
							<li
								key={one.id}
								className="flex flex-wrap items-center gap-x-4 gap-y-2 rounded-3xl border-2 border-line p-4 text-lg"
							>
								<span className="min-w-0 flex-1 basis-40 leading-snug">
									<Link
										href={`/hq/market/orders/${one.id}`}
										className="inline-flex min-h-11 items-center text-xl font-bold underline underline-offset-4"
									>
										{one.name}
									</Link>
									<span className="block">{`${shortDay(one.day)}, ${stand({ state: one.state, bill: null })[1] === 'Paid' ? 'has it' : stand({ state: one.state, bill: null })[1].toLowerCase()}`}</span>
								</span>
								<strong className="tabular-nums">{exact(one.amount, offer.unit)}</strong>
								<a
									href={`tel:${one.phone}`}
									aria-label={`Call ${one.name}`}
									className={`grid size-12 flex-none place-items-center rounded-xl text-white ${stopped ? 'bg-tomato' : 'bg-soil'}`}
								>
									<Phone size={22} aria-hidden="true" />
								</a>
							</li>
						))}
					</ul>
				</section>
			</div>
			{open && (
				<Panel title="Stop this food?" onClose={() => setOpen(false)}>
					<form
						className="grid gap-5"
						onSubmit={(event) => {
							event.preventDefault();
							router.post(
								`/hq/market/loads/${offer.number}/stop`,
								{ why },
								{ onError: setErrors, onSuccess: () => setOpen(false) },
							);
						}}
					>
						<p className="text-lg">
							It goes out of every order that did not leave yet. Buyers who have it get a warning. You cannot
							take this back.
						</p>
						<Field
							label="Why? Buyers read this."
							value={why}
							onChange={(event) => setWhy(event.target.value)}
							error={errors.why ?? errors.work}
						/>
						<Button type="submit" large tone="danger" icon={Ban}>
							Stop it now
						</Button>
					</form>
				</Panel>
			)}
		</Office>
	);
}
