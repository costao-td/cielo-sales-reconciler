<?php

namespace App\Http\Controllers;

use App\Cielo\SalesDay;
use App\Cielo\SalesExport;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Baixa a planilha .xlsx de uma data de venda (R-57).
 */
class SalesExportController extends Controller
{
    public function __invoke(string $date): StreamedResponse
    {
        abort_unless(SalesDay::isDate($date), 404);
        $sales = SalesDay::sales($date);
        abort_if($sales->isEmpty(), 404, 'Data não encontrada.');

        $writer = new Xlsx(SalesExport::build($sales));

        return response()->streamDownload(
            fn () => $writer->save('php://output'),
            SalesExport::filename($date),
            ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'],
        );
    }
}
