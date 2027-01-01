import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import type { PictureName } from '@/art/art';
import { type Pack, texts } from '@/lib/texts';
import { Button } from '@/ui/Button';
import { Logo } from '@/ui/Logo';
import { Picture } from '@/ui/Picture';

/** One page to hang on the wall. The code lets a buyer check it, without telling who the farmer is. */
export default function Certificate({
	name,
	area,
	lesson,
	picture,
	number,
	day,
	code,
	back,
	pack,
}: {
	name: string;
	area: string;
	lesson: string;
	picture: PictureName;
	number: string;
	day: string;
	code: string;
	back: string;
	pack: Pack;
}) {
	const t = texts(pack);
	const date = new Intl.DateTimeFormat('en-ZA', { dateStyle: 'long' }).format(new Date(day));
	return (
		<main className="grid min-h-dvh content-start justify-items-center gap-6 bg-mist p-4 sm:p-8 print:block print:bg-white print:p-0">
			<Head title={t('farmer.certificate')} />
			<section
				lang={pack.language}
				aria-label={t('farmer.certificate')}
				className="w-full max-w-3xl overflow-hidden rounded-[36px] bg-maize font-field [print-color-adjust:exact] print:h-[190mm] print:max-w-none print:rounded-none"
			>
				<div className="bg-menu px-6 py-4">
					<Logo look="white" size={26} />
				</div>
				<div className="furrows grid place-items-center gap-3 px-5 pt-8 pb-7 text-center">
					<div className="relative grid size-52 place-items-center rounded-full bg-white">
						<Picture name={picture} size={138} />
						<span className="absolute -right-3 -bottom-1 rounded-full bg-beetroot p-3">
							<Picture name="star" size={48} />
						</span>
					</div>
					<h1 className="mt-3 max-w-full break-words text-[38px] tracking-normal sm:text-[56px]">{name}</h1>
					<p className="text-2xl">{t('farmer.certificate.knows')}</p>
					<p className="text-[28px] font-bold leading-tight sm:text-[36px]">{lesson}</p>
				</div>
				<div className="flex flex-wrap items-center justify-between gap-4 bg-white px-6 py-5">
					<div>
						<p className="text-2xl font-bold tabular-nums">{number}</p>
						<p className="text-lg">{date}</p>
						<p className="text-lg">{area}</p>
					</div>
					<img src={code} alt={`Code to check ${number}`} className="size-28" />
				</div>
			</section>
			<div className="flex flex-wrap justify-center gap-3 print:hidden">
				<Link
					href={back}
					className="inline-flex min-h-15 items-center gap-2.5 rounded-xl border-2 border-soil bg-white px-6 text-xl font-semibold"
				>
					<ArrowLeft size={24} aria-hidden="true" />
					{t('farmer.back')}
				</Link>
				<Button large icon={Printer} onClick={() => window.print()}>
					Print
				</Button>
			</div>
		</main>
	);
}
