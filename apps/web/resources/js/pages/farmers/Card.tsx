import { Head, Link } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { kindPictures, type SmallFarmer } from '@/lib/farmers';
import { Button } from '@/ui/Button';
import { Face } from '@/ui/Face';
import { Logo } from '@/ui/Logo';
import { Picture } from '@/ui/Picture';

/** As big as a bank card. The code holds only the number, so a lost card tells a stranger nothing. */
export default function Card({ farmer, code }: { farmer: SmallFarmer; code: string }) {
	return (
		<main className="grid min-h-dvh content-start justify-items-center gap-7 bg-mist p-5 print:block print:bg-white print:p-0">
			<Head title={`Card of ${farmer.name}`} />
			<h1 className="mt-4 text-3xl print:hidden">Farmer card</h1>
			<section
				aria-label="Card"
				className="@container flex aspect-[85.6/54] w-full max-w-[520px] flex-col overflow-hidden rounded-[22px] bg-maize shadow-[0_18px_40px_#0b3b2933] [print-color-adjust:exact] print:w-[85.6mm] print:rounded-[3mm] print:shadow-none"
			>
				<div className="flex items-center justify-between bg-menu px-[4.5%] py-[2.6%]">
					<Logo look="white" size={20} />
					<span className="flex gap-1">
						{farmer.farms.slice(0, 3).map((kind) => (
							<span key={kind} className="rounded-lg bg-white p-0.5">
								<Picture name={kindPictures[kind] ?? 'spinach'} size={22} />
							</span>
						))}
					</span>
				</div>
				<div className="flex min-h-0 flex-1 items-center gap-[4%] px-[4.5%]">
					<div className="min-w-0 flex-1">
						<Face face={farmer.face} photo={farmer.photo} size="15cqw" />
						<p className="mt-1.5 line-clamp-2 text-[5cqw] font-bold leading-[1.1] tracking-tight">
							{farmer.name}
						</p>
						<p className="text-[3.5cqw] leading-tight">{farmer.area}</p>
						<p className="text-[4.2cqw] leading-tight font-bold tabular-nums">{farmer.number}</p>
					</div>
					<img
						src={code}
						alt={`Code with the number ${farmer.number}`}
						className="h-[82%] rounded-xl bg-white p-[2%]"
					/>
				</div>
			</section>
			<div className="flex flex-wrap justify-center gap-3 print:hidden">
				<Link
					href={`/hq/farmers/${farmer.id}`}
					className="inline-flex min-h-15 items-center gap-2.5 rounded-xl border-2 border-soil bg-white px-6 text-xl font-semibold"
				>
					<ArrowLeft size={24} aria-hidden="true" />
					Back
				</Link>
				<Button large icon={Printer} onClick={() => window.print()}>
					Print
				</Button>
			</div>
		</main>
	);
}
