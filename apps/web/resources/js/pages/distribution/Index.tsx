import { Link, router } from '@inertiajs/react';
import { ArrowRight, Check, Plus, TriangleAlert, Truck, Undo2 } from 'lucide-react';
import { useState } from 'react';
import type { PictureName } from '@/art/art';
import { Office } from '@/layouts/Office';
import { much, type Thing } from '@/lib/giving';
import { number } from '@/lib/nursery';
import { Button } from '@/ui/Button';
import { Field } from '@/ui/Field';
import { GivingTabs } from '@/ui/GivingTabs';
import { Panel } from '@/ui/Panel';
import { Picture } from '@/ui/Picture';

interface Row extends Thing {
	there: number;
	asked: number;
	farmers: number;
	set: number;
}
interface Look {
	there: number;
	asked: number;
	farmers: number;
	most: number | null;
	full: number;
	wards: { id: string; name: string; farmers: number; asked: number; gets: number }[];
}
interface Goods {
	id: string;
	name: string;
	unit: string;
	picture: PictureName;
	left: number;
}
const select = 'min-h-14 w-full rounded-xl border-2 border-soil-soft bg-white px-3 text-lg font-normal';
const Chosen = ({
	on,
	children,
	onClick,
}: {
	on: boolean;
	children: React.ReactNode;
	onClick: () => void;
}) => (
	<button
		type="button"
		aria-pressed={on}
		onClick={onClick}
		className={`flex min-h-20 flex-col items-center justify-center rounded-2xl border-3 p-1.5 font-semibold ${on ? 'border-spinach bg-spinach-soft' : 'border-line'}`}
	>
		{children}
	</button>
);

function GoodsForm({
	nursery,
	goods,
	pictures,
	onClose,
}: {
	nursery: string;
	goods: Goods[];
	pictures: PictureName[];
	onClose: () => void;
}) {
	const [data, setData] = useState({
		id: goods[0]?.id ?? '',
		name: '',
		unit: 'bags',
		picture: pictures[0] ?? ('seed' as PictureName),
		more: '',
	});
	const [errors, setErrors] = useState<Record<string, string>>({});
	return (
		<Panel title="Seed, feed or something else came" onClose={onClose}>
			<form
				className="grid gap-5"
				onSubmit={(event) => {
					event.preventDefault();
					router.post(
						`/hq/giving/${nursery}/goods`,
						data.id ? { id: data.id, more: data.more } : { ...data, id: null },
						{ preserveScroll: true, onSuccess: onClose, onError: setErrors },
					);
				}}
			>
				<label className="grid gap-1.5 text-lg font-semibold">
					What came?
					<select
						value={data.id}
						onChange={(event) => setData({ ...data, id: event.target.value })}
						className={select}
					>
						{goods.map((one) => (
							<option key={one.id} value={one.id}>
								{one.name}
							</option>
						))}
						<option value="">Something new</option>
					</select>
				</label>
				{data.id === '' && (
					<>
						<Field
							label="What is it?"
							value={data.name}
							onChange={(event) => setData({ ...data, name: event.target.value })}
							error={errors.name}
						/>
						<div className="grid grid-cols-3 gap-2">
							{['bags', 'packets', 'pieces'].map((one) => (
								<Chosen key={one} on={data.unit === one} onClick={() => setData({ ...data, unit: one })}>
									{one}
								</Chosen>
							))}
						</div>
						<fieldset>
							<legend className="mb-2 text-lg font-semibold">Picture</legend>
							<div className="grid grid-cols-5 gap-2">
								{pictures.map((one) => (
									<Chosen
										key={one}
										on={data.picture === one}
										onClick={() => setData({ ...data, picture: one })}
									>
										<Picture name={one} size={40} />
										<span className="sr-only">{one}</span>
									</Chosen>
								))}
							</div>
						</fieldset>
					</>
				)}
				<Field
					label="How many came?"
					inputMode="numeric"
					value={data.more}
					onChange={(event) => setData({ ...data, more: event.target.value.replace(/\D/g, '') })}
					error={errors.more}
				/>
				<Button type="submit" large icon={Check}>
					Put it in the store
				</Button>
			</form>
		</Panel>
	);
}

function SendForm({
	nursery,
	thing,
	others,
	onClose,
}: {
	nursery: string;
	thing: Row;
	others: { id: string; name: string }[];
	onClose: () => void;
}) {
	const [data, setData] = useState({ to: others[0]?.id ?? '', amount: '' });
	const [errors, setErrors] = useState<Record<string, string>>({});
	return (
		<Panel title={`Send ${thing.name.toLowerCase()} to another nursery`} onClose={onClose}>
			<form
				className="grid gap-5"
				onSubmit={(event) => {
					event.preventDefault();
					router.post(
						`/hq/giving/${nursery}/send`,
						{ ...data, thing: thing.key },
						{ preserveScroll: true, onSuccess: onClose, onError: setErrors },
					);
				}}
			>
				<label className="grid gap-1.5 text-lg font-semibold">
					To
					<select
						value={data.to}
						onChange={(event) => setData({ ...data, to: event.target.value })}
						className={select}
					>
						{others.map((one) => (
							<option key={one.id} value={one.id}>
								{one.name}
							</option>
						))}
					</select>
				</label>
				<Field
					label="How many plants?"
					inputMode="numeric"
					value={data.amount}
					onChange={(event) => setData({ ...data, amount: event.target.value.replace(/\D/g, '') })}
					error={errors.amount ?? errors.work ?? errors.to}
					help={`${number(thing.there)} are free`}
				/>
				<p className="text-lg">They keep their story: the seed, every job and the check go along.</p>
				<Button type="submit" large icon={Truck}>
					They wait for a car
				</Button>
			</form>
		</Panel>
	);
}

export default function Index({
	nurseries,
	nursery,
	things,
	thing,
	look,
	goods,
	others,
	pictures,
}: {
	nurseries: { id: string; name: string }[];
	nursery: { id: string; name: string } | null;
	things: Row[];
	thing: string | null;
	look: Look | null;
	goods: Goods[];
	others: { id: string; name: string }[];
	pictures: PictureName[];
}) {
	const [form, setForm] = useState<'goods' | 'send' | null>(null);
	const [problem, setProblem] = useState('');
	const [busy, setBusy] = useState(false);
	const shown = things.find((one) => one.key === thing);
	const now = things.filter((one) => one.there > 0 && one.asked > 0).length;
	const set = things.reduce((all, one) => all + one.set, 0);
	const gives = look?.wards.reduce((all, one) => all + one.gets, 0) ?? 0;
	const most = Math.max(1, ...(look?.wards.map((one) => one.asked) ?? []));
	const post = (what: 'share' | 'undo') => {
		setBusy(true);
		router.post(
			`/hq/giving/${nursery?.id}/${what}`,
			{ thing },
			{
				preserveScroll: true,
				onSuccess: () => setProblem(''),
				onError: (errors) => setProblem(Object.values(errors)[0] ?? ''),
				onFinish: () => setBusy(false),
			},
		);
	};
	return (
		<Office
			title="Share out"
			lead={
				!nursery
					? 'No nursery here yet.'
					: now > 0
						? `${now} ${now === 1 ? 'kind of plant can' : 'things can'} go to farmers now.`
						: 'Nothing to share out now.'
			}
		>
			<GivingTabs at="share" nurseries={nurseries} nursery={nursery?.id} />
			{set > 0 && (
				<Link
					href={`/hq/giving/trips${nurseries.length > 1 ? `?nursery=${nursery?.id}` : ''}`}
					className="mb-7 flex min-h-20 items-center gap-4 rounded-[28px] bg-maize p-4 text-xl font-semibold"
				>
					<span className="grid size-18 flex-none place-items-center rounded-full bg-white">
						<Picture name="truck" size={50} />
					</span>
					<span className="flex-1">Plants are shared out and wait for a car</span>
					<ArrowRight size={30} aria-hidden="true" />
				</Link>
			)}
			<div className="mb-8 grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
				{things.map((one) => (
					<button
						key={one.key}
						type="button"
						aria-pressed={one.key === thing}
						onClick={() =>
							router.get(
								'/hq/giving',
								{ ...(nurseries.length > 1 && nursery ? { nursery: nursery.id } : {}), thing: one.key },
								{ preserveScroll: true },
							)
						}
						className={`flex min-h-24 items-center gap-4 rounded-3xl border-3 p-4 text-left leading-tight ${one.key === thing ? 'border-soil' : 'border-line'} ${one.there > 0 && one.asked > 0 ? 'bg-spinach-soft' : 'bg-white'}`}
					>
						<Picture name={one.picture} size={58} />
						<span>
							<strong className="block text-xl">{one.name}</strong>
							<span className="block text-lg">{`${number(one.there)} there`}</span>
							<span className="text-lg">{one.asked > 0 ? `${number(one.asked)} wished` : 'No wishes'}</span>
						</span>
					</button>
				))}
			</div>

			{shown && look && (
				<section className="rounded-[32px] border-2 border-line p-5 sm:p-7">
					<h2 className="text-2xl">{shown.name}</h2>
					{problem && (
						<p
							role="alert"
							className="mt-3 flex gap-2 rounded-2xl bg-tomato-soft p-3 text-lg font-semibold text-tomato-dark"
						>
							<TriangleAlert size={22} aria-hidden="true" className="mt-0.5 flex-none" />
							{problem}
						</p>
					)}
					<div className="my-5 grid grid-cols-1 items-center gap-4 sm:grid-cols-[1fr_auto_1fr]">
						<div className="rounded-3xl bg-spinach p-5 text-white">
							<p className="text-4xl font-bold tabular-nums">{number(look.there)}</p>
							<p className="text-lg">{shown.unit} in the nursery</p>
						</div>
						<ArrowRight size={40} strokeWidth={2.8} aria-hidden="true" className="mx-auto max-sm:rotate-90" />
						<div className="rounded-3xl bg-maize p-5">
							<p className="text-4xl font-bold tabular-nums">{number(look.asked)}</p>
							<p className="text-lg">
								{`wished by ${number(look.farmers)} ${look.farmers === 1 ? 'farmer' : 'farmers'} until 3 weeks from now`}
							</p>
						</div>
					</div>
					{look.asked > 0 && look.there > 0 && (
						<p className="rounded-3xl bg-mist p-5 text-xl leading-snug">
							{look.most === null ? (
								<strong>Enough for everybody.</strong>
							) : (
								<>
									<strong>There is not enough for everybody.</strong>{' '}
									{`Who asked for little gets all of it: ${number(look.full)} ${look.full === 1 ? 'farmer' : 'farmers'}. The others get about ${much(look.most, shown.unit)} each. To ask for more does not help.`}
								</>
							)}
						</p>
					)}
					{look.wards.length > 0 && (
						<ul className="mt-6 grid gap-4">
							{look.wards.map((one) => (
								<li key={one.id}>
									<div className="flex flex-wrap justify-between gap-x-4 text-lg">
										<strong>{one.name}</strong>
										<span>
											{`${number(one.gets)} of ${number(one.asked)} for ${one.farmers} ${one.farmers === 1 ? 'farmer' : 'farmers'}`}
										</span>
									</div>
									<div
										className="mt-1.5 h-7 overflow-hidden rounded-lg bg-maize-soft"
										style={{ width: `${Math.max(6, (one.asked / most) * 100)}%` }}
									>
										<div
											className="h-full bg-spinach"
											style={{ width: `${(one.gets / Math.max(1, one.asked)) * 100}%` }}
										/>
									</div>
								</li>
							))}
						</ul>
					)}
					<div className="mt-6 flex flex-wrap gap-3">
						{gives > 0 && (
							<Button large icon={Check} busy={busy} onClick={() => post('share')}>
								{`Share out ${much(gives, shown.unit)}`}
							</Button>
						)}
						{shown.set > 0 && (
							<Button large tone="quiet" icon={Undo2} busy={busy} onClick={() => post('undo')}>
								{`Take ${number(shown.set)} back`}
							</Button>
						)}
						{shown.unit === 'plants' && look.there > 0 && others.length > 0 && (
							<Button large tone="quiet" icon={Truck} onClick={() => setForm('send')}>
								Send to another nursery
							</Button>
						)}
					</div>
				</section>
			)}

			{nursery && (
				<section className="mt-11">
					<div className="mb-4 flex flex-wrap items-center justify-between gap-3">
						<h2 className="text-2xl">Seed, feed and tools in the store</h2>
						<Button tone="strong" icon={Plus} onClick={() => setForm('goods')}>
							Something came
						</Button>
					</div>
					{goods.length === 0 ? (
						<p className="rounded-3xl bg-mist p-6 text-lg">
							Not only plants: bags of feed, packets of seed or tools are shared the same way.
						</p>
					) : (
						<ul className="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-3">
							{goods.map((one) => (
								<li key={one.id} className="flex items-center gap-4 rounded-3xl border-2 border-line p-4">
									<Picture name={one.picture} size={48} />
									<span className="text-lg leading-tight">
										<strong className="block text-xl">{one.name}</strong>
										{much(one.left, one.unit)}
									</span>
								</li>
							))}
						</ul>
					)}
				</section>
			)}
			{form === 'goods' && nursery && (
				<GoodsForm nursery={nursery.id} goods={goods} pictures={pictures} onClose={() => setForm(null)} />
			)}
			{form === 'send' && nursery && shown && (
				<SendForm nursery={nursery.id} thing={shown} others={others} onClose={() => setForm(null)} />
			)}
		</Office>
	);
}
