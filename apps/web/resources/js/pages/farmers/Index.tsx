import { Link, router, usePage } from '@inertiajs/react';
import { FileUp, Plus, Search, X } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { Office } from '@/layouts/Office';
import { kindNames, kindPictures, type SmallFarmer } from '@/lib/farmers';
import { Face } from '@/ui/Face';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';

interface Props {
	farmers: SmallFarmer[];
	next: string | null;
	previous: string | null;
	many: boolean;
	search: string;
	area: { id: string; name: string } | null;
	farms: string | null;
	show: 'ask' | 'left' | null;
	kinds: string[];
}

export default function Index({ farmers, next, previous, many, search, area, farms, show, kinds }: Props) {
	const { may } = usePage<{ may: string[] }>().props;
	const [words, setWords] = useState(search);
	const go = (change: Record<string, string | undefined>) =>
		router.get(
			'/hq/farmers',
			Object.fromEntries(
				Object.entries({
					search: words,
					farms: farms ?? '',
					show: show ?? '',
					area: area?.id ?? '',
					...change,
				}).filter(([, value]) => value),
			) as Record<string, string>,
			{ preserveState: true, preserveScroll: true },
		);
	const find = (event: FormEvent) => {
		event.preventDefault();
		go({});
	};
	const write = may.includes('farmers.write');
	const tabs = [
		[null, 'All'],
		['ask', 'Still to ask'],
		['left', 'Left'],
	] as const;

	return (
		<Office title="Farmers">
			{write && (
				<div className="mb-5 flex flex-wrap gap-3">
					<Link
						href="/hq/farmers/new"
						className="inline-flex min-h-16 flex-1 items-center justify-center gap-2.5 rounded-2xl bg-main px-7 text-xl font-semibold text-on-main hover:bg-main-dark hover:text-white sm:flex-none"
					>
						<Plus size={28} strokeWidth={2.8} aria-hidden="true" />
						Add a farmer
					</Link>
					<Link
						href="/hq/farmers/list"
						className="inline-flex min-h-16 flex-1 items-center justify-center gap-2.5 rounded-2xl border-2 border-soil px-6 text-lg font-semibold hover:bg-mist sm:flex-none"
					>
						<FileUp size={24} aria-hidden="true" />
						Add a list
					</Link>
				</div>
			)}
			<search>
				<form onSubmit={find} className="relative mb-4">
					<input
						type="search"
						aria-label="Name, phone, farmer number or ID"
						placeholder="Name, phone, number or ID"
						value={words}
						onChange={(event) => setWords(event.target.value)}
						className="min-h-15 w-full rounded-2xl border-2 border-soil-soft pr-17 pl-5 text-xl placeholder:text-soil-soft"
					/>
					<button
						type="submit"
						aria-label="Search"
						className="absolute inset-y-1.5 right-1.5 grid w-13 place-items-center rounded-xl bg-soil text-white"
					>
						<Search size={24} aria-hidden="true" />
					</button>
				</form>
			</search>
			<div className="mb-5 flex flex-wrap items-center gap-2.5">
				{tabs.map(([key, name]) => (
					<button
						key={name}
						type="button"
						aria-pressed={show === key}
						onClick={() => go({ show: key ?? undefined })}
						className={`min-h-12 rounded-xl px-4 text-lg font-semibold ${show === key ? 'bg-soil text-white' : 'bg-mist hover:bg-line'}`}
					>
						{name}
					</button>
				))}
				<select
					aria-label="What they farm"
					value={farms ?? ''}
					onChange={(event) => go({ farms: event.target.value })}
					className="min-h-12 rounded-xl border-2 border-soil-soft bg-white px-3 text-lg"
				>
					<option value="">Every kind of farm</option>
					{kinds.map((kind) => (
						<option key={kind} value={kind}>
							{kindNames[kind]}
						</option>
					))}
				</select>
				{area && (
					<button
						type="button"
						onClick={() => go({ area: undefined })}
						className="inline-flex min-h-12 items-center gap-2 rounded-xl bg-maize px-4 text-lg font-semibold"
					>
						Only {area.name}
						<X size={20} aria-hidden="true" />
						<span className="sr-only">Show every area</span>
					</button>
				)}
			</div>
			{many && (
				<p role="status" className="mb-4 rounded-2xl bg-maize px-5 py-4 text-lg font-semibold">
					Many farmers have this name. Write more of the name, or a phone number.
				</p>
			)}
			{farmers.length === 0 ? (
				<div className="flex flex-col items-center gap-4 rounded-3xl bg-mist px-6 py-14 text-center">
					<Picture name="tray" size={104} />
					<p className="text-2xl font-bold">{show === 'ask' ? 'Everybody was asked' : 'No farmers found'}</p>
					<p className="text-lg">
						{show === 'ask'
							? 'There is nothing to do here.'
							: write
								? 'Try a shorter name, or add the first farmer.'
								: 'Try a shorter name.'}
					</p>
				</div>
			) : (
				<ul className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
					{farmers.map((one) => (
						<li key={one.id}>
							<Link
								href={`/hq/farmers/${one.id}`}
								className="flex min-h-28 items-center gap-4 rounded-3xl border-2 border-line p-4 hover:bg-mist"
							>
								<Face face={one.face} photo={one.photo} size={72} />
								<span className="min-w-0 flex-1">
									<span className="block text-xl font-bold leading-tight tracking-tight">{one.name}</span>
									<span className="block text-soil-soft">{one.area}</span>
									<span className="mt-1.5 flex flex-wrap items-center gap-1.5">
										{one.farms.slice(0, 4).map((kind) => (
											<Picture
												key={kind}
												name={kindPictures[kind] ?? 'spinach'}
												size={30}
												label={kindNames[kind]}
											/>
										))}
										{!one.asked && <Status kind="wait">Still to ask</Status>}
									</span>
								</span>
							</Link>
						</li>
					))}
				</ul>
			)}
			<nav aria-label="Pages" className="mt-6 flex justify-between gap-3">
				{[
					[previous, 'Back'],
					[next, 'More'],
				].map(([href, name]) =>
					href ? (
						<Link
							key={name}
							href={href}
							className="inline-flex min-h-13 items-center rounded-xl border-2 border-soil px-7 text-lg font-semibold hover:bg-mist"
						>
							{name}
						</Link>
					) : (
						<span key={name} />
					),
				)}
			</nav>
		</Office>
	);
}
