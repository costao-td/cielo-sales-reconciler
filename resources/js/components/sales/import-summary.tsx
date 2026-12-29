import { AlertTriangle, CheckCircle2, X } from 'lucide-react';
import { InlineAlert } from '@/components/costao/panel';
import { fieldLabels, formatDateBR, formatFieldValue } from '@/lib/format';
import type { ImportResult } from '@/types/sales';

type Props = {
    result: ImportResult;
    onClose: () => void;
};

/** Resumo depois de importar (R-24), com aviso de divergência (R-20a). */
export function ImportSummary({ result, onClose }: Props) {
    const preserved = result.preserved_done + result.preserved_pending;
    const details = [
        `${result.added} nova(s)`,
        preserved > 0 &&
            `${preserved} já existente(s) mantida(s), ${result.preserved_done} lançada(s)`,
        result.duplicates_in_file > 0 &&
            `${result.duplicates_in_file} repetida(s) no arquivo`,
        result.ignored_count > 0 &&
            `${result.ignored_count} res/PAY filtrada(s)`,
        result.invalid_count > 0 &&
            `${result.invalid_count} linha(s) sem data válida descartada(s)`,
    ].filter(Boolean);

    return (
        <div className="flex flex-col gap-2">
            <InlineAlert tone="ok">
                <CheckCircle2 />
                <div className="flex-1 space-y-0.5">
                    <p>
                        {result.filename} importada: {details.join(' · ')}
                    </p>
                    {result.archived_previous_date && result.active_date && (
                        <p className="font-normal">
                            A tela passou para{' '}
                            {formatDateBR(result.active_date)}. As vendas de{' '}
                            {formatDateBR(result.archived_previous_date)} seguem
                            em Todas as datas.
                        </p>
                    )}
                    {result.routed_to_history.map((day) => (
                        <p key={day.date} className="font-normal">
                            {formatDateBR(day.date)} (Todas as datas):{' '}
                            {day.added} nova(s),{' '}
                            {day.preserved_done + day.preserved_pending} já
                            existente(s)
                        </p>
                    ))}
                </div>
                <button
                    type="button"
                    onClick={onClose}
                    className="-m-1 cursor-pointer self-start rounded-sm p-1 hover:bg-ok/15"
                    aria-label="Fechar resumo"
                >
                    <X className="size-4" />
                </button>
            </InlineAlert>

            {result.divergences.length > 0 && (
                <InlineAlert tone="warn">
                    <AlertTriangle />
                    <div className="space-y-1">
                        <p>
                            A planilha trouxe valores diferentes para vendas já
                            importadas. O valor gravado foi mantido:
                        </p>
                        <ul className="list-disc pl-5 font-normal">
                            {result.divergences.map((d) => (
                                <li key={`${d.tid}-${d.field}`}>
                                    <span className="font-semibold tabular-nums">
                                        {d.tid}
                                    </span>{' '}
                                    · {fieldLabels[d.field] ?? d.field}: gravado{' '}
                                    {formatFieldValue(d.field, d.stored)},
                                    planilha{' '}
                                    {formatFieldValue(d.field, d.incoming)}
                                </li>
                            ))}
                        </ul>
                    </div>
                </InlineAlert>
            )}
        </div>
    );
}
