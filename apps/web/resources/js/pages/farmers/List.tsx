import { useForm } from '@inertiajs/react';
import { Download, FileUp } from 'lucide-react';
import { type FormEvent, useState } from 'react';
import { Office } from '@/layouts/Office';
import type { Area } from '@/lib/roles';
import { Button } from '@/ui/Button';
import { AreaChooser } from '@/ui/RoleAndArea';

export default function List({ starts, most }: { starts: Area[]; most: number }) {
	const form = useForm<{ area: string; list: File | null }>({ area: '', list: null });
	const [area, setArea] = useState<Area | null>(null);
	const example = `data:text/csv;charset=utf-8,${encodeURIComponent('name,phone,id number,ward\nThandi Nkosi,0821234567,,Ward 12\n')}`;
	const send = (event: FormEvent) => {
		event.preventDefault();
		form.post('/hq/farmers/list', { forceFormData: true });
	};
	const wrong = (words?: string) =>
		words && (
			<p
				role="alert"
				className="mt-3 rounded-xl bg-tomato-soft px-5 py-4 text-lg font-semibold text-tomato-dark"
			>
				{words}
			</p>
		);
	return (
		<Office
			title="Add a list of farmers"
			lead="Bring a list from Excel. We look at it first and show you what we found."
		>
			<form onSubmit={send} noValidate className="grid max-w-2xl gap-9">
				<section>
					<h2 className="mb-3 text-2xl">1. Where are they?</h2>
					<AreaChooser
						starts={starts}
						smallest="ward"
						chosen={area}
						onChoose={(next) => {
							setArea(next);
							form.setData('area', next?.id ?? '');
							form.clearErrors('area');
						}}
					/>
					{wrong(form.errors.area)}
				</section>
				<section>
					<h2 className="mb-1 text-2xl">2. Choose the list</h2>
					<p className="mb-4 text-lg">
						The first row says what is in each column: name, phone, ID number, ward. Only the name is needed.
						In Excel choose "Save as", then "CSV". At most {most.toLocaleString('en')} farmers.
					</p>
					<div className="flex flex-wrap gap-3">
						<label className="inline-flex min-h-16 min-w-0 cursor-pointer items-center gap-3 rounded-2xl border-2 border-soil px-6 text-lg font-semibold hover:bg-mist has-focus-visible:outline-3 has-focus-visible:outline-water has-focus-visible:outline-offset-3">
							<FileUp size={26} aria-hidden="true" className="flex-none" />
							<span className="truncate">{form.data.list?.name ?? 'Choose the file'}</span>
							<input
								type="file"
								accept=".csv,text/csv"
								className="sr-only"
								onChange={(event) => {
									form.setData('list', event.target.files?.[0] ?? null);
									form.clearErrors('list');
								}}
							/>
						</label>
						<a
							href={example}
							download="farmers.csv"
							className="inline-flex min-h-16 items-center gap-2.5 px-3 text-lg font-semibold underline underline-offset-4"
						>
							<Download size={22} aria-hidden="true" />
							An empty list to start with
						</a>
					</div>
					{wrong(form.errors.list)}
				</section>
				<Button
					type="submit"
					large
					busy={form.processing}
					disabled={!form.data.list || !form.data.area}
					className="justify-self-start"
				>
					{form.processing ? 'One moment' : 'Look at the list'}
				</Button>
			</form>
		</Office>
	);
}
