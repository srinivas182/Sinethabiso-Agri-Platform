import { router } from '@inertiajs/react';
import { Check } from 'lucide-react';
import { useState } from 'react';
import type { PictureName } from '@/art/art';
import { Office } from '@/layouts/Office';
import { longDay } from '@/lib/privacy';
import { Button } from '@/ui/Button';
import { Field } from '@/ui/Field';
import { Picture } from '@/ui/Picture';
import { PrivacyTabs } from '@/ui/PrivacyTabs';
import { Status } from '@/ui/Status';

interface Props {
	checked: { by: string; day: string } | null;
	services: { key: string; name: string; gets: string; for: string; where: string; on: boolean }[];
	keeps: {
		what: string;
		long: string;
		why: string;
		auto: boolean;
		part: boolean;
		picture: PictureName | null;
		after: string | null;
		because: string | null;
	}[];
	rights: { all: boolean };
}

/** Which company gets what, and what is kept how long. */
export default function Outside({ checked, services, keeps, rights }: Props) {
	const [by, setBy] = useState('');
	const [error, setError] = useState<string>();
	const on = services.filter((one) => one.on).length;
	return (
		<Office
			title="Who gets what"
			lead={`${on} ${on === 1 ? 'service gets' : 'services get'} something now. Everybody can read this on the page Privacy.`}
		>
			<PrivacyTabs at="outside" all={rights.all} />
			<section
				className={`mb-8 rounded-[28px] p-5 ${checked ? 'bg-spinach-soft' : 'bg-tomato-soft'}`}
				aria-label="Lawyer"
			>
				{checked ? (
					<p className="text-xl font-semibold">{`${checked.by} checked these lists and the four questions on ${longDay(checked.day)}.`}</p>
				) : (
					<form
						className="grid gap-4 lg:grid-cols-[1fr_auto] lg:items-end"
						onSubmit={(event) => {
							event.preventDefault();
							router.put(
								'/hq/privacy/words',
								{ by },
								{ preserveScroll: true, onError: (errors) => setError(errors.by) },
							);
						}}
					>
						<p className="text-xl leading-snug font-semibold lg:col-span-2">
							No lawyer checked this yet. The days and years here are our proposal.
						</p>
						<Field
							label="Which lawyer checked it?"
							value={by}
							onChange={(event) => setBy(event.target.value)}
							error={error}
						/>
						<Button type="submit" large icon={Check}>
							It is checked
						</Button>
					</form>
				)}
			</section>
			<h2 className="mb-3 text-2xl">Other companies</h2>
			<ul aria-label="Other companies" className="grid grid-cols-1 gap-3 lg:grid-cols-2">
				{services.map((one) => (
					<li
						key={one.key}
						className={`rounded-3xl p-5 text-lg leading-snug ${one.on ? 'bg-water-soft' : 'bg-mist'}`}
					>
						<div className="flex flex-wrap items-center justify-between gap-2">
							<strong className="text-xl">{one.name}</strong>
							<Status kind={one.on ? 'good' : 'none'}>{one.on ? 'In use' : 'Not connected'}</Status>
						</div>
						<p className="mt-1.5 font-semibold">{one.gets}</p>
						<p>{`${one.for}. ${one.where}.`}</p>
					</li>
				))}
			</ul>
			<h2 className="mt-10 mb-3 text-2xl">What we keep, and how long</h2>
			<ul aria-label="What we keep" className="grid gap-2.5">
				{keeps.map((one) => (
					<li
						key={one.what}
						className="flex flex-wrap items-center gap-4 rounded-3xl border-2 border-line p-4 text-lg leading-snug"
					>
						{one.picture && <Picture name={one.picture} size={44} />}
						<div className="min-w-0 flex-1 basis-56">
							<strong className="block text-xl">{one.what}</strong>
							{one.part ? one.after : one.why}
							{one.because && <span className="block">{one.because}</span>}
						</div>
						<div className="grid justify-items-start gap-1.5 sm:justify-items-end">
							<strong>{one.long}</strong>
							{one.auto && <Status kind="good">Goes by itself</Status>}
						</div>
					</li>
				))}
			</ul>
		</Office>
	);
}
