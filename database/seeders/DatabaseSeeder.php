<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Usuários de desenvolvimento, um por perfil, com a senha "password".
     * Serve só até o login pelo AD existir; nunca roda fora do ambiente local.
     */
    public function run(): void
    {
        if (! app()->isLocal()) {
            throw new RuntimeException('Os usuários de teste só podem ser criados com APP_ENV=local.');
        }

        $users = [
            ['Ana Faturamento', 'faturamento@example.com', Role::Faturamento],
            ['Bruno Recepção', 'recepcao@example.com', Role::Recepcao],
            ['Carla Admin', 'admin@example.com', Role::Admin],
            ['Davi Leitura', 'leitura@example.com', Role::User],
        ];

        foreach ($users as [$name, $email, $role]) {
            User::factory()->role($role)->create(['name' => $name, 'email' => $email]);
        }
    }
}
