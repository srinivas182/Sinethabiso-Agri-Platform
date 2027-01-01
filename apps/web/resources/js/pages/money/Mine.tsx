import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Check, Hand, Pencil, Plus, TriangleAlert, X } from 'lucide-react';
import { useState } from 'react';
import type { PictureName } from '@/art/art';
import { BigButton, SpeakButton } from '@/field/parts';
import { shortDay } from '@/lib/crops';
import { banks, type FarmerMoney, kinds, type PayKind, type Payment, rand, type Way } from '@/lib/money';
import { type Pack, texts } from '@/lib/texts';
import { GradeMark } from '@/ui/GradeMark';
import { Picture } from '@/ui/Picture';

const none: FarmerMoney = { owed: 0, year: 0, payments: [], way: null, next: null, backs: [] };
const looks = {
	ready: 'bg-maize text-soil',
	sent: 'bg-maize text-soil',
	paid: 'bg-spinach text-white',
	failed: 'bg-tomato text-white',
};
type T = (key: string, fill?: Record<string, string | number>) => string;

/** Three pictures: weighed, checked, paid. Who cannot read sees how far the money is. */
function Steps({ state, t }: { state: Payment['state']; t: T }) {
	const at = { ready: 1, sent: 2, paid: 3, failed: 2 }[state];
	const steps: [PictureName, string][] = [
		['scale', 'scale'],
		['pair', 'check'],
		['money', 'paid'],
	];
	return (
		<ol className="grid grid-cols-3 gap-1">
			{steps.map(([picture, name], turn) => {
				const bad = state === 'failed' && turn === 2;
				return (
					<li
						key={name}
						className="grid justify-items-center gap-1 text-center text-base leading-tight font-bold"
					>
						<span
							className={`relative grid size-18 place-items-center rounded-full bg-white ${turn > at || (turn === at && !bad) ? 'opacity-45' : ''}`}
						>
							<Picture name={picture} size={50} />
							{(turn < at || bad) && (
								<span
									className={`absolute -right-1 -bottom-1 grid size-8 place-items-center rounded-full border-3 border-white text-white ${bad ? 'bg-tomato-dark' : 'bg-spinach-dark'}`}
								>
									{bad ? (
										<X size={20} strokeWidth={4} aria-hidden="true" />
									) : (
										<Check size={20} strokeWidth={4} aria-hidden="true" />
									)}
								</span>
							)}
						</span>
						{t(name === 'paid' ? 'farmer.paid' : `farmer.mine.step.${name}`)}
					</li>
				);
			})}
		</ol>
	);
}

/** The farmer: how much comes, what came, why it is so much, and where it goes. */
export default function Mine({
	pack,
	money,
	prices,
	name,
}: {
	pack: Pack;
	money: FarmerMoney | null;
	prices: { name: string; picture: PictureName; unit: 'kg' | 'eggs'; prices: Record<string, number> }[];
	name: string;
}) {
	const t = texts(pack) as T;
	const { owed, year, payments, way, next, backs } = money ?? none;
	const [at, setAt] = useState<string | 'way' | null>(null);
	const [form, setForm] = useState<{ kind: PayKind | null; bank: string; number: string; holder: string }>({
		kind: null,
		bank: '',
		number: '',
		holder: name,
	});
	const [problem, setProblem] = useState('');
	const open = payments.find((one) => one.number === at);
	const comes =
		owed +
		payments
			.filter((one) => one.state === 'ready' || one.state === 'sent')
			.reduce((all, one) => all + one.net, 0);
	const post = (url: string, data: Record<string, string | boolean | null> = {}) =>
		router.post(url, data, {
			preserveScroll: true,
			onError: (errors) => setProblem(Object.values(errors)[0] ?? ''),
			onSuccess: () => {
				setProblem('');
				if (url.endsWith('/way')) setAt(null);
			},
		});
	const top = (title: string, onBack: (() => void) | null) => {
		const look = 'grid size-14 flex-none place-items-center rounded-full';
		const arrow = <ArrowLeft size={34} strokeWidth={2.6} aria-hidden="true" />;
		return (
			<div className="bg-soil px-4 py-5 text-white">
				<div className="mx-auto flex max-w-2xl items-center gap-2">
					{onBack ? (
						<button type="button" onClick={onBack} aria-label={t('farmer.back')} className={look}>
							{arrow}
						</button>
					) : (
						<Link href="/home" aria-label={t('farmer.back')} className={look}>
							{arrow}
						</Link>
					)}
					<h1 className="flex-1 text-[27px] tracking-normal">{title}</h1>
					<SpeakButton pack={pack} say="farmer.mine.say" look="bg-white text-soil" />
				</div>
			</div>
		);
	};
	const where = (one: Way) => (
		<div className="flex items-center gap-4">
			<span className="grid size-20 flex-none place-items-center rounded-full bg-white">
				<Picture name={kinds[one.kind].picture} size={56} />
			</span>
			<p className="text-[22px] leading-snug">
				<strong className="block">{one.bank ?? t(`farmer.mine.${one.kind}`)}</strong>
				{t('farmer.mine.ends', { last: one.last })}
			</p>
		</div>
	);
	const input = 'min-h-16 w-full rounded-2xl border-3 border-soil bg-white px-4 text-2xl';

	if (at === 'way') {
		const step = form.kind === null ? 'how' : form.kind === 'bank' && !form.bank ? 'which-bank' : 'number';
		return (
			<main lang={pack.language} className="min-h-dvh bg-white pb-10 font-field">
				<Head title={t('farmer.mine.where')} />
				{top(t(step === 'number' ? 'farmer.mine.where' : `farmer.mine.${step}`), () =>
					step === 'how'
						? setAt(null)
						: setForm(form.bank ? { ...form, bank: '' } : { ...form, kind: null, number: '' }),
				)}
				<div className="mx-auto grid max-w-2xl grid-cols-1 gap-3.5 p-5">
					{step === 'how' &&
						(Object.keys(kinds) as PayKind[]).map((one) => (
							<button
								key={one}
								type="button"
								onClick={() => setForm({ ...form, kind: one })}
								className="flex min-h-32 items-center gap-5 rounded-[30px] bg-mist p-5 text-left text-[22px] leading-snug font-bold active:scale-[.98]"
							>
								<Picture name={kinds[one].picture} size={84} />
								{t(`farmer.mine.${one}`)}
							</button>
						))}
					{step === 'which-bank' && (
						<div className="grid grid-cols-2 gap-3.5">
							{Object.entries(banks).map(([key, one]) => (
								<button
									key={key}
									type="button"
									onClick={() => setForm({ ...form, bank: key })}
									className="min-h-24 rounded-[26px] bg-maize p-2 text-[22px] leading-tight font-bold active:scale-[.97]"
								>
									{one}
								</button>
							))}
						</div>
					)}
					{step === 'number' && (
						<form
							className="grid gap-5"
							onSubmit={(event) => {
								event.preventDefault();
								post('/my/money/way', form);
							}}
						>
							<label className="grid gap-2 text-[22px] font-bold">
								{t(form.kind === 'bank' ? 'farmer.mine.number' : 'farmer.mine.phone')}
								<input
									inputMode="numeric"
									autoComplete="off"
									value={form.number}
									onChange={(event) => setForm({ ...form, number: event.target.value })}
									className={input}
								/>
							</label>
							{form.kind === 'bank' && (
								<label className="grid gap-2 text-[22px] font-bold">
									{t('farmer.mine.holder')}
									<input
										autoComplete="off"
										value={form.holder}
										onChange={(event) => setForm({ ...form, holder: event.target.value })}
										className={input}
									/>
								</label>
							)}
							{problem && (
								<p role="alert" className="text-xl font-bold text-tomato-dark">
									{problem}
								</p>
							)}
							<p className="rounded-3xl bg-maize-soft p-4 text-xl font-bold">{t('farmer.mine.pin')}</p>
							<button
								type="submit"
								className="flex min-h-18 items-center justify-center gap-3 rounded-3xl bg-spinach text-[24px] font-bold text-white"
							>
								<Check size={34} strokeWidth={3} aria-hidden="true" />
								{t('farmer.mine.save')}
							</button>
						</form>
					)}
				</div>
			</main>
		);
	}

	if (open)
		return (
			<main lang={pack.language} className="min-h-dvh bg-white pb-10 font-field">
				<Head title={rand(open.net)} />
				{top(shortDay(open.day, pack.language), () => setAt(null))}
				<div className="mx-auto grid max-w-2xl grid-cols-1 gap-5 p-5">
					<section className={`grid gap-5 rounded-[32px] p-5 ${looks[open.state]}`}>
						<div className="text-center">
							<p className="text-[22px] font-bold">
								{t(open.state === 'paid' ? 'farmer.paid' : `farmer.mine.${open.state}`)}
							</p>
							<p className="text-[48px] leading-tight font-bold tabular-nums">{rand(open.net)}</p>
						</div>
						<Steps state={open.state} t={t} />
						{open.why && (
							<p className="text-[22px] leading-snug font-bold">{t(`farmer.mine.why.${open.why}`)}</p>
						)}
					</section>
					<section className="grid grid-cols-1 gap-3">
						<h2 className="text-[24px] tracking-normal">{t('farmer.mine.earned')}</h2>
						{open.lines.map((one) => (
							<div
								key={one.slip}
								className="flex items-center gap-3 rounded-[26px] bg-mist p-4 max-[379px]:gap-2 max-[379px]:p-3"
							>
								<Picture name={one.picture} size={60} />
								<div className="min-w-0 flex-1 text-xl leading-snug">
									<p className="flex items-center gap-2 text-[22px] font-bold">
										{one.unit === 'eggs'
											? t('farmer.mine.eggs', { n: one.net })
											: `${one.net.toLocaleString('en-ZA')} kg`}
										<GradeMark grade={one.grade as 'A'} size={34} />
									</p>
									{t(one.unit === 'eggs' ? 'farmer.mine.egg' : 'farmer.mine.each', {
										price: rand(one.price),
									})}
								</div>
								<strong className="text-[22px] whitespace-nowrap tabular-nums">{rand(one.cents)}</strong>
							</div>
						))}
						{open.backs.map((one) => (
							<div
								key={one.id}
								className="flex items-center justify-between gap-3 rounded-[26px] bg-maize-soft p-4 text-xl"
							>
								<span>
									<strong className="block">{t('farmer.mine.off')}</strong>
									{one.what}
								</span>
								<strong className="text-[22px] whitespace-nowrap tabular-nums">{rand(-one.cents)}</strong>
							</div>
						))}
						<p className="flex justify-between border-t-4 border-soil px-4 pt-3 text-[26px] font-bold">
							<span>{t('farmer.mine.get')}</span>
							<span className="tabular-nums">{rand(open.net)}</span>
						</p>
					</section>
					{open.asked ? (
						<p className="rounded-[28px] bg-mist p-5 text-xl leading-snug font-bold">
							{open.asked.answer ?? t('farmer.mine.asked')}
						</p>
					) : (
						open.state !== 'ready' && (
							<BigButton tone="no" icon={Hand} onClick={() => post(`/my/money/${open.number}/question`)}>
								{t('farmer.mine.wrong')}
							</BigButton>
						)
					)}
				</div>
			</main>
		);

	return (
		<main lang={pack.language} className="min-h-dvh bg-white pb-10 font-field">
			<Head title={t('farmer.money')} />
			{top(t('farmer.money'), null)}
			<div className="mx-auto grid max-w-2xl grid-cols-1 gap-5 p-5">
				<section
					className={`flex items-center gap-5 rounded-[32px] p-5 ${comes > 0 ? 'bg-maize' : 'bg-spinach text-white'}`}
				>
					<span className="grid size-24 flex-none place-items-center rounded-full bg-white">
						<Picture name="money" size={68} />
					</span>
					<div className="min-w-0 leading-tight">
						<p className="text-[20px] font-bold">
							{t(comes > 0 ? 'farmer.mine.comes' : 'farmer.mine.nothing')}
						</p>
						{comes > 0 && (
							<p className="text-[clamp(32px,11vw,46px)] font-bold whitespace-nowrap tabular-nums">
								{rand(comes)}
							</p>
						)}
					</div>
				</section>
				{problem && (
					<p role="alert" className="rounded-3xl bg-tomato-soft p-4 text-xl font-bold">
						{problem}
					</p>
				)}
				{backs
					.filter((one) => one.state === 'asks')
					.map((one) => (
						<section key={one.id} className="grid gap-4 rounded-[32px] bg-beetroot p-5 text-white">
							<h2 className="text-[24px] leading-snug tracking-normal">{t('farmer.mine.back.ask')}</h2>
							<p className="rounded-3xl bg-white p-4 text-[22px] leading-snug text-soil">
								<strong className="block">{one.what}</strong>
								{t('farmer.mine.back.part', { part: one.part, rand: rand(one.cents) })}
							</p>
							<div className="grid grid-cols-2 gap-3">
								<BigButton
									tone="soil"
									icon={X}
									onClick={() => post(`/my/money/back/${one.id}`, { yes: false })}
								>
									{t('farmer.no')}
								</BigButton>
								<BigButton
									tone="yes"
									icon={Check}
									onClick={() => post(`/my/money/back/${one.id}`, { yes: true })}
								>
									{t('farmer.yes')}
								</BigButton>
							</div>
						</section>
					))}
				{next && (
					<section className="grid gap-4 rounded-[32px] bg-maize-soft p-5">
						<p className="flex gap-3 text-[22px] leading-snug font-bold">
							<TriangleAlert size={34} aria-hidden="true" className="flex-none" />
							{next.state === 'asks'
								? t('farmer.mine.checks')
								: t('farmer.mine.next', { day: shortDay(next.from ?? '', pack.language) })}
						</p>
						{where(next)}
						<BigButton tone="no" icon={Hand} onClick={() => post(`/my/money/way/${next.id}/stop`)}>
							{t('farmer.mine.not-me')}
						</BigButton>
					</section>
				)}
				{!way && !next && (
					<section className="grid gap-4 rounded-[32px] bg-tomato p-5 text-white">
						<p className="text-[24px] leading-snug font-bold">{t('farmer.mine.no-way')}</p>
						<BigButton tone="maize" icon={Plus} onClick={() => setAt('way')}>
							{t('farmer.mine.add')}
						</BigButton>
					</section>
				)}
				{payments.map((one) => (
					<button
						key={one.number}
						type="button"
						onClick={() => setAt(one.number)}
						className={`grid gap-4 rounded-[32px] p-5 text-left active:scale-[.98] ${looks[one.state]}`}
					>
						<span className="flex flex-wrap items-baseline justify-between gap-x-3">
							<strong className="text-[34px] leading-tight whitespace-nowrap tabular-nums">
								{rand(one.net)}
							</strong>
							<span className="text-xl font-bold">{shortDay(one.day, pack.language)}</span>
						</span>
						<Steps state={one.state} t={t} />
					</button>
				))}
				{payments.length === 0 && owed === 0 && (
					<div className="grid place-items-center gap-3 rounded-[30px] bg-mist p-8 text-center">
						<Picture name="scale" size={120} />
						<p className="text-[22px] font-bold">{t('farmer.mine.none')}</p>
					</div>
				)}
				{year > 0 && (
					<p className="flex items-center justify-between gap-3 rounded-[28px] bg-spinach-soft p-5 text-[22px] font-bold">
						<span>{t('farmer.mine.year')}</span>
						<span className="whitespace-nowrap tabular-nums">{rand(year)}</span>
					</p>
				)}
				{backs
					.filter((one) => one.state === 'agreed')
					.map((one) => (
						<p key={one.id} className="rounded-[28px] bg-mist p-5 text-xl leading-snug">
							<strong className="block text-[22px]">{one.what}</strong>
							{t('farmer.mine.back.left', { rand: rand(one.left) })}
						</p>
					))}
				{way && (
					<section className="grid gap-4 rounded-[32px] bg-mist p-5">
						<h2 className="text-[24px] tracking-normal">{t('farmer.mine.where')}</h2>
						{where(way)}
						<BigButton tone="soil" icon={Pencil} onClick={() => setAt('way')}>
							{t('farmer.mine.change')}
						</BigButton>
					</section>
				)}
				{prices.length > 0 && (
					<section className="grid grid-cols-1 gap-3">
						<h2 className="text-[24px] tracking-normal">{t('farmer.mine.prices')}</h2>
						<p className="text-xl leading-snug">{t('farmer.mine.prices.say')}</p>
						{prices.map((one) => (
							<div key={one.name} className="rounded-[28px] bg-spinach-soft p-4">
								<p className="mb-2 flex items-center gap-3 text-[22px] leading-tight font-bold">
									<Picture name={one.picture} size={54} />
									{one.name}
								</p>
								<ul className="grid grid-cols-3 gap-2">
									{(['A', 'B', 'C'] as const).map((grade) => (
										<li key={grade} className="grid justify-items-center gap-1 rounded-2xl bg-white p-2">
											<GradeMark grade={grade} size={36} />
											<strong className="text-[19px] whitespace-nowrap tabular-nums">
												{rand(one.prices[grade] ?? 0)}
											</strong>
										</li>
									))}
								</ul>
							</div>
						))}
					</section>
				)}
			</div>
		</main>
	);
}
