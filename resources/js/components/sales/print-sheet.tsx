import {
    formatAmount,
    formatBRL,
    formatDateBR,
    formatTime,
} from '@/lib/format';
import type { Sale } from '@/types/sales';

type Props = {
    date: string;
    sales: Sale[];
    doneAmount: string;
};

/**
 * Folha A4 deitada que só aparece na impressão, com as vendas lançadas (R-56).
 * Ignora os filtros da tela de propósito, como no app antigo.
 */
export function PrintSheet({ date, sales, doneAmount }: Props) {
    const done = sales.filter((sale) => sale.reconciled_at !== null);

    return (
        <section
            className="hidden text-[11px] text-black print:block"
            aria-hidden="true"
        >
            <header className="mb-3 flex items-end justify-between border-b-2 border-black pb-2">
                <div>
                    <h1 className="text-base font-semibold text-black">
                        Vendas Cielo lançadas · {formatDateBR(date)}
                    </h1>
                    <p>
                        Gerado em {new Date().toLocaleString('pt-BR')} ·{' '}
                        {done.length} lançamento(s)
                    </p>
                </div>
                <p className="text-sm font-semibold">
                    Total: {formatBRL(doneAmount)}
                </p>
            </header>
            <table className="w-full border-collapse">
                <thead>
                    <tr className="border-b border-black text-left">
                        <th className="py-1 pr-2">Data da venda</th>
                        <th className="py-1 pr-2">Hora</th>
                        <th className="py-1 pr-2">Forma de pagamento</th>
                        <th className="py-1 pr-2">Parcelas</th>
                        <th className="py-1 pr-2">Bandeira</th>
                        <th className="py-1 pr-2 text-right">Valor bruto</th>
                        <th className="py-1 pr-2">TID</th>
                        <th className="py-1 pr-2">Turno</th>
                        <th className="py-1">Lançado por</th>
                    </tr>
                </thead>
                <tbody>
                    {done.map((sale) => (
                        <tr
                            key={sale.id}
                            className="break-inside-avoid border-b border-black/20"
                        >
                            <td className="py-1 pr-2">
                                {formatDateBR(sale.sale_date)}
                            </td>
                            <td className="py-1 pr-2">{sale.sale_time}</td>
                            <td className="py-1 pr-2">{sale.payment_method}</td>
                            <td className="py-1 pr-2">{sale.installments}</td>
                            <td className="py-1 pr-2">{sale.card_brand}</td>
                            <td className="py-1 pr-2 text-right font-semibold">
                                {formatAmount(sale.gross_amount)}
                            </td>
                            <td className="py-1 pr-2">{sale.tid}</td>
                            <td className="py-1 pr-2">
                                {sale.reconciled_shift}
                            </td>
                            <td className="py-1">
                                {sale.reconciled_by_name} (
                                {formatTime(sale.reconciled_at!)})
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </section>
    );
}
