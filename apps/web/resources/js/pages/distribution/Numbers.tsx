import { Link, router } from '@inertiajs/react';
import { Office } from '@/layouts/Office';
import { much, type Thing } from '@/lib/giving';
import { number } from '@/lib/nursery';
import { GivingTabs } from '@/ui/GivingTabs';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';

interface Sum {
	asked: number;
	waits: number;
	ready: number;
	given: number;
	farmers: number;
	planted: number;
	died: number;
}
const Bar = ({ one }: { one: Sum }) => {
	const all = Math.max(1, one.given + one.ready + one.waits);
	return (
		<div className="flex h-8 overflow-hidden rounded-xl bg-mist">
			<span className="bg-spinach" style={{ width: `${(one.given / all) * 100}%` }} />
			<span className="bg-maize" style={{ width: `${(one.ready / all) * 100}%` }} />
			<span className="bg-tomato" style={{ width: `${(one.waits / all) * 100}%` }} />
		</div>
	);
};

export default function Numbers({
	area,
	line,
	things,
	thing,
	below,
}: {
	area: { id: string; name: string; level: string };
	line: { id: string; name: string }[];
	things: (Thing & Sum)[];
	thing: string | null;
	below: (Sum & { id: string; name: string })[];
}) {
	const shown = things.find((one) => one.key === thing);
	const waits = things.reduce((all, one) => all + one.waits, 0);
	const go = (more: object) =>
		router.get('/hq/giving/numbers', { area: area.id, ...more }, { preserveScroll: true });
	return (
		<Office
			title="What came to farmers"
			lead={
				things.length === 0
					? 'Nothing was given in the last six months.'
					: waits > 0
						? 'Green is at the farmers. Red still waits.'
						: 'Every wish of the last six months is done or on its way.'
			}
		>
			<GivingTabs at="numbers" />
			{line.length > 1 && (
				<nav aria-label="Areas above" className="mb-5 flex flex-wrap gap-2 text-lg">
					{line.map((one) => (
						<Link
							key={one.id}
							href={`/hq/giving/numbers?area=${one.id}`}
							aria-current={one.id === area.id ? 'page' : undefined}
							className={`flex min-h-11 items-center rounded-xl px-4 font-semibold ${one.id === area.id ? 'bg-mist' : 'underline underline-offset-4'}`}
						>
							{one.name}
						</Link>
					))}
				</nav>
			)}
			<ul className="mb-9 grid grid-cols-1 gap-4 md:grid-cols-2">
				{things.map((one) => (
					<li key={one.key}>
						<button
							type="button"
							aria-pressed={one.key === thing}
							onClick={() => go({ thing: one.key })}
							className={`w-full rounded-[28px] border-3 p-5 text-left ${one.key === thing ? 'border-soil' : 'border-line'}`}
						>
							<span className="mb-3 flex items-center gap-4">
								<Picture name={one.picture} size={54} />
								<span className="leading-tight">
									<strong className="block text-xl">{one.name}</strong>
									<span className="text-lg">{`${much(one.given, one.unit)} at the farmers`}</span>
								</span>
							</span>
							<Bar one={one} />
							<span className="mt-2 block text-lg leading-snug">
								{`${number(one.ready)} on the way, ${number(one.waits)} still wait.`}
								{one.died > 0 && ` ${number(one.died)} died.`}
							</span>
						</button>
					</li>
				))}
			</ul>
			{shown && below.length > 0 && (
				<section>
					<h2 className="mb-4 text-2xl">{`${shown.name} by area`}</h2>
					<ul className="grid gap-3">
						{below.map((one) => (
							<li key={one.id}>
								<Link
									href={`/hq/giving/numbers?area=${one.id}&thing=${encodeURIComponent(shown.key)}`}
									className="block rounded-3xl border-2 border-line p-4 hover:border-soil"
								>
									<span className="mb-2 flex flex-wrap items-center justify-between gap-2">
										<strong className="text-xl">{one.name}</strong>
										{one.waits > 0 ? (
											<Status kind="bad">{`${number(one.waits)} wait`}</Status>
										) : (
											<Status kind="good">All served</Status>
										)}
									</span>
									<Bar one={one} />
									<span className="mt-2 block text-lg">
										{`${number(one.given)} of ${number(one.asked)} came, to ${number(one.farmers)} ${one.farmers === 1 ? 'farmer' : 'farmers'}`}
									</span>
								</Link>
							</li>
						))}
					</ul>
				</section>
			)}
		</Office>
	);
}
