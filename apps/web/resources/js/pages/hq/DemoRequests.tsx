import { Link, router } from '@inertiajs/react';
import { Mail, Phone } from 'lucide-react';
import { Office } from '@/layouts/Office';
import { Button } from '@/ui/Button';
import { Picture } from '@/ui/Picture';

interface Request {
	id: string;
	name: string;
	organisation: string;
	contact: string;
	size: string;
	language: string;
	status: 'new' | 'called' | 'done';
	at: string;
}
interface Props {
	status: Request['status'];
	waiting: number;
	requests: Request[];
	next: string | null;
	previous: string | null;
}

const tabs = { new: 'New', called: 'Called', done: 'Done' } as const;
const sizes: Record<string, string> = {
	'to-500': 'Up to 500 farmers',
	'to-5000': 'Up to 5,000 farmers',
	'to-50000': 'Up to 50,000 farmers',
	more: 'More than 50,000 farmers',
};
const day = new Intl.DateTimeFormat('en-ZA', { weekday: 'long', day: 'numeric', month: 'long' });

export default function DemoRequests({ status, waiting, requests, next, previous }: Props) {
	const mark = (id: string, to: Request['status']) =>
		router.put(`/hq/demo-requests/${id}`, { status: to }, { preserveScroll: true });
	return (
		<Office
			title={
				waiting === 0
					? 'Nobody is waiting'
					: waiting === 1
						? 'One person is waiting'
						: `${waiting} people are waiting`
			}
			lead="People who asked for a demo on your website."
		>
			<nav aria-label="Kind" className="mb-6 flex gap-2">
				{Object.entries(tabs).map(([key, name]) => (
					<Link
						key={key}
						href={`/hq/demo-requests?status=${key}`}
						aria-current={key === status ? 'page' : undefined}
						className={`flex min-h-12 items-center rounded-xl px-5 text-lg font-semibold ${key === status ? 'bg-soil text-white' : 'bg-mist hover:bg-line'}`}
					>
						{name}
					</Link>
				))}
			</nav>
			{requests.length === 0 ? (
				<div className="flex flex-col items-center gap-4 rounded-3xl bg-mist px-6 py-14 text-center">
					<Picture name="spinach" size={92} />
					<p className="text-2xl font-bold">Nothing here</p>
					<p className="text-lg">New requests from your website appear under New.</p>
				</div>
			) : (
				<ul>
					{requests.map((one) => {
						const mail = one.contact.includes('@');
						const Icon = mail ? Mail : Phone;
						return (
							<li
								key={one.id}
								className="flex flex-wrap items-center justify-between gap-4 border-line border-b-2 py-5"
							>
								<div className="min-w-0">
									<h2 className="text-xl">{one.name}</h2>
									<p className="text-lg">{one.organisation}</p>
									<p className="text-soil-soft">
										{sizes[one.size]}, {day.format(new Date(one.at))}, {one.language}
									</p>
								</div>
								<div className="flex flex-wrap gap-2.5">
									<a
										href={`${mail ? 'mailto' : 'tel'}:${one.contact.replace(mail ? '' : /[^+0-9]/g, '')}`}
										className="inline-flex min-h-12 min-w-0 items-center gap-2.5 rounded-xl border-2 border-soil px-4 font-semibold break-all hover:bg-mist"
									>
										<Icon size={20} aria-hidden="true" className="flex-none" />
										{one.contact}
									</a>
									{status === 'new' && <Button onClick={() => mark(one.id, 'called')}>I called</Button>}
									{status === 'called' && <Button onClick={() => mark(one.id, 'done')}>Done</Button>}
									{status !== 'new' && (
										<Button tone="quiet" onClick={() => mark(one.id, 'new')}>
											Back to new
										</Button>
									)}
								</div>
							</li>
						);
					})}
				</ul>
			)}
			<div className="mt-6 flex justify-between">
				{previous ? (
					<Link href={previous} className="flex min-h-11 items-center font-semibold underline">
						Back
					</Link>
				) : (
					<span />
				)}
				{next && (
					<Link href={next} className="flex min-h-11 items-center font-semibold underline">
						More
					</Link>
				)}
			</div>
		</Office>
	);
}
