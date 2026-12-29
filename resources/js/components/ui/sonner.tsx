import { Toaster as Sonner, type ToasterProps } from 'sonner';
import { useFlashToast } from '@/hooks/use-flash-toast';

/** Avisos no padrão Reserva: canto superior direito, fundo escuro e texto branco. */
function Toaster({ ...props }: ToasterProps) {
    useFlashToast();

    return (
        <Sonner
            theme="light"
            position="top-right"
            toastOptions={{
                classNames: {
                    toast: '!rounded-[10px] !border-0 !bg-ink !text-white !shadow-md !text-[13.5px] !font-medium',
                    description: '!text-ink-subtle',
                },
            }}
            {...props}
        />
    );
}

export { Toaster };
