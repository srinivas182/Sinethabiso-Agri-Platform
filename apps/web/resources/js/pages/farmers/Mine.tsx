import { Head, Link, router } from '@inertiajs/react';
import { ArrowLeft } from 'lucide-react';
import { useState } from 'react';
import { ConsentQuestion } from '@/field/Consent';
import { SpeakButton } from '@/field/parts';
import { type Pack, texts } from '@/lib/texts';

export default function Mine({
	answers,
	purposes,
	pack,
}: {
	answers: Record<string, boolean>;
	purposes: string[];
	pack: Pack;
}) {
	const t = texts(pack);
	const [busy, setBusy] = useState(false);
	return (
		<main lang={pack.language} className="min-h-dvh bg-white pb-10 font-field">
			<Head title={t('farmer.consent.mine')} />
			<div className="bg-maize px-4 py-5">
				<div className="mx-auto flex max-w-md items-center gap-2">
					<Link
						href="/home"
						aria-label={t('farmer.back')}
						className="grid size-14 flex-none place-items-center rounded-full"
					>
						<ArrowLeft size={34} strokeWidth={2.6} aria-hidden="true" />
					</Link>
					<h1 className="flex-1 text-[27px] tracking-normal">{t('farmer.consent.mine')}</h1>
					<SpeakButton pack={pack} say="farmer.consent.change" />
				</div>
			</div>
			<div className="mx-auto grid max-w-md gap-4 p-5">
				<p className="text-xl font-bold leading-snug">
					{t('farmer.consent.change')} {t('farmer.consent.erased')}
				</p>
				{purposes.map((purpose) => (
					<ConsentQuestion
						key={purpose}
						pack={pack}
						purpose={purpose}
						answer={answers[purpose]}
						busy={busy}
						onAnswer={(answer) => {
							if (answers[purpose] === answer) return;
							setBusy(true);
							router.post(
								'/my/answers',
								{ purpose, answer },
								{ preserveScroll: true, preserveState: true, onFinish: () => setBusy(false) },
							);
						}}
					/>
				))}
			</div>
		</main>
	);
}
