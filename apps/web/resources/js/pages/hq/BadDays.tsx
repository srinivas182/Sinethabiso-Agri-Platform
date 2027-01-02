import { Printer } from 'lucide-react';
import type { PictureName } from '@/art/art';
import { Office } from '@/layouts/Office';
import { Button } from '@/ui/Button';
import { Picture } from '@/ui/Picture';

/** The same plan, with the commands, stands in docs/bad-days.md. */
const days: { name: string; picture: PictureName; look: string; steps: string[] }[] = [
	{
		name: 'The pages do not open',
		picture: 'no-net',
		look: 'bg-tomato-soft',
		steps: [
			'Try with another phone and another network. Maybe it is only yours.',
			'Call our team. They see if the server still calls them.',
			'Field officers go on working. The app keeps everything, and sends it later.',
			'Is the server dead? A new one takes the newest backup. What came after it is only on the phones.',
		],
	},
	{
		name: 'Numbers are wrong or gone',
		picture: 'unsure',
		look: 'bg-maize-soft',
		steps: [
			'Stop paying. Nothing goes out before we know why.',
			'Write down what you see, and when. Change nothing.',
			'The change history says who did what. The auditor can check that nobody touched it.',
			'Only when nothing else helps, our team brings back a backup.',
		],
	},
	{
		name: 'A phone or computer is stolen',
		picture: 'lost',
		look: 'bg-water-soft',
		steps: [
			'People: open the person, and press "It is lost" at the phone. It erases itself when it finds network.',
			'The person presses "Sign out everywhere else" on the own page.',
			'Did it have rights for money? Block the person until a new phone is there.',
			'Write it down under Privacy, Leaks. Also when you think that nothing happened.',
		],
	},
	{
		name: 'Somebody knows a password or a key',
		picture: 'pin',
		look: 'bg-beetroot-soft',
		steps: [
			'A password: block the person, then send a new invitation.',
			'A key of SMS, email or a bank: make a new one at that company first. Then write it on the page Integrations. The old one must end there.',
			'The key that signs updates: call our team at once. No update goes out until a new key is known.',
			'Look in the change history what was done with it.',
		],
	},
	{
		name: 'Data went to the wrong people',
		picture: 'call',
		look: 'bg-tomato-soft',
		steps: [
			'Stop it: take the list back, close the account.',
			'Privacy, Leaks: write it down. The page has a clock and the next steps.',
			'The privacy officer tells the Information Regulator as soon as possible, and then the people.',
			'Do not wait until you know everything.',
		],
	},
	{
		name: 'Money went wrong',
		picture: 'money',
		look: 'bg-spinach-soft',
		steps: [
			'Call the bank or the payment service. Minutes count.',
			'Payments: stop what did not go out yet.',
			'Two people look at the list and at the change history together.',
			'Tell the farmers what happened, and when their money comes.',
		],
	},
];

export default function BadDays() {
	return (
		<Office title="A bad day" lead="Stay calm. Do the first step, then the next one.">
			<Button icon={Printer} large className="mb-7 print:hidden" onClick={() => window.print()}>
				Print it now
			</Button>
			<ul aria-label="Bad days" className="grid grid-cols-1 items-start gap-5 lg:grid-cols-2">
				{days.map((day) => (
					<li key={day.name} className={`rounded-[30px] p-6 break-inside-avoid ${day.look}`}>
						<div className="flex items-center gap-4">
							<Picture name={day.picture} size={60} />
							<h2 className="min-w-0 flex-1 text-2xl">{day.name}</h2>
						</div>
						<ol className="mt-4 grid gap-3 text-lg leading-snug">
							{day.steps.map((step, n) => (
								<li key={step} className="flex gap-3">
									<strong className="grid size-8 flex-none place-items-center rounded-full bg-white">
										{n + 1}
									</strong>
									<span className="pt-0.5">{step}</span>
								</li>
							))}
						</ol>
					</li>
				))}
			</ul>
			<section className="mt-7 rounded-[30px] border-3 border-soil p-6 text-xl">
				<h2 className="text-2xl">Write these numbers on the paper</h2>
				<ul className="mt-4 grid gap-5">
					{[
						'Our team',
						'Privacy officer',
						'The bank or payment service',
						'Who stands in when the owner is away',
					].map((one) => (
						<li key={one} className="border-b-2 border-soil pb-1">
							{one}:
						</li>
					))}
				</ul>
			</section>
		</Office>
	);
}
