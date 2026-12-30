import { Head, Link, usePage, usePoll } from '@inertiajs/react';
import { ChevronRight, FileSpreadsheet } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Panel, SectionBar } from '@/components/costao/panel';
import { DayActions } from '@/components/sales/day-actions';
import { ImportButton } from '@/components/sales/import-button';
import { ImportSummary } from '@/components/sales/import-summary';
import { KpiCards } from '@/components/sales/kpi-cards';
import { PrintSheet } from '@/components/sales/print-sheet';
import { SalesTable } from '@/components/sales/sales-table';
import {
    formatBRL,
    formatDateBR,
    formatDateHeader,
    formatDateTimeShort,
} from '@/lib/format';
import { show } from '@/routes/history';
import type {
    ImportResult,
    LatestImport,
    PendingBefore,
    Sale,
    Totals,
} from '@/types/sales';

type Props = {
    activeDate: string | null;
    sales: Sale[];
    totals: Totals;
    pendingBefore: PendingBefore;
    latestImport: LatestImport | null;
    importsToday: number;
    can: { import: boolean };
};

/** Atualização automática entre estações (R-54), parada enquanto a aba está escondida. */
const POLL_MS = 4000;

export default function Today({
    activeDate,
    sales,
    totals,
    pendingBefore,
    latestImport,
    importsToday,
    can,
}: Props) {
    const importResult = usePage().flash.importResult;
    const [summary, setSummary] = useState<ImportResult | null>(null);

    usePoll(
        POLL_MS,
        {
            only: [
                'activeDate',
                'sales',
                'totals',
                'pendingBefore',
                'latestImport',
                'importsToday',
            ],
        },
        { background: 'pause' },
    );

    // O flash só vem na resposta da importação; guardamos no estado para o resumo não
    // sumir na próxima atualização automática.
    useEffect(() => {
        if (importResult) {
            setSummary(importResult);
        }
    }, [importResult]);

    // "Pendente · Novo" só faz sentido depois da segunda importação do dia (R-26).
    const newImportId =
        importsToday > 1 && latestImport ? latestImport.id : null;

    return (
        <>
            <Head title="Última data" />

            <div className="print:hidden">
                {/* Cabeçalho da página (.page-header do Reserva). */}
                <div className="mb-7 flex flex-wrap items-center justify-between gap-4">
                    <div className="flex flex-col gap-1">
                        <div className="flex flex-wrap items-baseline gap-3">
                            <h1>Última data</h1>
                            <span className="text-sm text-ink-muted">
                                {activeDate
                                    ? `Vendas Cielo de ${formatDateHeader(activeDate)}`
                                    : 'Nenhuma venda importada'}
                            </span>
                        </div>
                        {latestImport && (
                            <p className="text-[13px] text-ink-muted">
                                Última importação: {latestImport.filename} ·{' '}
                                {latestImport.user_name} ·{' '}
                                {formatDateTimeShort(latestImport.created_at)} ·{' '}
                                {importsToday} hoje
                            </p>
                        )}
                    </div>
                    <div className="flex flex-wrap items-center gap-2.5">
                        {activeDate && sales.length > 0 && (
                            <DayActions
                                date={activeDate}
                                doneCount={totals.done_count}
                            />
                        )}
                        {can.import && (
                            <ImportButton hasSales={sales.length > 0} />
                        )}
                    </div>
                </div>

                <div className="flex flex-col gap-7">
                    {summary && (
                        <ImportSummary
                            result={summary}
                            onClose={() => setSummary(null)}
                        />
                    )}

                    {sales.length === 0 ? (
                        <Panel className="flex flex-col items-center gap-3 px-6 py-14 text-center">
                            <FileSpreadsheet className="size-10 text-ink-subtle" />
                            <p className="text-base font-semibold">
                                Nenhuma venda para conferir
                            </p>
                            <p className="max-w-md text-sm text-ink-muted">
                                {can.import
                                    ? 'Importe a planilha "Detalhado de vendas" da Cielo pelo botão acima ou arraste o arquivo para esta janela.'
                                    : 'Assim que alguém importar a planilha da Cielo, as vendas aparecem aqui.'}
                            </p>
                        </Panel>
                    ) : (
                        <>
                            <KpiCards
                                totals={totals}
                                ignoredCount={latestImport?.ignored_count ?? 0}
                            />

                            <section>
                                <SectionBar title="Vendas">
                                    {/* O link abre a data pendente mais antiga (R-15a). */}
                                    {pendingBefore.count > 0 &&
                                        pendingBefore.oldest_date && (
                                            <Link
                                                href={show(
                                                    pendingBefore.oldest_date,
                                                )}
                                                className="inline-flex items-center gap-1 text-[13px] font-semibold text-warn-ink hover:underline"
                                            >
                                                {pendingBefore.count}{' '}
                                                pendente(s) em datas anteriores
                                                ·{' '}
                                                {formatBRL(
                                                    pendingBefore.amount,
                                                )}{' '}
                                                · desde{' '}
                                                {formatDateBR(
                                                    pendingBefore.oldest_date,
                                                )}
                                                <ChevronRight className="size-4" />
                                            </Link>
                                        )}
                                </SectionBar>
                                <SalesTable
                                    sales={sales}
                                    newImportId={newImportId}
                                />
                            </section>
                        </>
                    )}
                </div>
            </div>

            {activeDate && (
                <PrintSheet
                    date={activeDate}
                    sales={sales}
                    doneAmount={totals.done_amount}
                />
            )}
        </>
    );
}
