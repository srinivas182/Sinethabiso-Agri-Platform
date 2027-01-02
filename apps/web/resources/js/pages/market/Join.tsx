import { Head, Link, useForm } from '@inertiajs/react';
import { ArrowLeft, ArrowRight, Check } from 'lucide-react';
import type { FormEvent } from 'react';
import type { PictureName } from '@/art/art';
import { CodeField } from '@/pages/SignIn';
import { Button } from '@/ui/Button';
import { ChoosePicture } from '@/ui/Choose';
import { Field } from '@/ui/Field';
import { Logo } from '@/ui/Logo';
import { type Region, RegionPick } from '@/ui/MarketParts';

type Props =
	| { step: 'form'; kinds: Record<string, { name: string; picture: PictureName }>; regions: Region[] }
	| { step: 'code'; phone: string; demoCode: string | null };

/** One page with few questions, then six numbers from an SMS. */
export default function Join(props: Props) {
	return (
		<div className="min-h-dvh bg-maize">
			<Head title="Buy at the market" />
			<header className="mx-auto max-w-xl px-4 pt-5">
				<Link
					href="/market"
					aria-label="Back to the market"
					className="inline-flex min-h-12 items-center gap-3"
				>
					<ArrowLeft size={26} aria-hidden="true" />
					<Logo size={26} />
				</Link>
			</header>
			<main className="mx-auto max-w-xl px-4 py-7">
				<h1 className="text-[38px] leading-tight">
					{props.step === 'form' ? 'Who wants to buy?' : 'Six numbers from your phone'}
				</h1>
				<p className="mt-2 mb-6 text-xl leading-snug">
					{props.step === 'form'
						? 'We ask only what the car needs to find you.'
						: `We sent an SMS to ${props.phone}. So we know that it is really your phone.`}
				</p>
				<div className="rounded-[32px] bg-white p-5 sm:p-8">
					{props.step === 'form' ? (
						<Form kinds={props.kinds} regions={props.regions} />
					) : (
						<Code demoCode={props.demoCode} />
					)}
				</div>
			</main>
		</div>
	);
}

function Form({
	kinds,
	regions,
}: {
	kinds: Record<string, { name: string; picture: PictureName }>;
	regions: Region[];
}) {
	const form = useForm({
		name: '',
		kind: 'shop',
		person: '',
		phone: '',
		address: '',
		area: '',
		charity: '',
	});
	const set = (key: 'name' | 'person' | 'phone' | 'address' | 'charity') => ({
		value: form.data[key],
		onChange: (event: { target: { value: string } }) => {
			form.setData(key, event.target.value);
			form.clearErrors(key);
		},
		error: form.errors[key],
	});
	return (
		<form
			className="grid gap-6"
			noValidate
			onSubmit={(event: FormEvent) => {
				event.preventDefault();
				form.post('/market/join');
			}}
		>
			<ChoosePicture
				label="What are you?"
				all={kinds}
				value={form.data.kind}
				onChange={(kind) => form.setData('kind', kind)}
				error={form.errors.kind}
			/>
			<Field label="Name of your shop, school or kitchen" autoComplete="organization" {...set('name')} />
			{form.data.kind === 'charity' && (
				<Field
					label="Your number in the public register"
					{...set('charity')}
					help="Then you can also get food that is given away."
				/>
			)}
			<Field label="Your name" autoComplete="name" {...set('person')} />
			<Field label="Your phone" type="tel" autoComplete="tel" {...set('phone')} help="We send you one SMS." />
			<Field label="Street and place" autoComplete="street-address" {...set('address')} />
			<RegionPick
				label="Which region?"
				regions={regions}
				value={form.data.area}
				onChange={(area) => {
					form.setData('area', area);
					form.clearErrors('area');
				}}
				error={form.errors.area}
			/>
			<Button type="submit" large icon={ArrowRight} busy={form.processing}>
				Go on
			</Button>
			<p className="text-lg leading-snug">
				We use this only to sell and bring food to you. If you never become a buyer, we erase it after 90
				days.
			</p>
		</form>
	);
}

function Code({ demoCode }: { demoCode: string | null }) {
	const form = useForm({ code: '' });
	return (
		<form
			className="grid gap-5"
			onSubmit={(event: FormEvent) => {
				event.preventDefault();
				form.post('/market/join/code');
			}}
		>
			{demoCode && (
				<p className="rounded-2xl bg-water-soft p-4 text-lg">
					{'Test system, no SMS was sent. The numbers are '}
					<strong className="tabular-nums">{demoCode}</strong>
				</p>
			)}
			<CodeField
				label="The six numbers"
				value={form.data.code}
				onChange={(code) => form.setData('code', code)}
				error={form.errors.code}
			/>
			<Button type="submit" large icon={Check} busy={form.processing}>
				That is me
			</Button>
			<Link
				href="/market/join"
				className="inline-flex min-h-12 items-center justify-center text-lg font-semibold underline underline-offset-4"
			>
				The phone number was wrong
			</Link>
		</form>
	);
}
