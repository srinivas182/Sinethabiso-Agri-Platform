import { Link } from '@inertiajs/react';
import {
	Blocks,
	Inbox,
	Languages,
	LogIn,
	type LucideIcon,
	Mic,
	Palette,
	Pencil,
	Plug,
	UserRound,
} from 'lucide-react';
import { Office } from '@/layouts/Office';

interface Entry {
	id: string;
	at: string;
	who: string;
	action: string;
	subject: string;
	reason: string | null;
}

const words: Record<string, { icon: LucideIcon; look: string; text: (subject: string) => string }> = {
	'module.on': { icon: Blocks, look: 'bg-spinach text-white', text: (s) => `switched on ${s}` },
	'module.off': { icon: Blocks, look: 'bg-tomato text-white', text: (s) => `switched off ${s}` },
	'integration.saved': { icon: Plug, look: 'bg-beetroot text-white', text: (s) => `saved the keys of ${s}` },
	'integration.removed': { icon: Plug, look: 'bg-tomato text-white', text: (s) => `erased the keys of ${s}` },
	'person.signed-in': { icon: LogIn, look: 'bg-water text-white', text: () => 'signed in' },
	'text.checked': { icon: Languages, look: 'bg-water text-white', text: (s) => `checked a text in ${s}` },
	'voice.recorded': { icon: Mic, look: 'bg-beetroot text-white', text: (s) => `recorded a voice in ${s}` },
	'voice.erased': { icon: Mic, look: 'bg-tomato text-white', text: (s) => `erased a recording in ${s}` },
	'language.opened': { icon: Languages, look: 'bg-spinach text-white', text: (s) => `opened ${s}` },
	'language.closed': { icon: Languages, look: 'bg-tomato text-white', text: (s) => `hid ${s}` },
	'brand.changed': { icon: Palette, look: 'bg-maize text-soil', text: () => 'changed the brand' },
	'demo-request.new': {
		icon: Inbox,
		look: 'bg-mist text-soil',
		text: () => 'put a demo request back to new',
	},
	'demo-request.called': { icon: Inbox, look: 'bg-spinach text-white', text: () => 'called about a demo' },
	'demo-request.done': { icon: Inbox, look: 'bg-spinach text-white', text: () => 'finished a demo request' },
	'owner.made': { icon: UserRound, look: 'bg-maize text-soil', text: (s) => `made ${s} an owner` },
};

const day = new Intl.DateTimeFormat('en-ZA', { weekday: 'long', day: 'numeric', month: 'long' });
const time = new Intl.DateTimeFormat('en-ZA', { hour: '2-digit', minute: '2-digit' });

export default function History({
	entries,
	older,
	newer,
}: {
	entries: Entry[];
	older: string | null;
	newer: string | null;
}) {
	const days = [...new Set(entries.map((entry) => day.format(new Date(entry.at))))];
	return (
		<Office title="Change history" lead="Who changed what, and when. Nobody can change or delete it.">
			{entries.length === 0 && <p className="rounded-3xl bg-mist p-8 text-xl">Nothing has changed yet.</p>}
			{days.map((name) => (
				<section key={name} className="mb-9">
					<h2 className="mb-2 text-xl">{name}</h2>
					<ol>
						{entries
							.filter((entry) => day.format(new Date(entry.at)) === name)
							.map((entry) => {
								const word = words[entry.action] ?? {
									icon: Pencil,
									look: 'bg-soil text-white',
									text: (s: string) => `changed ${s}`,
								};
								const Icon = word.icon;
								return (
									<li key={entry.id} className="flex items-center gap-4 border-b border-line py-3.5">
										<span className={`grid size-11 flex-none place-items-center rounded-full ${word.look}`}>
											<Icon size={21} strokeWidth={2.3} aria-hidden="true" />
										</span>
										<p className="min-w-0 flex-1 text-lg leading-snug">
											<strong>{entry.who}</strong> {word.text(entry.subject)}
											{entry.reason && <span className="block text-soil-soft">{entry.reason}</span>}
										</p>
										<time dateTime={entry.at} className="font-semibold tabular-nums">
											{time.format(new Date(entry.at))}
										</time>
									</li>
								);
							})}
					</ol>
				</section>
			))}
			<nav aria-label="Pages" className="flex gap-3">
				{newer && (
					<Link
						href={newer}
						className="inline-flex min-h-12 items-center rounded-xl border-2 border-soil px-6 font-semibold"
					>
						Newer
					</Link>
				)}
				{older && (
					<Link
						href={older}
						className="inline-flex min-h-12 items-center rounded-xl border-2 border-soil px-6 font-semibold"
					>
						Older
					</Link>
				)}
			</nav>
		</Office>
	);
}
