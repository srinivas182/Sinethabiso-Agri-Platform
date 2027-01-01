import { Link, useForm } from '@inertiajs/react';
import { ArrowRight } from 'lucide-react';
import type { FormEvent } from 'react';
import { Button } from '@/ui/Button';
import { Field } from '@/ui/Field';
import { Entrance } from './SignIn';

export default function Welcome({
	name,
	email,
	address,
}: {
	name?: string;
	email?: string;
	address: string;
}) {
	const form = useForm({ password: '' });
	if (!name) {
		return (
			<Entrance title="This link is finished">
				<h1 className="text-[36px]">This link is finished</h1>
				<p className="mt-3 mb-7 text-xl">It works once, for seven days. Ask your manager for a new one.</p>
				<Link
					href="/sign-in?with=email"
					className="inline-flex min-h-15 items-center rounded-xl bg-main px-6 text-xl font-semibold text-on-main"
				>
					Go to the sign-in
				</Link>
			</Entrance>
		);
	}
	const send = (event: FormEvent) => {
		event.preventDefault();
		form.post(address);
	};
	return (
		<Entrance title={`Welcome, ${name}`}>
			<h1 className="text-[36px] lg:text-[44px]">Welcome, {name}</h1>
			<p className="mt-2 mb-7 text-xl">Choose a password for {email}.</p>
			<form onSubmit={send} noValidate className="grid gap-6">
				<input type="email" name="email" autoComplete="username" value={email ?? ''} readOnly hidden />
				<Field
					label="New password"
					secret
					autoComplete="new-password"
					value={form.data.password}
					onChange={(event) => form.setData('password', event.target.value)}
					error={form.errors.password}
					help="12 letters or more. Four words together are easy to remember."
				/>
				<Button type="submit" large busy={form.processing}>
					{form.processing ? 'One moment' : 'Save my password'}
					{!form.processing && <ArrowRight size={26} strokeWidth={2.4} aria-hidden="true" />}
				</Button>
			</form>
		</Entrance>
	);
}
