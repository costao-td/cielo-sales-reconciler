<?php

namespace App\Services\ActiveDirectory;

use App\Enums\Role;

/**
 * Pessoa aprovada pelo AD, com o perfil já calculado pelos grupos (R-61).
 */
final readonly class ActiveDirectoryUser
{
    public function __construct(
        public string $username,
        public string $name,
        public string $email,
        public Role $role,
    ) {}
}
