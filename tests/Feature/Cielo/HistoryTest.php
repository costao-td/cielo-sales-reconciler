<?php

use App\Cielo\SalesHistory;
use App\Enums\Role;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->ana = User::factory()->role(Role::Faturamento)->create(['name' => 'Ana Souza']);
    $this->bruno = User::factory()->role(Role::Recepcao)->create(['name' => 'Bruno Lima']);
});

it('R-40 R-41 lista as datas, da mais recente para a mais antiga, com os totais', function () {
    Sale::factory()->reconciledBy($this->ana)->create(['sale_date' => '2026-12-14', 'gross_amount' => '100.00']);
    Sale::factory()->reconciledBy($this->bruno)->create(['sale_date' => '2026-12-14', 'gross_amount' => '50.50']);
    Sale::factory()->create(['sale_date' => '2026-12-14', 'gross_amount' => '10.00']);
    Sale::factory()->create(['sale_date' => '2026-12-15', 'gross_amount' => '1.00']);

    $this->actingAs($this->ana)->get(route('history.index'))->assertInertia(fn (Assert $page) => $page
        ->component('history/index')
        ->where('activeDate', '2026-12-15')
        ->where('search', null)
        ->has('days', 2)
        ->where('days.0.date', '2026-12-15')
        ->where('days.1.date', '2026-12-14')
        ->where('days.1.total_count', 3)
        ->where('days.1.done_count', 2)
        ->where('days.1.pending_count', 1)
        ->where('days.1.total_amount', '160.50')
        ->where('days.1.done_amount', '150.50')
        ->where('days.1.pending_amount', '10.00')
        ->where('days.1.by_shift', ['Faturamento' => 1, 'Recepção' => 1, 'Admin' => 0]));
});

it('R-43 busca em todas as datas por bandeira, TID e quem lançou', function () {
    Sale::factory()->create(['tid' => 'TID-LATE', 'sale_date' => '2026-12-15', 'card_brand' => 'Amex']);
    Sale::factory()->reconciledBy($this->ana)->create(['tid' => 'TID-OLD', 'sale_date' => '2026-12-10', 'card_brand' => 'Visa']);
    Sale::factory()->create(['tid' => 'TID-OTHER', 'sale_date' => '2026-12-11', 'card_brand' => 'Elo']);

    $search = fn (array $query) => $this->actingAs($this->ana)->get(route('history.index', $query));

    $search(['q' => 'amex'])->assertInertia(fn (Assert $page) => $page
        ->where('search.total_matched', 1)
        ->where('search.sales.0.tid', 'TID-LATE'));

    $search(['q' => 'tid-old'])->assertInertia(fn (Assert $page) => $page->where('search.sales.0.tid', 'TID-OLD'));

    $search(['q' => 'Ana Souza'])->assertInertia(fn (Assert $page) => $page
        ->where('search.total_matched', 1)
        ->where('search.sales.0.sale_date', '2026-12-10'));
});

it('R-43 filtra por status e turno e soma o que encontrou', function () {
    Sale::factory()->reconciledBy($this->ana)->create(['gross_amount' => '100.00']);
    Sale::factory()->reconciledBy($this->bruno)->create(['gross_amount' => '20.00']);
    Sale::factory()->create(['gross_amount' => '5.00']);

    $this->actingAs($this->ana)->get(route('history.index', ['status' => 'pendente']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('search.total_matched', 1)
            ->where('search.total_amount', '5.00')
            ->where('search.pending_count', 1));

    $this->actingAs($this->ana)->get(route('history.index', ['status' => 'lancado', 'shift' => 'Recepção']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('search.total_matched', 1)
            ->where('search.done_count', 1)
            ->where('search.sales.0.reconciled_by_name', 'Bruno Lima'));
});

it('R-43 encontra a venda pelo valor digitado no formato brasileiro', function () {
    Sale::factory()->create(['tid' => 'TID-VALOR', 'gross_amount' => '1850.00']);
    Sale::factory()->create(['gross_amount' => '185.00']);

    $this->actingAs($this->ana)->get(route('history.index', ['q' => '1.850,00']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('search.total_matched', 1)
            ->where('search.sales.0.tid', 'TID-VALOR'));
});

it('R-44 % e _ na busca são texto literal', function () {
    Sale::factory()->count(3)->create();

    $this->actingAs($this->ana)->get(route('history.index', ['q' => '%']))
        ->assertInertia(fn (Assert $page) => $page->where('search.total_matched', 0));

    $this->actingAs($this->ana)->get(route('history.index', ['q' => '_']))
        ->assertInertia(fn (Assert $page) => $page->where('search.total_matched', 0));
});

it('R-43 limita a busca e avisa quando cortou resultados', function () {
    Sale::factory()->count(3)->create(['card_brand' => 'Visa']);

    config()->set('app.debug', false); // só para deixar claro que o limite não depende de configuração
    $limit = SalesHistory::SEARCH_LIMIT;
    Sale::factory()->count($limit)->create(['card_brand' => 'Visa']);

    $this->actingAs($this->ana)->get(route('history.index', ['q' => 'visa']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('search.total_matched', $limit + 3)
            ->where('search.truncated', true)
            ->has('search.sales', $limit));
});

it('recusa filtro de status ou turno inválido', function () {
    $this->actingAs($this->ana)->get(route('history.index', ['shift' => 'Supervisor']))
        ->assertSessionHasErrors('shift');
});

it('R-42 abre uma data do histórico com as vendas e os totais', function () {
    Sale::factory()->create(['tid' => 'A', 'sale_date' => '2026-12-14', 'gross_amount' => '10.00']);
    Sale::factory()->create(['tid' => 'B', 'sale_date' => '2026-12-15']);

    $this->actingAs($this->ana)->get(route('history.show', '2026-12-14'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('history/show')
            ->where('date', '2026-12-14')
            ->has('sales', 1)
            ->where('sales.0.tid', 'A')
            ->where('totals.total_amount', '10.00')
            ->where('can.import', true));
});

it('data sem vendas ou inválida dá 404', function (string $date) {
    Sale::factory()->create(['sale_date' => '2026-12-15']);

    $this->actingAs($this->ana)->get("/historico/{$date}")->assertNotFound();
})->with(['sem vendas' => '2026-12-01', 'inexistente' => '2026-02-31', 'formato errado' => '15-12-2026']);

it('R-42 conferência tardia: dá para marcar uma venda de uma data antiga', function () {
    $sale = Sale::factory()->create(['sale_date' => '2026-12-01']);
    Sale::factory()->create(['sale_date' => '2026-12-15']);

    $this->actingAs($this->bruno)
        ->from(route('history.show', '2026-12-01'))
        ->post(route('sales.reconciliation.store', $sale))
        ->assertRedirect(route('history.show', '2026-12-01'));

    expect($sale->refresh()->reconciled_by_name)->toBe('Bruno Lima');
});

it('R-42 importar a partir de uma data do histórico volta para ela', function () {
    $path = makeCieloSheet([['14/12/2026', '09:00', 'Crédito', 1, 'Visa', '100,00', '1', 'TID-REV']]);

    $this->actingAs($this->ana)
        ->from(route('history.show', '2026-12-14'))
        ->post(route('imports.store'), ['file' => new UploadedFile($path, 'revisada.xlsx', null, null, true)])
        ->assertRedirect(route('history.show', '2026-12-14'))
        ->assertInertiaFlash('importResult.added', 1);
});
