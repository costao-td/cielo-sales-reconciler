<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Configurações › Perfil: os dados que vieram do AD no último login, só para leitura (R-62a).
     */
    public function edit(): Response
    {
        return Inertia::render('settings/profile');
    }
}
