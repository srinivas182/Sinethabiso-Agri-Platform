import { Link } from '@inertiajs/react';
import { ArrowLeft, Check, MessageCircleReply } from 'lucide-react';
import { useState } from 'react';
import { Office } from '@/layouts/Office';
import { when } from '@/lib/messages';
import { Button } from '@/ui/Button';
import { useSend } from '@/ui/FarmParts';
import { Field } from '@/ui/Field';
import { Status } from '@/ui/Status';

interface Props {
	limit: number;
	price: number | null;
	used: number;
	training: boolean;
	listens: string | null;
	service: string | null;
	example: boolean;
	can: { setup: boolean; connect: boolean };
}

export default function Setup({ limit, price, used, training, listens, service, example, can }: Props) {
	const { errors, busy, send } = useSend(() => undefined);
	const [most, setMost] = useState(String(limit));
	const [cents, setCents] = useState(price === null ? '' : String(price));
	const [remind, setRemind] = useState(training);
	return (
		<Office
			title="Limit and price"
			lead={`${used.toLocaleString('en-ZA')} of ${limit.toLocaleString('en-ZA')} SMS are used this month.`}
		>
			<Link
				href="/hq/messages"
				className="-mt-3 mb-5 flex min-h-11 w-fit items-center gap-2 font-semibold underline underline-offset-4"
			>
				<ArrowLeft size={20} aria-hidden="true" />
				All messages
			</Link>
			<div className="grid max-w-2xl gap-9">
				{can.setup && (
					<form
						className="grid gap-5"
						onSubmit={(event) => {
							event.preventDefault();
							send('/hq/messages/setup', { limit: most, price: cents || null, training: remind }, 'put');
						}}
					>
						<Field
							label="SMS in a month, at most"
							inputMode="numeric"
							value={most}
							onChange={(event) => setMost(event.target.value)}
							help="At this number nothing more goes out until the next month."
							error={errors.limit}
						/>
						<Field
							label="What does one SMS cost, in cents?"
							inputMode="numeric"
							value={cents}
							onChange={(event) => setCents(event.target.value)}
							help="Look at your bill. Then everybody sees the cost before sending."
							error={errors.price}
						/>
						<label className="flex min-h-16 cursor-pointer items-center gap-3.5 rounded-2xl border-2 border-line px-4 py-3 text-lg leading-tight has-checked:border-spinach has-checked:bg-spinach-soft">
							<input
								type="checkbox"
								checked={remind}
								onChange={(event) => setRemind(event.target.checked)}
								className="size-7 flex-none accent-spinach"
							/>
							<span>
								<strong className="block">Remind farmers of a training by itself</strong>
								The ward gets an SMS the day before, in the morning.
							</span>
						</label>
						<Button type="submit" large icon={Check} busy={busy}>
							Save
						</Button>
					</form>
				)}
				<section className="rounded-3xl bg-mist p-6">
					<h2 className="flex flex-wrap items-center gap-3 text-2xl">
						Answers of farmers
						<Status kind={listens ? 'good' : 'none'}>{listens ? 'They come in' : 'Not connected'}</Status>
						{example && <Status kind="none">Example</Status>}
					</h2>
					<p className="mt-2 text-lg">
						{listens
							? `Connected on ${when(listens)}. STOP is a no at once. Other answers come to the page Messages.`
							: 'A farmer who writes STOP must get no more. Connect this before you send the first message.'}
					</p>
					{can.connect && (
						<Button
							icon={MessageCircleReply}
							tone={listens ? 'quiet' : 'main'}
							className="mt-4 min-h-13 text-lg"
							disabled={!service}
							busy={busy}
							onClick={() => send('/hq/messages/listen', {})}
						>
							{listens ? 'Connect again' : 'Connect the answers'}
						</Button>
					)}
					{errors.listen && (
						<p role="alert" className="mt-3 font-semibold text-tomato-dark">
							{errors.listen}
						</p>
					)}
				</section>
			</div>
		</Office>
	);
}
