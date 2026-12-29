<?php

namespace App\Services\ActiveDirectory;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;

/**
 * Cria ou atualiza a pessoa na tabela users a cada login. Nome, e-mail e perfil sempre
 * vêm do AD (R-62a). A senha local é aleatória e nunca serve para entrar.
 */
final class ActiveDirectoryUserProvisioner
{
    public function sync(ActiveDirectoryUser $adUser): User
    {
        try {
            return $this->upsert($adUser);
        } catch (UniqueConstraintViolationException) {
            // Duas abas no primeiro login ao mesmo tempo: a outra acabou de criar a pessoa.
            return $this->upsert($adUser);
        }
    }

    private function upsert(ActiveDirectoryUser $adUser): User
    {
        $user = User::query()->whereRaw('lower(username) = ?', [Str::lower($adUser->username)])->first()
            ?? User::query()->whereRaw('lower(email) = ?', [Str::lower($adUser->email)])->first()
            ?? new User(['password' => Str::password(64)]);

        $user->username = $adUser->username;
        $user->name = $adUser->name;
        $user->email = $adUser->email;
        $user->role = $adUser->role;
        $user->save();

        return $user;
    }
}
