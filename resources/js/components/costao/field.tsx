import { Eye, EyeOff } from 'lucide-react';
import type { InputHTMLAttributes, ReactNode } from 'react';
import { useState } from 'react';
import { cn } from '@/lib/utils';

/** Campo de texto do padrão Reserva (.field): 44 px, borda cinza, foco navy. */
export const fieldClasses =
    'h-11 w-full rounded-md border border-line-input bg-white px-3.5 text-sm text-ink transition-[border-color,box-shadow] placeholder:text-ink-muted/80 hover:border-ink-subtle focus:border-brand focus:shadow-[0_0_0_3px_rgb(0_43_74/0.12)] focus:outline-2 focus:-outline-offset-1 focus:outline-brand disabled:bg-surface disabled:text-ink-muted';

export function FormField({
    label,
    htmlFor,
    error,
    children,
    aside,
}: {
    label: string;
    htmlFor: string;
    error?: string;
    children: ReactNode;
    aside?: ReactNode;
}) {
    return (
        <div className="flex flex-col gap-1.5">
            <div className="flex items-center justify-between gap-2">
                <label
                    htmlFor={htmlFor}
                    className="text-[13px] font-medium text-ink"
                >
                    {label}
                </label>
                {aside}
            </div>
            {children}
            {error && (
                <p className="text-xs font-medium text-danger" role="alert">
                    {error}
                </p>
            )}
        </div>
    );
}

export function TextInput({
    className,
    ...props
}: InputHTMLAttributes<HTMLInputElement>) {
    return <input className={cn(fieldClasses, className)} {...props} />;
}

/** Senha com botão de mostrar/ocultar (.password-wrap). */
export function PasswordField(props: InputHTMLAttributes<HTMLInputElement>) {
    const [visible, setVisible] = useState(false);

    return (
        <div className="relative">
            <input
                {...props}
                type={visible ? 'text' : 'password'}
                className={cn(fieldClasses, 'pr-11', props.className)}
            />
            <button
                type="button"
                onClick={() => setVisible((value) => !value)}
                className="absolute top-1/2 right-1 inline-flex size-9 -translate-y-1/2 cursor-pointer items-center justify-center rounded-sm text-ink-muted hover:text-ink"
                aria-label="Mostrar ou ocultar senha"
                aria-pressed={visible}
            >
                {visible ? (
                    <EyeOff className="size-4" />
                ) : (
                    <Eye className="size-4" />
                )}
            </button>
        </div>
    );
}
