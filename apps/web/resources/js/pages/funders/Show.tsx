import { Link, router } from '@inertiajs/react';
import { Copy, Eye, Link2, Pencil, X } from 'lucide-react';
import { useState } from 'react';
import { Office } from '@/layouts/Office';
import type { ProgrammeForm as Form, GoalKinds, Programme } from '@/lib/funders';
import { longDay } from '@/lib/privacy';
import { ago } from '@/lib/yes';
import { Button } from '@/ui/Button';
import { Field } from '@/ui/Field';
import { Panel } from '@/ui/Panel';
import { ProgrammeForm } from '@/ui/ProgrammeForm';
import { Status } from '@/ui/Status';
import { ResultsBody } from './Results';

interface Props {
	programme: Programme;
	form: Form;
	areaIds: string[];
	peopleIds: string[];
	links: {
		id: string;
		for: string;
		ends: string;
		opened: number;
		last: string | null;
		works: boolean;
		by: string;
	}[];
	made: string | null;
	goalKinds: GoalKinds;
}

export default function Show({ programme, form, areaIds, peopleIds, links, made, goalKinds }: Props) {
	const [open, setOpen] = useState<'change' | 'link' | null>(null);
	const [data, setData] = useState({ for: '', days: 30 });
	const [error, setError] = useState<string>();
	const [copied, setCopied] = useState(false);
	return (
		<Office title={programme.name} lead={`${programme.funder}. This is what the funder sees.`}>
			<div className="mb-7 flex flex-wrap gap-3">
				<Link
					href={`/results/programme/${programme.id}`}
					className="inline-flex min-h-15 items-center gap-2.5 rounded-xl bg-spinach px-6 text-xl font-semibold text-white"
				>
					<Eye size={26} aria-hidden="true" />
					Page and paper
				</Link>
				<Button large tone="quiet" icon={Link2} onClick={() => setOpen('link')}>
					Make a link
				</Button>
				<Button large tone="quiet" icon={Pencil} onClick={() => setOpen('change')}>
					Change
				</Button>
			</div>
			{made && (
				<section aria-label="New link" className="mb-7 rounded-[28px] bg-maize p-5">
					<h2 className="text-2xl">Copy this now. We show it only once.</h2>
					<p className="mt-2 rounded-xl bg-white p-3 text-lg break-all">{made}</p>
					<Button
						tone="strong"
						icon={Copy}
						className="mt-3 min-h-13 text-lg"
						onClick={() => void navigator.clipboard.writeText(made).then(() => setCopied(true))}
					>
						{copied ? 'Copied' : 'Copy'}
					</Button>
				</section>
			)}
			{links.length > 0 && (
				<section className="mb-9">
					<h2 className="mb-3 text-2xl">Links</h2>
					<ul aria-label="Links" className="grid gap-2.5">
						{links.map((one) => (
							<li
								key={one.id}
								className="flex flex-wrap items-center gap-4 rounded-3xl border-2 border-line p-4 text-lg leading-snug"
							>
								<span className="min-w-0 flex-1 basis-52">
									<strong className="block">{one.for}</strong>
									{`Until ${longDay(one.ends)}. Opened ${one.opened} ${one.opened === 1 ? 'time' : 'times'}${one.last ? `, last ${ago(one.last)}` : ''}.`}
								</span>
								<Status kind={one.works ? 'good' : 'none'}>{one.works ? 'Works' : 'Over'}</Status>
								{one.works && (
									<Button
										tone="quiet"
										icon={X}
										onClick={() =>
											router.post(
												`/hq/funders/${programme.id}/links/${one.id}/stop`,
												{},
												{ preserveScroll: true },
											)
										}
									>
										Stop it
									</Button>
								)}
							</li>
						))}
					</ul>
				</section>
			)}
			<ResultsBody programme={programme} goalKinds={goalKinds} />
			{open === 'change' && (
				<Panel title="Change the programme" onClose={() => setOpen(null)}>
					<ProgrammeForm
						form={form}
						programme={programme}
						areaIds={areaIds}
						peopleIds={peopleIds}
						onDone={() => setOpen(null)}
					/>
				</Panel>
			)}
			{open === 'link' && (
				<Panel title="A link without an account" onClose={() => setOpen(null)}>
					<form
						className="grid gap-5"
						onSubmit={(event) => {
							event.preventDefault();
							router.post(`/hq/funders/${programme.id}/links`, data, {
								onSuccess: () => setOpen(null),
								onError: (errors) => setError(errors.for),
							});
						}}
					>
						<Field
							label="Who gets it?"
							value={data.for}
							onChange={(event) => setData({ ...data, for: event.target.value })}
							error={error}
						/>
						<fieldset>
							<legend className="mb-2 text-lg font-semibold">For how long?</legend>
							<div className="flex flex-wrap gap-2">
								{(
									[
										[7, 'A week'],
										[30, 'A month'],
										[90, 'Three months'],
										[365, 'A year'],
									] as const
								).map(([days, name]) => (
									<button
										key={days}
										type="button"
										aria-pressed={data.days === days}
										onClick={() => setData({ ...data, days })}
										className={`min-h-12 rounded-xl border-2 px-4 text-lg font-semibold ${data.days === days ? 'border-soil bg-soil text-white' : 'border-line'}`}
									>
										{name}
									</button>
								))}
							</div>
						</fieldset>
						<Button type="submit" large icon={Link2}>
							Make the link
						</Button>
					</form>
				</Panel>
			)}
		</Office>
	);
}
