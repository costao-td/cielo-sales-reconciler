import { router } from '@inertiajs/react';
import { FileSpreadsheet, Upload } from 'lucide-react';
import { useCallback, useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import { Button } from '@/components/costao/button';
import { Spinner } from '@/components/ui/spinner';
import { store } from '@/routes/imports';

const ACCEPTED = '.xlsx,.xls';
/** Mesmo limite do servidor. Acima dele o PHP descarta o arquivo antes de o Laravel ler. */
const MAX_BYTES = 10 * 1024 * 1024;

function hasFiles(event: DragEvent): boolean {
    return Array.from(event.dataTransfer?.types ?? []).includes('Files');
}

/**
 * Botão de importar + soltar a planilha em qualquer lugar da janela (R-53).
 * O arquivo vai inteiro para o servidor, que faz a leitura (R-09).
 */
export function ImportButton({ hasSales }: { hasSales: boolean }) {
    const input = useRef<HTMLInputElement>(null);
    const [uploading, setUploading] = useState(false);
    const [dragging, setDragging] = useState(false);

    const upload = useCallback((file: File) => {
        // Avisa na hora, sem enviar um arquivo que o servidor vai recusar.
        if (file.size > MAX_BYTES) {
            toast.error('A planilha passa de 10 MB.');

            return;
        }

        router.post(
            store.url(),
            { file },
            {
                forceFormData: true,
                preserveScroll: true,
                onStart: () => setUploading(true),
                onFinish: () => setUploading(false),
                onError: (errors) =>
                    toast.error(
                        errors.file ?? 'Não foi possível importar a planilha.',
                    ),
            },
        );
    }, []);

    useEffect(() => {
        // Conta entradas e saídas: o evento dispara de novo a cada elemento filho.
        let depth = 0;

        const onDragEnter = (event: DragEvent) => {
            if (!hasFiles(event)) {
                return;
            }

            event.preventDefault();
            depth++;
            setDragging(true);
        };
        const onDragOver = (event: DragEvent) => {
            if (hasFiles(event)) {
                event.preventDefault();
            }
        };
        const onDragLeave = () => {
            depth = Math.max(0, depth - 1);

            if (depth === 0) {
                setDragging(false);
            }
        };
        const onDrop = (event: DragEvent) => {
            if (!hasFiles(event)) {
                return;
            }

            event.preventDefault();
            depth = 0;
            setDragging(false);
            const file = event.dataTransfer?.files[0];

            if (file) {
                upload(file);
            }
        };

        window.addEventListener('dragenter', onDragEnter);
        window.addEventListener('dragover', onDragOver);
        window.addEventListener('dragleave', onDragLeave);
        window.addEventListener('drop', onDrop);

        return () => {
            window.removeEventListener('dragenter', onDragEnter);
            window.removeEventListener('dragover', onDragOver);
            window.removeEventListener('dragleave', onDragLeave);
            window.removeEventListener('drop', onDrop);
        };
    }, [upload]);

    return (
        <>
            <input
                ref={input}
                type="file"
                accept={ACCEPTED}
                className="hidden"
                onChange={(event) => {
                    const file = event.target.files?.[0];

                    if (file) {
                        upload(file);
                    }

                    event.target.value = ''; // permite escolher o mesmo arquivo de novo
                }}
            />
            <Button onClick={() => input.current?.click()} disabled={uploading}>
                {uploading ? <Spinner /> : <Upload />}
                {hasSales ? 'Atualizar planilha' : 'Importar planilha'}
            </Button>

            {dragging && (
                <div className="pointer-events-none fixed inset-0 z-50 flex items-center justify-center bg-ink/45 backdrop-blur-[3px]">
                    <div className="flex flex-col items-center gap-3 rounded-xl border-2 border-dashed border-brand bg-white p-12 shadow-modal">
                        <FileSpreadsheet className="size-12 text-brand" />
                        <p className="text-lg font-semibold text-ink">
                            Solte a planilha da Cielo aqui
                        </p>
                        <p className="text-sm text-ink-muted">.xlsx ou .xls</p>
                    </div>
                </div>
            )}
        </>
    );
}
