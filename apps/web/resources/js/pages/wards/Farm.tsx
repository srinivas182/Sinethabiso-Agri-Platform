import { Lock, LockOpen } from 'lucide-react';
import { useState } from 'react';
import type { PictureName } from '@/art/art';
import { Office } from '@/layouts/Office';
import type { Group } from '@/lib/animals';
import { kilos, type Planting, type Plot, shortDay } from '@/lib/crops';
import { kindNames, kindPictures } from '@/lib/farmers';
import { count } from '@/lib/messages';
import type { Small, Visit } from '@/lib/wards';
import { exact, type Slip } from '@/lib/weighing';
import { AreaLine } from '@/ui/AreaLine';
import { Button } from '@/ui/Button';
import { useSend } from '@/ui/FarmParts';
import { Field } from '@/ui/Field';
import { GradeMark } from '@/ui/GradeMark';
import { Panel } from '@/ui/Panel';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';
import { VisitRow } from '@/ui/VisitParts';

interface Props {
	farm: {
		id: string;
		number: string;
		name: string | null;
		phone: string | null;
		farms: string[];
		since: string;
		left: string | null;
		home: number;
		answers: number;
	};
	line: Small[];
	/** The name and picture of what grows or lives there. */
	names: Record<string, { name: string; picture: PictureName }>;
	parts: {
		farm?: { plots: Plot[]; plantings: Planting[] };
		animals?: Group[];
		slips?: Slip[];
		visits?: Visit[];
		lessons?: { id: string; name: string; picture: PictureName; passed: boolean }[];
	};
}
const empty = (words: string) => <p className="rounded-2xl bg-mist p-5 text-lg">{words}</p>;
const row = 'flex items-center gap-3.5 rounded-2xl border-2 border-line p-3 text-lg leading-tight';

/** One farm with all its facts, and no name. */
export default function Farm({ farm, line, names, parts }: Props) {
	const [asking, setAsking] = useState(false);
	const [why, setWhy] = useState('');
	const { errors, busy, send } = useSend(() => setAsking(false));
	return (
		<Office
			title={farm.name ?? `Farm ${farm.number}`}
			lead={`In the programme since ${shortDay(farm.since)}${farm.home > 0 ? `, ${count(farm.home, 'person', 'people')} at home` : ''}.`}
		>
			<AreaLine line={line.slice(0, -1)} />
			<section className="furrows mb-9 flex flex-wrap items-center gap-5 rounded-[32px] bg-maize p-6">
				<div className="min-w-0 flex-1 basis-60">
					<p className="text-[30px] font-bold leading-tight">{farm.number}</p>
					<p className="text-lg">{line.at(-1)?.name}</p>
					{farm.name ? (
						<p className="mt-3 flex items-center gap-2 text-lg font-semibold">
							<LockOpen size={21} aria-hidden="true" />
							The name is open for one hour
						</p>
					) : (
						<Button
							tone="strong"
							icon={Lock}
							className="mt-3 min-h-13 text-lg"
							onClick={() => setAsking(true)}
						>
							Show the name
						</Button>
					)}
				</div>
				<ul className="flex flex-wrap gap-3">
					{farm.farms.map((kind) => (
						<li
							key={kind}
							className="grid size-26 place-items-center content-center gap-1 rounded-2xl bg-white text-center text-sm font-semibold leading-tight"
						>
							<Picture name={kindPictures[kind] ?? 'spinach'} size={52} />
							{kindNames[kind]}
						</li>
					))}
				</ul>
			</section>
			<div className="grid grid-cols-1 items-start gap-9 lg:grid-cols-2">
				{parts.farm && (
					<section className="min-w-0">
						<h2 className="mb-3 text-2xl">What grows</h2>
						{parts.farm.plantings.length === 0 && empty('Nothing was written down yet.')}
						<ul className="grid gap-2">
							{parts.farm.plantings.map((one) => (
								<li key={one.id} className={row}>
									<Picture name={names[one.crop]?.picture ?? 'seed'} size={46} />
									<span className="min-w-0 flex-1">
										<strong className="block">{names[one.crop]?.name ?? 'Planting'}</strong>
										{one.plants && `${one.plants.toLocaleString('en-ZA')} plants, `}since {shortDay(one.day)}
									</span>
									<strong className="text-right">{kilos(one.kg)} picked</strong>
								</li>
							))}
						</ul>
					</section>
				)}
				{parts.slips && (
					<section className="min-w-0">
						<h2 className="mb-3 text-2xl">What was delivered</h2>
						{parts.slips.length === 0 && empty('Nothing was weighed yet.')}
						<ul className="grid gap-2">
							{parts.slips.map((one) => (
								<li key={one.number} className={row}>
									<Picture name={one.picture} size={42} />
									<span className="min-w-0 flex-1">
										<strong className="block">
											{exact(one.net, one.unit)} {one.name.en}
										</strong>
										{shortDay(one.day)}, slip {one.number}
									</span>
									{one.grade && <GradeMark grade={one.grade} size={38} />}
								</li>
							))}
						</ul>
					</section>
				)}
				{parts.animals && parts.animals.length > 0 && (
					<section className="min-w-0">
						<h2 className="mb-3 text-2xl">Animals</h2>
						<ul className="grid gap-2">
							{parts.animals.map((one) => (
								<li key={one.id} className={row}>
									<Picture name={names[one.animals]?.picture ?? 'hen'} size={46} />
									<span className="min-w-0 flex-1">
										<strong className="block">{names[one.animals]?.name ?? 'Animals'}</strong>
										{one.number.toLocaleString('en-ZA')} now, {one.dead.toLocaleString('en-ZA')} died
									</span>
									{one.eggs > 0 && <strong>{one.eggs.toLocaleString('en-ZA')} eggs</strong>}
								</li>
							))}
						</ul>
					</section>
				)}
				{parts.visits && (
					<section className="min-w-0">
						<h2 className="mb-3 text-2xl">Visits</h2>
						{parts.visits.length === 0 && empty('Nobody was at this farm yet.')}
						<ul className="grid gap-2">
							{parts.visits.map((one) => (
								<VisitRow key={one.id} visit={one} />
							))}
						</ul>
					</section>
				)}
				{parts.lessons && (
					<section className="min-w-0">
						<h2 className="mb-3 text-2xl">Training</h2>
						{parts.lessons.length === 0 && empty('No lesson was heard yet.')}
						<ul className="grid gap-2">
							{parts.lessons.map((one) => (
								<li key={one.id} className={row}>
									<Picture name={one.picture} size={42} />
									<strong className="min-w-0 flex-1">{one.name}</strong>
									<Status kind="good">{one.passed ? 'Certificate' : 'Heard it'}</Status>
								</li>
							))}
						</ul>
					</section>
				)}
			</div>
			{asking && (
				<Panel title="Why do you need the name?" onClose={() => setAsking(false)}>
					<form
						className="grid gap-5"
						onSubmit={(event) => {
							event.preventDefault();
							send(`/hq/farms/${farm.id}/name`, { why });
						}}
					>
						<p className="text-lg">Your reason is written into the change history with your name.</p>
						<Field
							label="The reason"
							value={why}
							maxLength={200}
							onChange={(event) => setWhy(event.target.value)}
							error={errors.why}
						/>
						<Button type="submit" large icon={LockOpen} busy={busy}>
							Show the name
						</Button>
					</form>
				</Panel>
			)}
		</Office>
	);
}
