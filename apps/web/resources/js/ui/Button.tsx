import type { LucideIcon } from 'lucide-react';
import type { ButtonHTMLAttributes } from 'react';

type Tone = 'main' | 'strong' | 'danger' | 'quiet';

const tones: Record<Tone, string> = {
	main: 'bg-main border-main text-on-main hover:bg-main-dark hover:border-main-dark hover:text-white',
	strong: 'bg-soil border-soil text-white hover:bg-deep',
	danger: 'bg-tomato border-tomato text-white hover:bg-tomato-dark hover:border-tomato-dark',
	quiet: 'bg-white border-soil text-soil hover:bg-mist',
};

interface Props extends ButtonHTMLAttributes<HTMLButtonElement> {
	tone?: Tone;
	icon?: LucideIcon;
	busy?: boolean;
	large?: boolean;
}

export function Button({ tone = 'main', icon: Icon, busy, large, children, className = '', ...rest }: Props) {
	return (
		<button
			type="button"
			{...rest}
			disabled={busy || rest.disabled}
			aria-busy={busy}
			className={`inline-flex items-center justify-center gap-2.5 rounded-xl border-2 font-semibold transition-colors disabled:cursor-not-allowed disabled:border-line disabled:bg-line disabled:text-soil-soft ${large ? 'min-h-15 px-6 text-xl' : 'min-h-11 px-5 text-base'} ${tones[tone]} ${className}`}
		>
			{Icon && <Icon size={large ? 26 : 20} strokeWidth={2.4} aria-hidden="true" className="flex-none" />}
			{children}
		</button>
	);
}
