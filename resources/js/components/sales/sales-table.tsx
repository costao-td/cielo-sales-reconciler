import { router } from '@inertiajs/react';
import { AlertTriangle, Lock, Search } from 'lucide-react';
import { useMemo, useState } from 'react';
import { toast } from 'sonner';
import { Panel, StatusInline } from '@/components/costao/panel';
import { copyText } from '@/lib/clipboard';
import {
    amountForCopy,
    fieldLabels,
    formatAmount,
    formatDateBR,
    formatFieldValue,
    formatTime,
} from '@/lib/format';
import { cn } from '@/lib/utils';
import { destroy, store } from '@/routes/sales/reconciliation';
import type { Sale } from '@/types/sales';

type Filter = 'all' | 'pending' | 'done';

type Props = {
    sales: Sale[];
    /** Vendas desta importação recebem o selo "Novo" (R-26). Null quando não se aplica. */
    newImportId: number | null;
    /** Filtro e busca locais. Desligado nos resultados da busca do Histórico, que já filtra no servidor. */
    controls?: boolean;
};

const filters: { value: Filter; label: string }[] = [
    { value: 'all', label: 'Todas' },
    { value: 'pending', label: 'Pendentes' },
    { value: 'done', label: 'Lançadas' },
];

/** Texto usado na busca local: todas as colunas + quem lançou (R-51). */
function searchableText(sale: Sale): string {
    return [
        sale.tid,
        formatDateBR(sale.sale_date),
        sale.sale_time,
        sale.payment_method,
        sale.installments,
        sale.card_brand,
        formatAmount(sale.gross_amount),
        sale.reconciled_by_name,
        sale.reconciled_shift,
        sale.reconciled_at ? 'lançado' : 'pendente',
    ]
        .filter((value) => value !== null && value !== undefined)
        .join(' ')
        .toLowerCase();
}

function toggle(sale: Sale) {
    const options = { preserveScroll: true, preserveState: true };

    if (sale.reconciled_at) {
        router.delete(destroy.url(sale.id), options);
    } else {
        router.post(store.url(sale.id), {}, options);
    }
}

async function copyCell(label: string, value: string) {
    if (await copyText(value)) {
        toast.success(`${label} copiado: ${value}`, { duration: 1500 });
    } else {
        toast.error('Não foi possível copiar automaticamente.');
    }
}

/** Célula que copia o valor ao clicar (R-52). */
function CopyCell({
    label,
    value,
    display,
    className,
}: {
    label: string;
    value: string;
    display?: string;
    className?: string;
}) {
    return (
        <td className={cn('px-3 py-2.5 whitespace-nowrap', className)}>
            <button
                type="button"
                className="-mx-1.5 cursor-copy rounded-sm px-1.5 py-0.5 text-inherit transition-colors hover:bg-brand-soft hover:text-brand"
                title={`Clique para copiar ${label.toLowerCase()}`}
                onClick={() => copyCell(label, value)}
            >
                {display ?? (value || '—')}
            </button>
        </td>
    );
}

function Status({ sale, isNew }: { sale: Sale; isNew: boolean }) {
    if (sale.reconciled_at) {
        return (
            <StatusInline tone="ok" title={`Turno: ${sale.reconciled_shift}`}>
                {sale.reconciled_by_name} · {formatTime(sale.reconciled_at)}
            </StatusInline>
        );
    }

    return isNew ? (
        <StatusInline tone="info" title="Pendente, chegou na última importação">
            Novo
        </StatusInline>
    ) : (
        <StatusInline tone="warn">Pendente</StatusInline>
    );
}

/** Caixa de "lançado no PMS". Quem não pode alterar vê a caixa travada e o motivo. */
function ToggleCheckbox({ sale }: { sale: Sale }) {
    const done = sale.reconciled_at !== null;
    const reason = done
        ? `Lançado por ${sale.reconciled_by_name} (${sale.reconciled_shift}). Somente ${sale.reconciled_shift} ou Admin podem desmarcar.`
        : 'Seu perfil é somente leitura.';

    return (
        <span className="inline-flex items-center gap-1.5">
            <input
                type="checkbox"
                checked={done}
                disabled={!sale.can_toggle}
                onChange={() => toggle(sale)}
                className="size-4.5 cursor-pointer accent-brand disabled:cursor-not-allowed"
                aria-label={
                    done
                        ? `Desmarcar lançamento da venda ${sale.tid}`
                        : `Marcar a venda ${sale.tid} como lançada`
                }
                title={sale.can_toggle ? undefined : reason}
            />
            {!sale.can_toggle && (
                <Lock
                    className="size-3.5 text-ink-subtle"
                    aria-label={reason}
                />
            )}
        </span>
    );
}

function DivergenceIcon({ sale }: { sale: Sale }) {
    if (sale.divergences.length === 0) {
        return null;
    }

    const text = sale.divergences
        .map(
            (d) =>
                `${fieldLabels[d.field] ?? d.field}: gravado ${formatFieldValue(d.field, d.stored)}, planilha ${formatFieldValue(d.field, d.incoming)}`,
        )
        .join('\n');

    return (
        <span
            className="ml-2 inline-flex align-text-bottom text-warn"
            title={text}
            aria-label={`Divergência na reimportação. ${text}`}
        >
            <AlertTriangle className="size-4" />
        </span>
    );
}

/** Tabela da conferência com filtros e busca (R-51), no formato .data-table do Reserva. */
export function SalesTable({ sales, newImportId, controls = true }: Props) {
    const [filter, setFilter] = useState<Filter>('all');
    const [query, setQuery] = useState('');

    const counts = useMemo(() => {
        const done = sales.filter((sale) => sale.reconciled_at !== null).length;

        return { all: sales.length, done, pending: sales.length - done };
    }, [sales]);

    const visible = useMemo(() => {
        const q = query.trim().toLowerCase();

        return sales.filter((sale) => {
            if (filter === 'pending' && sale.reconciled_at) {
                return false;
            }

            if (filter === 'done' && !sale.reconciled_at) {
                return false;
            }

            return q === '' || searchableText(sale).includes(q);
        });
    }, [sales, filter, query]);

    return (
        <div className="flex flex-col gap-5">
            <div
                className={cn(
                    'flex flex-wrap items-center gap-3',
                    !controls && 'hidden',
                )}
            >
                {/* Controle segmentado (.segmented do Reserva). */}
                <div
                    className="inline-flex gap-0.5 rounded-md border border-line bg-white p-1"
                    role="radiogroup"
                    aria-label="Filtrar vendas"
                >
                    {filters.map((item) => (
                        <button
                            key={item.value}
                            type="button"
                            role="radio"
                            aria-checked={filter === item.value}
                            onClick={() => setFilter(item.value)}
                            className={cn(
                                'inline-flex min-h-9 cursor-pointer items-center rounded-[7px] px-3.5 text-[13px] font-medium text-ink-muted transition-colors hover:text-ink',
                                filter === item.value &&
                                    'bg-brand font-semibold text-white hover:text-white',
                            )}
                        >
                            {item.label} ({counts[item.value]})
                        </button>
                    ))}
                </div>

                {/* Barra de busca (.search-bar do Reserva). */}
                <div className="flex min-h-11 min-w-60 flex-1 items-stretch overflow-hidden rounded-md border border-line bg-white transition-[border-color,box-shadow] focus-within:border-brand focus-within:shadow-[0_0_0_3px_rgb(0_43_74/0.10)]">
                    <div className="relative flex min-w-0 flex-1 items-center">
                        <Search className="pointer-events-none absolute left-3.5 size-4 text-ink-muted" />
                        <input
                            value={query}
                            onChange={(event) => setQuery(event.target.value)}
                            placeholder="Buscar por TID, bandeira, valor ou quem lançou…"
                            className="h-11 w-full bg-transparent pr-3.5 pl-10 text-sm text-ink placeholder:text-ink-muted focus:outline-none"
                            aria-label="Buscar vendas"
                        />
                    </div>
                </div>
            </div>

            <Panel className="overflow-hidden">
                <div className="w-full overflow-x-auto">
                    <table className="w-full border-collapse text-left text-sm">
                        <thead>
                            <tr className="border-b border-line text-xs font-semibold whitespace-nowrap text-ink-muted">
                                <th className="py-3.25 pr-3 pl-6 font-semibold">
                                    <span className="sr-only">Lançado</span>
                                </th>
                                <th className="px-3 py-3.25 font-semibold">
                                    Data da venda
                                </th>
                                <th className="px-3 py-3.25 font-semibold">
                                    Hora
                                </th>
                                <th className="px-3 py-3.25 font-semibold">
                                    Forma de pagamento
                                </th>
                                <th className="px-3 py-3.25 font-semibold">
                                    Parcelas
                                </th>
                                <th className="px-3 py-3.25 font-semibold">
                                    Bandeira
                                </th>
                                <th className="px-3 py-3.25 text-right font-semibold">
                                    Valor bruto
                                </th>
                                <th className="px-3 py-3.25 font-semibold">
                                    TID
                                </th>
                                <th className="py-3.25 pr-6 pl-3 font-semibold">
                                    Conferência
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {visible.length === 0 && (
                                <tr>
                                    <td
                                        colSpan={9}
                                        className="px-6 py-10 text-center text-sm text-ink-muted"
                                    >
                                        Nenhuma venda encontrada para o filtro
                                        ou a busca atual.
                                    </td>
                                </tr>
                            )}
                            {visible.map((sale) => (
                                <tr
                                    key={sale.id}
                                    className={cn(
                                        'border-b border-line last:border-b-0 hover:bg-canvas',
                                        sale.reconciled_at
                                            ? 'text-ink-muted'
                                            : 'text-ink',
                                    )}
                                >
                                    <td className="py-2.5 pr-3 pl-6">
                                        <ToggleCheckbox sale={sale} />
                                    </td>
                                    <CopyCell
                                        label="Data"
                                        value={formatDateBR(sale.sale_date)}
                                        className="tabular-nums"
                                    />
                                    <CopyCell
                                        label="Hora"
                                        value={sale.sale_time ?? ''}
                                        className="tabular-nums"
                                    />
                                    <CopyCell
                                        label="Forma de pagamento"
                                        value={sale.payment_method ?? ''}
                                    />
                                    <CopyCell
                                        label="Parcelas"
                                        value={
                                            sale.installments?.toString() ?? ''
                                        }
                                        className="tabular-nums"
                                    />
                                    <CopyCell
                                        label="Bandeira"
                                        value={sale.card_brand ?? ''}
                                    />
                                    <CopyCell
                                        label="Valor"
                                        value={amountForCopy(sale.gross_amount)}
                                        display={formatAmount(
                                            sale.gross_amount,
                                        )}
                                        className="text-right font-semibold tabular-nums"
                                    />
                                    <CopyCell
                                        label="TID"
                                        value={sale.tid}
                                        className="text-xs tabular-nums"
                                    />
                                    <td className="min-w-36 py-2.5 pr-6 pl-3">
                                        <Status
                                            sale={sale}
                                            isNew={
                                                newImportId !== null &&
                                                sale.import_id === newImportId
                                            }
                                        />
                                        <DivergenceIcon sale={sale} />
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
                <div className="flex flex-wrap items-center justify-between gap-3 border-t border-line px-6 py-3 text-[12.5px] text-ink-muted">
                    <span>
                        Exibindo{' '}
                        <strong className="font-semibold text-ink">
                            {visible.length}
                        </strong>{' '}
                        de {sales.length} vendas
                    </span>
                    <span>Clique em uma célula para copiar o valor</span>
                </div>
            </Panel>
        </div>
    );
}
