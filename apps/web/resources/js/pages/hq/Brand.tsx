import { useForm } from '@inertiajs/react';
import { ArrowRight, House, ImageUp, Scale, TriangleAlert, Users } from 'lucide-react';
import { type FormEvent, useEffect, useState } from 'react';
import { Office } from '@/layouts/Office';
import { contrast, darkEnough, isColour, textOn } from '@/lib/colour';
import { Button } from '@/ui/Button';
import { Field } from '@/ui/Field';
import { Mark } from '@/ui/Logo';

interface Look {
	name: string;
	main: string;
	menu: string;
	logo: string | null;
}

function ColourField({
	label,
	help,
	value,
	wanted,
	error,
	onChange,
}: {
	label: string;
	help: string;
	value: string;
	wanted: number;
	error?: string;
	onChange: (colour: string) => void;
}) {
	const pale = isColour(value) && contrast(value, '#FFFFFF') < wanted;
	return (
		<div>
			<div className="flex items-end gap-3">
				<input
					type="color"
					aria-label={`${label}, choose`}
					value={isColour(value) ? value : '#000000'}
					onChange={(event) => onChange(event.target.value.toUpperCase())}
					className="h-14 w-16 flex-none cursor-pointer rounded-xl border-2 border-soil-soft bg-white p-1"
				/>
				<div className="flex-1">
					<Field
						label={label}
						value={value}
						onChange={(event) => onChange(event.target.value)}
						maxLength={7}
					/>
				</div>
			</div>
			{error || pale ? (
				<div role="alert" className="mt-2 flex flex-wrap items-center gap-3 font-semibold text-tomato-dark">
					<TriangleAlert size={20} aria-hidden="true" />
					<span className="flex-1">{pale ? 'This colour is too light to read.' : error}</span>
					{pale && (
						<Button tone="quiet" onClick={() => onChange(darkEnough(value, wanted))}>
							Make it darker
						</Button>
					)}
				</div>
			) : (
				<p className="mt-1.5 text-soil-soft">{help}</p>
			)}
		</div>
	);
}

export default function Brand({ saved, standard }: { saved: Look; standard: Look }) {
	const form = useForm<{ name: string; main: string; menu: string; logo: File | null; removeLogo: boolean }>({
		name: saved.name,
		main: saved.main,
		menu: saved.menu,
		logo: null,
		removeLogo: false,
	});
	const [picked, setPicked] = useState<string | null>(null);
	useEffect(() => {
		if (!form.data.logo) return setPicked(null);
		const address = URL.createObjectURL(form.data.logo);
		setPicked(address);
		return () => URL.revokeObjectURL(address);
	}, [form.data.logo]);

	const logo = picked ?? (saved.logo && !form.data.removeLogo ? `/brand/${saved.logo}` : null);
	// The preview shows the colours that can be saved: a light one is already made darker here.
	const main = darkEnough(isColour(form.data.main) ? form.data.main : standard.main, 3);
	const menu = darkEnough(isColour(form.data.menu) ? form.data.menu : standard.menu, 4.5);
	const save = (event: FormEvent) => {
		event.preventDefault();
		form.post('/hq/brand', {
			preserveScroll: true,
			forceFormData: true,
			// The colours are in the head of the page, so the whole page comes again.
			onSuccess: () => window.location.reload(),
		});
	};

	return (
		<Office title="Brand" lead="Your name, your logo and two colours. You see the change before you save it.">
			<div className="grid gap-10 lg:grid-cols-[1fr_1.1fr]">
				<form onSubmit={save} noValidate className="grid content-start gap-7">
					<Field
						label="Name"
						value={form.data.name}
						maxLength={40}
						onChange={(event) => form.setData('name', event.target.value)}
						error={form.errors.name}
					/>
					<div>
						<p className="mb-1.5 text-lg font-semibold">Logo</p>
						<div className="flex flex-wrap items-center gap-3">
							<label className="inline-flex min-h-14 cursor-pointer items-center gap-2.5 rounded-xl border-2 border-soil px-5 text-lg font-semibold hover:bg-mist has-focus-visible:outline-3 has-focus-visible:outline-water has-focus-visible:outline-offset-3">
								<ImageUp size={24} aria-hidden="true" />
								{logo ? 'Choose another picture' : 'Choose a picture'}
								<input
									type="file"
									accept="image/png,image/jpeg,image/webp"
									className="sr-only"
									onChange={(event) =>
										form.setData((data) => ({
											...data,
											logo: event.target.files?.[0] ?? null,
											removeLogo: false,
										}))
									}
								/>
							</label>
							{logo && (
								<button
									type="button"
									onClick={() => form.setData((data) => ({ ...data, logo: null, removeLogo: true }))}
									className="min-h-11 px-3 font-semibold underline underline-offset-4"
								>
									Remove
								</button>
							)}
						</div>
						{form.errors.logo ? (
							<p role="alert" className="mt-2 font-semibold text-tomato-dark">
								{form.errors.logo}
							</p>
						) : (
							<p className="mt-1.5 text-soil-soft">PNG, JPG or WebP, at most 2 MB.</p>
						)}
					</div>
					<ColourField
						label="Main colour"
						help="Buttons and links."
						value={form.data.main}
						wanted={3}
						error={form.errors.main}
						onChange={(colour) => form.setData('main', colour)}
					/>
					<ColourField
						label="Menu colour"
						help="The menu, with white words on it."
						value={form.data.menu}
						wanted={4.5}
						error={form.errors.menu}
						onChange={(colour) => form.setData('menu', colour)}
					/>
					<div className="flex flex-wrap gap-3">
						<Button type="submit" large busy={form.processing}>
							{form.processing ? 'One moment' : 'Save the look'}
						</Button>
						<Button
							large
							tone="quiet"
							onClick={() => form.setData((data) => ({ ...data, main: standard.main, menu: standard.menu }))}
						>
							Standard colours
						</Button>
					</div>
				</form>

				<section aria-label="Preview">
					<h2 className="mb-3 text-2xl">Preview</h2>
					<div
						className="grid overflow-hidden rounded-3xl border-2 border-line sm:grid-cols-[190px_1fr]"
						aria-hidden="true"
					>
						<div className="p-4 text-white" style={{ background: menu }}>
							{logo ? (
								<img
									src={logo}
									alt=""
									className="mb-5 h-12 max-w-full rounded-lg bg-white object-contain p-1.5"
								/>
							) : (
								<p className="mb-5 flex items-center gap-2 text-xl font-extrabold tracking-tight">
									<Mark look="white" width={34} />
									<span className="truncate">{form.data.name}</span>
								</p>
							)}
							{[House, Users, Scale].map((Icon, n) => (
								<p
									key={Icon.displayName}
									className={`flex items-center gap-2.5 rounded-lg px-2.5 py-2 font-medium ${n === 0 ? 'bg-white text-soil' : ''}`}
								>
									<Icon size={19} />
									{['Overview', 'Farmers', 'Weighing'][n]}
								</p>
							))}
						</div>
						<div className="p-6">
							<p className="text-2xl font-bold tracking-tight">Good morning</p>
							<p className="mt-2 mb-5 text-lg">3 things need you today.</p>
							<span
								className="inline-flex min-h-13 items-center gap-2 rounded-xl px-5 text-lg font-semibold"
								style={{ background: main, color: textOn(main) }}
							>
								See the first one
								<ArrowRight size={22} />
							</span>
							<div className="mt-7 grid gap-2 font-semibold">
								<span className="w-fit rounded-lg bg-spinach-soft px-3 py-1 text-spinach-dark">Good</span>
								<span className="w-fit rounded-lg bg-maize-soft px-3 py-1 text-maize-dark">Waiting</span>
								<span className="w-fit rounded-lg bg-tomato-soft px-3 py-1 text-tomato-dark">Needs help</span>
							</div>
						</div>
					</div>
					<p className="mt-4 text-lg">
						Green, yellow and red keep their meaning in every brand, so nobody has to learn again.
					</p>
				</section>
			</div>
		</Office>
	);
}
