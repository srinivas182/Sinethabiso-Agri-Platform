import { Bluetooth, Check, CircleCheck, Clock, Mic, RotateCcw, WifiOff, X } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';
import type { PictureName } from '@/art/art';
import { type Pack, texts } from '@/lib/texts';
import { Picture } from '@/ui/Picture';
import { BigButton, Phone, ScreenHead, SpeakButton, Tile } from './parts';

export type FarmerScreen = 'home' | 'seedlings' | 'weigh' | 'saved' | 'money' | 'sell';

/** The farmer screens with example numbers. They are the real building blocks, so what works here works in the app. */
export function FarmerPhone({
	pack,
	label,
	start = 'home',
	className,
}: {
	pack: Pack;
	label: string;
	start?: FarmerScreen;
	className?: string;
}) {
	const [screen, setScreen] = useState(start);
	const ref = useRef<HTMLDivElement>(null);
	const moved = useRef(false);
	const t = texts(pack);
	const go = (next: FarmerScreen) => () => {
		moved.current = true;
		setScreen(next);
	};
	// The keyboard and the screen reader follow to the new screen.
	// biome-ignore lint/correctness/useExhaustiveDependencies: it must run when the screen changes
	useEffect(() => {
		if (moved.current) ref.current?.focus({ preventScroll: true });
	}, [screen]);

	return (
		<Phone label={label} className={className}>
			<div ref={ref} tabIndex={-1} className="flex h-full flex-col outline-none" lang={pack.language}>
				{screen === 'home' && (
					<div className="flex h-full flex-col bg-maize px-5 pt-7 pb-5">
						<div className="flex items-center justify-between">
							<h3 className="text-[27px] font-bold leading-tight tracking-normal">
								{t('farmer.hello', { name: 'Thandi' })}
							</h3>
							<SpeakButton pack={pack} say="farmer.home.say" />
						</div>
						<div className="my-4 flex items-center gap-2.5 rounded-[28px] bg-white px-3.5 py-3.5">
							<Picture name="money" size={52} />
							<div className="min-w-0 flex-1 leading-tight">
								<p className="text-lg leading-snug">{t('farmer.paid-today')}</p>
								<p className="text-[34px] font-bold leading-none min-[380px]:text-[38px]">R850</p>
							</div>
							<CircleCheck
								size={36}
								strokeWidth={2.6}
								className="flex-none text-spinach"
								aria-hidden="true"
							/>
						</div>
						<div className="grid flex-1 grid-cols-2 gap-3.5">
							<Tile picture="tray" className="bg-beetroot-soft" onClick={go('seedlings')}>
								{t('farmer.seedlings')}
							</Tile>
							<Tile picture="scale" className="bg-spinach-soft" onClick={go('weigh')}>
								{t('farmer.harvest')}
							</Tile>
							<Tile picture="money" className="bg-white" onClick={go('money')}>
								{t('farmer.money')}
							</Tile>
							<Tile picture="truck" className="bg-water-soft" onClick={go('sell')}>
								{t('farmer.sell')}
							</Tile>
						</div>
					</div>
				)}

				{(screen === 'seedlings' || screen === 'sell') && (
					<div
						className={`flex h-full flex-col pt-5 pb-5 text-white ${screen === 'sell' ? 'bg-water' : 'bg-beetroot'}`}
					>
						<ScreenHead
							pack={pack}
							title={t(`farmer.${screen}`)}
							say={`farmer.${screen}.say`}
							onBack={go('home')}
							look="bg-white text-soil"
						/>
						<div className="flex flex-1 flex-col items-center justify-center gap-7 px-6 text-center">
							<div className="grid size-56 place-items-center rounded-full bg-white">
								<Picture name={screen === 'sell' ? 'truck' : 'tray'} size={140} />
							</div>
							<p className="text-[25px] font-bold leading-snug">{t(`farmer.${screen}.say`)}</p>
						</div>
						<div className="px-5">
							<BigButton tone="maize" icon={Check} onClick={go('home')}>
								{t('farmer.ok')}
							</BigButton>
						</div>
					</div>
				)}

				{screen === 'weigh' && (
					<>
						<p className="flex items-center gap-2.5 bg-maize px-5 py-3 font-bold leading-tight">
							<WifiOff size={22} strokeWidth={2.6} aria-hidden="true" className="flex-none" />
							{t('farmer.offline')}
						</p>
						<div className="py-2">
							<ScreenHead pack={pack} title={t('farmer.weigh')} say="farmer.weigh.say" onBack={go('home')} />
						</div>
						<div className="mx-5 flex flex-1 flex-col items-center justify-center rounded-[34px] bg-deep text-white">
							<Picture name="spinach" size={96} />
							<p className="text-[84px] font-bold leading-none text-maize tabular-nums">50.0</p>
							<p className="mt-1 text-2xl font-bold">kg {t('farmer.spinach').toLowerCase()}</p>
							<p className="mt-2 flex items-center gap-2 text-[17px]">
								<Bluetooth size={20} aria-hidden="true" />
								{t('farmer.scale')}
							</p>
						</div>
						<p className="px-5 pt-4 pb-3 text-center text-2xl font-bold leading-tight">
							{t('farmer.right', { name: 'Thandi' })}
						</p>
						<div className="grid grid-cols-[1fr_1.5fr] gap-3 px-5 pb-5">
							<BigButton tone="no" icon={X} onClick={go('home')}>
								{t('farmer.no')}
							</BigButton>
							<BigButton tone="yes" icon={Check} onClick={go('saved')}>
								{t('farmer.yes')}
							</BigButton>
						</div>
					</>
				)}

				{screen === 'saved' && (
					<div className="flex h-full flex-col items-center bg-spinach px-5 pt-5 pb-5 text-white">
						<div className="flex w-full justify-end">
							<SpeakButton pack={pack} say="farmer.saved.say" look="bg-white text-soil" />
						</div>
						<div className="grid size-24 place-items-center rounded-full bg-white text-spinach">
							<Check size={62} strokeWidth={3.4} aria-hidden="true" />
						</div>
						<p className="mt-3 mb-5 text-center text-[27px] font-bold leading-tight">{t('farmer.saved')}</p>
						<div className="w-full rounded-3xl bg-white p-5 text-soil">
							<div className="flex items-center gap-4 border-line border-b-3 border-dashed pb-4">
								<Picture name="spinach" size={66} />
								<div className="leading-tight">
									<p className="text-[32px] font-bold leading-none">50.0 kg</p>
									<p className="mt-1 text-lg">{t('farmer.spinach')}</p>
								</div>
							</div>
							<p className="mt-4 text-lg">{t('farmer.to-be-paid')}</p>
							<p className="text-[40px] font-bold leading-none">R850</p>
						</div>
						<div className="mt-auto w-full">
							<BigButton tone="maize" icon={RotateCcw} onClick={go('weigh')}>
								{t('farmer.again')}
							</BigButton>
						</div>
					</div>
				)}

				{screen === 'money' && (
					<div className="flex h-full flex-col bg-spinach pt-5 text-white">
						<ScreenHead
							pack={pack}
							title={t('farmer.money')}
							say="farmer.money.say"
							onBack={go('home')}
							look="bg-white text-soil"
						/>
						<div className="px-6 pt-2 pb-5">
							<p className="text-xl">{t('farmer.paid-month')}</p>
							<p className="text-[56px] font-bold leading-none">R2,630</p>
						</div>
						<ul className="flex-1 rounded-t-[34px] bg-white px-5 pt-3 text-soil">
							{(
								[
									['spinach', 'R850', '50 kg', true],
									['egg', 'R1,240', '20', true],
									['carrot', 'R540', '60 kg', true],
									['tomato', 'R616', '44 kg', false],
								] as [PictureName, string, string, boolean][]
							).map(([picture, rand, amount, paid]) => (
								<li
									key={picture}
									className="flex items-center gap-4 border-line border-b-2 py-3 last:border-0"
								>
									<Picture name={picture} size={60} />
									<p className="flex-1 text-xl font-bold">{amount}</p>
									<div className="text-right leading-tight">
										<p className="text-[25px] font-bold">{rand}</p>
										<p
											className={`flex items-center justify-end gap-1.5 font-bold ${paid ? 'text-spinach-dark' : 'text-maize-dark'}`}
										>
											{paid ? (
												<Check size={19} strokeWidth={3} aria-hidden="true" />
											) : (
												<Clock size={19} strokeWidth={2.6} aria-hidden="true" />
											)}
											{t(paid ? 'farmer.paid' : 'farmer.waiting')}
										</p>
									</div>
								</li>
							))}
						</ul>
					</div>
				)}
			</div>
		</Phone>
	);
}

/** The voice button of the farmer home. It opens in sprint 20, so it is only shown among the building blocks. */
export function AskButton({ pack }: { pack: Pack }) {
	return (
		<BigButton tone="ask" icon={Mic}>
			{texts(pack)('farmer.speak')}
		</BigButton>
	);
}
