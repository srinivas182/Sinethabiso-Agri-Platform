import { Mic, Play, Square, Trash2 } from 'lucide-react';
import { useEffect, useRef, useState } from 'react';

const kinds = ['audio/mp4', 'audio/webm;codecs=opus', 'audio/webm', 'audio/ogg'];

/** Press, speak, press again. The recording is saved at once and can be heard. */
export function Recorder({
	name,
	voice,
	onSave,
	onErase,
}: {
	name: string;
	voice: string | null;
	onSave: (file: File) => void;
	onErase: () => void;
}) {
	const [on, setOn] = useState(false);
	const [problem, setProblem] = useState('');
	const recorder = useRef<MediaRecorder | null>(null);
	const sound = useRef<HTMLAudioElement | null>(null);

	useEffect(
		() => () => {
			recorder.current?.stream.getTracks().forEach((track) => {
				track.stop();
			});
			sound.current?.pause();
		},
		[],
	);

	const start = async () => {
		setProblem('');
		try {
			const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
			const mimeType = kinds.find((kind) => MediaRecorder.isTypeSupported(kind));
			const one = new MediaRecorder(stream, {
				...(mimeType ? { mimeType } : {}),
				audioBitsPerSecond: 32_000,
			});
			const parts: Blob[] = [];
			one.ondataavailable = (event) => parts.push(event.data);
			one.onstop = () => {
				stream.getTracks().forEach((track) => {
					track.stop();
				});
				const type = (one.mimeType || 'audio/webm').split(';')[0] as string;
				onSave(new File(parts, `voice.${type.split('/')[1]}`, { type }));
			};
			one.start();
			recorder.current = one;
			setOn(true);
			// Nobody listens to a button for longer than half a minute.
			setTimeout(() => one.state === 'recording' && stop(), 30_000);
		} catch {
			setProblem('The microphone is closed. Allow it in the browser, next to the address.');
		}
	};
	const stop = () => {
		if (recorder.current?.state === 'recording') recorder.current.stop();
		setOn(false);
	};
	const hear = () => {
		if (!voice) return;
		sound.current?.pause();
		sound.current = new Audio(voice);
		void sound.current.play();
	};
	const round = 'grid size-12 flex-none place-items-center rounded-full';

	return (
		<div>
			<div className="flex gap-2">
				<button
					type="button"
					onClick={on ? stop : start}
					aria-label={`${on ? 'Stop recording' : voice ? 'Record again' : 'Record'}: ${name}`}
					className={`${round} text-white ${on ? 'bg-tomato motion-safe:animate-pulse' : 'bg-beetroot'}`}
				>
					{on ? (
						<Square size={20} fill="currentColor" aria-hidden="true" />
					) : (
						<Mic size={24} aria-hidden="true" />
					)}
				</button>
				{voice && !on && (
					<>
						<button
							type="button"
							onClick={hear}
							aria-label={`Hear: ${name}`}
							className={`${round} bg-spinach text-white`}
						>
							<Play size={22} fill="currentColor" aria-hidden="true" />
						</button>
						<button
							type="button"
							onClick={onErase}
							aria-label={`Erase the recording: ${name}`}
							className={`${round} bg-mist`}
						>
							<Trash2 size={21} aria-hidden="true" />
						</button>
					</>
				)}
			</div>
			{problem && (
				<p role="alert" className="mt-2 font-semibold text-tomato-dark">
					{problem}
				</p>
			)}
		</div>
	);
}
