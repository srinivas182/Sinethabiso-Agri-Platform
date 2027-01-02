import { Link, router } from '@inertiajs/react';
import { ChevronRight, DatabaseBackup, Plus, Search } from 'lucide-react';
import { useState } from 'react';
import { Office } from '@/layouts/Office';
import { type Channel, type Channels, type Customer, type State, states } from '@/lib/platform';
import { ago } from '@/lib/yes';
import { Button } from '@/ui/Button';
import { Field } from '@/ui/Field';
import { Pages } from '@/ui/Pages';
import { Panel } from '@/ui/Panel';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';

interface Props {
	customers: Customer[];
	before: string | null;
	next: string | null;
	search: string;
	states: Partial<Record<State, number>>;
	channels: Channels;
	newest: string | null;
}

/** Every customer with its own server. Who needs us stands on top. */
export default function Customers({
	customers,
	before,
	next,
	search,
	states: counts,
	channels,
	newest,
}: Props) {
	const [open, setOpen] = useState(false);
	const [words, setWords] = useState(search);
	const needs = (counts.bad ?? 0) + (counts.quiet ?? 0);
	const all = needs + (counts.good ?? 0) + (counts.new ?? 0);
	return (
		<Office
			title="Customers"
			lead={
				all === 0
					? 'Add the first customer, and a server is ready in some minutes.'
					: needs === 0
						? `All ${all} work.`
						: `${needs} of ${all} ${needs === 1 ? 'needs' : 'need'} us.`
			}
		>
			<div className="mb-7 flex flex-wrap gap-3">
				<Button large icon={Plus} onClick={() => setOpen(true)}>
					New customer
				</Button>
				<form
					className="relative min-w-0 flex-1 basis-60"
					onSubmit={(event) => {
						event.preventDefault();
						router.get('/hq/customers', words ? { search: words } : {});
					}}
				>
					<Search
						size={24}
						aria-hidden="true"
						className="pointer-events-none absolute top-1/2 left-4 -translate-y-1/2"
					/>
					<input
						aria-label="Look for a customer"
						value={words}
						onChange={(event) => setWords(event.target.value)}
						className="min-h-15 w-full rounded-xl border-2 border-soil-soft pl-13 text-xl"
					/>
				</form>
			</div>
			{customers.length === 0 && (
				<div className="flex flex-wrap items-center gap-6 rounded-[32px] bg-mist p-7">
					<Picture name="house" size={90} />
					<p className="text-2xl font-semibold">{search ? 'Nobody has this name.' : 'Nobody is here yet.'}</p>
				</div>
			)}
			<ul aria-label="Customers" className="grid grid-cols-1 gap-3.5 xl:grid-cols-2">
				{customers.map((one) => {
					const state = states[one.state];
					return (
						<li key={one.id}>
							<Link
								href={`/hq/customers/${one.id}`}
								className={`flex h-full flex-wrap items-center gap-4 rounded-[28px] p-5 text-lg leading-snug hover:outline-3 hover:outline-soil ${state.look}`}
							>
								<span className="min-w-0 flex-1 basis-56">
									<strong className="block text-2xl">{one.name}</strong>
									<span className="block break-all">{one.address}</span>
									{one.trouble.length > 0 ? (
										<strong className="mt-1 block">{one.trouble.join(' ')}</strong>
									) : (
										one.backup && (
											<span className="mt-1 flex items-center gap-2">
												<DatabaseBackup size={20} aria-hidden="true" />
												{`Backup ${ago(one.backup.at)}`}
											</span>
										)
									)}
								</span>
								<span className="flex items-center gap-3 sm:grid sm:justify-items-end sm:gap-1.5">
									<Status kind={state.kind}>{state.word}</Status>
									{one.version && (
										<span className={`tabular-nums ${one.version === newest ? '' : 'font-semibold'}`}>
											{one.version}
										</span>
									)}
								</span>
								<ChevronRight size={26} aria-hidden="true" className="hidden flex-none sm:block" />
							</Link>
						</li>
					);
				})}
			</ul>
			<Pages before={before} next={next} />
			{open && (
				<Panel title="A new customer" onClose={() => setOpen(false)}>
					<New channels={channels} />
				</Panel>
			)}
		</Office>
	);
}

function New({ channels }: { channels: Channels }) {
	const [data, setData] = useState({
		name: '',
		address: '',
		country: 'South Africa',
		contact: '',
		channel: 'all' as Channel,
	});
	const [errors, setErrors] = useState<Record<string, string>>({});
	return (
		<form
			className="grid gap-5"
			onSubmit={(event) => {
				event.preventDefault();
				router.post('/hq/customers', data, { onError: setErrors });
			}}
		>
			<Field
				label="Name"
				value={data.name}
				onChange={(event) => setData({ ...data, name: event.target.value })}
				error={errors.name}
			/>
			<Field
				label="Web address"
				value={data.address}
				onChange={(event) => setData({ ...data, address: event.target.value })}
				error={errors.address}
				help="It must point to the new server already."
				autoCapitalize="none"
			/>
			<Field
				label="Country"
				value={data.country}
				onChange={(event) => setData({ ...data, country: event.target.value })}
				error={errors.country}
			/>
			<Field
				label="Who do we call?"
				value={data.contact}
				onChange={(event) => setData({ ...data, contact: event.target.value })}
				error={errors.contact}
			/>
			<ChannelChooser
				channels={channels}
				value={data.channel}
				onChange={(channel) => setData({ ...data, channel })}
			/>
			<Button type="submit" large icon={Plus}>
				Add, and show how to install
			</Button>
		</form>
	);
}

export const ChannelChooser = ({
	channels,
	value,
	onChange,
}: {
	channels: Channels;
	value: Channel;
	onChange: (one: Channel) => void;
}) => (
	<fieldset>
		<legend className="mb-2 text-lg font-semibold">When does a new version come?</legend>
		<div className="grid gap-2.5">
			{(Object.keys(channels) as Channel[]).map((key) => (
				<button
					key={key}
					type="button"
					aria-pressed={value === key}
					onClick={() => onChange(key)}
					className={`rounded-2xl p-4 text-left text-lg leading-snug ${value === key ? 'bg-soil text-white' : 'bg-mist'}`}
				>
					<strong className="block text-xl">{channels[key][0]}</strong>
					{channels[key][1]}
				</button>
			))}
		</div>
	</fieldset>
);
