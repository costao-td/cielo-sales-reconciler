// Formato dos dados que o TodayController envia (ver app/Http/Resources/SaleResource.php).

export type Shift = 'Faturamento' | 'Recepção' | 'Admin';

export type SaleDivergence = {
    field: string;
    stored: string | null;
    incoming: string | null;
};

export type Sale = {
    id: number;
    tid: string;
    sale_date: string; // AAAA-MM-DD
    sale_time: string | null; // HH:MM
    payment_method: string | null;
    installments: number | null;
    card_brand: string | null;
    gross_amount: string; // decimal em texto, ex.: "1234.56"
    import_id: number;
    reconciled_at: string | null; // ISO 8601
    reconciled_by_name: string | null;
    reconciled_shift: Shift | null;
    can_toggle: boolean;
    divergences: SaleDivergence[];
};

export type Totals = {
    total_count: number;
    total_amount: string;
    done_count: number;
    done_amount: string;
    pending_count: number;
    pending_amount: string;
    by_shift: Record<Shift, number>;
};

export type PendingBefore = {
    count: number;
    amount: string;
    oldest_date: string | null;
};

export type LatestImport = {
    id: number;
    filename: string;
    user_name: string;
    shift: Shift | null; // null em importações automáticas (integração)
    ignored_count: number;
    created_at: string;
};

export type HistoryDay = {
    date: string;
    total_count: number;
    done_count: number;
    pending_count: number;
    total_amount: string;
    done_amount: string;
    pending_amount: string;
    by_shift: Record<Shift, number>;
    updated_at: string | null;
};

export type HistorySearch = {
    sales: Sale[];
    total_matched: number;
    truncated: boolean;
    total_amount: string;
    done_count: number;
    pending_count: number;
};

export type HistoryFilters = {
    q: string;
    status: 'pendente' | 'lancado' | null;
    shift: Shift | null;
};

export type DateStats = {
    date: string;
    added: number;
    preserved_done: number;
    preserved_pending: number;
};

export type ImportResult = {
    filename: string;
    added: number;
    preserved_done: number;
    preserved_pending: number;
    duplicates_in_file: number;
    ignored_count: number;
    invalid_count: number;
    active_date: string | null;
    archived_previous_date: string | null;
    routed_to_history: DateStats[];
    divergences: {
        tid: string;
        field: string;
        stored: string | null;
        incoming: string | null;
    }[];
};
