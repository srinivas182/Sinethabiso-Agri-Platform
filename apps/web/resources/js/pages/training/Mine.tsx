import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Check } from 'lucide-react';
import type { PictureName } from '@/art/art';
import { SpeakButton } from '@/field/parts';
import { type Pack, texts } from '@/lib/texts';
import { Picture } from '@/ui/Picture';

interface Props {
	pack: Pack;
	advice: { id: string; picture: PictureName; text: string; lesson: string | null }[];
	lessons: { id: string; name: string; picture: PictureName; minutes: number; passed: boolean }[];
}
const grounds = ['bg-spinach-soft', 'bg-water-soft', 'bg-beetroot-soft', 'bg-maize-soft'];

export default function Mine({ pack, advice, lessons }: Props) {
	const t = texts(pack);
	const spoken: Pack = {
		...pack,
		texts: { ...pack.texts, ...Object.fromEntries(advice.map((one) => [one.id, one.text])) },
	};
	const open = new Set(lessons.map((one) => one.id));
	return (
		<main lang={pack.language} className="min-h-dvh bg-white pb-10 font-field">
			<Head title={t('farmer.lessons')} />
			<div className="bg-maize px-4 py-5">
				<div className="mx-auto flex max-w-2xl items-center gap-2">
					<Link
						href="/home"
						aria-label={t('farmer.back')}
						className="grid size-14 flex-none place-items-center rounded-full"
					>
						<ArrowLeft size={34} strokeWidth={2.6} aria-hidden="true" />
					</Link>
					<h1 className="flex-1 text-[27px] tracking-normal">{t('farmer.lessons')}</h1>
					<SpeakButton pack={pack} say="farmer.lessons.say" />
				</div>
			</div>
			<div className="mx-auto grid max-w-2xl gap-7 p-5">
				{advice.length > 0 && (
					<section className="grid gap-3">
						<h2 className="text-2xl tracking-normal">{t('farmer.lessons.now')}</h2>
						{advice.map((one) => (
							<div key={one.id} className="rounded-[30px] bg-beetroot p-4 text-white">
								<div className="flex items-center gap-4">
									<span className="grid size-22 flex-none place-items-center rounded-full bg-white">
										<Picture name={one.picture} size={64} />
									</span>
									<p className="flex-1 text-xl font-bold leading-snug">{one.text}</p>
								</div>
								<div className="mt-3 flex items-center justify-end gap-3">
									{one.lesson && open.has(one.lesson) && (
										<Link
											href={`/my/lessons/${one.lesson}`}
											className="grid min-h-15 flex-1 place-items-center rounded-3xl bg-white px-4 text-xl font-bold text-soil"
										>
											{t('farmer.lesson.start')}
										</Link>
									)}
									<SpeakButton pack={spoken} say={one.id} look="bg-maize text-soil" />
								</div>
							</div>
						))}
					</section>
				)}
				{lessons.length === 0 && (
					<div className="grid place-items-center gap-4 rounded-[30px] bg-mist p-8 text-center">
						<Picture name="tray" size={120} />
						<p className="text-2xl font-bold">{t('farmer.lessons.none')}</p>
					</div>
				)}
				<ul className="grid grid-cols-2 gap-3.5 sm:grid-cols-3">
					{lessons.map((one, n) => (
						<li key={one.id}>
							<Link
								href={`/my/lessons/${one.id}`}
								className={`relative flex h-full min-h-52 flex-col items-center gap-2 rounded-[30px] px-3 pt-4 pb-4 text-center text-lg font-bold leading-tight active:scale-[.97] ${grounds[n % grounds.length]}`}
							>
								<span className="grid size-28 place-items-center rounded-full bg-white">
									<Picture name={one.picture} size={80} />
								</span>
								{one.name}
								{one.passed && (
									<span className="absolute top-2.5 right-2.5 grid size-11 place-items-center rounded-full bg-spinach text-white">
										<Check size={28} strokeWidth={3.4} aria-hidden="true" />
										<span className="sr-only">{t('farmer.lesson.learned')}</span>
									</span>
								)}
							</Link>
						</li>
					))}
				</ul>
			</div>
		</main>
	);
}
