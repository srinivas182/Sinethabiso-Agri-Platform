import { useForm } from '@inertiajs/react';
import { Check } from 'lucide-react';
import type { FormEvent } from 'react';
import type { PictureName } from '@/art/art';
import { Office } from '@/layouts/Office';
import { Button } from '@/ui/Button';
import { Field } from '@/ui/Field';
import { Picture } from '@/ui/Picture';

export default function Plan({
	lessons,
	wards,
	lesson,
	ward,
	today,
}: {
	lessons: { id: string; name: string; picture: PictureName; minutes: number }[];
	wards: { id: string; name: string }[];
	lesson: string | null;
	ward: string | null;
	today: string;
}) {
	const form = useForm({
		lesson: lesson ?? '',
		ward: ward ?? (wards.length === 1 ? (wards[0]?.id ?? '') : ''),
		place: '',
		day: today,
		time: '09:00',
	});
	const save = (event: FormEvent) => {
		event.preventDefault();
		form.post('/hq/training/days');
	};
	return (
		<Office
			title="Plan a training day"
			lead={lessons.length === 0 ? 'No lesson is open yet. Ask the programme administrator.' : undefined}
		>
			<form onSubmit={save} className="grid max-w-3xl gap-7">
				<fieldset>
					<legend className="mb-3 text-lg font-semibold">Which lesson?</legend>
					<div className="grid grid-cols-2 gap-3 sm:grid-cols-3">
						{lessons.map((one) => {
							const on = form.data.lesson === one.id;
							return (
								<label
									key={one.id}
									className={`relative flex cursor-pointer flex-col items-center gap-2 rounded-3xl border-4 p-4 text-center font-bold leading-tight has-focus-visible:outline-3 has-focus-visible:outline-water ${on ? 'border-spinach bg-spinach-soft' : 'border-line'}`}
								>
									<input
										type="radio"
										name="lesson"
										checked={on}
										onChange={() => form.setData('lesson', one.id)}
										className="sr-only"
									/>
									<Picture name={one.picture} size={74} />
									{one.name}
									{on && (
										<span className="absolute top-2 right-2 grid size-8 place-items-center rounded-full bg-spinach text-white">
											<Check size={20} strokeWidth={3.5} aria-hidden="true" />
										</span>
									)}
								</label>
							);
						})}
					</div>
					{form.errors.lesson && (
						<p role="alert" className="mt-2 font-semibold text-tomato-dark">
							{form.errors.lesson}
						</p>
					)}
				</fieldset>
				{wards.length !== 1 && (
					<label className="grid gap-1.5 text-lg font-semibold">
						Ward
						<select
							value={form.data.ward}
							onChange={(event) => form.setData('ward', event.target.value)}
							className="min-h-14 rounded-xl border-2 border-soil-soft bg-white px-3 font-normal"
						>
							<option value="">Choose a ward</option>
							{wards.map((one) => (
								<option key={one.id} value={one.id}>
									{one.name}
								</option>
							))}
						</select>
						{form.errors.ward && (
							<span role="alert" className="text-tomato-dark">
								{form.errors.ward}
							</span>
						)}
					</label>
				)}
				<Field
					label="Where?"
					placeholder="School hall, or under the big tree"
					value={form.data.place}
					onChange={(event) => form.setData('place', event.target.value)}
					error={form.errors.place}
				/>
				<div className="grid gap-5 sm:grid-cols-2">
					<Field
						label="Which day?"
						type="date"
						min={today}
						value={form.data.day}
						onChange={(event) => form.setData('day', event.target.value)}
						error={form.errors.day}
					/>
					<Field
						label="What time?"
						type="time"
						value={form.data.time}
						onChange={(event) => form.setData('time', event.target.value)}
						error={form.errors.time}
					/>
				</div>
				<div>
					<Button type="submit" large icon={Check} busy={form.processing}>
						Save the day
					</Button>
				</div>
			</form>
		</Office>
	);
}
