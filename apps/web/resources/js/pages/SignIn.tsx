import { Head, useForm, usePage } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import type { FormEvent } from 'react';
import { Button } from '@/ui/Button';
import { Field } from '@/ui/Field';
import { Logo } from '@/ui/Logo';
import { Thandi } from '@/ui/Picture';

export default function SignIn() {
	const { customer } = usePage<{ customer: string }>().props;
	const form = useForm({ email: '', password: '' });

	const send = (event: FormEvent) => {
		event.preventDefault();
		form.post('/sign-in', { onError: () => form.reset('password') });
	};

	return (
		<div className="min-h-dvh lg:grid lg:grid-cols-[1.05fr_1fr]">
			<Head title="Sign in" />
			<div className="relative h-52 overflow-hidden bg-maize lg:h-auto">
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
					<Logo look="soil" size={30} />
				</div>
				<Thandi className="absolute -bottom-16 left-1/2 h-56 -translate-x-1/2 lg:-bottom-12 lg:h-[62vh]" />
			</div>
			<main className="flex flex-col justify-center px-5 py-9 sm:px-12 lg:px-20">
				<form onSubmit={send} className="mx-auto w-full max-w-md" noValidate>
					<h1 className="text-[40px] lg:text-5xl">Welcome back</h1>
					<p className="mt-2 mb-8 text-xl">{customer}</p>
					<div className="grid gap-6">
						<Field
							label="Email"
							type="email"
							autoComplete="username"
							inputMode="email"
							autoFocus
							value={form.data.email}
							onChange={(event) => form.setData('email', event.target.value)}
							error={form.errors.email}
						/>
						<Field
							label="Password"
							secret
							autoComplete="current-password"
							value={form.data.password}
							onChange={(event) => form.setData('password', event.target.value)}
							error={form.errors.password}
						/>
						<Button type="submit" large busy={form.processing}>
							{form.processing ? 'One moment' : 'Sign in'}
							{!form.processing && <ArrowRight size={26} strokeWidth={2.4} aria-hidden="true" />}
						</Button>
					</div>
				</form>
			</main>
		</div>
	);
}
