import { router } from '@inertiajs/react';
import { ArrowLeft, Check, Hand, Plus, Search, Trash2, TriangleAlert, X } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Office } from '@/layouts/Office';
import { shortDay } from '@/lib/crops';
import { exact, type Hold, netOf, numberIn, type Product } from '@/lib/weighing';
import { Button } from '@/ui/Button';
import { Face } from '@/ui/Face';
import { Field } from '@/ui/Field';
import { Worth } from '@/ui/MoneyParts';
import { Picture } from '@/ui/Picture';

interface Farmer {
	id: string;
	name: string;
	number: string;
	face: number;
	photo: string | null;
	area: string;
	ward: string;
	/** What she has, and why it must wait. */
	sells: Record<string, Hold>;
}
interface Props {
	products: Product[];
	points: { id: string; name: string; area: string }[];
	today: string;
}
/** The place stays the same the whole morning, so this browser remembers it. */
const remembered = () => {
	try {
		return localStorage.getItem('weigh-point') ?? '';
	} catch {
		return '';
	}
};

export default function New({ products, points }: Props) {
	const [farmer, setFarmer] = useState<Farmer | null>(null);
	const [product, setProduct] = useState<Product | null>(null);
	const [crates, setCrates] = useState<number[]>([]);
	const [now, setNow] = useState('');
	const [tare, setTare] = useState('');
	const [point, setPoint] = useState(remembered);
	const [asking, setAsking] = useState(false);
	const [problem, setProblem] = useState('');
	const [busy, setBusy] = useState(false);
	const here = points.filter((one) => one.area === farmer?.ward);
	const eggs = product?.unit === 'eggs';
	const empty = eggs ? 0 : numberIn(tare);
	const all = [...crates, ...(numberIn(now) > 0 ? [numberIn(now)] : [])];
	const net = product ? netOf(all, empty, product.unit) : 0;
	const hold = farmer && product ? farmer.sells[product.key] : null;
	const add = () => {
		if (numberIn(now) <= empty) return setProblem('A full crate must be heavier than an empty one.');
		setCrates(all);
		setNow('');
		setProblem('');
	};
	const next = () => {
		if (all.length === 0) return setProblem('Write the weight.');
		if (all.some((one) => one <= empty)) return setProblem('A full crate must be heavier than an empty one.');
		setProblem('');
		setAsking(true);
	};
	const save = () => {
		try {
			localStorage.setItem('weigh-point', point);
		} catch {
			// Without a memory she chooses the place again.
		}
		router.post(
			'/hq/weighing',
			{
				farmer: farmer?.id ?? '',
				product: product?.key ?? '',
				crates: all,
				tare: empty,
				point: here.some((one) => one.id === point) ? point : null,
				agreed: true,
			},
			{
				onStart: () => setBusy(true),
				onFinish: () => setBusy(false),
				onError: (errors) => {
					setAsking(false);
					setProblem(Object.values(errors)[0] ?? '');
				},
			},
		);
	};
	if (asking && farmer && product)
		return (
			<main className="flex min-h-dvh flex-col items-center justify-center gap-6 bg-maize p-5 text-center font-field">
				<div className="flex items-center gap-4">
					<Face face={farmer.face} photo={farmer.photo} size={84} />
					<Picture name={product.picture} size={84} />
				</div>
				<h1 className="text-[28px] tracking-normal">{farmer.name}</h1>
				<p className="text-[clamp(56px,20vw,132px)] font-bold leading-none tabular-nums">
					{exact(net, product.unit)}
				</p>
				{product.prices && <Worth prices={product.prices} net={net} unit={product.unit} />}
				<p className="text-[26px] font-bold">Is this right?</p>
				<div className="grid w-full max-w-lg grid-cols-2 gap-4">
					<button
						type="button"
						disabled={busy}
						onClick={() => setAsking(false)}
						className="flex min-h-28 flex-col items-center justify-center gap-1 rounded-[30px] bg-white text-[24px] font-bold"
					>
						<X size={46} strokeWidth={3.2} aria-hidden="true" className="text-tomato" />
						No
					</button>
					<button
						type="button"
						disabled={busy}
						onClick={save}
						className="flex min-h-28 flex-col items-center justify-center gap-1 rounded-[30px] bg-spinach text-[24px] font-bold text-white"
					>
						<Check size={46} strokeWidth={3.2} aria-hidden="true" />
						Yes
					</button>
				</div>
				<p className="max-w-md text-lg">Turn the screen to the farmer. The farmer touches the answer.</p>
			</main>
		);
	return (
		<Office
			title={
				!farmer ? 'Who brings food?' : !product ? 'What is it?' : eggs ? 'How many eggs?' : 'How much is it?'
			}
			lead={!farmer ? 'Write a name, a phone number or the number on the card.' : farmer.name}
		>
			{farmer && (
				<button
					type="button"
					onClick={() => {
						setProblem('');
						if (product) {
							setProduct(null);
							setCrates([]);
							setNow('');
						} else setFarmer(null);
					}}
					className="mb-5 inline-flex min-h-11 items-center gap-2 font-semibold underline underline-offset-4"
				>
					<ArrowLeft size={20} aria-hidden="true" />
					{product ? 'Something else' : 'Another farmer'}
				</button>
			)}
			{!farmer && <Who onChoose={setFarmer} />}
			{farmer && !product && <What farmer={farmer} products={products} onChoose={setProduct} />}
			{farmer && product && (
				<div className="grid max-w-2xl gap-5">
					<div className="flex items-center gap-4">
						<Face face={farmer.face} photo={farmer.photo} size={64} />
						<Picture name={product.picture} size={64} />
						<strong className="text-2xl">{product.name.en}</strong>
					</div>
					{hold && (
						<p className="flex gap-3 rounded-3xl bg-tomato p-5 text-xl font-bold text-white">
							<TriangleAlert size={32} aria-hidden="true" className="flex-none" />
							There is {hold.why} on it until {shortDay(hold.until)}. Nobody may buy or eat it. Put it apart.
							You can write it down, and it is refused.
						</p>
					)}
					<div className="rounded-[32px] bg-mist p-5">
						<label className="grid gap-2 text-lg font-semibold">
							{eggs
								? 'Eggs in this tray'
								: crates.length > 0
									? `Crate ${crates.length + 1}, in kg`
									: 'Kg on the scale'}
							<input
								inputMode="decimal"
								autoComplete="off"
								value={now}
								onChange={(event) => {
									setNow(event.target.value);
									setProblem('');
								}}
								onKeyDown={(event) => {
									if (event.key !== 'Enter') return;
									event.preventDefault();
									add();
								}}
								className="min-h-24 w-full rounded-2xl border-2 border-soil-soft bg-white text-center text-[52px] font-bold tabular-nums"
							/>
						</label>
						{problem && (
							<p role="alert" className="mt-3 flex gap-2 text-lg font-semibold text-tomato-dark">
								<TriangleAlert size={22} aria-hidden="true" className="mt-0.5 flex-none" />
								{problem}
							</p>
						)}
						<Button tone="quiet" icon={Plus} className="mt-3 min-h-14 w-full text-lg" onClick={add}>
							{eggs ? 'One more tray' : 'One more crate'}
						</Button>
						{crates.length > 0 && (
							<ol className="mt-4 flex flex-wrap gap-2">
								{crates.map((one, n) => (
									// biome-ignore lint/suspicious/noArrayIndexKey: two crates can weigh the same
									<li key={n} className="flex items-center gap-1 rounded-xl bg-white pl-3 text-lg font-bold">
										{one.toLocaleString('en-ZA')}
										<button
											type="button"
											aria-label={`Take crate ${n + 1} away`}
											onClick={() => setCrates(crates.filter((_, at) => at !== n))}
											className="grid size-11 shrink-0 place-items-center"
										>
											<Trash2 size={18} aria-hidden="true" />
										</button>
									</li>
								))}
							</ol>
						)}
					</div>
					{!eggs && (
						<Field
							label="One empty crate, in kg"
							inputMode="decimal"
							placeholder="0"
							value={tare}
							onChange={(event) => setTare(event.target.value)}
							help="We take it off for each crate, so the farmer is paid for food and not for plastic."
						/>
					)}
					{here.length > 0 && (
						<label className="grid min-w-0 gap-1.5 text-lg font-semibold">
							Where?
							<select
								value={point}
								onChange={(event) => setPoint(event.target.value)}
								className="min-h-14 w-full min-w-0 rounded-xl border-2 border-soil-soft bg-white px-3 font-normal"
							>
								<option value="">At the farm</option>
								{here.map((one) => (
									<option key={one.id} value={one.id}>
										{one.name}
									</option>
								))}
							</select>
						</label>
					)}
					<div className="flex flex-wrap items-center justify-between gap-4 rounded-[32px] bg-maize p-5">
						<p>
							<span className="block text-lg">
								{eggs ? 'Together' : `${all.length} ${all.length === 1 ? 'crate' : 'crates'}, only the food`}
							</span>
							<strong className="text-[44px] leading-none tabular-nums">
								{exact(Math.max(0, net), product.unit)}
							</strong>
						</p>
						<Button large icon={Check} className="whitespace-nowrap max-sm:w-full max-sm:px-3" onClick={next}>
							Show the farmer
						</Button>
					</div>
				</div>
			)}
		</Office>
	);
}

function Who({ onChoose }: { onChoose: (farmer: Farmer) => void }) {
	const [search, setSearch] = useState('');
	const [found, setFound] = useState<Farmer[] | null>(null);
	useEffect(() => {
		if (search.trim().length < 2) return setFound(null);
		const stop = new AbortController();
		const wait = setTimeout(() => {
			fetch(`/hq/weighing/farmers?search=${encodeURIComponent(search)}`, {
				headers: { Accept: 'application/json' },
				signal: stop.signal,
			})
				.then((answer) => (answer.ok ? answer.json() : { farmers: [] }))
				.then((json: { farmers: Farmer[] }) => setFound(json.farmers))
				.catch(() => {});
		}, 200);
		return () => {
			clearTimeout(wait);
			stop.abort();
		};
	}, [search]);
	return (
		<div className="max-w-2xl">
			<label className="flex items-center gap-3 rounded-2xl border-2 border-soil-soft bg-white pl-4 focus-within:outline-3 focus-within:outline-water">
				<Search size={28} aria-hidden="true" className="flex-none" />
				<input
					aria-label="Name, phone or number"
					placeholder="Name, phone or number"
					autoComplete="off"
					// biome-ignore lint/a11y/noAutofocus: a clerk with a code reader scans the card at once
					autoFocus
					value={search}
					onChange={(event) => setSearch(event.target.value)}
					className="min-h-18 w-full min-w-0 rounded-r-2xl text-2xl outline-none placeholder:text-soil-soft"
				/>
			</label>
			<ul className="mt-5 grid gap-3" aria-live="polite">
				{found?.map((one) => (
					<li key={one.id}>
						<button
							type="button"
							onClick={() => onChoose(one)}
							className="flex min-h-24 w-full items-center gap-4 rounded-3xl border-2 border-line p-3 text-left hover:bg-mist"
						>
							<Face face={one.face} photo={one.photo} size={68} />
							<span className="min-w-0 leading-tight">
								<strong className="block text-2xl">{one.name}</strong>
								<span className="text-lg">
									{one.area}, {one.number}
								</span>
							</span>
						</button>
					</li>
				))}
			</ul>
			{found?.length === 0 && (
				<p className="mt-5 rounded-3xl bg-mist p-6 text-xl">Nobody found. Try a shorter name.</p>
			)}
			{!found && (
				<div className="mt-8 grid place-items-center">
					<Picture name="scale" size={150} />
				</div>
			)}
		</div>
	);
}

function What({
	farmer,
	products,
	onChoose,
}: {
	farmer: Farmer;
	products: Product[];
	onChoose: (product: Product) => void;
}) {
	const own = products.filter((one) => one.key in farmer.sells);
	const [all, setAll] = useState(own.length === 0);
	const tile = (one: Product) => {
		const hold = farmer.sells[one.key];
		return (
			<button
				key={one.key}
				type="button"
				onClick={() => onChoose(one)}
				className={`flex min-h-40 flex-col items-center justify-center gap-2 rounded-[30px] border-4 p-3 text-center text-xl font-bold leading-tight ${hold ? 'border-tomato bg-tomato-soft' : 'border-line bg-white hover:bg-mist'}`}
			>
				<Picture name={one.picture} size={84} />
				{one.name.en}
				{hold && (
					<span className="flex items-center gap-1.5 text-base text-tomato-dark">
						<Hand size={20} aria-hidden="true" />
						Wait until {shortDay(hold.until)}
					</span>
				)}
			</button>
		);
	};
	return (
		<div className="max-w-4xl">
			{own.length > 0 && (
				<div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">{own.map(tile)}</div>
			)}
			{!all && (
				<Button tone="quiet" large className="mt-5" onClick={() => setAll(true)}>
					Something else
				</Button>
			)}
			{all && (
				<>
					{own.length > 0 && <h2 className="mt-8 mb-3 text-2xl">Everything</h2>}
					<div className="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4">
						{products.filter((one) => !own.includes(one)).map(tile)}
					</div>
				</>
			)}
			{products.length === 0 && (
				<p className="rounded-3xl bg-mist p-6 text-xl">
					No crops or animals are open yet. Ask the programme administrator.
				</p>
			)}
		</div>
	);
}
