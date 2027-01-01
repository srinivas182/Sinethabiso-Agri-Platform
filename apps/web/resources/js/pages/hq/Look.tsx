import { router } from '@inertiajs/react';
import { Check, Plus, X } from 'lucide-react';
import type { ReactNode } from 'react';
import { type PictureName, pictures } from '@/art/art';
import { AskButton, FarmerPhone } from '@/field/FarmerPhone';
import { BigButton } from '@/field/parts';
import { Office } from '@/layouts/Office';
import { type Pack, texts } from '@/lib/texts';
import { Button } from '@/ui/Button';
import { Field } from '@/ui/Field';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';

function Part({ name, rule, children }: { name: string; rule: string; children: ReactNode }) {
	return (
		<section className="border-line border-t-2 py-9">
			<h2 className="text-2xl">{name}</h2>
			<p className="mt-1 mb-6 max-w-2xl text-lg text-soil-soft">{rule}</p>
			{children}
		</section>
	);
}

export default function Look({ languages, farmer }: { languages: Record<string, string>; farmer: Pack }) {
	const t = texts(farmer);
	return (
		<Office
			title="Building blocks"
			lead="Every screen is made from these parts. Touch the phones: they work like the real thing."
		>
			<label className="mb-7 block w-fit text-lg font-semibold">
				Language on the phones
				<select
					value={farmer.language}
					onChange={(event) =>
						router.get(
							'/hq/look',
							{ language: event.target.value },
							{ preserveScroll: true, preserveState: true },
						)
					}
					className="mt-1.5 block min-h-14 w-full rounded-xl border-2 border-soil-soft bg-white px-4 font-field"
				>
					{Object.entries(languages).map(([code, name]) => (
						<option key={code} value={code}>
							{name}
						</option>
					))}
				</select>
			</label>
			<div className="grid gap-8 md:grid-cols-2 xl:grid-cols-3">
				<FarmerPhone key={`h${farmer.language}`} pack={farmer} label="Farmer home" />
				<FarmerPhone key={`w${farmer.language}`} pack={farmer} label="Weighing" start="weigh" />
				<FarmerPhone key={`m${farmer.language}`} pack={farmer} label="My money" start="money" />
			</div>
			<div className="mt-12">
				<Part
					name="Big buttons"
					rule="For farmer and field screens. One green answer, one red answer, a sign on each."
				>
					<div className="grid max-w-2xl gap-3 font-field sm:grid-cols-2">
						<BigButton tone="yes" icon={Check}>
							{t('farmer.yes')}
						</BigButton>
						<BigButton tone="no" icon={X}>
							{t('farmer.no')}
						</BigButton>
						<AskButton pack={farmer} />
						<BigButton tone="soil">{t('farmer.ok')}</BigButton>
					</div>
				</Part>
				<Part
					name="Pictures"
					rule="Real things, never abstract signs. Test each one with farmers before it is used alone."
				>
					<ul className="flex flex-wrap gap-5">
						{(Object.keys(pictures) as PictureName[]).map((name) => (
							<li key={name} className="grid justify-items-center gap-1">
								<Picture name={name} size={76} />
								{name}
							</li>
						))}
					</ul>
				</Part>
				<Part name="Status" rule="Always a colour, a sign and a word together.">
					<div className="flex flex-wrap gap-3">
						<Status kind="good">Paid</Status>
						<Status kind="wait">Waiting</Status>
						<Status kind="bad">Needs help</Status>
						<Status kind="none">Not started</Status>
					</div>
				</Part>
				<Part name="Buttons in the office" rule="One main button on a page. It says what happens.">
					<div className="flex flex-wrap gap-3">
						<Button icon={Plus}>Add a farmer</Button>
						<Button tone="strong">Open</Button>
						<Button tone="quiet">Not now</Button>
						<Button tone="danger">Switch off</Button>
					</div>
				</Part>
				<Part name="Questions" rule="The question stands above the answer. A mistake says what to do.">
					<div className="grid max-w-2xl gap-6 sm:grid-cols-2">
						<Field label="Name" defaultValue="Thandi" help="As on her ID." />
						<Field label="Weight in kg" defaultValue="5000" error="This is a lot. Is it 50.00 kg?" />
					</div>
				</Part>
			</div>
		</Office>
	);
}
