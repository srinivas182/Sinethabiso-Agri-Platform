import { Link, router } from '@inertiajs/react';
import { BookOpen, Hand, Play } from 'lucide-react';
import { Office } from '@/layouts/Office';
import { kindNames, kindPictures } from '@/lib/farmers';
import { type Lesson, months } from '@/lib/training';
import { Button } from '@/ui/Button';
import { Picture } from '@/ui/Picture';
import { Status } from '@/ui/Status';
import { PlusLink, TrainingTabs } from '@/ui/TrainingParts';

const grounds = ['bg-maize', 'bg-spinach-soft', 'bg-water-soft', 'bg-beetroot-soft'];

export default function Lessons({ lessons, write }: { lessons: Lesson[]; write: boolean }) {
	const drafts = lessons.filter((one) => !one.open).length;
	return (
		<Office
			title="Lessons"
			lead={
				drafts > 0
					? `${drafts} ${drafts === 1 ? 'lesson is a draft' : 'lessons are drafts'}. Somebody who knows farming reads them first.`
					: lessons.length === 0
						? 'There are no lessons yet.'
						: 'Farmers can learn all of these.'
			}
		>
			<TrainingTabs />
			{write && (
				<div className="mb-7 flex flex-wrap gap-3">
					<PlusLink href="/hq/training/lessons/new">Write a lesson</PlusLink>
					{lessons.length === 0 && (
						<Button
							large
							tone="quiet"
							icon={BookOpen}
							onClick={() => router.post('/hq/training/start', {}, { preserveScroll: true })}
						>
							Start with 8 ready lessons
						</Button>
					)}
				</div>
			)}
			<ul className="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
				{lessons.map((one, n) => (
					<li key={one.id}>
						<Link
							href={`/hq/training/lessons/${one.id}`}
							className="flex h-full flex-col overflow-hidden rounded-[28px] border-2 border-line hover:border-soil"
						>
							<span className={`furrows grid h-40 place-items-center ${grounds[n % grounds.length]}`}>
								<span className="grid size-30 place-items-center rounded-full bg-white">
									<Picture name={one.picture} size={84} />
								</span>
							</span>
							<span className="flex flex-1 flex-col gap-2 p-5">
								<span className="text-xl font-bold leading-tight tracking-tight">{one.title.en}</span>
								<span className="flex flex-wrap items-center gap-1.5">
									{one.farms.map((kind) => (
										<Picture
											key={kind}
											name={kindPictures[kind] ?? 'spinach'}
											size={27}
											label={kindNames[kind]}
										/>
									))}
									{one.farms.length === 0 && 'For everybody'}
								</span>
								<span className="text-soil-soft">
									{one.minutes} minutes
									{one.months.length > 0 && `, ${one.months.map((month) => months[month - 1]).join(' ')}`}
								</span>
								<span className="mt-auto flex flex-wrap items-center gap-2 pt-1">
									{one.open ? <Status kind="good">Open</Status> : <Status kind="wait">Draft</Status>}
									{one.files.some((file) => file.kind === 'video') && (
										<Play size={20} aria-label="Has a video" />
									)}
									{one.files.some((file) => file.kind === 'sign') && (
										<Hand size={20} aria-label="Has sign language" />
									)}
								</span>
							</span>
						</Link>
					</li>
				))}
			</ul>
		</Office>
	);
}
