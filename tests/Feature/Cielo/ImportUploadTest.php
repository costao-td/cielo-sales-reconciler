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
