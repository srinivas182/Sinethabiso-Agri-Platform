import { X } from 'lucide-react';
import type { Grade } from '@/lib/weighing';

const looks = {
	A: 'bg-spinach text-white',
	B: 'bg-maize text-soil',
	C: 'bg-water text-white',
	refused: 'bg-tomato text-white',
};
/** The letter in a big round stamp. Refused is a cross, so that nobody has to read it. */
export const GradeMark = ({ grade, size = 56 }: { grade: Grade; size?: number }) => (
	<span
		role="img"
		aria-label={grade === 'refused' ? 'Refused' : `Grade ${grade}`}
		className={`grid flex-none place-items-center rounded-full font-bold leading-none ${looks[grade]}`}
		style={{ width: size, height: size, fontSize: size * 0.56 }}
	>
		{grade === 'refused' ? <X size={size * 0.62} strokeWidth={3.4} aria-hidden="true" /> : grade}
	</span>
);
