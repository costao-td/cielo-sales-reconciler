import type { ReactNode } from 'react';
import { Panel } from '@/components/costao/panel';
import { formatBRL } from '@/lib/format';
import type { Totals } from '@/types/sales';

type Props = {
    totals: Totals;
    ignoredCount: number;
};

function plural(count: number, singular: string, pluralForm: string): string {
    return `${count} ${count === 1 ? singular : pluralForm}`;
}

function Metric({
    label,
    value,
    valueClass,
    children,
}: {
    label: string;
    value: string;
    valueClass?: string;
    children?: ReactNode;
}) {
    return (
        <div className="flex flex-col gap-1 px-6 py-5 not-first:border-t not-first:border-line sm:not-first:border-t-0 sm:not-first:border-l">
            <span className="text-[13px] text-ink-muted">{label}</span>
            <span
                className={`text-[28px] leading-[1.15] font-semibold tracking-[-0.02em] tabular-nums ${valueClass ?? 'text-ink'}`}
            >
                {value}
            </span>
            {children}
        </div>
    );
}

/** Faixa de métricas (R-50), no formato da home do Reserva. Totais já somados no banco. */
export function KpiCards({ totals, ignoredCount }: Props) {
    const percent =
        totals.total_count === 0
            ? 0
            : Math.round((totals.done_count / totals.total_count) * 100);

    return (
        <Panel className="grid grid-cols-1 sm:grid-cols-3">
            <Metric label="Total bruto" value={formatBRL(totals.total_amount)}>
                <span className="text-[13px] text-ink-muted tabular-nums">
                    {plural(totals.total_count, 'venda', 'vendas')}
                    {ignoredCount > 0 &&
                        ` · ${plural(ignoredCount, 'res/PAY filtrada', 'res/PAY filtradas')}`}
                </span>
            </Metric>

            <Metric label="Lançado" value={formatBRL(totals.done_amount)}>
                <div className="mt-1 flex justify-between text-xs text-ink-muted tabular-nums">
                    <span>
                        {totals.done_count}/{totals.total_count} vendas
                    </span>
                    <strong className="font-semibold text-ink">
                        {percent}%
                    </strong>
                </div>
                <div
                    className="h-1.5 overflow-hidden rounded-full bg-line"
                    role="progressbar"
                    aria-valuenow={percent}
                    aria-valuemin={0}
                    aria-valuemax={100}
                    aria-label="Progresso da conferência"
                >
                    <div
                        className="h-full rounded-full bg-ok transition-all"
                        style={{ width: `${percent}%` }}
                    />
                </div>
                <span className="mt-1 text-xs text-ink-muted">
                    {Object.entries(totals.by_shift)
                        .map(([shift, count]) => `${shift}: ${count}`)
                        .join(' · ')}
                </span>
            </Metric>

            <Metric
                label="Pendente"
                value={formatBRL(totals.pending_amount)}
                valueClass={
                    totals.pending_count > 0 ? 'text-warn-ink' : 'text-ink'
                }
            >
                <span className="text-[13px] text-ink-muted tabular-nums">
                    {plural(
                        totals.pending_count,
                        'venda pendente',
                        'vendas pendentes',
                    )}
                </span>
            </Metric>
        </Panel>
    );
}
