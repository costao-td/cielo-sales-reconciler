import { router } from '@inertiajs/react';
import { useEffect } from 'react';
import { logout } from '@/routes';

/** 30 minutos sem mouse nem teclado em qualquer aba do app (R-68). */
const IDLE_MS = 30 * 60 * 1000;

/** Intervalo da conferência. Com a aba escondida, o navegador pode atrasá-la até cerca de 1 minuto. */
const CHECK_MS = 30 * 1000;

/** O mouse dispara dezenas de eventos por segundo; gravar a cada 5 s basta. */
const SAVE_EVERY_MS = 5 * 1000;

/** No localStorage, todas as abas do app enxergam o mesmo último uso. */
const STORAGE_KEY = 'cielo:last-activity';

const ACTIVITY_EVENTS = [
    'pointerdown',
    'pointermove',
    'keydown',
    'wheel',
    'touchstart',
] as const;

/**
 * Encerra a sessão depois de 30 minutos sem uso (R-68). As estações da Recepção e do
 * Faturamento são compartilhadas: sem isso, quem senta depois marca vendas no nome de
 * quem fez login. A atualização automática da tela não conta como uso.
 */
export function useIdleLogout(): void {
    useEffect(() => {
        let savedAt = 0;
        let loggingOut = false;

        const saveActivity = () => {
            const now = Date.now();

            if (now - savedAt >= SAVE_EVERY_MS) {
                savedAt = now;
                localStorage.setItem(STORAGE_KEY, String(now));
            }
        };

        const logoutIfIdle = () => {
            const lastActivity = Number(localStorage.getItem(STORAGE_KEY));

            if (!loggingOut && Date.now() - lastActivity >= IDLE_MS) {
                loggingOut = true;
                router.flushAll();
                router.post(logout.url());
            }
        };

        saveActivity(); // abrir ou recarregar a tela também é uso

        for (const name of ACTIVITY_EVENTS) {
            window.addEventListener(name, saveActivity, { passive: true });
        }

        const timer = window.setInterval(logoutIfIdle, CHECK_MS);

        return () => {
            for (const name of ACTIVITY_EVENTS) {
                window.removeEventListener(name, saveActivity);
            }

            window.clearInterval(timer);
        };
    }, []);
}
