<?php

use App\Enums\Role;
use App\Enums\Shift;
use App\Models\ReconciliationEvent;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

function userWith(Role $role, string $name = 'Pessoa'): User
{
    return User::factory()->role($role)->create(['name' => $name]);
}

it('R-30 R-34 R-36 marcar grava o nome da pessoa, o turno do perfil e a hora do servidor', function () {
    $this->travelTo('2026-12-15 14:32:00');
    $ana = userWith(Role::Faturamento, 'Ana Souza');
    $sale = Sale::factory()->create();

    $this->actingAs($ana)
        ->post(route('sales.reconciliation.store', $sale), ['reconciled_at' => '2000-01-01', 'reconciled_shift' => 'Admin'])
        ->assertRedirect();

    $sale->refresh();
    expect($sale->reconciled_by_name)->toBe('Ana Souza')
        ->and($sale->reconciled_by_id)->toBe($ana->id)
        ->and($sale->reconciled_shift)->toBe(Shift::Faturamento)
        ->and($sale->reconciled_at->format('Y-m-d H:i'))->toBe('2026-12-15 14:32');
});

it('R-30 desmarcar limpa quem, turno e hora', function () {
    $ana = userWith(Role::Faturamento);
    $sale = Sale::factory()->reconciledBy($ana)->create();

    $this->actingAs($ana)->delete(route('sales.reconciliation.destroy', $sale))->assertRedirect();

    $sale->refresh();
    expect($sale->isReconciled())->toBeFalse()
        ->and($sale->reconciled_by_name)->toBeNull()
        ->and($sale->reconciled_shift)->toBeNull();
});

it('R-31 outra pessoa do mesmo turno pode desmarcar', function () {
    $sale = Sale::factory()->reconciledBy(userWith(Role::Recepcao, 'Bruno'))->create();

    $this->actingAs(userWith(Role::Recepcao, 'Bia'))
        ->delete(route('sales.reconciliation.destroy', $sale))
        ->assertRedirect();

    expect($sale->refresh()->isReconciled())->toBeFalse();
});

it('R-31 outro turno não pode desmarcar', function () {
    $sale = Sale::factory()->reconciledBy(userWith(Role::Faturamento, 'Ana'))->create();

    $this->actingAs(userWith(Role::Recepcao))
        ->delete(route('sales.reconciliation.destroy', $sale))
        ->assertForbidden();

    expect($sale->refresh()->reconciled_by_name)->toBe('Ana');
});

it('R-31 dentro da tela, a recusa volta com aviso em vez de página de erro', function () {
    $sale = Sale::factory()->reconciledBy(userWith(Role::Faturamento))->create();

    $this->actingAs(userWith(Role::Recepcao))
        ->from(route('today'))
        ->delete(route('sales.reconciliation.destroy', $sale), [], ['X-Inertia' => 'true'])
        ->assertStatus(303)
        ->assertRedirect(route('today'));

    expect($sale->refresh()->isReconciled())->toBeTrue();
});

it('R-35 Admin marca com o turno "Admin" e só Admin desmarca', function () {
    $admin = userWith(Role::Admin, 'Carla');
    $sale = Sale::factory()->create();

    $this->actingAs($admin)->post(route('sales.reconciliation.store', $sale));
    expect($sale->refresh()->reconciled_shift)->toBe(Shift::Admin);

    $this->actingAs(userWith(Role::Faturamento))
        ->delete(route('sales.reconciliation.destroy', $sale))
        ->assertForbidden();
});

it('R-31 Admin desmarca venda de qualquer turno', function () {
    $sale = Sale::factory()->reconciledBy(userWith(Role::Recepcao))->create();

    $this->actingAs(userWith(Role::Admin))->delete(route('sales.reconciliation.destroy', $sale));

    expect($sale->refresh()->isReconciled())->toBeFalse();
});

it('R-33 perfil User não marca nem desmarca', function () {
    $reader = userWith(Role::User);
    $pending = Sale::factory()->create();
    $done = Sale::factory()->reconciledBy(userWith(Role::Faturamento))->create();

    $this->actingAs($reader)->post(route('sales.reconciliation.store', $pending))->assertForbidden();
    $this->actingAs($reader)->delete(route('sales.reconciliation.destroy', $done))->assertForbidden();

    expect($pending->refresh()->isReconciled())->toBeFalse()
        ->and($done->refresh()->isReconciled())->toBeTrue();
});

it('marcar venda que outra pessoa acabou de marcar mantém quem lançou primeiro', function () {
    $sale = Sale::factory()->reconciledBy(userWith(Role::Faturamento, 'Ana'))->create();

    $this->actingAs(userWith(Role::Recepcao, 'Bruno'))->post(route('sales.reconciliation.store', $sale));

    expect($sale->refresh()->reconciled_by_name)->toBe('Ana')
        ->and(ReconciliationEvent::query()->count())->toBe(0);
});

it('R-67 cada marcação e desmarcação fica registrada na auditoria', function () {
    $ana = userWith(Role::Faturamento, 'Ana');
    $sale = Sale::factory()->create();

    $this->actingAs($ana)->post(route('sales.reconciliation.store', $sale));
    $this->actingAs($ana)->delete(route('sales.reconciliation.destroy', $sale));

    expect(ReconciliationEvent::query()->orderBy('id')->get()->map->only(['user_name', 'action'])->all())->toBe([
        ['user_name' => 'Ana', 'action' => ReconciliationEvent::RECONCILED],
        ['user_name' => 'Ana', 'action' => ReconciliationEvent::UNRECONCILED],
    ]);
});

it('R-67 o banco não deixa apagar uma venda que tem histórico de conferência', function () {
    $sale = Sale::factory()->create();
    $this->actingAs(userWith(Role::Faturamento))->post(route('sales.reconciliation.store', $sale));

    // DB::transaction cria um ponto de retorno: o erro do banco não derruba a transação do teste.
    expect(fn () => DB::transaction(fn () => $sale->delete()))->toThrow(QueryException::class);
    expect(ReconciliationEvent::query()->where('sale_id', $sale->id)->count())->toBe(1);
});

it('visitante não acessa a conferência', function () {
    $sale = Sale::factory()->create();

    $this->post(route('sales.reconciliation.store', $sale))->assertRedirect(route('login'));
});
