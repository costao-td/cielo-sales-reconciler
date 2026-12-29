import { FileDown, Printer } from 'lucide-react';
import { Button, buttonClasses } from '@/components/costao/button';
import { exportMethod } from '@/routes/sales';

type Props = {
    date: string;
    doneCount: number;
};

/** Imprimir só as lançadas (R-56) e baixar a planilha da data (R-57). */
export function DayActions({ date, doneCount }: Props) {
    return (
        <>
            <Button
                variant="ghost"
                onClick={() => window.print()}
                disabled={doneCount === 0}
                title={
                    doneCount === 0
                        ? 'Marque ao menos uma venda como lançada para imprimir.'
                        : undefined
                }
            >
                <Printer />
                Imprimir lançadas
            </Button>
            {/* Link comum (não Inertia): o navegador precisa tratar a resposta como download. */}
            <a href={exportMethod.url(date)} className={buttonClasses('ghost')}>
                <FileDown />
                Exportar Excel
            </a>
        </>
    );
}
