import { Head, Link } from '@inertiajs/react';
import { ArrowRight, LogIn } from 'lucide-react';
import type { PictureName } from '@/art/art';
import { food } from '@/lib/market';
import { rand } from '@/lib/money';
import { number, shortDay } from '@/lib/nursery';
import { exact } from '@/lib/weighing';
import { Logo } from '@/ui/Logo';
import { FoodPhoto } from '@/ui/MarketParts';
import { Picture } from '@/ui/Picture';

const looks = ['bg-maize', 'bg-white', 'bg-beetroot-soft', 'bg-water-soft', 'bg-spinach-soft'];
const link = 'inline-flex min-h-15 items-center justify-center gap-2.5 rounded-xl px-6 text-xl font-semibold';

/** The market from the street. Who walks past sees what there is, before anybody asks for a name. */
export default function Door({
	goods,
	soon,
	buyers,
	wards,
}: {
	goods: {
		name: string;
		picture: PictureName;
		unit: 'kg' | 'eggs';
		amount: number;
		from: number;
		photo: string | null;
	}[];
	soon: { name: string; picture: PictureName; from: string }[];
	buyers: number;
	wards: number;
}) {
	return (
		<div className="min-h-dvh bg-spinach text-soil">
			<Head title="The market" />
			<header className="mx-auto flex max-w-6xl items-center justify-between gap-4 px-4 py-4 text-white sm:px-6">
				<Logo look="white" size={28} />
				<Link
					href="/sign-in"
					className="inline-flex min-h-12 items-center gap-2 rounded-xl px-3 text-lg font-semibold hover:bg-white/10"
				>
					<LogIn size={22} aria-hidden="true" />
					Sign in
				</Link>
			</header>
			<main className="mx-auto max-w-6xl px-4 pb-16 sm:px-6">
				<div className="grid items-end gap-6 py-8 lg:grid-cols-[1.3fr_1fr] lg:py-14">
					<h1 className="text-[46px] leading-[0.98] text-white sm:text-[80px]">
						Picked here. On your shelf tomorrow.
					</h1>
					<div className="grid gap-5 text-xl leading-snug text-white">
						<p>
							{goods.length === 0
								? 'Everything is sold today. See what comes next.'
								: `Food from small farms in ${number(wards)} ${wards === 1 ? 'ward' : 'wards'}, weighed and graded. Order until 14:00 and get it the next day.`}
						</p>
						<Link href="/market/join" className={`${link} bg-maize text-soil`}>
							Buy here
							<ArrowRight size={26} aria-hidden="true" />
						</Link>
					</div>
				</div>
				{goods.length > 0 && (
					<section aria-labelledby="now">
						<h2 id="now" className="sr-only">
							There now
						</h2>
						<ul className="grid grid-cols-1 gap-3 min-[420px]:grid-cols-2 lg:grid-cols-4">
							{goods.map((one, n) => (
								<li
									key={one.name}
									className={`overflow-hidden rounded-[30px] ${looks[n % looks.length]} ${n === 0 ? 'lg:col-span-2 lg:row-span-2' : ''}`}
								>
									<FoodPhoto
										photo={one.photo}
										picture={one.picture}
										name={food(one.name)}
										className={n === 0 ? 'h-40 lg:h-80' : 'h-36'}
									/>
									<div className="p-4">
										<h3 className={n === 0 ? 'text-[28px] lg:text-[44px]' : 'text-[24px]'}>
											{food(one.name)}
										</h3>
										<p className="text-lg leading-snug">
											{`${exact(one.amount, one.unit)} now, from `}
											<strong className="tabular-nums">{rand(one.from)}</strong>
										</p>
									</div>
								</li>
							))}
						</ul>
					</section>
				)}
				{soon.length > 0 && (
					<section aria-labelledby="soon" className="mt-12 text-white">
						<h2 id="soon" className="mb-4 text-[32px]">
							Still growing
						</h2>
						<ul className="flex flex-wrap gap-3">
							{soon.map((one) => (
								<li
									key={one.name}
									className="flex items-center gap-3 rounded-full bg-white py-2 pr-5 pl-3 text-lg text-soil"
								>
									<Picture name={one.picture} size={40} />
									<span>
										<strong>{food(one.name)}</strong>
										{`, from ${shortDay(one.from)}`}
									</span>
								</li>
							))}
						</ul>
					</section>
				)}
				<section
					aria-labelledby="how"
					className="mt-14 grid gap-6 rounded-[36px] bg-white p-6 sm:p-10 lg:grid-cols-[1fr_auto]"
				>
					<div>
						<h2 id="how" className="text-[32px]">
							How it goes
						</h2>
						<ol className="mt-5 grid gap-5 sm:grid-cols-3">
							{(
								[
									['phone', 'Tell us who you are', 'A name, an address and your phone. Two minutes.'],
									['hands', 'We say hello', 'Somebody looks at your shop. Mostly within a day.'],
									['truck', 'The car comes', 'You count the food, sign, and pay later.'],
								] as const
							).map(([picture, title, text]) => (
								<li key={title} className="text-lg leading-snug">
									<Picture name={picture} size={72} />
									<strong className="mt-2 block text-xl">{title}</strong>
									{text}
								</li>
							))}
						</ol>
					</div>
					<div className="grid content-end gap-3">
						<Link href="/market/join" className={`${link} bg-soil text-white`}>
							Buy here
							<ArrowRight size={26} aria-hidden="true" />
						</Link>
						{buyers > 4 && <p className="text-lg">{`${number(buyers)} shops and kitchens buy here.`}</p>}
					</div>
				</section>
			</main>
		</div>
	);
}
