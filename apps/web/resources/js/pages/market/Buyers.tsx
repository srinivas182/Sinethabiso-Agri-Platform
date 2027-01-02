import { router } from '@inertiajs/react';
import { Ban, Check, Copy, Gauge, Phone, Plus, RotateCcw, Search } from 'lucide-react';
import { useState } from 'react';
import type { PictureName } from '@/art/art';
import { Office } from '@/layouts/Office';
import { rand, toCents } from '@/lib/money';
import type { Area } from '@/lib/roles';
import { Button } from '@/ui/Button';
import { ChoosePicture } from '@/ui/Choose';
import { Field } from '@/ui/Field';
import { MarketTabs, Problem } from '@/ui/MarketParts';
import { Pages } from '@/ui/Pages';
import { Panel } from '@/ui/Panel';
import { Picture } from '@/ui/Picture';
import { AreaChooser } from '@/ui/RoleAndArea';
import { Status } from '@/ui/Status';

interface Buyer {
	id: string;
	name: string;
	kind: string;
	phone: string;
	address: string;
	area: string;
	limit: number;
	asks: number | null;
	days: number;
	credit: number;
	state: 'open' | 'stopped';
	owes: number;
	late: number;
	charity: string | null;
	checked: string | null;
}
const empty = { name: '', kind: 'shop', person: '', phone: '', email: '', address: '', days: '7', limit: '' };

export default function Buyers({
	buyers,
	next,
	before,
	search,
	kinds,
	nation,
	invite,
}: {
	buyers: Buyer[];
	next: string | null;
	before: string | null;
	search: string;
	kinds: Record<string, { name: string; picture: PictureName }>;
	nation: Pick<Area, 'id' | 'name' | 'level'>;
	invite: string | null;
}) {
	const [adding, setAdding] = useState(false);
	const [data, setData] = useState(empty);
	const [area, setArea] = useState<Area | null>(null);
	const [about, setAbout] = useState<{ one: Buyer; what: 'limit' | 'stop' | 'charity' } | null>(null);
	const [text, setText] = useState('');
	const [errors, setErrors] = useState<Record<string, string>>({});
	const [copied, setCopied] = useState(false);
	const close = () => {
		setAbout(null);
		setAdding(false);
		setErrors({});
		setText('');
	};
	const options = { preserveScroll: true, onError: setErrors, onSuccess: close };
	const late = buyers.filter((one) => one.late > 0).length;
	const set = (key: keyof typeof empty) => ({
		value: data[key],
		onChange: (event: { target: { value: string } }) => setData({ ...data, [key]: event.target.value }),
		error: errors[key],
	});
	return (
		<Office
			title="Buyers"
			lead={
				late > 0
					? `${late} ${late === 1 ? 'buyer is' : 'buyers are'} late with money.`
					: 'Everybody here pays in time.'
			}
		>
			<MarketTabs at="buyers" />
			{invite && (
				<div className="mb-6 rounded-3xl bg-spinach-soft p-5 text-lg">
					<strong className="block text-xl">Send this link to the buyer. It works once.</strong>
					<p className="my-3 rounded-2xl bg-white p-4 break-all">{invite}</p>
					<Button
						icon={copied ? Check : Copy}
						onClick={() => navigator.clipboard?.writeText(invite).then(() => setCopied(true))}
					>
						{copied ? 'Copied' : 'Copy the link'}
					</Button>
				</div>
			)}
			<div className="mb-6 flex flex-wrap gap-3">
				<form
					className="relative min-w-0 flex-1 basis-56"
					onSubmit={(event) => {
						event.preventDefault();
						router.get('/hq/market/buyers', {
							search: String(new FormData(event.currentTarget).get('search') ?? ''),
						});
					}}
				>
					<Search size={24} aria-hidden="true" className="pointer-events-none absolute top-4 left-4" />
					<input
						type="search"
						name="search"
						aria-label="Find a buyer"
						placeholder="Find a buyer"
						defaultValue={search}
						className="min-h-14 w-full rounded-2xl border-2 border-soil-soft bg-white pr-4 pl-13 text-lg placeholder:text-soil-soft"
					/>
				</form>
				<Button
					large
					icon={Plus}
					onClick={() => {
						setErrors({});
						setAdding(true);
					}}
				>
					New buyer
				</Button>
			</div>
			{buyers.length === 0 && (
				<p className="rounded-3xl bg-mist p-6 text-lg">Nobody is here with this name.</p>
			)}
			<ul aria-label="Buyers" className="grid grid-cols-1 gap-4 lg:grid-cols-2">
				{buyers.map((one) => {
					const part = Math.min(100, (one.owes / Math.max(1, one.limit)) * 100);
					return (
						<li
							key={one.id}
							aria-label={one.name}
							className={`grid gap-3 rounded-[28px] p-5 ${one.state === 'stopped' ? 'bg-tomato-soft' : 'bg-mist'}`}
						>
							<div className="flex items-center gap-4">
								<Picture name={kinds[one.kind]?.picture ?? 'shop'} size={56} />
								<span className="min-w-0 flex-1 text-lg leading-snug">
									<h2 className="text-[22px]">{one.name}</h2>
									{`${kinds[one.kind]?.name}, ${one.area}`}
								</span>
								<a
									href={`tel:${one.phone}`}
									aria-label={`Call ${one.name}`}
									className="grid size-12 flex-none place-items-center rounded-xl bg-soil text-white"
								>
									<Phone size={22} aria-hidden="true" />
								</a>
							</div>
							<div>
								<p className="mb-1.5 text-lg">
									<strong className="tabular-nums">{rand(one.owes)}</strong>
									{` not paid, of at most ${rand(one.limit)}`}
								</p>
								<div className="h-4 overflow-hidden rounded-full bg-white">
									<div
										className={`h-full rounded-full ${one.late > 0 ? 'bg-tomato' : 'bg-spinach'}`}
										style={{ width: `${part}%` }}
									/>
								</div>
							</div>
							<div className="flex flex-wrap gap-2">
								{one.state === 'stopped' && <Status kind="bad">Cannot order</Status>}
								{one.late > 0 && <Status kind="bad">{`${rand(one.late)} late`}</Status>}
								{one.asks !== null && <Status kind="wait">{`${rand(one.asks)} waits for a yes`}</Status>}
								{one.checked && <Status kind="good">{`Charity ${one.charity}`}</Status>}
								{one.credit > 0 && <Status kind="none">{`We owe ${rand(one.credit)}`}</Status>}
								<span>{`Pays after ${one.days} days`}</span>
							</div>
							{one.kind === 'charity' && !one.checked && (
								<Button
									tone="strong"
									icon={Search}
									className="min-h-13"
									aria-label={`Look up ${one.name}`}
									onClick={() => {
										setText(one.charity ?? '');
										setErrors({});
										setAbout({ one, what: 'charity' });
									}}
								>
									Look it up in the public register
								</Button>
							)}
							<div className="mt-auto grid grid-cols-2 gap-2">
								<Button
									tone="quiet"
									icon={Gauge}
									className="min-h-13 px-2!"
									aria-label={`New limit for ${one.name}`}
									onClick={() => {
										setText((one.limit / 100).toFixed(0));
										setErrors({});
										setAbout({ one, what: 'limit' });
									}}
								>
									Limit
								</Button>
								{one.state === 'open' ? (
									<Button
										tone="quiet"
										icon={Ban}
										className="min-h-13 px-2!"
										aria-label={`Stop ${one.name}`}
										onClick={() => {
											setText('');
											setErrors({});
											setAbout({ one, what: 'stop' });
										}}
									>
										Stop
									</Button>
								) : (
									<Button
										icon={RotateCcw}
										className="min-h-13 px-2!"
										aria-label={`Let ${one.name} order again`}
										onClick={() => router.post(`/hq/market/buyers/${one.id}/stop`, { stop: false }, options)}
									>
										Open again
									</Button>
								)}
							</div>
						</li>
					);
				})}
			</ul>
			<Pages before={before} next={next} />
			{about && (
				<Panel
					title={
						about.what === 'limit'
							? `How much may ${about.one.name} owe?`
							: about.what === 'charity'
								? `Is ${about.one.name} a real charity?`
								: `Stop ${about.one.name}?`
					}
					onClose={close}
				>
					<form
						className="grid gap-5"
						onSubmit={(event) => {
							event.preventDefault();
							router.post(
								`/hq/market/buyers/${about.one.id}/${about.what}`,
								about.what === 'limit'
									? { limit: toCents(text) }
									: about.what === 'charity'
										? { charity: text }
										: { stop: true, why: text },
								options,
							);
						}}
					>
						<Field
							label={
								about.what === 'limit' ? 'Rand' : about.what === 'charity' ? 'Number in the register' : 'Why?'
							}
							inputMode={about.what === 'limit' ? 'decimal' : undefined}
							value={text}
							onChange={(event) => setText(event.target.value)}
							error={errors.limit ?? errors.charity ?? errors.why ?? errors.work}
							help={
								about.what === 'limit'
									? 'Less is at once. More needs a second person.'
									: about.what === 'charity'
										? 'Look in the public register of charities first. Your name stands next to it.'
										: 'What is booked already still comes.'
							}
						/>
						<Button type="submit" large tone={about.what === 'stop' ? 'danger' : 'main'}>
							{about.what === 'limit'
								? 'Set the limit'
								: about.what === 'charity'
									? 'I found it there'
									: 'No new orders'}
						</Button>
					</form>
				</Panel>
			)}
			{adding && (
				<Panel title="New buyer" onClose={close}>
					<form
						className="grid gap-5"
						onSubmit={(event) => {
							event.preventDefault();
							router.post(
								'/hq/market/buyers',
								{
									...data,
									email: data.email || null,
									limit: toCents(data.limit),
									days: Number(data.days),
									area: area?.id ?? null,
								},
								{
									...options,
									onSuccess: () => {
										setData(empty);
										setArea(null);
										setCopied(false);
										close();
									},
								},
							);
						}}
					>
						<Problem text={errors.work} />
						<Field label="Name of the shop or school" {...set('name')} />
						<ChoosePicture
							label="What is it?"
							all={kinds}
							value={data.kind}
							onChange={(kind) => setData({ ...data, kind })}
							error={errors.kind}
						/>
						<Field label="Who buys there?" {...set('person')} />
						<Field label="Phone" type="tel" {...set('phone')} />
						<Field label="Email, to sign in without SMS" type="email" {...set('email')} />
						<Field label="Where must the car go?" {...set('address')} help="Street and place." />
						<fieldset>
							<legend className="mb-2 text-lg font-semibold">In which area?</legend>
							<AreaChooser starts={[nation]} smallest="ward" chosen={area} onChoose={setArea} />
							{errors.area && (
								<p role="alert" className="mt-2 font-semibold text-tomato-dark">
									{errors.area}
								</p>
							)}
						</fieldset>
						<Field
							label="How much may this buyer owe, in rand?"
							inputMode="decimal"
							{...set('limit')}
							help="A second person agrees to it first."
						/>
						<Field label="Pays after how many days?" inputMode="numeric" {...set('days')} />
						<Button type="submit" large icon={Check}>
							Add the buyer
						</Button>
					</form>
				</Panel>
			)}
		</Office>
	);
}
