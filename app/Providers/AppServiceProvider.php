<?php

namespace App\Providers;

use App\Categorias\ClassificadorClaude;
use App\Categorias\ClassificadorDeCategorias;
use App\Faturas\LeitorClaude;
use App\Faturas\LeitorDeFaturas;
use App\Http\Responses\DepoisDoLogout;
use App\Models\AuditoriaAcesso;
use App\Models\Categoria;
use App\Models\CentroCusto;
use App\Models\ContaPagamento;
use App\Models\Fornecedor;
use App\Policies\AuditoriaPolicy;
use App\Policies\CadastroPolicy;
use App\Policies\CategoriaPolicy;
use Filament\Auth\Http\Responses\Contracts\LogoutResponse;
use Filament\Forms\Components\DatePicker;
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
        $this->app->bind(LeitorDeFaturas::class, LeitorClaude::class);
        $this->app->bind(ClassificadorDeCategorias::class, ClassificadorClaude::class);
        $this->app->bind(LogoutResponse::class, DepoisDoLogout::class);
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

        foreach ([Fornecedor::class, CentroCusto::class, ContaPagamento::class] as $cadastro) {
            Gate::policy($cadastro, CadastroPolicy::class);
        }

        Gate::policy(Categoria::class, CategoriaPolicy::class);

        // Uploads em andamento ficam no disco local do servidor; só o arquivo final vai para o
        // bucket. Assim o navegador não precisa enviar direto ao bucket (o que exigiria CORS lá).
        config(['livewire.temporary_file_upload.disk' => config('livewire.temporary_file_upload.disk') ?? 'local']);

        // O seletor nativo segue o idioma do sistema operacional (mm/dd/aaaa em muitos computadores).
        DatePicker::configureUsing(fn (DatePicker $campo) => $campo->native(false)->displayFormat('d/m/Y'));

        Password::defaults(function () {
            $regra = Password::min(12)->letters()->numbers();

            // Consulta vazamentos conhecidos (Have I Been Pwned, só o prefixo do hash).
            // Fica fora dos testes para não depender de rede.
            return $this->app->runningUnitTests() ? $regra : $regra->uncompromised();
        });
    }
}
