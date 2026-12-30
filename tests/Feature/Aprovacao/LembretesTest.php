<?php

namespace Tests\Feature\Aprovacao;

use App\Aprovacao\Lembretes;
use App\Aprovacao\LinkDeAprovacao;
use App\Aprovacao\RegrasDeAprovacao;
use App\Enums\SituacaoAprovacao;
use App\Models\Despesa;
use App\Models\Fornecedor;
use App\Models\User;
use App\Notifications\AprovacoesParadas;
use App\Notifications\LembreteDeAprovacoes;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class LembretesTest extends TestCase
{
    private User $financeiro;

    private User $aprovador;

    private User $administrador;

    private Fornecedor $fornecedor;

    private int $proximoValor = 10_000;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
        $this->travelTo('2026-12-28 10:00:00');
        $this->financeiro = User::factory()->financeiro()->create();
        $this->aprovador = User::factory()->aprovador()->create();
        $this->administrador = User::factory()->administrador()->create();
        // Despesa antiga do fornecedor, de antes da aprovação: assim as novas não têm o alerta de fornecedor novo.
        $this->fornecedor = Fornecedor::factory()->create();
        Despesa::factory()->create(['fornecedor_id' => $this->fornecedor->id, 'valor_centavos' => 999, 'vencimento' => '2026-06-01', 'competencia' => '2026-06-01']);
        (new RegrasDeAprovacao(exigir: true, aPartirDeCentavos: 0))->salvar();
    }

    private function ligar(int $horas = 24, int $escalar = 0, bool $email = false, int $teto = 50_000): void
    {
        (new Lembretes($horas, $escalar, $email, $teto))->salvar();
    }

    /**
     * Despesa lançada pelo financeiro há $horas horas, aguardando aprovação.
     *
     * @param  array<string, mixed>  $dados
     */
    private function pendente(int $horas = 30, array $dados = []): Despesa
    {
        $this->actingAs($this->financeiro);
        $this->proximoValor += 1_000;
        $this->travel(-$horas)->hours();
        $despesa = Despesa::factory()->create([
            'fornecedor_id' => $this->fornecedor->id,
            'valor_centavos' => $this->proximoValor,
            'vencimento' => '2027-01-20',
            'competencia' => '2027-01-01',
            ...$dados,
        ]);
        $this->travel($horas)->hours();

        return $despesa->fresh();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function linhasPara(User $usuario): array
    {
        $linhas = [];
        Notification::assertSentTo($usuario, LembreteDeAprovacoes::class, function (LembreteDeAprovacoes $n) use (&$linhas): bool {
            $linhas = $n->linhas;

            return true;
        });

        return $linhas;
    }

    public function test_desligado_nao_manda_nada(): void
    {
        $this->pendente();

        $this->artisan('cpo:lembrar-aprovacoes')->expectsOutput('Lembretes desligados.')->assertSuccessful();

        Notification::assertNothingSent();
    }

    public function test_lembra_quem_aprova_do_que_espera_ha_mais_tempo_uma_vez_por_dia(): void
    {
        $this->ligar(24);
        $antiga = $this->pendente(30, ['descricao' => 'Antiga']);
        $this->pendente(2, ['descricao' => 'Nova']);

        $this->artisan('cpo:lembrar-aprovacoes')->assertSuccessful();

        $linhas = $this->linhasPara($this->aprovador);
        $this->assertSame(['Antiga'], array_column($linhas, 'descricao'));
        $this->assertSame('1 dia', $linhas[0]['espera']);
        $this->assertNull($linhas[0]['link']);
        $this->assertSame(route('despesas.detalhe', $antiga->id), $linhas[0]['detalhe']);
        // O administrador também aprova; o financeiro lançou e não aprova.
        Notification::assertSentTo($this->administrador, LembreteDeAprovacoes::class);
        Notification::assertNotSentTo($this->financeiro, LembreteDeAprovacoes::class);
        $this->assertSame('2026-12-28', $this->aprovador->fresh()->lembrete_aprovacao_enviado_em->toDateString());

        // Mesmo dia: não repete. Dia seguinte: lembra de novo.
        $this->artisan('cpo:lembrar-aprovacoes')->assertSuccessful();
        Notification::assertSentToTimes($this->aprovador, LembreteDeAprovacoes::class, 1);
        $this->travel(1)->days();
        $this->artisan('cpo:lembrar-aprovacoes')->assertSuccessful();
        Notification::assertSentToTimes($this->aprovador, LembreteDeAprovacoes::class, 2);
    }

    public function test_link_so_para_despesa_sem_alerta_conferir_e_ate_o_teto(): void
    {
        $this->ligar(24, email: true, teto: 20_000);
        $this->pendente(30, ['descricao' => 'Pequena']);
        $this->pendente(30, ['descricao' => 'Grande', 'valor_centavos' => 30_000]);
        $repetida = $this->pendente(30, ['descricao' => 'Repetida']);
        $this->pendente(30, ['descricao' => 'Repetida também', 'valor_centavos' => $repetida->valor_centavos, 'vencimento' => '2027-01-21']);

        $this->artisan('cpo:lembrar-aprovacoes')->assertSuccessful();

        $links = array_column($this->linhasPara($this->aprovador), 'link', 'descricao');
        $this->assertNotNull($links['Pequena']);
        $this->assertStringContainsString('/aprovar-pelo-email/', $links['Pequena']);
        $this->assertNull($links['Grande']);
        $this->assertNull($links['Repetida']);
    }

    public function test_avisa_os_administradores_uma_vez_por_despesa(): void
    {
        $this->ligar(0, escalar: 48);
        $parada = $this->pendente(50, ['descricao' => 'Parada']);
        $this->pendente(30, ['descricao' => 'Recente']);

        $this->artisan('cpo:lembrar-aprovacoes')->assertSuccessful();

        Notification::assertSentTo($this->administrador, AprovacoesParadas::class, fn (AprovacoesParadas $n): bool => array_column($n->linhas, 'descricao') === ['Parada']);
        Notification::assertNotSentTo($this->aprovador, AprovacoesParadas::class);
        Notification::assertNotSentTo($this->aprovador, LembreteDeAprovacoes::class);
        $this->assertNotNull($parada->fresh()->aprovacao_escalada_em);

        $this->travel(1)->hours();
        $this->artisan('cpo:lembrar-aprovacoes')->assertSuccessful();
        Notification::assertSentToTimes($this->administrador, AprovacoesParadas::class, 1);

        // Recusada, corrigida e de volta à fila: conta de novo.
        $this->actingAs($this->aprovador);
        $parada->fresh()->recusar('Falta a nota');
        $this->actingAs($this->financeiro);
        $volta = $parada->fresh();
        $volta->observacoes = 'Nota anexada';
        $volta->save();
        $this->assertNull($volta->fresh()->aprovacao_escalada_em);
        $this->assertSame(SituacaoAprovacao::Pendente, $volta->fresh()->aprovacao);
    }

    private function link(Despesa $despesa, ?User $usuario = null): string
    {
        return LinkDeAprovacao::para($despesa->fresh(), $usuario ?? $this->aprovador, Lembretes::atuais());
    }

    public function test_aprova_pelo_link_sem_login_e_registra_na_trilha(): void
    {
        $this->ligar(24, email: true);
        $despesa = $this->pendente();
        $link = $this->link($despesa);
        auth()->logout();

        // Abrir só mostra.
        $this->get($link)->assertOk()->assertSee($despesa->descricao)->assertSee('Aprovar');
        $this->assertSame(SituacaoAprovacao::Pendente, $despesa->fresh()->aprovacao);

        $this->post($link, ['decisao' => 'aprovar'])->assertOk()->assertSee('Despesa aprovada');

        $despesa->refresh();
        $this->assertSame(SituacaoAprovacao::Aprovada, $despesa->aprovacao);
        $this->assertSame($this->aprovador->id, $despesa->aprovacao_por);
        $this->assertGuest();
        $registro = Activity::where('event', 'decidida_por_email')->sole();
        $this->assertSame($this->aprovador->id, $registro->causer_id);
        $this->assertSame('Aprovada', $registro->properties['attributes']['decisao']);

        // O mesmo link não decide de novo.
        $this->post($link, ['decisao' => 'aprovar'])->assertStatus(410)->assertSee('não está mais aguardando aprovação');
    }

    public function test_recusa_pelo_link_pede_motivo(): void
    {
        $this->ligar(24, email: true);
        $despesa = $this->pendente();
        $link = $this->link($despesa);

        $this->from($link)->post($link, ['decisao' => 'recusar', 'motivo' => ''])->assertSessionHasErrors(['motivo' => 'Informe o motivo da recusa.']);
        $this->post($link, ['decisao' => 'recusar', 'motivo' => 'Falta a nota'])->assertOk()->assertSee('Despesa recusada');

        $this->assertSame(SituacaoAprovacao::Recusada, $despesa->fresh()->aprovacao);
        $this->assertSame('Falta a nota', $despesa->fresh()->motivo_recusa);
    }

    public function test_link_deixa_de_valer(): void
    {
        $this->ligar(24, email: true);

        // Assinatura mexida.
        $despesa = $this->pendente();
        $this->get($this->link($despesa).'x')->assertStatus(410)->assertSee('Este link venceu ou não é válido.');

        // Vencido.
        $link = $this->link($despesa);
        $this->travel(Lembretes::HORAS_DO_LINK + 1)->hours();
        $this->get($link)->assertStatus(410)->assertSee('Este link venceu');
        $this->travel(-(Lembretes::HORAS_DO_LINK + 1))->hours();

        // A despesa mudou de valor.
        $link = $this->link($despesa);
        $this->actingAs($this->financeiro);
        $despesa->fresh()->forceFill(['valor_centavos' => 12_345])->saveQuietly();
        $this->post($link, ['decisao' => 'aprovar'])->assertStatus(410)->assertSee('A despesa mudou depois que o e-mail foi enviado.');

        // Pessoa desativada.
        $outra = $this->pendente();
        $link = $this->link($outra);
        $this->aprovador->forceFill(['ativo' => false])->saveQuietly();
        $this->post($link, ['decisao' => 'aprovar'])->assertStatus(410)->assertSee('desativado');
        $this->aprovador->forceFill(['ativo' => true])->saveQuietly();

        // Aprovação pelo e-mail desligada depois do envio.
        $link = $this->link($outra);
        $this->ligar(24, email: false);
        $this->post($link, ['decisao' => 'aprovar'])->assertStatus(410)->assertSee('foi desligada');
        $this->assertSame(SituacaoAprovacao::Pendente, $outra->fresh()->aprovacao);

        // Um link assinado para quem lançou não serve.
        $this->ligar(24, email: true);
        $paraQuemLancou = URL::temporarySignedRoute('aprovacao-por-email', now()->addHour(), [
            'despesa' => $outra->id, 'usuario' => $this->financeiro->id, 'versao' => LinkDeAprovacao::versao($outra->fresh()),
        ]);
        $this->post($paraQuemLancou, ['decisao' => 'aprovar'])->assertStatus(410)->assertSee('Quem lançou a despesa');
    }

    public function test_tela_salva_os_lembretes(): void
    {
        $this->actingAs($this->administrador);

        $this->postJson('/dados/lembretes-de-aprovacao', ['lembrarDepoisDeHoras' => 5, 'avisarAdministradoresDepoisDeHoras' => 0])
            ->assertJsonValidationErrors(['lembrarDepoisDeHoras' => 'Escolha uma das opções.']);
        $this->postJson('/dados/lembretes-de-aprovacao', ['lembrarDepoisDeHoras' => 24, 'avisarAdministradoresDepoisDeHoras' => 48, 'aprovarPeloEmail' => true])
            ->assertJsonValidationErrors(['tetoDoEmailCentavos' => 'Informe até que valor dá para decidir pelo e-mail.']);
        $this->postJson('/dados/lembretes-de-aprovacao', ['lembrarDepoisDeHoras' => 24, 'avisarAdministradoresDepoisDeHoras' => 48, 'aprovarPeloEmail' => true, 'tetoDoEmailCentavos' => 100_000])
            ->assertOk()
            ->assertJsonPath('lembretes', ['lembrarDepoisDeHoras' => 24, 'avisarAdministradoresDepoisDeHoras' => 48, 'aprovarPeloEmail' => true, 'tetoDoEmailCentavos' => 100_000]);

        // Desligar o lembrete guarda a aprovação pelo e-mail como estava.
        $this->postJson('/dados/lembretes-de-aprovacao', ['lembrarDepoisDeHoras' => 0, 'avisarAdministradoresDepoisDeHoras' => 0])
            ->assertOk()
            ->assertJsonPath('lembretes.aprovarPeloEmail', true)
            ->assertJsonPath('lembretes.tetoDoEmailCentavos', 100_000);
        $this->assertFalse(Lembretes::atuais()->linkLigado());

        $this->getJson('/dados/perfis')->assertJsonPath('lembretes.lembrarDepoisDeHoras', 0);
    }
}
