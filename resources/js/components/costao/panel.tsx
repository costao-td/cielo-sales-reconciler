import type { HTMLAttributes, ReactNode } from 'react';
import { cn } from '@/lib/utils';

/** Superfície branca com borda fina e cantos de 16 px (.panel do Reserva). */
export function Panel({ className, ...props }: HTMLAttributes<HTMLDivElement>) {
    return (
        <div
            className={cn('rounded-xl border border-line bg-white', className)}
            {...props}
        />
    );
}

/** Título pequeno de seção, à esquerda, com ação opcional à direita (.section-bar). */
export function SectionBar({
    title,
    children,
}: {
    title: string;
    children?: ReactNode;
}) {
    return (
        <div className="mb-3 flex items-center justify-between gap-3">
            <h2 className="text-sm font-semibold text-ink-muted">{title}</h2>
            {children}
        </div>
    );
}

type Tone = 'ok' | 'warn' | 'danger' | 'info' | 'muted';

const dotTone: Record<Tone, string> = {
    ok: 'bg-ok',
    warn: 'bg-warn',
    danger: 'bg-danger',
    info: 'bg-info',
    muted: 'bg-ink-subtle',
};

const textTone: Record<Tone, string> = {
    ok: 'text-ok-ink',
    warn: 'text-warn-ink',
    danger: 'text-danger',
    info: 'text-info-ink',
    muted: 'text-ink-muted',
};

/** Status discreto: ponto colorido + texto (.status-inline do Reserva). */
export function StatusInline({
    tone,
    children,
    title,
}: {
    tone: Tone;
    children: ReactNode;
    title?: string;
}) {
    return (
        <span
            className={cn(
                'inline-flex items-center gap-2 text-[13px] font-medium tabular-nums',
                textTone[tone],
            )}
            title={title}
        >
            <span
                className={cn(
                    'inline-block size-1.75 shrink-0 rounded-full',
                    dotTone[tone],
                )}
                aria-hidden="true"
            />
            {children}
        </span>
    );
}

/** Alerta em linha (.alert-ok / .alert-danger / aviso). */
export function InlineAlert({
    tone,
    className,
    ...props
}: HTMLAttributes<HTMLDivElement> & { tone: 'ok' | 'warn' | 'danger' }) {
    const tones = {
        ok: 'border-ok/22 bg-ok-soft text-ok-ink',
        warn: 'border-warn/25 bg-warn-soft text-warn-ink',
        danger: 'border-danger/18 bg-danger-soft text-danger',
    };

    return (
        <div
            role={tone === 'danger' ? 'alert' : 'status'}
            className={cn(
                'flex gap-2.5 rounded-md border px-4 py-3 text-[13.5px] font-medium [&>svg]:mt-0.5 [&>svg]:size-4 [&>svg]:shrink-0',
                tones[tone],
                className,
            )}
            {...props}
        />
    );
}
