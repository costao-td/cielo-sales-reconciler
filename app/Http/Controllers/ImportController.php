<?php

namespace App\Http\Controllers;

use App\Cielo\CieloSpreadsheetParser;
use App\Cielo\ImportResult;
use App\Cielo\InvalidSpreadsheetException;
use App\Cielo\SalesImporter;
use App\Models\Sale;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Recebe a planilha da Cielo e mescla as vendas (R-09, R-20 a R-25).
 */
class ImportController extends Controller
{
    public function store(Request $request, CieloSpreadsheetParser $parser, SalesImporter $importer): RedirectResponse
    {
        Gate::authorize('import', Sale::class);

        $validated = $request->validate([
            // A extensão é só o primeiro filtro; o parser confere o conteúdo do arquivo.
            'file' => ['required', 'file', 'extensions:xlsx,xls', 'max:10240'],
        ], [
            'file.extensions' => 'Envie uma planilha .xlsx ou .xls.',
            'file.max' => 'A planilha passa de 10 MB.',
            // Acima de upload_max_filesize o PHP descarta o arquivo antes desta validação,
            // e o erro que chega é "uploaded", não "max".
            'file.uploaded' => 'Não foi possível enviar a planilha. Confira se ela tem até 10 MB e tente de novo.',
        ]);

        $file = $validated['file'];
        $user = $request->user();

        try {
            $result = $importer->import(
                $parser->parse($file->getRealPath()),
                $user,
                $user->role->shift(),
                $file->getClientOriginalName(),
            );
        } catch (InvalidSpreadsheetException $e) {
            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        } catch (LockTimeoutException) {
            throw ValidationException::withMessages(['file' => 'Outra importação está em andamento. Tente de novo em alguns segundos.']);
        }

        Inertia::flash('importResult', self::summary($result));

        // Volta para a tela de onde veio o envio: "Hoje" ou uma data do Histórico (R-42).
        return back(fallback: route('today'));
    }

    /** @return array<string, mixed> */
    private static function summary(ImportResult $result): array
    {
        $import = $result->import;

        return [
            'filename' => $import->filename,
            'added' => $import->added,
            'preserved_done' => $import->preserved_done,
            'preserved_pending' => $import->preserved_pending,
            'duplicates_in_file' => $import->duplicates_in_file,
            'ignored_count' => $import->ignored_count,
            'invalid_count' => $import->invalid_count,
            'active_date' => $result->activeDate,
            'archived_previous_date' => $result->archivedPreviousDate,
            'routed_to_history' => $result->routedToHistory(),
            'divergences' => $result->divergences,
        ];
    }
}
