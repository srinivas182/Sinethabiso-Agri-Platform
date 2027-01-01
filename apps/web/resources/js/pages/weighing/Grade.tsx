import { Check } from 'lucide-react';
import { useState } from 'react';
import type { PictureName } from '@/art/art';
import { Office } from '@/layouts/Office';
import { exact, type Grade as Letter, reasons as names, type Unit } from '@/lib/weighing';
import { Button } from '@/ui/Button';
import { Choice, PhotoButton, useSend } from '@/ui/FarmParts';
import { GradeMark } from '@/ui/GradeMark';
import { Panel } from '@/ui/Panel';
import { Picture } from '@/ui/Picture';

interface Waiting {
	number: string;
	name: string;
	picture: PictureName;
	unit: Unit;
	net: number;
	crates: number;
	point: string | null;
	at: string;
}
const grades: [Letter, string][] = [
	['A', 'Best'],
	['B', 'Good'],
	['C', 'Can be sold'],
	['refused', 'Refused'],
];

function Form({ one, reasons, onClose }: { one: Waiting; reasons: string[]; onClose: () => void }) {
	const { errors, busy, send } = useSend(onClose);
	const [grade, setGrade] = useState<Letter | null>(null);
	const [reason, setReason] = useState('');
	const [photo, setPhoto] = useState<File | null>(null);
	const why = grade === 'C' || grade === 'refused';
	return (
		<Panel title={`${exact(one.net, one.unit)}, ${one.name.toLowerCase()}`} onClose={onClose}>
			<form
				className="grid gap-5"
				onSubmit={(event) => {
					event.preventDefault();
					send(`/hq/weighing/grade/${one.number}`, {
						grade,
						reason: why ? reason || null : null,
						...(photo ? { photo } : {}),
					});
				}}
			>
				<div className="grid grid-cols-2 gap-2.5">
					{grades.map(([key, name]) => (
						<Choice
							key={key}
							on={grade === key}
							onClick={() => setGrade(key)}
							label={key === 'refused' ? name : `${key}, ${name}`}
						>
							<GradeMark grade={key} size={60} />
							{name}
						</Choice>
					))}
				</div>
				{why && (
					<fieldset>
						<legend className="mb-2 text-xl font-bold">Why?</legend>
						<div className="grid grid-cols-2 gap-2 min-[400px]:grid-cols-3">
							{reasons.map((key) => (
								<Choice key={key} on={reason === key} onClick={() => setReason(key)}>
									<Picture name={names[key]?.picture ?? 'call'} size={48} />
									<span className="text-base">{names[key]?.name}</span>
								</Choice>
							))}
						</div>
					</fieldset>
				)}
				{why && (
					<PhotoButton photo={photo} onChange={setPhoto}>
						Photo of the food
					</PhotoButton>
				)}
				{(errors.grade ?? errors.reason ?? (photo ? null : errors.photo)) && (
					<p role="alert" className="text-lg font-semibold text-tomato-dark">
						{errors.grade ?? errors.reason ?? errors.photo}
					</p>
				)}
				<Button type="submit" large icon={Check} busy={busy} disabled={!grade}>
					Save
				</Button>
			</form>
		</Panel>
	);
}

/** Food without a name. So each farmer gets the same eyes. */
export default function Grade({ queue, reasons }: { queue: Waiting[]; reasons: string[] }) {
	const [open, setOpen] = useState<Waiting | null>(null);
	return (
		<Office
			title="Quality"
			lead={
				queue.length === 0
					? 'Nothing waits for you.'
					: `${queue.length === 50 ? '50 or more' : queue.length} ${queue.length === 1 ? 'waits' : 'wait'} for a grade. You do not see whose food it is.`
			}
		>
			{queue.length === 0 && (
				<div className="grid place-items-center rounded-3xl bg-spinach-soft p-12">
					<Picture name="star" size={130} />
				</div>
			)}
			<ul className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
				{queue.map((one) => (
					<li key={one.number}>
						<button
							type="button"
							onClick={() => setOpen(one)}
							className="flex min-h-32 w-full items-center gap-4 rounded-[30px] border-2 border-line p-4 text-left leading-tight hover:bg-mist"
						>
							<Picture name={one.picture} size={78} />
							<span className="min-w-0">
								<strong className="block text-xl">{one.name}</strong>
								<span className="block text-2xl font-bold tabular-nums">{exact(one.net, one.unit)}</span>
								<span className="block">{one.point ?? 'At the farm'}</span>
								<span className="block text-soil-soft tabular-nums">{one.number.slice(7)}</span>
							</span>
						</button>
					</li>
				))}
			</ul>
			{open && <Form one={open} reasons={reasons} onClose={() => setOpen(null)} />}
		</Office>
	);
}
