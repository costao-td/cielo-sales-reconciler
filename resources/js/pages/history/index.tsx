import { Head, Link, router } from '@inertiajs/react';
import { ChevronRight, Search, X } from 'lucide-react';
import type { FormEvent } from 'react';
import { useMemo, useState } from 'react';
import { Panel, SectionBar, StatusInline } from '@/components/costao/panel';
import { SalesTable } from '@/components/sales/sales-table';
import { formatBRL, formatDateHeader, formatDateTimeShort } from '@/lib/format';
import { index as historyIndex, show } from '@/routes/history';
import type {
    HistoryDay,
    HistoryFilters,
    HistorySearch,
    Shift,
} from '@/types/sales';

type Props = {
    days: HistoryDay[];
    activeDate: string | null;
    filters: HistoryFilters;
    search: HistorySearch | null;
    searchLimit: number;
};

const MONTHS = [
    'Janeiro',
    'Fevereiro',
    'Março',
    'Abril',
    'Maio',
    'Junho',
    'Julho',
    'Agosto',
    'Setembro',
    'Outubro',
    'Novembro',
    'Dezembro',
];

/** "2026-12" → "Dezembro/2026" */
function monthLabel(yearMonth: string): string {
    const [year, month] = yearMonth.split('-');

    return `${MONTHS[Number(month) - 1]}/${year}`;
}

const selectClasses =
    'border-0 border-r border-line bg-surface px-3 text-[13px] font-medium text-ink focus:outline-none';

/** Histórico permanente por data de venda (R-40, R-41) e busca em todas as datas (R-43). */
export default function HistoryIndex({
    days,
    activeDate,
    filters,
    search,
    searchLimit,
}: Props) {
    const [q, setQ] = useState(filters.q);
    const [status, setStatus] = useState(filters.status ?? '');
    const [shift, setShift] = useState<Shift | ''>(filters.shift ?? '');
    const [month, setMonth] = useState('all');

    const months = useMemo(
        () => [...new Set(days.map((day) => day.date.slice(0, 7)))],
        [days],
    );
    const visibleDays =
        month === 'all'
            ? days
            : days.filter((day) => day.date.startsWith(month));

    function runSearch(event?: FormEvent) {
        event?.preventDefault();
        const query = {
            q: q.trim() || undefined,
            status: status || undefined,
            shift: shift || undefined,
        };
        router.get(
            historyIndex.url({ query }),
            {},
            { preserveState: true, preserveScroll: true },
        );
    }

    function clearSearch() {
        setQ('');
        setStatus('');
        setShift('');
        router.get(historyIndex.url(), {}, { preserveState: true });
    }

    return (
        <>
            <Head title="Todas as datas" />

            <div className="mb-7 flex flex-col gap-1">
                <h1>Todas as datas</h1>
                <p className="text-sm text-ink-muted">
                    Vendas por data de venda Cielo. Abra uma data para conferir
                    pendências ou mesclar uma planilha revisada.
                </p>
            </div>

            <div className="flex flex-col gap-7">
                {/* Busca em todas as datas (.search-bar do Reserva, com seletores à esquerda). */}
                <form
                    onSubmit={runSearch}
                    className="flex min-h-11 flex-wrap items-stretch overflow-hidden rounded-md border border-line bg-white transition-[border-color,box-shadow] focus-within:border-brand focus-within:shadow-[0_0_0_3px_rgb(0_43_74/0.10)]"
                    role="search"
                >
                    <select
                        value={status}
                        onChange={(e) => setStatus(e.target.value)}
                        className={selectClasses}
                        aria-label="Status"
                    >
                        <option value="">Todos os status</option>
                        <option value="pendente">Pendentes</option>
                        <option value="lancado">Lançadas</option>
                    </select>
                    <select
                        value={shift}
                        onChange={(e) => setShift(e.target.value as Shift | '')}
                        className={selectClasses}
                        aria-label="Turno"
                    >
                        <option value="">Todos os turnos</option>
                        <option value="Faturamento">Faturamento</option>
                        <option value="Recepção">Recepção</option>
                        <option value="Admin">Admin</option>
                    </select>
                    <div className="relative flex min-w-60 flex-1 items-center">
                        <Search className="pointer-events-none absolute left-3.5 size-4 text-ink-muted" />
                        <input
                            value={q}
                            onChange={(e) => setQ(e.target.value)}
                            maxLength={100}
                            placeholder="TID, bandeira, valor (1.850,00), data ou quem lançou…"
                            className="h-11 w-full bg-transparent pr-3.5 pl-10 text-sm text-ink placeholder:text-ink-muted focus:outline-none"
                            aria-label="Buscar em todas as datas"
                        />
                    </div>
                    <button
                        type="submit"
                        className="cursor-pointer bg-brand px-5 text-[13.5px] font-semibold text-white transition-colors hover:bg-brand-hover"
                    >
                        Buscar
                    </button>
                </form>

                {search && (
                    <section>
                        <SectionBar title="Resultado da busca">
                            <button
                                type="button"
                                onClick={clearSearch}
                                className="inline-flex cursor-pointer items-center gap-1 text-[13px] font-semibold text-brand hover:underline"
                            >
                                <X className="size-4" />
                                Limpar busca
                            </button>
                        </SectionBar>
                        <p className="mb-3 text-[13px] text-ink-muted tabular-nums">
                            {search.total_matched} venda(s) ·{' '}
                            {formatBRL(search.total_amount)} ·{' '}
                            {search.done_count} lançada(s) ·{' '}
                            {search.pending_count} pendente(s)
                            {search.truncated &&
                                ` · mostrando as ${searchLimit} mais recentes, refine a busca para ver as demais`}
                        </p>
                        {search.sales.length > 0 ? (
                            <SalesTable
                                sales={search.sales}
                                newImportId={null}
                                controls={false}
                            />
                        ) : (
                            <Panel className="px-6 py-10 text-center text-sm text-ink-muted">
                                Nenhuma venda encontrada.
                            </Panel>
                        )}
                    </section>
                )}

                <section>
                    <SectionBar title="Datas">
                        {months.length > 1 && (
                            <select
                                value={month}
                                onChange={(e) => setMonth(e.target.value)}
                                className="h-9 rounded-sm border border-line-input bg-white px-2.5 text-[13px] font-medium"
                                aria-label="Filtrar por mês"
                            >
                                <option value="all">Todos os meses</option>
                                {months.map((m) => (
                                    <option key={m} value={m}>
                                        {monthLabel(m)}
                                    </option>
                                ))}
                            </select>
                        )}
                    </SectionBar>

                    {visibleDays.length === 0 ? (
                        <Panel className="px-6 py-10 text-center text-sm text-ink-muted">
                            Nenhuma venda importada ainda.
                        </Panel>
                    ) : (
                        <Panel className="flex flex-col">
                            {visibleDays.map((day) => {
                                const percent = Math.round(
                                    (day.done_count / day.total_count) * 100,
                                );

                                return (
                                    <Link
                                        key={day.date}
                                        href={show(day.date)}
                                        className="flex flex-wrap items-center justify-between gap-5 px-6 py-5 transition-colors not-first:border-t not-first:border-line hover:bg-canvas"
                                    >
                                        <div className="min-w-52 flex-1">
                                            <p className="text-[15px] font-semibold text-ink">
                                                {formatDateHeader(day.date)}
                                                {day.date === activeDate && (
                                                    <span className="ml-2 text-xs font-semibold text-gold">
                                                        Última data
                                                    </span>
                                                )}
                                            </p>
                                            <p className="mt-0.5 text-[13px] text-ink-muted tabular-nums">
                                                {day.total_count} venda(s) ·{' '}
                                                {formatBRL(day.total_amount)} ·
                                                Lançado{' '}
                                                {formatBRL(day.done_amount)} ·
                                                Pendente{' '}
                                                {formatBRL(day.pending_amount)}
                                            </p>
                                            <p className="mt-0.5 text-xs text-ink-muted tabular-nums">
                                                {Object.entries(day.by_shift)
                                                    .map(
                                                        ([shift, count]) =>
                                                            `${shift}: ${count}`,
                                                    )
                                                    .join(' · ')}
                                                {day.updated_at &&
                                                    ` · atualizado em ${formatDateTimeShort(day.updated_at)}`}
                                            </p>
                                        </div>

                                        <div className="w-full shrink-0 sm:w-40">
                                            <div className="mb-1.5 flex justify-between text-xs text-ink-muted tabular-nums">
                                                <span>
                                                    {day.done_count}/
                                                    {day.total_count} lançadas
                                                </span>
                                                <strong className="font-semibold text-ink">
                                                    {percent}%
                                                </strong>
                                            </div>
                                            <div className="h-1.5 overflow-hidden rounded-full bg-line">
                                                <div
                                                    className="h-full rounded-full bg-ok"
                                                    style={{
                                                        width: `${percent}%`,
                                                    }}
                                                />
                                            </div>
                                        </div>

                                        <div className="flex w-36 shrink-0 items-center justify-end gap-3">
                                            {day.pending_count > 0 ? (
                                                <StatusInline tone="warn">
                                                    {day.pending_count}{' '}
                                                    pendente(s)
                                                </StatusInline>
                                            ) : (
                                                <StatusInline tone="ok">
                                                    Tudo lançado
                                                </StatusInline>
                                            )}
                                            <ChevronRight className="size-4 text-ink-subtle" />
                                        </div>
                                    </Link>
                                );
                            })}
                        </Panel>
                    )}
                </section>
            </div>
        </>
    );
}
