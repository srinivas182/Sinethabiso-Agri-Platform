import { Link, router } from '@inertiajs/react';
import { HandHeart, Tag } from 'lucide-react';
import { useState } from 'react';
import { Office } from '@/layouts/Office';
import { dayName, type OfferData } from '@/lib/market';
import { rand } from '@/lib/money';
import { between, number, shortDay } from '@/lib/nursery';
import { exact } from '@/lib/weighing';
import { Button } from '@/ui/Button';
import { selectLook } from '@/ui/Choose';
import { Field } from '@/ui/Field';
import { GradeMark } from '@/ui/GradeMark';
import { FoodPhoto, MarketTabs, Problem } from '@/ui/MarketParts';
import { Pages } from '@/ui/Pages';
import { Panel } from '@/ui/Panel';
import { Picture } from '@/ui/Picture';

type Offer = OfferData & { price: number | null; cost: number };

/** All food that waits for a buyer. What must be eaten first stands first. */
export default function Stock({
	offers,
	next,
	before,
	sum,
	noPrice,
	today,
	most,
	can,
	charities,
}: {
	offers: Offer[];
	next: string | null;
	before: string | null;
	sum: { kg: number; eggs: number; soon: number };
	noPrice: string[];
	today: string;
	most: number;
	can: boolean;
	charities: { id: string; name: string; area: string }[];
}) {
	const [about, setAbout] = useState<{ one: Offer; what: 'off' | 'close' } | null>(null);
	const [how, setHow] = useState<'given' | 'thrown'>('given');
	const [why, setWhy] = useState('');
	const [charity, setCharity] = useState('');
	const [day, setDay] = useState(today);
	const [errors, setErrors] = useState<Record<string, string>>({});
	const close = () => {
		setAbout(null);
		setWhy('');
		setErrors({});
	};
	const send = (path: string, data: Record<string, string | number>) =>
		router.post(`/hq/market/loads/${about?.one.number}/${path}`, data, {
			preserveScroll: true,
			onError: setErrors,
			onSuccess: close,
		});
	return (
		<Office
			title="Food to sell"
			lead={
				offers.length === 0
					? 'Everything is sold.'
					: sum.soon > 0
						? `${sum.soon} ${sum.soon === 1 ? 'load' : 'loads'} must be eaten by tomorrow. Make them cheaper now.`
						: `${[sum.kg > 0 && `${number(sum.kg)} kg`, sum.eggs > 0 && `${number(sum.eggs)} eggs`].filter(Boolean).join(' and ')} wait for a buyer. Nothing is old.`
			}
		>
			<MarketTabs at="stock" />
			{noPrice.length > 0 && (
				<Link
					href="/hq/market/prices"
					className="mb-5 flex items-center gap-4 rounded-3xl bg-maize p-4 text-lg leading-snug"
				>
					<Picture name="shop" size={48} />
					<span>
						<strong className="block text-xl">{`No price yet: ${noPrice.join(', ')}`}</strong>
						Buyers do not see it. Write a price
					</span>
				</Link>
			)}
			{offers.length === 0 && (
				<div className="grid place-items-center gap-3 rounded-[28px] bg-spinach-soft p-10 text-center">
					<Picture name="glad" size={110} />
					<p className="text-xl font-semibold">New food comes here by itself, from the scale.</p>
				</div>
			)}
			<ul aria-label="Food" className="grid grid-cols-1 gap-5 sm:grid-cols-2 xl:grid-cols-3">
				{offers.map((one) => {
					const days = between(today, one.until);
					const tone = days <= 1 ? 'bg-tomato-soft' : days <= 3 ? 'bg-maize-soft' : 'bg-spinach-soft';
					return (
						<li
							key={one.number}
							aria-label={`${one.name}, grade ${one.grade}`}
							className={`flex flex-col overflow-hidden rounded-[28px] ${tone}`}
						>
							<div className="relative">
								<FoodPhoto
									photo={one.photo ? one.number : null}
									picture={one.picture}
									name={one.name}
									className="h-32"
								/>
								<span className="absolute top-3 left-3 rounded-full ring-4 ring-white">
									<GradeMark grade={one.grade} size={42} />
								</span>
								<strong
									className={`absolute top-3 right-3 rounded-xl px-2.5 py-1 ${days <= 1 ? 'bg-tomato text-white' : 'bg-white'}`}
								>
									{days < 0
										? 'Too old to sell'
										: `Until ${days <= 1 ? dayName(one.until, today) : shortDay(one.until)}`}
								</strong>
							</div>
							<div className="flex flex-1 flex-col gap-3 p-4">
								<div className="flex items-start justify-between gap-3">
									<h2 className="min-w-0 text-[23px]">
										<Link
											href={`/hq/market/loads/${one.number}`}
											className="inline-flex min-h-11 items-center underline decoration-2 underline-offset-4"
										>
											{one.name}
										</Link>
									</h2>
									<p className="text-right leading-tight">
										<strong className="text-[22px] tabular-nums">
											{one.price ? rand(one.price) : 'No price'}
										</strong>
										{one.off > 0 && <span className="block">{`${one.off}% less`}</span>}
									</p>
								</div>
								<div>
									<p className="text-lg">
										<strong className="tabular-nums">{exact(one.left, one.unit)}</strong>
										{` of ${exact(one.total, one.unit)} are left`}
									</p>
									<div className="mt-1 h-4 overflow-hidden rounded-full bg-white">
										<div
											className="h-full rounded-full bg-soil"
											style={{ width: `${Math.max(3, (one.left / one.total) * 100)}%` }}
										/>
									</div>
								</div>
								<p className="leading-snug">{`${one.place}, ${one.ward}. Weighed ${shortDay(one.picked)}`}</p>
								{can && (
									<div className="mt-auto grid grid-cols-2 gap-2">
										<Button
											tone="strong"
											icon={Tag}
											className="min-h-13 px-2!"
											aria-label={`Make ${one.name.toLowerCase()} ${one.number} cheaper`}
											onClick={() => setAbout({ one, what: 'off' })}
										>
											Cheaper
										</Button>
										<Button
											tone="quiet"
											icon={HandHeart}
											className="min-h-13 px-2!"
											aria-label={`Give ${one.name.toLowerCase()} ${one.number} away`}
											onClick={() => setAbout({ one, what: 'close' })}
										>
											Give away
										</Button>
									</div>
								)}
							</div>
						</li>
					);
				})}
			</ul>
			<Pages before={before} next={next} />
			{about?.what === 'off' && (
				<Panel title={`How much cheaper is the ${about.one.name.toLowerCase()}?`} onClose={close}>
					<Problem text={Object.values(errors)[0]} />
					<ul className="grid grid-cols-2 gap-2.5">
						{[0, 10, 20, 30, 40, most].map((off) => {
							const full = about.one.price ? about.one.price / (1 - about.one.off / 100) : null;
							return (
								<li key={off}>
									<button
										type="button"
										aria-pressed={about.one.off === off}
										onClick={() => send('cheaper', { off })}
										className={`grid min-h-20 w-full place-items-center content-center rounded-2xl border-3 text-lg leading-tight ${about.one.off === off ? 'border-spinach bg-spinach-soft' : 'border-line hover:border-soil'}`}
									>
										<strong className="text-2xl">{off === 0 ? 'Normal' : `${off}% less`}</strong>
										{full !== null && rand(Math.round((full * (100 - off)) / 100))}
									</button>
								</li>
							);
						})}
					</ul>
					<p className="mt-4 text-lg">{`The farmers got ${rand(about.one.cost)} for one ${about.one.unit === 'eggs' ? 'egg' : 'kg'}. That does not change.`}</p>
				</Panel>
			)}
			{about?.what === 'close' && (
				<Panel
					title={`${exact(about.one.left, about.one.unit)} of ${about.one.name.toLowerCase()} without a buyer`}
					onClose={close}
				>
					<form
						className="grid gap-5"
						onSubmit={(event) => {
							event.preventDefault();
							if (how === 'given' && charity) send('gift', { charity, day });
							else send('close', { how, why });
						}}
					>
						<div className="grid grid-cols-2 gap-2.5">
							{(
								[
									['given', 'Somebody eats it', 'hands'],
									['thrown', 'It is rotten', 'rotten'],
								] as const
							).map(([key, name, picture]) => (
								<button
									key={key}
									type="button"
									aria-pressed={how === key}
									onClick={() => setHow(key)}
									className={`grid min-h-28 place-items-center content-center gap-1 rounded-2xl border-3 p-2 text-lg leading-tight font-semibold ${how === key ? 'border-spinach bg-spinach-soft' : 'border-line'}`}
								>
									<Picture name={picture} size={52} />
									{name}
								</button>
							))}
						</div>
						{how === 'given' && charities.length > 0 && (
							<label className="text-lg font-semibold">
								Which charity?
								<select
									value={charity}
									onChange={(event) => setCharity(event.target.value)}
									className={`mt-1.5 ${selectLook}`}
								>
									<option value="">Somebody else</option>
									{charities.map((one) => (
										<option key={one.id} value={one.id}>{`${one.name}, ${one.area}`}</option>
									))}
								</select>
							</label>
						)}
						{how === 'given' && charity ? (
							<Field
								label="On which day does the car bring it?"
								type="date"
								min={today}
								max={about.one.until}
								value={day}
								onChange={(event) => setDay(event.target.value)}
								error={errors.day ?? errors.work}
								help="The driver gets a signature there. That is our proof."
							/>
						) : (
							<Field
								label={how === 'given' ? 'Who gets it?' : 'What happened?'}
								value={why}
								onChange={(event) => setWhy(event.target.value)}
								error={errors.why ?? errors.work}
							/>
						)}
						<Button type="submit" large tone={how === 'given' ? 'main' : 'danger'}>
							{how === 'given' ? 'Give it away' : 'Throw it away'}
						</Button>
					</form>
				</Panel>
			)}
		</Office>
	);
}
