<?php

namespace App\Cielo;

/**
 * Uma linha da planilha Cielo já convertida (as 7 colunas de R-03).
 */
final readonly class ParsedSale
{
    public function __construct(
        public string $tid,
        public string $saleDate,        // AAAA-MM-DD
        public ?string $saleTime,       // HH:MM
        public ?string $paymentMethod,
        public ?int $installments,
        public ?string $cardBrand,
        public string $grossAmount,     // decimal com 2 casas, ex.: "1234.56"
    ) {}

    /**
     * Campos vindos da Cielo, usados para detectar divergência na reimportação (R-20a).
     *
     * @return array<string, string|null>
     */
    public function cieloFields(): array
    {
        return [
            'sale_date' => $this->saleDate,
            'sale_time' => $this->saleTime,
            'payment_method' => $this->paymentMethod,
            'installments' => $this->installments === null ? null : (string) $this->installments,
            'card_brand' => $this->cardBrand,
            'gross_amount' => $this->grossAmount,
        ];
    }
}
