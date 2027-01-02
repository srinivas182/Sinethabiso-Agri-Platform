import { Head, Link, router, useForm, usePage } from '@inertiajs/react';
import { ArrowRight, Globe, LifeBuoy, Mail, Phone, TriangleAlert } from 'lucide-react';
import { type FormEvent, type ReactNode, useEffect, useRef } from 'react';
import { SpeakButton } from '@/field/parts';
import { type Pack, texts } from '@/lib/texts';
import { Button } from '@/ui/Button';
import { Field } from '@/ui/Field';
import { Logo } from '@/ui/Logo';
import { Initial } from '@/ui/Person';
import { Thandi } from '@/ui/Picture';

interface Props {
	step: 'phone' | 'email' | 'code' | 'who' | 'second';
	pack: Pack;
	choices: Record<string, string>;
	phone?: string;
	demoCode?: string | null;
	people?: { id: string; name: string; role: string | null }[];
}

/** One question on a screen, with a button that reads it aloud. */
export function Entrance({ title, children }: { title: string; children: ReactNode }) {
	return (
		<div className="min-h-dvh lg:grid lg:grid-cols-[1.05fr_1fr]">
			<Head title={title} />
			<div className="relative h-40 overflow-hidden bg-maize lg:h-auto">
				<svg
					viewBox="0 0 800 900"
					preserveAspectRatio="xMidYMax slice"
					aria-hidden="true"
					className="absolute inset-0 size-full"
				>
					{[640, 540, 440, 340, 240].map((r) => (
						<circle
							key={r}
							cx="400"
							cy="1010"
							r={r}
							fill="none"
							stroke="var(--color-main)"
							strokeWidth="58"
						/>
					))}
				</svg>
				<div className="relative m-3 w-fit rounded-2xl bg-maize px-3 py-2.5 lg:m-8">
					<Logo look="soil" size={28} />
				</div>
				<Thandi className="absolute -bottom-24 left-[68%] h-56 -translate-x-1/2 lg:-bottom-12 lg:left-1/2 lg:h-[62vh]" />
			</div>
			<main className="flex flex-col px-5 py-7 sm:px-12 lg:justify-center lg:px-20">
				<div className="mx-auto w-full max-w-md">{children}</div>
			</main>
		</div>
	);
}

/** Six numbers. The phone may fill them in from the message, and then they are sent by themselves. */
export function CodeField({
	label,
	value,
	onChange,
	error,
	spare = false,
	first = true,
}: {
	label: string;
	value: string;
	onChange: (code: string) => void;
	error?: string;
	spare?: boolean;
	/** The only question on the screen: then the keyboard opens at once. */
	first?: boolean;
}) {
	return (
		<div>
			<input
				aria-label={label}
				value={value}
				onChange={(event) => onChange(event.target.value)}
				inputMode={spare ? 'text' : 'numeric'}
				autoComplete="one-time-code"
				autoCapitalize="off"
				maxLength={spare ? 11 : 7}
				// biome-ignore lint/a11y/noAutofocus: the only question on this screen
				autoFocus={first}
				aria-invalid={error ? true : undefined}
				aria-describedby="code-problem"
				className={`h-20 w-full rounded-2xl border-3 text-center text-[38px] font-bold tabular-nums ${spare ? 'tracking-wide' : 'tracking-[.22em]'} ${error ? 'border-tomato' : 'border-soil'}`}
			/>
			<div id="code-problem">{error && <Problem>{error}</Problem>}</div>
		</div>
	);
}

function Problem({ children }: { children: ReactNode }) {
	return (
		<p role="alert" className="mt-2.5 flex gap-2 text-lg font-semibold text-tomato-dark">
			<TriangleAlert size={23} aria-hidden="true" className="mt-0.5 flex-none" />
			{children}
		</p>
	);
}

export default function SignIn({ step, pack, choices, phone, demoCode, people }: Props) {
	const t = texts(pack);
	const { notice, doors } = usePage<{ notice: string | null; doors: { help: boolean } }>().props;
	const form = useForm({ phone: '', email: '', password: '', code: '' });
	const error = (name: 'phone' | 'email' | 'password' | 'code') =>
		form.errors[name] ? t(form.errors[name]) : undefined;
	const sent = useRef('');
	const address = {
		phone: '/sign-in/phone',
		email: '/sign-in',
		code: '/sign-in/code',
		second: '/sign-in/second',
		who: '',
	};

	const send = (event?: FormEvent) => {
		event?.preventDefault();
		form.post(address[step], {
			preserveState: 'errors',
			onError: () => {
				if (step === 'email') form.reset('password');
				if (step === 'code' || step === 'second') form.reset('code');
			},
		});
	};
	// Six numbers are complete: no button needed.
	// biome-ignore lint/correctness/useExhaustiveDependencies: only when the code changes
	useEffect(() => {
		const code = form.data.code.replace(/\s/g, '');
		if ((step === 'code' || step === 'second') && /^\d{6}$/.test(code) && sent.current !== code) {
			sent.current = code;
			send();
		} else if (code === '') sent.current = '';
	}, [form.data.code]);

	const heads = {
		phone: ['farmer.signin.phone', 'farmer.signin.phone.say'],
		email: ['farmer.signin.welcome', ''],
		code: ['farmer.signin.code', 'farmer.signin.code.say'],
		who: ['farmer.signin.who', 'farmer.signin.who.say'],
		second: ['farmer.signin.second', 'farmer.signin.second.say'],
	} as const;
	const [head, say] = heads[step];
	const other =
		'mt-6 inline-flex min-h-12 items-center gap-2.5 text-lg font-semibold underline underline-offset-4 mr-7';

	return (
		<Entrance title={t(head)}>
			{Object.keys(choices).length > 1 && step !== 'second' && (
				<label className="mb-5 flex w-fit items-center gap-2 text-lg font-semibold">
					<Globe size={23} aria-hidden="true" />
					<span className="sr-only">Language</span>
					<select
						value={pack.language}
						onChange={(event) => router.post('/language', { language: event.target.value })}
						className="min-h-12 rounded-xl bg-mist px-3 font-field"
					>
						{Object.entries(choices).map(([code, name]) => (
							<option key={code} value={code}>
								{name}
							</option>
						))}
					</select>
				</label>
			)}
			<div lang={pack.language} className="font-field">
				{notice && (
					<p role="status" className="mb-6 rounded-2xl bg-spinach-soft px-5 py-4 text-lg font-bold">
						{notice}
					</p>
				)}
				<div className="mb-6 flex items-center justify-between gap-4">
					<h1 className="text-[32px] leading-[1.15] tracking-normal lg:text-[40px]">{t(head)}</h1>
					{say && <SpeakButton pack={pack} say={say} />}
				</div>

				{step === 'who' ? (
					<ul className="grid gap-3">
						{people?.map((one, n) => (
							<li key={one.id}>
								<button
									type="button"
									onClick={() => router.post('/sign-in/who', { id: one.id })}
									className="flex min-h-22 w-full items-center gap-4 rounded-3xl bg-maize-soft px-4 text-left hover:bg-maize"
								>
									<Initial name={one.name} size={60} look={n + 1} />
									<span className="flex-1 leading-tight">
										<span className="block text-2xl font-bold">{one.name}</span>
										{one.role}
									</span>
									<ArrowRight size={30} strokeWidth={2.6} aria-hidden="true" />
								</button>
							</li>
						))}
					</ul>
				) : (
					<form onSubmit={send} noValidate className="grid gap-5">
						{step === 'phone' && (
							<div>
								<input
									aria-label={t(head)}
									type="tel"
									inputMode="tel"
									autoComplete="tel"
									placeholder="082 123 4567"
									value={form.data.phone}
									onChange={(event) => {
										form.setData('phone', event.target.value);
										form.clearErrors('phone');
									}}
									aria-invalid={form.errors.phone ? true : undefined}
									aria-describedby="phone-problem"
									className={`h-20 w-full rounded-2xl border-3 px-4 text-[28px] font-bold tabular-nums placeholder:font-normal placeholder:text-soil-soft ${form.errors.phone ? 'border-tomato' : 'border-soil'}`}
								/>
								<div id="phone-problem">{error('phone') && <Problem>{error('phone')}</Problem>}</div>
							</div>
						)}
						{step === 'email' && (
							<>
								<Field
									label={t('farmer.signin.email')}
									type="email"
									inputMode="email"
									autoComplete="username"
									value={form.data.email}
									onChange={(event) => form.setData('email', event.target.value)}
									error={error('email')}
								/>
								<Field
									label={t('farmer.signin.password')}
									secret
									autoComplete="current-password"
									value={form.data.password}
									onChange={(event) => form.setData('password', event.target.value)}
									error={error('password')}
								/>
							</>
						)}
						{(step === 'code' || step === 'second') && (
							<>
								<p className="-mt-3 text-xl leading-snug">
									{step === 'code'
										? t('farmer.signin.sent', { phone: phone ?? '' })
										: t('farmer.signin.second.say')}
								</p>
								{demoCode && (
									<p className="rounded-2xl bg-maize-soft px-5 py-3.5 text-lg">
										Test system without SMS. The numbers are{' '}
										<strong className="tabular-nums">{demoCode}</strong>
									</p>
								)}
								<CodeField
									label={t(head)}
									value={form.data.code}
									onChange={(code) => form.setData('code', code)}
									error={error('code')}
									spare={step === 'second'}
								/>
							</>
						)}
						<Button type="submit" large busy={form.processing} className="min-h-18 text-[22px]">
							{form.processing
								? t('farmer.signin.busy')
								: t(step === 'phone' ? 'farmer.signin.next' : 'farmer.signin.enter')}
							{!form.processing && <ArrowRight size={28} strokeWidth={2.6} aria-hidden="true" />}
						</Button>
					</form>
				)}

				{step === 'phone' && (
					<button type="button" onClick={() => router.get('/sign-in?with=email')} className={other}>
						<Mail size={23} aria-hidden="true" />
						{t('farmer.signin.use-email')}
					</button>
				)}
				{step === 'email' && (
					<>
						<button type="button" onClick={() => router.get('/sign-in')} className={other}>
							<Phone size={23} aria-hidden="true" />
							{t('farmer.signin.use-phone')}
						</button>
						<p className="mt-4 text-lg text-soil-soft">{t('farmer.signin.forgot')}</p>
					</>
				)}
				{step === 'code' && (
					<>
						<p className="mt-6 text-lg">{t('farmer.signin.help')}</p>
						<button type="button" onClick={() => router.get('/sign-in')} className={`${other} -mt-2`}>
							<Phone size={23} aria-hidden="true" />
							{t('farmer.signin.again')}
						</button>
					</>
				)}
				{doors.help && step !== 'second' && (
					<Link href="/help" className={`${other} mt-2`}>
						<LifeBuoy size={23} aria-hidden="true" />
						{t('farmer.help')}
					</Link>
				)}
				{step === 'second' && <p className="mt-6 text-lg">{t('farmer.signin.second.spare')}</p>}
			</div>
		</Entrance>
	);
}
