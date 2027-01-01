import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { Office } from '@/layouts/Office';
import { Status } from '@/ui/Status';

interface Progress {
	texts: number;
	written: number;
	checked: number;
	spoken: number;
	open: boolean;
}
interface Props {
	languages: Record<string, string>;
	groups: Record<string, string>;
	progress: Record<string, Record<string, Progress>>;
}

function state(code: string, one: Progress) {
	if (code === 'en') return <Status kind="good">Open</Status>;
	if (one.open) return <Status kind="good">Open</Status>;
	if (one.checked === one.texts) return <Status kind="wait">Ready to open</Status>;
	if (one.written > 0) return <Status kind="wait">Draft</Status>;
	return <Status kind="none">Not started</Status>;
}

export default function Languages({ languages, groups, progress }: Props) {
	return (
		<Office
			title="Languages and voice"
			lead="A language opens when a person who speaks it has checked every text. Record your voice, and farmers hear you."
		>
			<div className="grid gap-12">
				{Object.entries(groups).map(([group, groupName]) => (
					<section key={group} aria-label={groupName}>
						<h2 className="mb-3 text-2xl">{groupName}</h2>
						<ul className="grid gap-x-8 md:grid-cols-2">
							{Object.entries(languages).map(([code, name]) => {
								const one = progress[group]?.[code];
								if (!one) return null;
								return (
									<li key={code} className="border-line border-b-2">
										<Link
											href={`/hq/languages/${code}/${group}`}
											className="flex min-h-22 items-center gap-4 rounded-xl px-2 py-3 hover:bg-mist"
										>
											<div className="min-w-0 flex-1">
												<div className="flex flex-wrap items-center justify-between gap-x-3 gap-y-1">
													<h3 className="font-field text-xl tracking-normal">{name}</h3>
													{state(code, one)}
												</div>
												<div
													className="mt-2 flex h-2.5 overflow-hidden rounded-full bg-line"
													aria-hidden="true"
												>
													<span
														className="bg-spinach"
														style={{ width: `${(100 * one.checked) / one.texts}%` }}
													/>
													<span
														className="bg-maize"
														style={{
															width: `${(100 * Math.max(0, one.written - one.checked)) / one.texts}%`,
														}}
													/>
												</div>
												<p className="mt-1.5 text-soil-soft">
													{one.checked} of {one.texts} checked, {one.spoken} recorded
												</p>
											</div>
											<ChevronRight size={24} aria-hidden="true" className="flex-none" />
										</Link>
									</li>
								);
							})}
						</ul>
					</section>
				))}
			</div>
		</Office>
	);
}
