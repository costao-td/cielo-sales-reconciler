<?php

use App\Enums\Role;
use App\Models\Import;
use App\Models\Sale;
use App\Models\SaleDivergence;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('visitante é levado ao login', function () {
    $this->get(route('today'))->assertRedirect(route('login'));
});

it('a raiz do site abre a tela "Hoje"', function () {
    $this->get('/')->assertRedirect('/hoje');
});

it('R-11 mostra só as vendas da data Cielo mais recente', function () {
    Sale::factory()->create(['tid' => 'OLD', 'sale_date' => '2026-12-14']);
    Sale::factory()->create(['tid' => 'NEW-1', 'sale_date' => '2026-12-15']);
    Sale::factory()->create(['tid' => 'NEW-2', 'sale_date' => '2026-12-15']);

    $this->actingAs(User::factory()->create())
        ->get(route('today'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('today')
            ->where('activeDate', '2026-12-15')
            ->has('sales', 2)
            ->where('sales.0.tid', 'NEW-1')
            ->where('sales.0.sale_date', '2026-12-15'));
});

it('R-50 soma os totais em decimal exato e separa por turno', function () {
    $ana = User::factory()->role(Role::Faturamento)->create();
    $bruno = User::factory()->role(Role::Recepcao)->create();
    Sale::factory()->reconciledBy($ana)->create(['gross_amount' => '0.10']);
    Sale::factory()->reconciledBy($bruno)->create(['gross_amount' => '0.20']);
    Sale::factory()->create(['gross_amount' => '1234.56']);

    $this->actingAs($ana)
        ->get(route('today'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('totals.total_count', 3)
            ->where('totals.total_amount', '1234.86')
            ->where('totals.done_count', 2)
            ->where('totals.done_amount', '0.30')
            ->where('totals.pending_count', 1)
            ->where('totals.pending_amount', '1234.56')
            ->where('totals.by_shift', ['Faturamento' => 1, 'Recepção' => 1, 'Admin' => 0]));
});

it('R-15a avisa as pendências de datas anteriores', function () {
    $ana = User::factory()->role(Role::Faturamento)->create();
    Sale::factory()->create(['sale_date' => '2026-12-13', 'gross_amount' => '50.00']);
    Sale::factory()->create(['sale_date' => '2026-12-14', 'gross_amount' => '25.50']);
    Sale::factory()->reconciledBy($ana)->create(['sale_date' => '2026-12-14']);
    Sale::factory()->create(['sale_date' => '2026-12-15']);

    $this->actingAs($ana)
        ->get(route('today'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('pendingBefore', ['count' => 2, 'amount' => '75.50', 'oldest_date' => '2026-12-13']));
});

it('R-31 R-33 cada venda diz se a pessoa logada pode clicar nela', function () {
    $ana = User::factory()->role(Role::Faturamento)->create();
    $bruno = User::factory()->role(Role::Recepcao)->create();
    Sale::factory()->reconciledBy($ana)->create(['tid' => 'A']);
    Sale::factory()->create(['tid' => 'B']);

    $this->actingAs($bruno)->get(route('today'))->assertInertia(fn (Assert $page) => $page
        ->where('sales.0.can_toggle', false)  // lançada por outro turno
        ->where('sales.1.can_toggle', true)
        ->where('can.import', true));

    $this->actingAs(User::factory()->role(Role::User)->create())->get(route('today'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('sales.1.can_toggle', false)
            ->where('can.import', false));
});

it('R-20a envia as divergências de cada venda', function () {
    $sale = Sale::factory()->create(['gross_amount' => '1850.00']);
    SaleDivergence::query()->create([
        'sale_id' => $sale->id, 'import_id' => $sale->import_id,
        'field' => 'gross_amount', 'stored_value' => '1850.00', 'incoming_value' => '9999.99',
    ]);

    $this->actingAs(User::factory()->create())->get(route('today'))
        ->assertInertia(fn (Assert $page) => $page->where('sales.0.divergences', [
            ['field' => 'gross_amount', 'stored' => '1850.00', 'incoming' => '9999.99'],
        ]));
});

it('R-25 conta as importações do dia operacional', function () {
    $this->travelTo('2026-12-16 05:30:00');
    Import::factory()->create(['created_at' => '2026-12-15 05:59:00']); // dia operacional 14/12
    Import::factory()->create(['created_at' => '2026-12-15 09:00:00']);
    Import::factory()->create(['created_at' => '2026-12-16 01:00:00', 'filename' => 'fechamento.xlsx']);

    $this->actingAs(User::factory()->create())->get(route('today'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('importsToday', 2)
            ->where('latestImport.filename', 'fechamento.xlsx'));
});

it('sem vendas, a tela abre vazia', function () {
    $this->actingAs(User::factory()->create())->get(route('today'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('activeDate', null)
            ->has('sales', 0)
            ->where('totals.total_amount', '0.00'));
});
