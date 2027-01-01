import { ArrowLeft, type LucideIcon, Square, Volume2 } from 'lucide-react';
import type { ReactNode } from 'react';
import type { PictureName } from '@/art/art';
import { type Pack, texts } from '@/lib/texts';
import { useVoice } from '@/lib/voice';
import { Picture } from '@/ui/Picture';

/*
| The building blocks of every farmer screen.
| One question on a screen, at most four pictures, and nothing smaller than a thumb.
*/

const tones = {
	yes: 'bg-spinach text-white',
	no: 'bg-tomato text-white',
	ask: 'bg-beetroot text-white',
	soil: 'bg-soil text-white',
	maize: 'bg-maize text-soil',
} as const;

export function BigButton({
	tone,
	icon: Icon,
	children,
	onClick,
}: {
	tone: keyof typeof tones;
	icon?: LucideIcon;
	children: ReactNode;
	onClick?: () => void;
}) {
	return (
		<button
			type="button"
			onClick={onClick}
			className={`flex min-h-18 w-full items-center justify-center gap-3 rounded-3xl px-4 text-[22px] font-bold leading-tight active:scale-[.97] motion-safe:transition-transform ${tones[tone]}`}
		>
			{Icon && <Icon size={32} strokeWidth={2.8} aria-hidden="true" className="flex-none" />}
			{children}
		</button>
	);
}

/** A big picture with one or two words. The picture carries the meaning. */
export function Tile({
	picture,
	children,
	className,
	onClick,
}: {
	picture: PictureName;
	children: ReactNode;
	className: string;
	onClick?: () => void;
}) {
	return (
		<button
			type="button"
			onClick={onClick}
			className={`flex flex-col items-center justify-center gap-2 rounded-[28px] px-1 py-3 text-[19px] font-bold min-[380px]:text-[21px] leading-tight active:scale-[.96] motion-safe:transition-transform ${className}`}
		>
			<Picture name={picture} size={84} />
			{children}
		</button>
	);
}

/** Reads the screen aloud. It is not shown when there is no voice in this language. */
export function SpeakButton({
	pack,
	say,
	look = 'bg-soil text-maize',
}: {
	pack: Pack;
	say: string;
	look?: string;
}) {
	const voice = useVoice(pack);
	const t = texts(pack);
	if (!voice.can(say)) return null;
	const on = voice.speaking === say;
	return (
		<button
			type="button"
			onClick={() => (on ? voice.stop() : voice.say(say))}
			aria-label={t(on ? 'farmer.stop' : 'farmer.listen')}
			className={`grid size-15 flex-none place-items-center rounded-full ${look} ${on ? 'motion-safe:animate-pulse' : ''}`}
		>
			{on ? (
				<Square size={26} fill="currentColor" aria-hidden="true" />
			) : (
				<Volume2 size={31} strokeWidth={2.4} aria-hidden="true" />
			)}
		</button>
	);
}

export function ScreenHead({
	pack,
	title,
	say,
	onBack,
	look,
}: {
	pack: Pack;
	title: string;
	say: string;
	onBack: () => void;
	look?: string;
}) {
	return (
		<div className="flex min-h-15 items-center gap-1 pr-5 pl-2">
			<button
				type="button"
				onClick={onBack}
				aria-label={texts(pack)('farmer.back')}
				className="grid size-14 flex-none place-items-center rounded-full"
			>
				<ArrowLeft size={34} strokeWidth={2.6} aria-hidden="true" />
			</button>
			<h3 className="flex-1 text-[25px] font-bold leading-tight tracking-normal">{title}</h3>
			<SpeakButton pack={pack} say={say} look={look} />
		</div>
	);
}

/** A phone around a screen, for the website and the office. On a real phone the screen fills the glass. */
export function Phone({
	children,
	className = '',
	label,
}: {
	children: ReactNode;
	className?: string;
	label: string;
}) {
	return (
		<section
			aria-label={label}
			className={`mx-auto h-[720px] w-full max-w-[372px] overflow-hidden rounded-[46px] border-[9px] border-soil bg-white font-field text-soil ${className}`}
		>
			{children}
		</section>
	);
}
