<?php

namespace Tests\Feature\Painel;

use App\Enums\SituacaoFatura;
use App\Enums\SituacaoImportacao;
use App\Models\Despesa;
use App\Models\FaturaRecebida;
use App\Models\Importacao;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DadosDeDemonstracaoTest extends TestCase
{
    public function test_fora_do_ambiente_local_recusa(): void
    {
        $this->artisan('cpo:demonstracao')->assertFailed();

        $this->assertSame(0, Despesa::count());
    }

    public function test_monta_os_dados_do_manual(): void
    {
        Storage::fake('local');
        $this->app->detectEnvironment(fn () => 'local');

        // O comando só aceita SQLite, para nunca encostar num banco de verdade: no CI com MySQL, ele recusa.
        if (config('database.default') !== 'sqlite') {
            $this->artisan('cpo:demonstracao')->assertFailed();
            $this->assertSame(0, Despesa::count());

            return;
        }

        $this->artisan('cpo:demonstracao')->assertSuccessful();

        $this->assertSame(6, User::count());
        $this->assertGreaterThan(90, Despesa::count());
        $this->assertSame(1, FaturaRecebida::where('situacao', SituacaoFatura::Lancada)->count());
        $this->assertSame(3, FaturaRecebida::where('situacao', SituacaoFatura::ParaConferir)->count());
        $this->assertSame(
            [SituacaoImportacao::Falha, SituacaoImportacao::Sucesso, SituacaoImportacao::Falha],
            Importacao::orderBy('id')->pluck('situacao')->all(),
        );
        $this->assertSame(
            ['aprovada' => 1, 'pendente' => 1, 'recusada' => 1],
            Despesa::whereNotNull('aprovacao')->get()->countBy(fn (Despesa $d) => $d->aprovacao->value)->sortKeys()->all(),
        );

        // Rodar de novo no mesmo banco não duplica.
        $this->artisan('cpo:demonstracao')->assertFailed();
    }
}
