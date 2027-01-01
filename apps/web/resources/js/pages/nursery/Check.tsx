import { router } from '@inertiajs/react';
import { Camera, Check as CheckSign, Clock, Hand, TriangleAlert, X } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { Office } from '@/layouts/Office';
import { type Batch, number, points } from '@/lib/nursery';
import { Button } from '@/ui/Button';
import { Line, NurseryTabs, TrayOf } from '@/ui/NurseryParts';
import { Picture } from '@/ui/Picture';

function Form({ one }: { one: Batch }) {
	const [marks, setMarks] = useState<Record<string, boolean>>({});
	const [note, setNote] = useState('');
	const [photo, setPhoto] = useState<File | null>(null);
	const [errors, setErrors] = useState<Record<string, string>>({});
	const [busy, setBusy] = useState(false);
	const all = Object.keys(points).every((key) => key in marks);
	const bad = Object.values(marks).includes(false);
	const send = (result: 'yes' | 'later' | 'no') => (event: FormEvent) => {
		event.preventDefault();
		setBusy(true);
		router.post(
			'/hq/nursery/check',
			{
				of: one.id,
				points: Object.fromEntries(Object.entries(marks).map(([key, good]) => [key, good ? 1 : 0])),
				result,
				note,
				photo,
			},
			{ preserveScroll: true, onError: setErrors, onFinish: () => setBusy(false) },
		);
	};
	const wrong = errors.work ?? errors.note ?? errors.points ?? errors.photo;
	return (
		<div className="grid gap-3">
			<ul className="grid grid-cols-1 gap-2.5 md:grid-cols-2">
				{Object.entries(points).map(([key, point]) => (
					<li key={key} className="flex items-center gap-3 rounded-2xl bg-mist p-3">
						<Picture name={point.picture} size={46} />
						<span className="min-w-0 flex-1 leading-tight">
							<strong className="block text-lg">{point.name}</strong>
							{point.ask}
						</span>
						{([true, false] as const).map((good) => (
							<button
								key={String(good)}
								type="button"
								aria-pressed={marks[key] === good}
								aria-label={`${point.name}: ${good ? 'good' : 'not good'}`}
								onClick={() => setMarks({ ...marks, [key]: good })}
								className={`grid size-13 flex-none place-items-center rounded-xl border-3 ${marks[key] === good ? (good ? 'border-spinach bg-spinach text-white' : 'border-tomato bg-tomato text-white') : 'border-soil-soft bg-white'}`}
							>
								{good ? (
									<CheckSign size={28} strokeWidth={3} aria-hidden="true" />
								) : (
									<X size={28} strokeWidth={3} aria-hidden="true" />
								)}
							</button>
						))}
					</li>
				))}
			</ul>
			{all && (
				<div className="grid gap-3">
					{bad && (
						<label className="grid gap-1.5 text-lg font-semibold">
							What is wrong?
							<input
								value={note}
								maxLength={300}
								onChange={(event) => setNote(event.target.value)}
								className="min-h-14 rounded-xl border-2 border-soil-soft px-4 font-normal"
							/>
						</label>
					)}
					<label className="flex min-h-13 w-fit cursor-pointer items-center gap-2.5 rounded-xl border-2 border-soil px-5 text-lg font-semibold focus-within:outline-3 focus-within:outline-offset-2 focus-within:outline-water">
						<Camera size={24} aria-hidden="true" />
						{photo ? 'The photo is ready' : 'Photo of the plants'}
						<input
							type="file"
							accept="image/*"
							capture="environment"
							className="sr-only"
							onChange={(event) => setPhoto(event.target.files?.[0] ?? null)}
						/>
					</label>
					{wrong && (
						<p
							role="alert"
							className="flex gap-2 rounded-2xl bg-tomato-soft p-3 text-lg font-semibold text-tomato-dark"
						>
							<TriangleAlert size={22} aria-hidden="true" className="mt-0.5 flex-none" />
							{wrong}
						</p>
					)}
					<div className="flex flex-wrap gap-3">
						{bad ? (
							<>
								<Button large tone="strong" icon={Clock} busy={busy} onClick={send('later')}>
									Look again in 3 days
								</Button>
								<Button large tone="danger" icon={Hand} busy={busy} onClick={send('no')}>
									Stop these plants
								</Button>
							</>
						) : (
							<Button large icon={CheckSign} busy={busy} onClick={send('yes')}>
								They may leave
							</Button>
						)}
					</div>
				</div>
			)}
		</div>
	);
}

export default function Check({ batches, today }: { batches: Batch[]; today: string }) {
	return (
		<Office
			title="Check plants"
			lead={
				batches.length === 0
					? 'Nothing waits for you.'
					: `${batches.length} ${batches.length === 1 ? 'batch waits' : 'batches wait'} for your eyes. Only strong plants leave.`
			}
		>
			<NurseryTabs at="check" />
			{batches.length === 0 && (
				<div className="grid place-items-center rounded-[32px] bg-spinach-soft p-12">
					<Picture name="star" size={130} />
				</div>
			)}
			<ul className="grid gap-6">
				{batches.map((one) => (
					<li
						key={one.id}
						className="grid grid-cols-1 gap-5 rounded-[32px] border-2 border-line p-5 lg:grid-cols-[300px_1fr]"
					>
						<div className="min-w-0">
							<div className="rounded-3xl bg-maize-soft px-5 pt-4">
								<TrayOf one={one} today={today} />
							</div>
							<h2 className="mt-3 text-2xl">{one.name}</h2>
							<p className="text-lg leading-snug">
								{`${number(one.alive)} plants in ${one.trays} ${one.way.cells === 1 ? 'bags' : 'trays'}. ${one.placeName ?? ''}, ${one.nurseryName}.`}
							</p>
							<p className="text-lg font-semibold tabular-nums">{one.code}</p>
							<Line one={one} today={today} />
						</div>
						<Form one={one} />
					</li>
				))}
			</ul>
		</Office>
	);
}
