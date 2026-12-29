<?php

namespace App\Providers;

use App\Models\User;
use App\Services\ActiveDirectory\ActiveDirectoryAuthenticator;
use App\Services\ActiveDirectory\ActiveDirectoryAuthException;
use App\Services\ActiveDirectory\ActiveDirectoryUserProvisioner;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Fortify;

class FortifyServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureAuthentication();
        $this->configureRateLimiting();
    }

    /**
     * Login só pelo Active Directory (R-60). O Fortify cuida do formulário, da sessão e do
     * limite de tentativas; a senha é conferida no AD, nunca no banco.
     */
    private function configureAuthentication(): void
    {
        Fortify::authenticateUsing(function (Request $request): User {
            // Estação compartilhada: sem "lembrar de mim", a sessão sempre expira.
            $request->merge(['remember' => false]);

            try {
                $adUser = app(ActiveDirectoryAuthenticator::class)->authenticate(
                    (string) $request->input(Fortify::username()),
                    (string) $request->input('password'),
                );
            } catch (ActiveDirectoryAuthException $e) {
                Log::warning('Falha de login no AD', [
                    'username' => $request->input(Fortify::username()),
                    'reason' => $e->reason,
                    'detail' => $e->getMessage(),
                ]);

                throw ValidationException::withMessages([Fortify::username() => $e->publicMessage()]);
            }

            return app(ActiveDirectoryUserProvisioner::class)->sync($adUser);
        });
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('login', function (Request $request) {
            $username = ActiveDirectoryAuthenticator::normalizeUsername((string) $request->input(Fortify::username()));

            return [
                // As variações do mesmo login (joao, JOAO, joao@costao.com.br) contam juntas.
                Limit::perMinute(5)->by(Str::transliterate(Str::lower($username)).'|'.$request->ip()),
                // Muitos usuários diferentes a partir do mesmo IP: tentativa de adivinhar senhas.
                Limit::perMinute(20)->by('login-ip|'.$request->ip()),
            ];
        });
    }
}
