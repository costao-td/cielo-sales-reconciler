<?php

use App\Enums\Role;
use App\Models\Sale;
use App\Models\User;
use Illuminate\Http\UploadedFile;

function uploadFixture(string $name): UploadedFile
{
    return new UploadedFile(cieloFixture($name), $name, null, null, true);
}

it('R-09 R-24 importa a planilha enviada e devolve o resumo', function () {
    $user = User::factory()->role(Role::Faturamento)->create(['name' => 'Ana']);

    $this->actingAs($user)
        ->post(route('imports.store'), ['file' => uploadFixture('demo_turno_14h.xlsx')])
        ->assertRedirect(route('today'))
        ->assertInertiaFlash('importResult.added', 6)
        ->assertInertiaFlash('importResult.ignored_count', 2)
        ->assertInertiaFlash('importResult.active_date', '2026-12-14');

    expect(Sale::query()->count())->toBe(6);
});

it('R-33 perfil User não importa', function () {
    $this->actingAs(User::factory()->role(Role::User)->create())
        ->post(route('imports.store'), ['file' => uploadFixture('demo_turno_14h.xlsx')])
        ->assertForbidden();

    expect(Sale::query()->count())->toBe(0);
});

it('R-01 recusa arquivo com outra extensão', function () {
    $this->actingAs(User::factory()->role(Role::Recepcao)->create())
        ->post(route('imports.store'), ['file' => UploadedFile::fake()->create('vendas.csv', 1)])
        ->assertSessionHasErrors(['file' => 'Envie uma planilha .xlsx ou .xls.']);
});

it('R-01 recusa arquivo .xlsx que não é planilha de verdade', function () {
    $fake = UploadedFile::fake()->createWithContent('vendas.xlsx', 'conteúdo qualquer');

    $this->actingAs(User::factory()->role(Role::Recepcao)->create())
        ->post(route('imports.store'), ['file' => $fake])
        ->assertSessionHasErrors('file');
});

it('R-02 mostra o erro de planilha fora do padrão da Cielo', function () {
    $path = makeCieloSheet([['15/12/2026', 100]], ['Data da venda', 'Valor bruto']);

    $this->actingAs(User::factory()->role(Role::Faturamento)->create())
        ->post(route('imports.store'), ['file' => new UploadedFile($path, 'outra.xlsx', null, null, true)])
        ->assertSessionHasErrors(['file' => "Cabeçalho 'Número do pedido' não encontrado na planilha."]);
});

it('R-09a venda com data depois de hoje é descartada e não vira a "Última data"', function () {
    $this->travelTo('2026-12-15 10:00:00');
    $path = makeCieloSheet([
        ['15/12/2026', '09:10', 'Crédito', 1, 'Visa', '100,00', '1', 'TID-HOJE'],
        ['16/12/2026', '09:11', 'Crédito', 1, 'Visa', '100,00', '2', 'TID-AMANHA'],
    ]);

    $this->actingAs(User::factory()->role(Role::Faturamento)->create())
        ->post(route('imports.store'), ['file' => new UploadedFile($path, 'vendas.xlsx', null, null, true)])
        ->assertInertiaFlash('importResult.invalid_count', 1)
        ->assertInertiaFlash('importResult.active_date', '2026-12-15');

    expect(Sale::query()->pluck('tid')->all())->toBe(['TID-HOJE']);
});

it('R-09a valor que não cabe no banco volta como mensagem, não como erro 500', function () {
    $path = makeCieloSheet([['15/12/2026', '09:10', 'Crédito', 1, 'Visa', '100,00', '1', str_repeat('A', 65)]]);

    $this->actingAs(User::factory()->role(Role::Faturamento)->create())
        ->post(route('imports.store'), ['file' => new UploadedFile($path, 'vendas.xlsx', null, null, true)])
        ->assertSessionHasErrors(['file' => 'Linha 4: TID com mais de 64 caracteres.']);

    expect(Sale::query()->count())->toBe(0);
});
