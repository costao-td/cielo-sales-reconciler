import { Head, Link, usePage, usePoll } from '@inertiajs/react';
import { ChevronLeft } from 'lucide-react';
import { useEffect, useState } from 'react';
import { DayActions } from '@/components/sales/day-actions';
import { ImportButton } from '@/components/sales/import-button';
import { ImportSummary } from '@/components/sales/import-summary';
import { KpiCards } from '@/components/sales/kpi-cards';
import { PrintSheet } from '@/components/sales/print-sheet';
import { SalesTable } from '@/components/sales/sales-table';
import { formatDateHeader } from '@/lib/format';
import { today } from '@/routes';
import { index as historyIndex } from '@/routes/history';
import type { ImportResult, Sale, Totals } from '@/types/sales';

type Props = {
    date: string;
    activeDate: string | null;
    sales: Sale[];
    totals: Totals;
    can: { import: boolean };
};

/** Uma data do Histórico: conferência tardia e mesclagem de planilha revisada (R-42). */
export default function HistoryShow({
    date,
    activeDate,
    sales,
    totals,
    can,
}: Props) {
    const importResult = usePage().flash.importResult;
    const [summary, setSummary] = useState<ImportResult | null>(null);

    // R-54: parada enquanto a aba está escondida.
    usePoll(
        4000,
        { only: ['sales', 'totals', 'activeDate'] },
        { background: 'pause' },
    );

    useEffect(() => {
        if (importResult) {
            setSummary(importResult);
        }
    }, [importResult]);

    return (
        <>
            <Head title={`Todas as datas · ${date}`} />

            <div className="print:hidden">
                <div className="mb-7 flex flex-wrap items-center justify-between gap-4">
                    <div className="flex flex-col gap-1">
                        <Link
                            href={historyIndex()}
                            className="inline-flex items-center gap-1 text-[13px] text-ink-muted hover:text-brand"
                        >
                            <ChevronLeft className="size-4" />
                            Todas as datas
                        </Link>
                        <div className="flex flex-wrap items-baseline gap-3">
                            <h1>Vendas Cielo de {formatDateHeader(date)}</h1>
                            {date === activeDate && (
                                <Link
                                    href={today()}
                                    className="text-[13px] font-semibold text-brand hover:underline"
                                >
                                    Esta é a última data
                                </Link>
                            )}
                        </div>
                    </div>
                    <div className="flex flex-wrap items-center gap-2.5">
                        <DayActions date={date} doneCount={totals.done_count} />
                        {can.import && <ImportButton hasSales />}
                    </div>
                </div>

                <div className="flex flex-col gap-7">
                    {summary && (
                        <ImportSummary
                            result={summary}
                            onClose={() => setSummary(null)}
                        />
                    )}
                    <KpiCards totals={totals} ignoredCount={0} />
                    <SalesTable sales={sales} newImportId={null} />
                </div>
            </div>

            <PrintSheet
                date={date}
                sales={sales}
                doneAmount={totals.done_amount}
            />
        </>
    );
}
