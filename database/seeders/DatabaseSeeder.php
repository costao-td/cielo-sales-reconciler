<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Não cria usuários de teste: o login é só pelo AD (R-60). Cada pessoa aparece na
     * tabela users no primeiro login, com o perfil do grupo do AD.
     */
    public function run(): void
    {
        //
    }
}
