import { Camera, Check, MapPin, MessageCircle, Users, X } from 'lucide-react';
import { type Pack, texts } from '@/lib/texts';
import { SpeakButton } from './parts';

const icons = { photo: Camera, place: MapPin, messages: MessageCircle, share: Users };
const looks = {
	photo: 'bg-maize text-soil',
	place: 'bg-water text-white',
	messages: 'bg-beetroot text-white',
	share: 'bg-tomato text-white',
};

/** One question, read aloud, with two big answers. "No" is as big and as easy as "Yes". */
export function ConsentQuestion({
	pack,
	purpose,
	answer,
	onAnswer,
	busy = false,
}: {
	pack: Pack;
	purpose: string;
	answer: boolean | undefined;
	onAnswer: (answer: boolean) => void;
	busy?: boolean;
}) {
	const t = texts(pack);
	const key = purpose as keyof typeof icons;
	const Icon = icons[key];
	const button = 'flex min-h-18 items-center justify-center gap-2.5 rounded-2xl border-3 text-2xl font-bold';
	return (
		<fieldset
			lang={pack.language}
			disabled={busy}
			className="rounded-[28px] border-2 border-line p-5 font-field"
		>
			<legend className="sr-only">{t(`farmer.consent.${purpose}`)}</legend>
			<div className="flex items-center justify-between gap-3">
				<span className={`grid size-17 place-items-center rounded-2xl ${looks[key]}`}>
					<Icon size={38} aria-hidden="true" />
				</span>
				<SpeakButton pack={pack} say={`farmer.consent.${purpose}`} />
			</div>
			<p className="my-4 text-[21px] font-bold leading-snug">{t(`farmer.consent.${purpose}`)}</p>
			<div className="grid grid-cols-2 gap-3">
				<button
					type="button"
					aria-pressed={answer === false}
					onClick={() => onAnswer(false)}
					className={`${button} ${answer === false ? 'border-soil bg-soil text-white' : 'border-soil bg-white'}`}
				>
					<X size={28} strokeWidth={3} aria-hidden="true" />
					{t('farmer.no')}
				</button>
				<button
					type="button"
					aria-pressed={answer === true}
					onClick={() => onAnswer(true)}
					className={`${button} ${answer === true ? 'border-spinach bg-spinach text-white' : 'border-soil bg-white'}`}
				>
					<Check size={28} strokeWidth={3} aria-hidden="true" />
					{t('farmer.yes')}
				</button>
			</div>
		</fieldset>
	);
}
