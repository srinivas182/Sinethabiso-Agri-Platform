import { router } from '@inertiajs/react';
import { Check, Copy, Download, MapPin, Plus, Trash2, UserPlus } from 'lucide-react';
import { useState } from 'react';
import type { PictureName } from '@/art/art';
import { Shop } from '@/layouts/Shop';
import { rand } from '@/lib/money';
import { Button } from '@/ui/Button';
import { Field } from '@/ui/Field';
import { Problem, type Region, RegionPick } from '@/ui/MarketParts';
import { Panel } from '@/ui/Panel';
import { Initial } from '@/ui/Person';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';

/** The shop of the buyer: who orders, where the car goes, and the file for food safety. */
export default function Account({
	buyer,
	people,
	places,
	regions,
	boss,
	invite,
}: {
	buyer: {
		name: string;
		kind: string;
		picture: PictureName;
		address: string;
		area: string;
		state: 'asks' | 'open' | 'stopped' | 'refused';
		limit: number;
		days: number;
	};
	people: { id: string; name: string; phone: string | null; boss: boolean; me: boolean }[];
	places: { id: string; name: string; address: string; area: string }[];
	regions: Region[];
	boss: boolean;
	invite: string | null;
}) {
	const [open, setOpen] = useState<'person' | 'place' | null>(null);
	const [data, setData] = useState({ name: '', phone: '', address: '', area: '' });
	const [errors, setErrors] = useState<Record<string, string>>({});
	const [copied, setCopied] = useState(false);
	const start = (what: 'person' | 'place') => {
		setData({ name: '', phone: '', address: '', area: '' });
		setErrors({});
		setCopied(false);
		setOpen(what);
	};
	const set = (key: 'name' | 'phone' | 'address') => ({
		value: data[key],
		onChange: (event: { target: { value: string } }) => setData({ ...data, [key]: event.target.value }),
		error: errors[key],
	});
	return (
		<Shop
			title={buyer.name}
			lead={
				buyer.state === 'asks'
					? 'We look at your shop now. You hear from us soon.'
					: buyer.state === 'open'
						? buyer.limit === 0
							? 'Welcome. Somebody agrees to your first limit now, then you can order.'
							: `You can owe us up to ${rand(buyer.limit)}, and pay ${buyer.days} days after you have the food.`
						: 'You cannot order now. Call the market, they help you.'
			}
		>
			<Problem text={open ? undefined : errors.work} />
			{invite && (
				<div className="mb-7 rounded-3xl bg-spinach-soft p-5 text-lg">
					<strong className="block text-xl">Send this link to the new person. It works once.</strong>
					<p className="my-3 rounded-2xl bg-white p-4 break-all">{invite}</p>
					<Button
						icon={copied ? Check : Copy}
						onClick={() => navigator.clipboard?.writeText(invite).then(() => setCopied(true))}
					>
						{copied ? 'Copied' : 'Copy the link'}
					</Button>
				</div>
			)}
			<div className="grid grid-cols-1 items-start gap-8 lg:grid-cols-2">
				<section aria-labelledby="people">
					<h2 id="people" className="mb-3 text-[28px]">
						Who can order
					</h2>
					<ul className="grid gap-2.5">
						{people.map((one) => (
							<li
								key={one.id}
								className="flex flex-wrap items-center gap-x-4 gap-y-2 rounded-3xl bg-mist p-3.5 text-lg"
							>
								<Initial name={one.name} />
								<span className="min-w-0 flex-1 basis-36 leading-snug">
									<strong className="block text-xl">{one.name}</strong>
									{one.phone}
								</span>
								{one.boss ? (
									<Status kind="good">Leads</Status>
								) : (
									boss && (
										<button
											type="button"
											aria-label={`${one.name} cannot order any more`}
											onClick={() =>
												router.delete(`/shop/people/${one.id}`, { preserveScroll: true, onError: setErrors })
											}
											className="grid size-12 flex-none place-items-center rounded-xl bg-white"
										>
											<Trash2 size={22} aria-hidden="true" />
										</button>
									)
								)}
							</li>
						))}
					</ul>
					{boss && (
						<Button
							large
							tone="quiet"
							icon={UserPlus}
							className="mt-4 w-full"
							onClick={() => start('person')}
						>
							One more person
						</Button>
					)}
				</section>
				<section aria-labelledby="places">
					<h2 id="places" className="mb-3 text-[28px]">
						Where the car goes
					</h2>
					<ul className="grid gap-2.5">
						{[{ id: '', name: 'First address', address: buyer.address, area: buyer.area }, ...places].map(
							(one) => (
								<li key={one.id} className="flex items-center gap-4 rounded-3xl bg-mist p-3.5 text-lg">
									<span className="grid size-13 flex-none place-items-center rounded-full bg-water text-white">
										<MapPin size={26} aria-hidden="true" />
									</span>
									<span className="min-w-0 flex-1 leading-snug">
										<strong className="block text-xl">{one.name}</strong>
										{`${one.address}, ${one.area}`}
									</span>
									{boss && one.id !== '' && (
										<button
											type="button"
											aria-label={`The car does not go to ${one.name} any more`}
											onClick={() =>
												router.delete(`/shop/places/${one.id}`, { preserveScroll: true, onError: setErrors })
											}
											className="grid size-12 flex-none place-items-center rounded-xl bg-white"
										>
											<Trash2 size={22} aria-hidden="true" />
										</button>
									)}
								</li>
							),
						)}
					</ul>
					{boss && (
						<Button large tone="quiet" icon={Plus} className="mt-4 w-full" onClick={() => start('place')}>
							One more address
						</Button>
					)}
				</section>
			</div>
			<section
				aria-labelledby="safety"
				className="mt-10 flex flex-wrap items-center gap-5 rounded-[32px] bg-spinach-soft p-6"
			>
				<Picture name="slip" size={84} />
				<div className="min-w-0 flex-1 basis-60 text-lg leading-snug">
					<h2 id="safety" className="text-2xl">
						For food safety
					</h2>
					What you got in three months: which load, from which ward, which sprays, and if the waiting days
					were kept.
				</div>
				<a
					href="/shop/food-safety.csv"
					className="inline-flex min-h-15 items-center gap-2.5 rounded-xl bg-soil px-6 text-xl font-semibold text-white"
				>
					<Download size={24} aria-hidden="true" />
					Get the file
				</a>
			</section>
			{open && (
				<Panel
					title={open === 'person' ? 'Who can order too?' : 'Where else must the car go?'}
					onClose={() => setOpen(null)}
				>
					<form
						className="grid gap-5"
						onSubmit={(event) => {
							event.preventDefault();
							router.post(
								open === 'person' ? '/shop/people' : '/shop/places',
								open === 'person'
									? { name: data.name, phone: data.phone }
									: { name: data.name, address: data.address, area: data.area },
								{ preserveScroll: true, onError: setErrors, onSuccess: () => setOpen(null) },
							);
						}}
					>
						<Problem text={errors.work} />
						<Field label={open === 'person' ? 'Name' : 'What do you call it?'} {...set('name')} />
						{open === 'person' ? (
							<Field
								label="Phone"
								type="tel"
								{...set('phone')}
								help="This person signs in with this phone."
							/>
						) : (
							<>
								<Field label="Street and place" {...set('address')} />
								<RegionPick
									label="Which region?"
									regions={regions}
									value={data.area}
									onChange={(area) => setData({ ...data, area })}
									error={errors.area}
								/>
							</>
						)}
						<Button type="submit" large icon={Check}>
							{open === 'person' ? 'Let this person order' : 'Add the address'}
						</Button>
					</form>
				</Panel>
			)}
		</Shop>
	);
}
