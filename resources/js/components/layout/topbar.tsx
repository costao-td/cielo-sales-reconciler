import { Link, router, usePage } from '@inertiajs/react';
import type { LucideIcon } from 'lucide-react';
import {
    CalendarCheck,
    History,
    LogOut,
    Menu,
    Settings,
    X,
} from 'lucide-react';
import { useEffect, useState } from 'react';
import { useCurrentUrl } from '@/hooks/use-current-url';
import { cn } from '@/lib/utils';
import { logout, today } from '@/routes';
import { index as historyIndex } from '@/routes/history';
import { edit as editProfile } from '@/routes/profile';

type NavItem = {
    title: string;
    href: ReturnType<typeof today>;
    icon: LucideIcon;
};

const navItems: NavItem[] = [
    { title: 'Última data', href: today(), icon: CalendarCheck },
    { title: 'Todas as datas', href: historyIndex(), icon: History },
];

/**
 * Barra superior navy do padrão Costão (igual ao Reserva de Restaurantes):
 * logo compacto, links com ícone e, à direita, usuário + ações.
 * Abaixo de 900 px os links viram um menu que abre por baixo da barra.
 */
export function Topbar() {
    const { auth } = usePage().props;
    const { isCurrentOrParentUrl } = useCurrentUrl();
    const [open, setOpen] = useState(false);

    // Fecha o menu do celular a cada navegação.
    useEffect(() => router.on('navigate', () => setOpen(false)), []);

    return (
        <>
            <header className="sticky top-0 z-40 h-(--topbar-height) bg-brand text-white shadow-[0_1px_0_rgb(255_255_255/0.08)] print:hidden">
                <div className="mx-auto flex h-full w-full max-w-(--content-max) items-center justify-between gap-6 px-4 nav:px-8">
                    <Link
                        href={today()}
                        className="inline-flex shrink-0 items-center rounded-sm p-1 focus-visible:outline-gold"
                        aria-label="Costão do Santinho — Início"
                    >
                        <img
                            src="/images/logo-costao-compact-light.svg"
                            alt="Costão do Santinho"
                            className="h-8 w-auto"
                        />
                    </Link>

                    <div
                        id="topbar-menu"
                        className={cn(
                            'min-w-0 flex-1 items-center justify-between gap-4',
                            'hidden nav:flex',
                            open &&
                                'fixed inset-x-0 top-(--topbar-height) flex max-h-[calc(100dvh-var(--topbar-height))] flex-col items-stretch gap-3 overflow-y-auto border-t border-white/10 bg-brand px-4 pt-3 pb-5 shadow-md nav:static nav:flex-row nav:items-center nav:border-0 nav:p-0 nav:shadow-none',
                        )}
                    >
                        <nav
                            className="flex flex-col items-stretch gap-1 nav:flex-row nav:items-center"
                            aria-label="Navegação principal"
                        >
                            {navItems.map((item) => {
                                const active = isCurrentOrParentUrl(item.href);

                                return (
                                    <Link
                                        key={item.title}
                                        href={item.href}
                                        aria-current={
                                            active ? 'page' : undefined
                                        }
                                        className={cn(
                                            'inline-flex min-h-11 items-center gap-2 rounded-md px-3 text-[13.5px] font-medium whitespace-nowrap text-brand-soft/90 transition-colors hover:bg-white/8 hover:text-white focus-visible:outline-gold',
                                            active &&
                                                'bg-white/13 font-semibold text-white',
                                        )}
                                    >
                                        <item.icon
                                            className={cn(
                                                'size-4',
                                                active
                                                    ? 'text-gold'
                                                    : 'text-ink-subtle/85',
                                            )}
                                        />
                                        <span>{item.title}</span>
                                    </Link>
                                );
                            })}
                        </nav>

                        <div className="flex shrink-0 items-center justify-between gap-2.5 border-t border-white/10 pt-3 nav:justify-start nav:border-0 nav:pt-0">
                            <span
                                className="max-w-40 truncate text-[12.5px] font-medium text-brand-soft"
                                title={auth.user.email}
                            >
                                {auth.user.name}
                            </span>
                            <div className="flex items-center gap-0.5">
                                <TopbarIconLink
                                    href={editProfile()}
                                    label="Configurações"
                                    icon={Settings}
                                />
                                <Link
                                    href={logout()}
                                    as="button"
                                    onClick={() => router.flushAll()}
                                    className="inline-flex size-11 cursor-pointer items-center justify-center rounded-sm text-ink-subtle transition-colors hover:bg-white/10 hover:text-gold focus-visible:outline-gold"
                                    title="Sair"
                                    aria-label="Sair"
                                    data-test="logout-button"
                                >
                                    <LogOut className="size-4" />
                                </Link>
                            </div>
                        </div>
                    </div>

                    <button
                        type="button"
                        className="inline-flex size-10.5 items-center justify-center rounded-sm bg-white/10 text-white nav:hidden"
                        aria-label={open ? 'Fechar menu' : 'Abrir menu'}
                        aria-expanded={open}
                        aria-controls="topbar-menu"
                        onClick={() => setOpen((value) => !value)}
                    >
                        {open ? (
                            <X className="size-5" />
                        ) : (
                            <Menu className="size-5" />
                        )}
                    </button>
                </div>
            </header>

            {open && (
                <div
                    className="fixed inset-0 top-(--topbar-height) z-39 bg-ink/45 nav:hidden"
                    onClick={() => setOpen(false)}
                    aria-hidden="true"
                />
            )}
        </>
    );
}

function TopbarIconLink({
    href,
    label,
    icon: Icon,
}: {
    href: ReturnType<typeof editProfile>;
    label: string;
    icon: LucideIcon;
}) {
    return (
        <Link
            href={href}
            className="inline-flex size-11 items-center justify-center rounded-sm text-ink-subtle transition-colors hover:bg-white/10 hover:text-white focus-visible:outline-gold"
            title={label}
            aria-label={label}
        >
            <Icon className="size-4" />
        </Link>
    );
}
