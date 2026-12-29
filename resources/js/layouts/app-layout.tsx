import type { ReactNode } from 'react';
import { Topbar } from '@/components/layout/topbar';
import { useIdleLogout } from '@/hooks/use-idle-logout';

/** Casca das telas logadas: topbar + conteúdo centralizado (padrão Reserva). */
export default function AppLayout({ children }: { children: ReactNode }) {
    useIdleLogout();

    return (
        <div className="flex min-h-dvh flex-col">
            <a
                href="#main-content"
                className="sr-only rounded-md bg-brand px-4 py-2 text-white focus:not-sr-only focus:fixed focus:top-2 focus:left-2 focus:z-50"
            >
                Ir para o conteúdo principal
            </a>
            <Topbar />
            <main
                id="main-content"
                tabIndex={-1}
                className="mx-auto w-full max-w-(--content-max) flex-1 px-4 pt-6 pb-11 nav:px-8 nav:pt-8 nav:pb-14"
            >
                {children}
            </main>
        </div>
    );
}
