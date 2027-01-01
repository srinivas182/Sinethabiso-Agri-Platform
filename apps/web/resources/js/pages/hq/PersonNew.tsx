import { useForm } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, Check } from 'lucide-react';
import { type FormEvent, useRef, useState } from 'react';
import { Office } from '@/layouts/Office';
import { type Area, order, type Role } from '@/lib/roles';
import { Button } from '@/ui/Button';
import { Field } from '@/ui/Field';
import { AreaChooser, RoleChooser } from '@/ui/RoleAndArea';

const titles = ['Who is it?', 'What will they do?', 'Where?'];

/** Three questions, one after the other. The last button says in words what will happen. */
export default function PersonNew({ roles, starts }: { roles: Role[]; starts: Area[] }) {
	const form = useForm({ name: '', phone: '', email: '', role: '', area: '', until: '' });
	const [step, setStep] = useState(0);
	const [area, setArea] = useState<Area | null>(null);
	const [empty, setEmpty] = useState<Record<string, string>>({});
	const top = useRef<HTMLHeadingElement>(null);
	const role = roles.find((one) => one.key === form.data.role);
	const problems = { ...form.errors, ...empty };

	const go = (next: number) => {
		setStep(next);
		setTimeout(() => top.current?.focus(), 0);
	};
	const ahead = (event: FormEvent) => {
		event.preventDefault();
		const missing: Record<string, string> = {};
		if (step === 0 && !form.data.name.trim()) missing.name = 'Write the name.';
		if (step === 0 && !form.data.phone.trim() && !form.data.email.trim())
			missing.phone = 'Write a phone number or an email.';
		if (step === 1 && !role) missing.role = 'Choose a role.';
		if (step === 2 && !area) missing.area = 'Choose an area.';
		setEmpty(missing);
		if (Object.keys(missing).length > 0) return;
		if (step < 2) return go(step + 1);
		form.post('/hq/people', {
			onError: (errors) => go(errors.name || errors.phone || errors.email ? 0 : 1),
		});
	};
	// A mistake disappears as soon as it is being repaired.
	const write = (field: 'name' | 'phone' | 'email', value: string) => {
		form.setData(field, value);
		form.clearErrors(field);
		setEmpty({});
	};
	const chooseRole = (key: string) => {
		const next = roles.find((one) => one.key === key);
		form.setData((data) => ({ ...data, role: key, area: '' }));
		form.clearErrors();
		setEmpty({});
		// A role for the nation needs no third question when there is only one nation to choose.
		if (area && next && order.indexOf(area.level) > order.indexOf(next.level)) setArea(null);
	};

	return (
		<Office title="Add a person">
			<form onSubmit={ahead} noValidate className="max-w-4xl">
				<div className="mb-7 flex gap-2" aria-hidden="true">
					{titles.map((title, n) => (
						<span key={title} className={`h-2.5 flex-1 rounded-full ${n <= step ? 'bg-main' : 'bg-line'}`} />
					))}
				</div>
				<h2 ref={top} tabIndex={-1} className="mb-5 text-[28px] outline-none">
					<span className="sr-only">Step {step + 1} of 3: </span>
					{titles[step]}
				</h2>
				{step === 0 && (
					<div className="grid max-w-xl gap-6">
						<Field
							label="Name"
							value={form.data.name}
							onChange={(event) => write('name', event.target.value)}
							error={problems.name}
							autoComplete="off"
						/>
						<Field
							label="Phone number"
							type="tel"
							inputMode="tel"
							value={form.data.phone}
							onChange={(event) => write('phone', event.target.value)}
							error={problems.phone}
							help="They sign in with it. Two people may share one phone."
							autoComplete="off"
						/>
						<Field
							label="Email, for people in an office"
							type="email"
							inputMode="email"
							value={form.data.email}
							onChange={(event) => write('email', event.target.value)}
							error={problems.email}
							autoComplete="off"
						/>
					</div>
				)}
				{step === 1 && <RoleChooser roles={roles} chosen={form.data.role} onChoose={chooseRole} />}
				{step === 2 && role && (
					<div className="grid max-w-2xl gap-7">
						<AreaChooser
							starts={starts}
							smallest={role.level}
							chosen={area}
							onChoose={(next) => {
								setArea(next);
								setEmpty({});
								form.setData('area', next?.id ?? '');
							}}
						/>
						<Field
							label="Last day, if it is for a short time"
							type="date"
							value={form.data.until}
							onChange={(event) => form.setData('until', event.target.value)}
							error={problems.until}
							help="On this day the role ends by itself."
						/>
					</div>
				)}
				{(problems.role || problems.area) && (
					<p
						role="alert"
						className="mt-5 rounded-xl bg-tomato-soft px-5 py-4 text-lg font-semibold text-tomato-dark"
					>
						{problems.role ?? problems.area}
					</p>
				)}
				{step === 2 && role && area && (
					<p className="mt-7 flex items-center gap-3 rounded-2xl bg-maize px-5 py-4 text-xl font-semibold">
						<Check size={26} strokeWidth={3} aria-hidden="true" className="flex-none" />
						{form.data.name} will be {role.name} in {area.name}.
					</p>
				)}
				<div className={`mt-7 flex gap-3 bg-white py-4 ${step === 1 ? 'sticky bottom-0' : ''}`}>
					{step > 0 && (
						<Button large tone="quiet" icon={ArrowLeft} onClick={() => go(step - 1)}>
							Back
						</Button>
					)}
					<Button type="submit" large busy={form.processing}>
						{form.processing ? 'One moment' : step < 2 ? 'Next' : 'Add this person'}
						{step < 2 && <ArrowRight size={26} aria-hidden="true" />}
					</Button>
				</div>
			</form>
		</Office>
	);
}
