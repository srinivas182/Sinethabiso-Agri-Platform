import { router } from '@inertiajs/react';
import { Smartphone } from 'lucide-react';
import { useState } from 'react';
import { Button } from './Button';
import { Panel } from './Panel';
import { Status } from './Status';

export interface PhoneRow {
	id: string;
	name: string;
	seen: string;
	state: 'on' | 'closing' | 'erased';
}
const time = new Intl.DateTimeFormat('en-ZA', {
	day: 'numeric',
	month: 'short',
	hour: '2-digit',
	minute: '2-digit',
});

/** The phones with the field app. A lost one is closed with one button. */
export function Phones({
	person,
	phones,
	canErase,
}: {
	person: string;
	phones: PhoneRow[];
	canErase: boolean;
}) {
	const [lost, setLost] = useState<PhoneRow | null>(null);
	if (phones.length === 0) return null;
	return (
		<section>
			<h2 className="mb-3 text-2xl">Phones with the app</h2>
			<ul className="grid gap-2.5">
				{phones.map((phone) => (
					<li
						key={phone.id}
						className="flex flex-wrap items-center gap-3.5 rounded-2xl border-2 border-line p-4"
					>
						<Smartphone size={28} aria-hidden="true" className="flex-none" />
						<span className="flex-1 basis-36 leading-snug">
							<span className="block text-lg font-semibold">{phone.name}</span>
							<span className="text-soil-soft">Last seen {time.format(new Date(phone.seen))}</span>
						</span>
						{phone.state === 'erased' && <Status kind="none">Erased</Status>}
						{phone.state === 'closing' && <Status kind="wait">Erases when online</Status>}
						{phone.state === 'on' && canErase && (
							<Button tone="quiet" onClick={() => setLost(phone)}>
								It is lost
							</Button>
						)}
					</li>
				))}
			</ul>
			{lost && (
				<Panel title={`Close "${lost.name}"?`} onClose={() => setLost(null)}>
					<p className="mb-5 text-lg">
						Nobody can send anything from it any more. As soon as it is online, it erases all farmers. Work
						that was not sent yet is lost.
					</p>
					<div className="flex flex-wrap gap-3">
						<Button
							tone="danger"
							className="min-h-13"
							onClick={() =>
								router.post(
									`/people/${person}/phones/${lost.id}/erase`,
									{},
									{ preserveScroll: true, onSuccess: () => setLost(null) },
								)
							}
						>
							Close this phone
						</Button>
						<Button tone="quiet" className="min-h-13" onClick={() => setLost(null)}>
							Not now
						</Button>
					</div>
				</Panel>
			)}
		</section>
	);
}
