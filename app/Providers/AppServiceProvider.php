<?php

namespace App\Providers;

use App\Models\AuditoriaAcesso;
use App\Policies\AuditoriaPolicy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Spatie\Activitylog\Models\Activity;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Atrás do proxy do Railway a aplicação recebe HTTP; os links precisam sair em HTTPS.
        if ($this->app->environment('production', 'staging')) {
            URL::forceScheme('https');
        }

        // Fora de produção, acusa N+1, atributos inexistentes e preenchimento em massa indevido.
        Model::shouldBeStrict(! $this->app->environment('production'));

        Gate::policy(AuditoriaAcesso::class, AuditoriaPolicy::class);
        Gate::policy(Activity::class, AuditoriaPolicy::class);

        Password::defaults(function () {
            $regra = Password::min(12)->letters()->numbers();

            // Consulta vazamentos conhecidos (Have I Been Pwned, só o prefixo do hash).
            // Fica fora dos testes para não depender de rede.
            return $this->app->runningUnitTests() ? $regra : $regra->uncompromised();
        });
    }
}
