import { Link, router, usePage } from '@inertiajs/react';
import { ChevronRight, Plus, Search, X } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { Office } from '@/layouts/Office';
import { type Product, products } from '@/lib/products';
import { Initial } from '@/ui/Person';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';

interface Props {
	people: {
		id: string;
		name: string;
		blocked: boolean;
		owner: boolean;
		roles: { name: string; product: Product; area: string }[];
	}[];
	next: string | null;
	previous: string | null;
	search: string;
	role: string | null;
	area: { id: string; name: string } | null;
	roles: { key: string; name: string }[];
}

export default function People({ people, next, previous, search, role, area, roles }: Props) {
	const { may } = usePage<{ may: string[] }>().props;
	const [words, setWords] = useState(search);
	const go = (change: Record<string, string | undefined>) =>
		router.get(
			'/hq/people',
			Object.fromEntries(
				Object.entries({ search: words, role: role ?? '', area: area?.id ?? '', ...change }).filter(
					([, value]) => value,
				),
			) as Record<string, string>,
			{ preserveState: true, preserveScroll: true },
		);
	const find = (event: FormEvent) => {
		event.preventDefault();
		go({});
	};
	return (
		<Office title="People" lead="Who works here, and where.">
			<div className="mb-6 flex flex-wrap gap-3">
				<search className="flex-1 basis-full sm:basis-60">
					<form onSubmit={find} className="relative">
						<input
							type="search"
							aria-label="Name, phone or email"
							placeholder="Name, phone or email"
							value={words}
							onChange={(event) => setWords(event.target.value)}
							className="min-h-14 w-full rounded-xl border-2 border-soil-soft pr-16 pl-4 text-lg placeholder:text-soil-soft"
						/>
						<button
							type="submit"
							aria-label="Search"
							className="absolute inset-y-1.5 right-1.5 grid w-12 place-items-center rounded-lg bg-soil text-white"
						>
							<Search size={22} aria-hidden="true" />
						</button>
					</form>
				</search>
				<select
					aria-label="Role"
					value={role ?? ''}
					onChange={(event) => go({ role: event.target.value })}
					className="min-h-14 min-w-0 flex-1 rounded-xl border-2 border-soil-soft bg-white px-3 text-lg sm:flex-none"
				>
					<option value="">Every role</option>
					{roles.map((one) => (
						<option key={one.key} value={one.key}>
							{one.name}
						</option>
					))}
				</select>
				{may.includes('people.manage') && (
					<Link
						href="/hq/people/new"
						className="inline-flex min-h-14 w-full items-center justify-center gap-2.5 rounded-xl bg-main px-6 text-lg font-semibold text-on-main hover:bg-main-dark hover:text-white sm:w-auto"
					>
						<Plus size={24} strokeWidth={2.6} aria-hidden="true" />
						Add a person
					</Link>
				)}
			</div>
			{area && (
				<button
					type="button"
					onClick={() => go({ area: undefined })}
					className="mb-4 inline-flex min-h-11 items-center gap-2 rounded-xl bg-maize px-4 text-lg font-semibold"
				>
					Only {area.name}
					<X size={20} aria-hidden="true" />
					<span className="sr-only">Show every area</span>
				</button>
			)}
			{people.length === 0 ? (
				<div className="flex flex-col items-center gap-4 rounded-3xl bg-mist px-6 py-14 text-center">
					<Picture name="tray" size={92} />
					<p className="text-2xl font-bold">Nobody found</p>
					<p className="text-lg">Try a shorter name, or look in every role.</p>
				</div>
			) : (
				<ul>
					{people.map((one) => (
						<li key={one.id} className="border-line border-b-2">
							<Link
								href={`/hq/people/${one.id}`}
								className="flex min-h-20 items-center gap-4 rounded-xl px-1 py-3 hover:bg-mist sm:px-3"
							>
								<Initial name={one.name} size={52} />
								<div className="min-w-0 flex-1 sm:grid sm:grid-cols-[1fr_1.6fr] sm:items-center sm:gap-4">
									<h2 className="text-xl">{one.name}</h2>
									<ul className="leading-snug">
										{one.owner && <li>Owner of the platform</li>}
										{one.roles.map((mine) => (
											<li key={mine.name + mine.area} className="flex gap-2.5">
												<span
													aria-hidden="true"
													className={`mt-2 size-2.5 flex-none rounded-full ${products[mine.product].bar}`}
												/>
												<span>
													{mine.name}, {mine.area}
												</span>
											</li>
										))}
										{!one.owner && one.roles.length === 0 && <li className="text-soil-soft">No role</li>}
									</ul>
								</div>
								{one.blocked && <Status kind="bad">Blocked</Status>}
								<ChevronRight size={24} aria-hidden="true" className="flex-none" />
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
							className="inline-flex min-h-12 items-center rounded-xl border-2 border-soil px-6 font-semibold hover:bg-mist"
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
