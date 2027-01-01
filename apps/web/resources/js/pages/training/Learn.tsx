import { Head, router } from '@inertiajs/react';
import { type Learned, LessonPlayer } from '@/field/LessonPlayer';
import type { Pack } from '@/lib/texts';
import type { Lesson } from '@/lib/training';

const token = () => decodeURIComponent(document.cookie.match(/XSRF-TOKEN=([^;]+)/)?.[1] ?? '');

export default function Learn({ lesson, pack }: { lesson: Lesson; pack: Pack }) {
	return (
		<main className="mx-auto flex h-dvh min-h-[600px] max-w-lg flex-col">
			<Head title={lesson.title.en} />
			<h1 className="sr-only">{lesson.title[pack.language] ?? lesson.title.en}</h1>
			<LessonPlayer
				lesson={lesson}
				farmer={pack}
				onLeave={() => router.visit('/my/lessons')}
				certificateUrl={`/my/lessons/${lesson.id}/certificate`}
				onDone={async (answers) => {
					const answer = await fetch(`/my/lessons/${lesson.id}`, {
						method: 'POST',
						headers: {
							'Content-Type': 'application/json',
							Accept: 'application/json',
							'X-XSRF-TOKEN': token(),
						},
						body: JSON.stringify({ answers }),
					});
					return answer.ok ? ((await answer.json()) as Learned) : null;
				}}
			/>
		</main>
	);
}
