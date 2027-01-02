import { router } from '@inertiajs/react';
import { ArrowRight, Check } from 'lucide-react';
import { useState } from 'react';
import { Office } from '@/layouts/Office';
import { shortDay } from '@/lib/nursery';
import type { Stand } from '@/lib/yes';
import { Button } from '@/ui/Button';
import { Field } from '@/ui/Field';
import { Initial } from '@/ui/Person';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';
import { YesTabs } from '@/ui/YesTabs';

const words = {
	asks: ['wait', 'Another person agrees to it first'],
	agreed: ['good', 'Ready'],
	refused: ['bad', 'The answer was no'],
	ended: ['none', 'Over'],
} as const;

/** Holiday, sick, or a wedding: somebody else says yes, and the work goes on. */
export default function Away({
	people,
	today,
	last,
	passes,
	mine,
	others,
}: {
	people: { id: string; name: string; role: string; area: string }[];
	today: string;
	last: string;
	passes: boolean;
	mine: Stand[];
	others: Stand[];
}) {
	const [form, setForm] = useState({ person: '', from: today, to: '' });
	const [errors, setErrors] = useState<Record<string, string>>({});
	const [busy, setBusy] = useState(false);
	const options = {
		preserveScroll: true,
		onStart: () => setBusy(true),
		onFinish: () => setBusy(false),
		onError: setErrors,
		onSuccess: () => {
			setErrors({});
			setForm({ person: '', from: today, to: '' });
		},
	};
	const now = mine.find((one) => (one.state === 'agreed' || one.state === 'asks') && one.to >= today);
	return (
		<Office
			title="When I am away"
			lead={
				now
					? `${now.person} says yes for you, from ${shortDay(now.from)} to ${shortDay(now.to)}.`
					: 'Choose who says yes while you are away. It ends by itself.'
			}
		>
			<YesTabs at="away" />
			{now && (
				<section
					aria-label="Now"
					className="mb-7 flex flex-wrap items-center gap-5 rounded-[28px] bg-maize-soft p-6"
				>
					<Picture name="suitcase" size={84} />
					<div className="min-w-0 flex-1 basis-60">
						<p className="flex flex-wrap items-center gap-3 text-2xl font-bold">
							You
							<ArrowRight size={28} aria-hidden="true" />
							<Initial name={now.person} />
							{now.person}
						</p>
						<p className="my-2 text-lg">{`${shortDay(now.from)} to ${shortDay(now.to)}`}</p>
						<Status kind={words[now.state][0]}>{words[now.state][1]}</Status>
					</div>
					<Button
						large
						tone="strong"
						busy={busy}
						onClick={() => router.post(`/hq/yes/away/${now.id}/end`, {}, options)}
					>
						{now.from > today ? 'I stay here' : 'I am back'}
					</Button>
				</section>
			)}
			{others.length > 0 && (
				<section aria-labelledby="others" className="mb-7">
					<h2 id="others" className="mb-3 text-2xl">
						You stand in for
					</h2>
					<ul className="grid gap-3 sm:grid-cols-2">
						{others.map((one) => (
							<li key={one.id} className="flex flex-wrap items-center gap-4 rounded-3xl bg-beetroot-soft p-4">
								<Initial name={one.away} />
								<span className="min-w-0 flex-1 basis-36 text-lg leading-snug">
									<strong className="block text-xl">{one.away}</strong>
									{`${shortDay(one.from)} to ${shortDay(one.to)}`}
								</span>
								<button
									type="button"
									onClick={() => router.post(`/hq/yes/away/${one.id}/end`, {}, options)}
									className="min-h-11 px-2 text-lg font-semibold underline underline-offset-4"
								>
									I cannot
								</button>
							</li>
						))}
					</ul>
				</section>
			)}
			{!passes && (
				<p className="rounded-3xl bg-mist p-6 text-lg">
					Nobody waits for your yes. So nobody must stand in for you.
				</p>
			)}
			{passes && !now && (
				<form
					className="grid max-w-3xl gap-7"
					onSubmit={(event) => {
						event.preventDefault();
						router.post('/hq/yes/away', form, options);
					}}
				>
					<fieldset>
						<legend className="mb-3 text-2xl font-bold">1. Who says yes for you?</legend>
						{people.length === 0 && (
							<p className="rounded-3xl bg-mist p-5 text-lg">
								There is nobody who may do this. Ask the person who adds people.
							</p>
						)}
						<div className="grid gap-2.5 sm:grid-cols-2">
							{people.map((one) => (
								<button
									key={one.id}
									type="button"
									aria-pressed={form.person === one.id}
									onClick={() => setForm({ ...form, person: one.id })}
									className={`flex min-h-18 items-center gap-3 rounded-2xl border-3 p-3 text-left text-lg ${form.person === one.id ? 'border-spinach bg-spinach-soft' : 'border-line hover:border-soil'}`}
								>
									<Initial name={one.name} />
									<span className="min-w-0 flex-1 leading-snug">
										<strong className="block">{one.name}</strong>
										{`${one.role}, ${one.area}`}
									</span>
									{form.person === one.id && (
										<Check
											size={26}
											strokeWidth={3}
											aria-hidden="true"
											className="flex-none text-spinach-dark"
										/>
									)}
								</button>
							))}
						</div>
						{errors.person && (
							<p role="alert" className="mt-2 text-lg font-semibold text-tomato-dark">
								{errors.person}
							</p>
						)}
					</fieldset>
					<fieldset>
						<legend className="mb-3 text-2xl font-bold">2. How long?</legend>
						<div className="grid gap-4 sm:grid-cols-2">
							<Field
								label="First day away"
								type="date"
								min={today}
								value={form.from}
								onChange={(event) => setForm({ ...form, from: event.target.value })}
								error={errors.from}
							/>
							<Field
								label="Last day away"
								type="date"
								min={form.from || today}
								max={last}
								value={form.to}
								onChange={(event) => setForm({ ...form, to: event.target.value })}
								error={errors.to}
							/>
						</div>
					</fieldset>
					{errors.work && (
						<p role="alert" className="rounded-2xl bg-tomato-soft p-4 text-lg font-semibold">
							{errors.work}
						</p>
					)}
					<div>
						<Button type="submit" large icon={Check} busy={busy}>
							Save
						</Button>
					</div>
					<ul className="grid gap-2 rounded-3xl bg-mist p-5 text-lg">
						<li>This person can only say yes or no, and nothing else of your work.</li>
						<li>What you asked for yourself goes to somebody else.</li>
						<li>Each yes stands in the change history with both names.</li>
					</ul>
				</form>
			)}
		</Office>
	);
}
