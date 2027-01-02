import { Link } from '@inertiajs/react';
import { ChevronRight, Plus } from 'lucide-react';
import { useState } from 'react';
import { Office } from '@/layouts/Office';
import { big, type ProgrammeForm as Form, type Programme } from '@/lib/funders';
import { longDay } from '@/lib/privacy';
import { Button } from '@/ui/Button';
import { Panel } from '@/ui/Panel';
import { ProgrammeForm } from '@/ui/ProgrammeForm';
import { Status } from '@/ui/Status';

export default function Index({ programmes, form }: { programmes: Programme[]; form: Form }) {
	const [open, setOpen] = useState(false);
	return (
		<Office
			title="Programmes of funders"
			lead={
				programmes.length === 0
					? 'Write down who pays for what, and the results come by themselves.'
					: `${programmes.length} ${programmes.length === 1 ? 'programme' : 'programmes'}. Funders never see a name.`
			}
		>
			<Button large icon={Plus} onClick={() => setOpen(true)}>
				New programme
			</Button>
			<ul aria-label="Programmes" className="mt-7 grid grid-cols-1 gap-4 lg:grid-cols-2">
				{programmes.map((one) => (
					<li key={one.id}>
						<Link
							href={`/hq/funders/${one.id}`}
							className={`flex h-full flex-wrap items-center gap-4 rounded-[28px] p-5 text-lg leading-snug hover:outline-3 hover:outline-soil ${one.closed ? 'bg-mist' : 'bg-water-soft'}`}
						>
							<span className="min-w-0 flex-1 basis-56">
								<strong className="block text-2xl">{one.name}</strong>
								{one.funder}
								<span className="block">{`${longDay(one.from)} to ${longDay(one.to)}`}</span>
							</span>
							<span className="grid justify-items-end gap-1">
								<strong className="text-3xl tabular-nums">
									{one.sums?.farmers == null ? '–' : big(one.sums.farmers)}
								</strong>
								farmers
								{one.closed && <Status kind="none">Closed</Status>}
							</span>
							<ChevronRight size={26} aria-hidden="true" />
						</Link>
					</li>
				))}
			</ul>
			{open && (
				<Panel title="A new programme" onClose={() => setOpen(false)}>
					<ProgrammeForm form={form} />
				</Panel>
			)}
		</Office>
	);
}
