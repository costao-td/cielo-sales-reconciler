import type { ButtonHTMLAttributes } from 'react';
import { cn } from '@/lib/utils';

/** Botões do padrão Reserva (.btn, .btn-primary, .btn-ghost, .btn-danger, .btn-sm). */
const base =
    'inline-flex cursor-pointer items-center justify-center gap-2 border border-transparent font-semibold leading-none whitespace-nowrap transition-[background-color,border-color,color,transform] active:scale-[0.985] disabled:cursor-not-allowed disabled:opacity-48 disabled:active:scale-100 [&_svg]:size-4 [&_svg]:shrink-0';

const variants = {
    primary: 'bg-brand text-white hover:not-disabled:bg-brand-hover',
    ghost: 'border-line-input bg-white font-medium text-ink hover:not-disabled:border-ink-subtle hover:not-disabled:bg-surface',
    danger: 'bg-danger text-white hover:not-disabled:bg-danger-hover',
};

const sizes = {
    md: 'min-h-11 rounded-md px-4.5 text-sm',
    sm: 'min-h-9 rounded-sm px-3.5 text-[13px]',
};

export type ButtonProps = ButtonHTMLAttributes<HTMLButtonElement> & {
    variant?: keyof typeof variants;
    size?: keyof typeof sizes;
};

export function buttonClasses(
    variant: keyof typeof variants = 'primary',
    size: keyof typeof sizes = 'md',
    className?: string,
) {
    return cn(base, variants[variant], sizes[size], className);
}

export function Button({
    variant = 'primary',
    size = 'md',
    className,
    type = 'button',
    ...props
}: ButtonProps) {
    return (
        <button
            type={type}
            className={buttonClasses(variant, size, className)}
            {...props}
        />
    );
}
