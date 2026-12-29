// Formatação pt-BR (R-58). Os valores chegam do servidor como texto decimal ("1234.56")
// para não perder centavos; o Number() aqui é só para exibir.

const brl = new Intl.NumberFormat('pt-BR', {
    style: 'currency',
    currency: 'BRL',
});
const decimal = new Intl.NumberFormat('pt-BR', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
});

/** "1234.56" → "R$ 1.234,56" */
export function formatBRL(amount: string): string {
    return brl.format(Number(amount));
}

/** "1234.56" → "1.234,56" (célula da tabela) */
export function formatAmount(amount: string): string {
    return decimal.format(Number(amount));
}

/** "1234.56" → "1234,56": formato que se cola no PMS, sem separador de milhar (R-52). */
export function amountForCopy(amount: string): string {
    return amount.replace('.', ',');
}

/** "2026-12-15" → "15/12/2026". Só mexe no texto: evita o fuso transformar em 14/12. */
export function formatDateBR(isoDate: string): string {
    const [year, month, day] = isoDate.split('-');

    return `${day}/${month}/${year}`;
}

const WEEKDAYS = [
    'Domingo',
    'Segunda',
    'Terça',
    'Quarta',
    'Quinta',
    'Sexta',
    'Sábado',
];
const MONTHS = [
    'jan',
    'fev',
    'mar',
    'abr',
    'mai',
    'jun',
    'jul',
    'ago',
    'set',
    'out',
    'nov',
    'dez',
];

/** "2026-12-15" → "Terça, 15 dez 2026" (cabeçalho de página, como no Reserva). */
export function formatDateHeader(isoDate: string): string {
    const [year, month, day] = isoDate.split('-').map(Number);
    // new Date(ano, mês, dia) usa o fuso local: não há risco de cair no dia anterior.
    const weekday = WEEKDAYS[new Date(year, month - 1, day).getDay()];

    return `${weekday}, ${day} ${MONTHS[month - 1]} ${year}`;
}

/** ISO 8601 → "14:32" no fuso do navegador. */
export function formatTime(iso: string): string {
    return new Date(iso).toLocaleTimeString('pt-BR', {
        hour: '2-digit',
        minute: '2-digit',
    });
}

/** ISO 8601 → "15/12 14:32" */
export function formatDateTimeShort(iso: string): string {
    return new Date(iso).toLocaleString('pt-BR', {
        day: '2-digit',
        month: '2-digit',
        hour: '2-digit',
        minute: '2-digit',
    });
}

/** Nome do campo da Cielo como aparece na planilha. */
export const fieldLabels: Record<string, string> = {
    sale_date: 'Data da venda',
    sale_time: 'Hora da venda',
    payment_method: 'Forma de pagamento',
    installments: 'Parcelas',
    card_brand: 'Bandeira',
    gross_amount: 'Valor bruto',
};

/** Valor de divergência legível: valores em real, o resto como veio. */
export function formatFieldValue(field: string, value: string | null): string {
    if (value === null || value === '') {
        return '(vazio)';
    }

    if (field === 'gross_amount') {
        return formatBRL(value);
    }

    if (field === 'sale_date') {
        return formatDateBR(value);
    }

    return value;
}
