import { type PictureName, pictures, thandi } from '@/art/art';

/** A picture of a thing. Give it a label when no word stands beside it. */
export function Picture({ name, size = 64, label }: { name: PictureName; size?: number; label?: string }) {
	return (
		<svg
			viewBox="0 0 100 100"
			width={size}
			height={size}
			fill="none"
			role={label ? 'img' : undefined}
			aria-label={label}
			aria-hidden={label ? undefined : true}
			className="flex-none"
			// biome-ignore lint/security/noDangerouslySetInnerHtml: our own drawing, never text of a user
			dangerouslySetInnerHTML={{ __html: pictures[name] }}
		/>
	);
}

/** Thandi, our main figure. */
export function Thandi({ className }: { className?: string }) {
	return (
		<svg
			viewBox="0 0 360 520"
			fill="none"
			role="img"
			aria-label="A farmer with a crate of spinach"
			className={className}
			// biome-ignore lint/security/noDangerouslySetInnerHtml: our own drawing, never text of a user
			dangerouslySetInnerHTML={{ __html: thandi }}
		/>
	);
}
