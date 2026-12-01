import { url } from '@/lib/url';

/** The QIU Campus Hub wordmark: the official red QIU logo and the product name. */
export default function Brand({ tag, compact = false }: { tag?: string; compact?: boolean }) {
    return (
        <span className="flex items-center gap-2.5 whitespace-nowrap">
            <img
                src={url('/brand/qiu-logo.png')}
                alt="QIU"
                width={36}
                height={36}
                className="size-9 shrink-0 rounded-[0.6rem] shadow-[0_0.4rem_1rem_color-mix(in_srgb,var(--color-primary)_25%,transparent)]"
            />
            {!compact && (
                <span className="text-[1.1rem] font-extrabold tracking-[-0.03em] text-ink">
                    Campus <span className="text-primary">Hub</span>
                </span>
            )}
            {tag && !compact && <small className="rounded-[0.3rem] border border-line px-1.5 py-0.5 font-mono text-[0.55rem] tracking-[0.08em] text-ink-muted">{tag}</small>}
        </span>
    );
}
