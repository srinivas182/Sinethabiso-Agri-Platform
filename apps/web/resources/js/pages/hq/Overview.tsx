import { Link } from '@inertiajs/react';
import { Activity, ArrowRight, Blocks, Check, Plug } from 'lucide-react';
import { Office } from '@/layouts/Office';
import { type Product, products } from '@/lib/products';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';

interface Props {
	version: string;
	start: { next: string | null; steps: number; passed: number; done: number; needs: number };
	health: { ok: boolean; broken: string[]; total: number };
	modules: { key: string; name: string; product: Product; state: 'on' | 'off' | 'building' }[];
	connections: { works: number; fails: number; ready: number };
}

export default function Overview({ start, version, health, modules, connections }: Props) {
	const count = (state: string) => modules.filter((module) => module.state === state).length;
	const title = health.ok ? 'Everything works' : `Look at this first: ${health.broken[0]}`;
	const steps = [
		{ done: health.ok, name: 'The platform is healthy', href: '/hq/health' },
		{ done: connections.works > 0, name: 'Connect the first service', href: '/hq/integrations' },
		{ done: count('on') > 1, name: 'Switch on the modules you need', href: '/hq/modules' },
	];
	const next = steps.find((step) => !step.done);

	return (
		<Office title={title} lead={`Tshala ${version}`}>
			<Link
				href="/hq/start"
				className="mb-5 flex flex-wrap items-center gap-5 rounded-3xl bg-soil p-5 text-white sm:px-8"
			>
				<Picture name="seed" size={64} />
				<span className="min-w-0 flex-1 basis-52 text-lg leading-snug">
					<strong className="block text-2xl">
						{start.next ? 'Set up your programme' : 'Before real people come'}
					</strong>
					{start.next
						? `${start.passed} of ${start.steps} small steps are done`
						: `${start.done} of ${start.needs} things are ready`}
				</span>
				<ArrowRight size={30} aria-hidden="true" />
			</Link>
			<div className="grid gap-5 lg:grid-cols-[1.25fr_1fr]">
				<section className="relative overflow-hidden rounded-3xl bg-maize p-6 sm:p-8">
					<h2 className="text-2xl">{next ? 'Your next step' : 'You are ready'}</h2>
					<ol className="mt-5 grid gap-3">
						{steps.map((step, index) => (
							<li key={step.name}>
								<Link
									href={step.href}
									className={`flex min-h-16 items-center gap-4 rounded-2xl px-4 text-lg font-semibold ${step === next ? 'bg-soil text-white' : 'bg-white/70 hover:bg-white'}`}
								>
									<span
										className={`grid size-9 flex-none place-items-center rounded-full ${step.done ? 'bg-spinach text-white' : 'bg-white text-soil'}`}
									>
										{step.done ? <Check size={22} strokeWidth={3} aria-label="Done" /> : index + 1}
									</span>
									{step.name}
									{step === next && <ArrowRight className="ml-auto flex-none" aria-hidden="true" />}
								</Link>
							</li>
						))}
					</ol>
				</section>
				<div className="grid gap-5 sm:grid-cols-3 lg:grid-cols-1">
					{[
						{
							href: '/hq/health',
							icon: Activity,
							look: health.ok ? 'bg-spinach text-white' : 'bg-tomato text-white',
							big: `${health.total - health.broken.length} of ${health.total}`,
							text: 'parts work',
						},
						{
							href: '/hq/integrations',
							icon: Plug,
							look: 'bg-beetroot text-white',
							big: `${connections.works} of ${connections.ready}`,
							text:
								connections.fails > 0
									? `services connected, ${connections.fails} need help`
									: 'services connected',
						},
						{
							href: '/hq/modules',
							icon: Blocks,
							look: 'bg-water text-white',
							big: `${count('on')}`,
							text: `${count('on') === 1 ? 'module is' : 'modules are'} on, ${count('building')} are being built`,
						},
					].map(({ href, icon: Icon, look, big, text }) => (
						<Link key={href} href={href} className={`flex items-center gap-4 rounded-3xl px-6 py-4 ${look}`}>
							<Icon size={34} strokeWidth={2.2} aria-hidden="true" className="flex-none" />
							<span className="leading-snug">
								<strong className="block text-3xl tracking-tight tabular-nums">{big}</strong>
								{text}
							</span>
						</Link>
					))}
				</div>
			</div>

			<section className="mt-12">
				<div className="flex items-end justify-between gap-4">
					<div>
						<h2 className="text-2xl">How your platform grows</h2>
						<p className="mt-1 text-soil-soft">Each field is a module. Green fields are ready to use.</p>
					</div>
					<div className="hidden sm:block">
						<Picture name="spinach" size={56} />
					</div>
				</div>
				<ul className="mt-5 grid grid-cols-2 gap-2.5 sm:grid-cols-3 lg:grid-cols-5">
					{modules.map((module) => (
						<li
							key={module.key}
							className={`flex min-h-30 flex-col justify-between gap-3 rounded-xl p-4 ${module.state === 'on' ? 'bg-spinach text-white' : 'bg-mist'}`}
							style={{
								backgroundImage:
									'repeating-linear-gradient(-28deg, rgb(0 0 0 / 0.045) 0 7px, transparent 7px 17px)',
							}}
						>
							<span className="flex items-start gap-2.5 leading-tight font-semibold">
								<span
									className={`mt-1 size-3 flex-none rounded-full border-2 border-white ${products[module.product].bar}`}
									aria-hidden="true"
								/>
								{module.name}
							</span>
							<span>
								<Status kind={module.state === 'on' ? 'good' : module.state === 'off' ? 'none' : 'wait'}>
									{module.state === 'on' ? 'On' : module.state === 'off' ? 'Off' : 'Being built'}
								</Status>
							</span>
						</li>
					))}
				</ul>
			</section>
		</Office>
	);
}
