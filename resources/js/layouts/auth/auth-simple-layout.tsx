import type { AuthLayoutProps } from '@/types';

/**
 * Login em tela dividida, igual ao Reserva de Restaurantes:
 * à esquerda o painel navy com o logo e o nome do sistema; à direita o formulário.
 */
export default function AuthSimpleLayout({
    children,
    title,
    description,
}: AuthLayoutProps) {
    return (
        <main
            className="grid min-h-dvh grid-cols-1 lg:grid-cols-[5fr_7fr]"
            id="main-content"
        >
            <section
                className="flex flex-col justify-between gap-5 bg-brand px-6 py-7 text-white lg:px-14 lg:py-12"
                aria-label="Costão do Santinho"
            >
                <img
                    src="/images/logo-costao-light.svg"
                    alt="Costão do Santinho"
                    className="h-14 w-auto max-w-full self-start lg:h-22"
                />
                <h1 className="text-[30px] leading-tight font-semibold tracking-[-0.02em] text-white">
                    Conferência de Vendas Cielo
                </h1>
                <p className="hidden text-xs text-ink-subtle lg:block">
                    © {new Date().getFullYear()} Costão do Santinho Resort
                </p>
            </section>

            <section className="flex items-center justify-center bg-white px-6 py-10">
                <div className="flex w-full max-w-90 flex-col gap-5">
                    <div className="space-y-1">
                        <h2 className="text-base">{title}</h2>
                        {description && (
                            <p className="text-[13px] text-ink-muted">
                                {description}
                            </p>
                        )}
                    </div>
                    {children}
                </div>
            </section>
        </main>
    );
}
