import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft, Check, Plus, TriangleAlert } from 'lucide-react';
import { useState } from 'react';
import type { PictureName } from '@/art/art';
import { BigButton, SpeakButton } from '@/field/parts';
import { deaths, type Plants } from '@/lib/giving';
import { between, number } from '@/lib/nursery';
import { type Pack, texts } from '@/lib/texts';
import { Picture } from '@/ui/Picture';

const day = (one: string, language: string) =>
	new Date(`${one}T12:00:00Z`).toLocaleDateString(language === 'en' ? 'en-ZA' : language, {
		weekday: 'long',
		day: 'numeric',
		month: 'long',
		timeZone: 'UTC',
	});

/** The farmer: what comes and where, a card to show, and three buttons. */
export default function Mine({
	pack,
	number: card,
	plants,
	wishes,
	things,
	today,
}: {
	pack: Pack;
	number: string;
	plants: Plants[];
	wishes: { id: string; name: string; picture: PictureName; asked: number }[];
	things: { key: string; name: string; picture: PictureName; tree: boolean }[];
	today: string;
}) {
	const t = texts(pack);
	const [wish, setWish] = useState<{ thing: string | null } | null>(null);
	const [gone, setGone] = useState<{ one: Plants; plants: number | null } | null>(null);
	const post = (url: string, data: Record<string, string | number | null>, done: () => void) =>
		router.post(url, data, { onSuccess: done });
	const top = (title: string, onBack: (() => void) | null) => (
		<div className="bg-spinach px-4 py-5 text-white">
			<div className="mx-auto flex max-w-2xl items-center gap-2">
				{onBack ? (
					<button
						type="button"
						onClick={onBack}
						aria-label={t('farmer.back')}
						className="grid size-14 flex-none place-items-center rounded-full"
					>
						<ArrowLeft size={34} strokeWidth={2.6} aria-hidden="true" />
					</button>
				) : (
					<Link
						href="/home"
						aria-label={t('farmer.back')}
						className="grid size-14 flex-none place-items-center rounded-full"
					>
						<ArrowLeft size={34} strokeWidth={2.6} aria-hidden="true" />
					</Link>
				)}
				<h1 className="flex-1 text-[27px] tracking-normal">{title}</h1>
				<SpeakButton pack={pack} say="farmer.plants.say" look="bg-white text-soil" />
			</div>
		</div>
	);
	if (wish) {
		const thing = things.find((one) => one.key === wish.thing);
		return (
			<main lang={pack.language} className="min-h-dvh bg-white pb-10 font-field">
				<Head title={t('farmer.plants.wish')} />
				{top(thing ? thing.name : t('farmer.plants.which'), () => setWish(thing ? { thing: null } : null))}
				<div className="mx-auto grid max-w-2xl grid-cols-2 gap-3.5 p-5">
					{thing
						? (thing.tree ? [2, 5, 10, 20] : [50, 100, 200, 500]).map((n, turn) => (
								<button
									key={n}
									type="button"
									aria-label={`${n}`}
									onClick={() => post('/my/seedlings', { thing: thing.key, asked: n }, () => setWish(null))}
									className="flex min-h-40 flex-col items-center justify-center gap-1 rounded-[30px] bg-maize active:scale-[.97]"
								>
									<span className="flex">
										{Array.from({ length: turn + 1 }, (_, it) => (
											// biome-ignore lint/suspicious/noArrayIndexKey: the same picture, more often
											<Picture key={it} name={thing.picture} size={turn > 2 ? 30 : 38} />
										))}
									</span>
									<span className="text-[40px] leading-tight font-bold">{n}</span>
								</button>
							))
						: things.map((one) => (
								<button
									key={one.key}
									type="button"
									onClick={() => setWish({ thing: one.key })}
									className="flex min-h-40 flex-col items-center justify-center gap-2 rounded-[30px] bg-mist text-[22px] font-bold active:scale-[.97]"
								>
									<Picture name={one.picture} size={84} />
									{one.name}
								</button>
							))}
				</div>
			</main>
		);
	}
	if (gone) {
		const all = gone.one.amount;
		const parts = [0, Math.round(all * 0.1), Math.round(all * 0.25), Math.round(all * 0.5), all];
		return (
			<main lang={pack.language} className="min-h-dvh bg-white pb-10 font-field">
				<Head title={t('farmer.plants.died')} />
				{top(t(gone.plants === null ? 'farmer.plants.died' : 'farmer.plants.why'), () => setGone(null))}
				<div className="mx-auto grid max-w-2xl grid-cols-2 gap-3.5 p-5">
					{gone.plants === null
						? [...new Set(parts)].map((n) => (
								<button
									key={n}
									type="button"
									onClick={() =>
										n === 0
											? post(`/my/seedlings/${gone.one.id}/died`, { plants: 0, why: null }, () =>
													setGone(null),
												)
											: setGone({ ...gone, plants: n })
									}
									className={`flex min-h-32 flex-col items-center justify-center rounded-[30px] font-bold active:scale-[.97] ${n === 0 ? 'col-span-2 bg-spinach text-white' : 'bg-maize'}`}
								>
									<span className="text-[38px] leading-tight">
										{n === 0 ? t('farmer.plants.none-died') : number(n)}
									</span>
								</button>
							))
						: Object.entries(deaths).map(([key, one]) => (
								<button
									key={key}
									type="button"
									onClick={() =>
										post(`/my/seedlings/${gone.one.id}/died`, { plants: gone.plants, why: key }, () =>
											setGone(null),
										)
									}
									className="flex min-h-36 flex-col items-center justify-center gap-2 rounded-[30px] bg-mist text-[22px] font-bold active:scale-[.97]"
								>
									<Picture name={one.picture} size={78} />
									{t(`farmer.plants.why.${key}`)}
								</button>
							))}
				</div>
			</main>
		);
	}
	return (
		<main lang={pack.language} className="min-h-dvh bg-white pb-10 font-field">
			<Head title={t('farmer.plants')} />
			{top(t('farmer.plants'), null)}
			<div className="mx-auto grid max-w-2xl gap-5 p-5">
				{plants
					.filter((one) => one.stopped || one.state === 'set' || one.died === null)
					.map((one) => {
						const comes = one.state === 'set';
						return (
							<section
								key={one.id}
								className={`rounded-[32px] p-5 ${one.stopped ? 'bg-tomato text-white' : comes ? 'bg-maize' : 'bg-spinach-soft'}`}
							>
								<div className="flex items-center gap-5">
									<span className="grid size-26 flex-none place-items-center rounded-full bg-white">
										<Picture name={one.picture} size={72} />
									</span>
									<div className="min-w-0 leading-tight">
										<p className="text-[40px] font-bold">{number(one.amount)}</p>
										<h2 className="text-2xl tracking-normal">{one.name}</h2>
									</div>
								</div>
								{one.stopped ? (
									<p className="mt-4 flex gap-3 text-[22px] leading-snug font-bold">
										<TriangleAlert size={36} aria-hidden="true" className="flex-none" />
										{t('farmer.plants.stopped')}
									</p>
								) : comes ? (
									<div className="mt-4 grid gap-1 text-[22px] leading-snug">
										<p className="font-bold">
											{one.day ? day(one.day, pack.language) : t('farmer.plants.soon')}
											{one.time && `, ${one.time}`}
										</p>
										{one.place && <p>{one.place}</p>}
										{one.day && (
											<p className="mt-3 rounded-3xl bg-white p-4 text-center">
												{t('farmer.plants.card')}
												<strong className="block text-[32px] tracking-wide tabular-nums">{card}</strong>
											</p>
										)}
									</div>
								) : one.plant && !one.planted ? (
									<div className="mt-4 grid gap-3">
										{one.before && one.before >= today && (
											<p className="text-[22px] leading-snug">
												{t('farmer.plants.before', { n: between(today, one.before) })}
											</p>
										)}
										<BigButton
											tone="yes"
											icon={Check}
											onClick={() => post(`/my/seedlings/${one.id}/planted`, { day: today }, () => {})}
										>
											{t('farmer.plants.planted')}
										</BigButton>
									</div>
								) : (
									one.plant && (
										<div className="mt-4">
											<BigButton tone="soil" onClick={() => setGone({ one, plants: null })}>
												{t('farmer.plants.died')}
											</BigButton>
										</div>
									)
								)}
							</section>
						);
					})}
				{wishes.map((one) => (
					<section key={one.id} className="flex items-center gap-5 rounded-[32px] bg-mist p-5">
						<Picture name={one.picture} size={64} />
						<p className="text-[22px] leading-snug">
							<strong className="block">{`${number(one.asked)} ${one.name}`}</strong>
							{t('farmer.plants.wished')}
						</p>
					</section>
				))}
				{plants.length + wishes.length === 0 && (
					<div className="grid place-items-center gap-4 rounded-[30px] bg-mist p-8 text-center">
						<Picture name="tray" size={130} />
						<p className="text-2xl font-bold">{t('farmer.plants.none')}</p>
					</div>
				)}
				<BigButton tone="ask" icon={Plus} onClick={() => setWish({ thing: null })}>
					{t('farmer.plants.wish')}
				</BigButton>
			</div>
		</main>
	);
}
