<?php

namespace Tests\Feature\Avisos;

use App\Avisos\AvisoDeVencimento;
use App\Enums\SituacaoDespesa;
use App\Models\Despesa;
use App\Models\Fornecedor;
use App\Models\User;
use App\Notifications\AvisoDeVencimentos;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AvisoDeVencimentoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-15 07:30:00');
    }

    private function despesa(string $vencimento, array $dados = []): Despesa
    {
        return Despesa::factory()->create(['vencimento' => $vencimento, 'competencia' => $vencimento] + $dados);
    }

    public function test_separa_atrasadas_e_a_vencer_dentro_da_antecedencia(): void
    {
        $atrasada = $this->despesa('2026-12-10', ['valor_centavos' => 10_000]);
        $hoje = $this->despesa('2026-12-15', ['valor_centavos' => 2_000]);
        $emTres = $this->despesa('2026-12-18', ['valor_centavos' => 3_000]);
        $this->despesa('2026-12-19'); // fora dos 3 dias
        $paga = $this->despesa('2026-12-16');
        $paga->registrarPagamento(['pago_em' => today(), 'valor_centavos' => $paga->valor_centavos]);
        $cancelada = $this->despesa('2026-12-12');
        $cancelada->cancelar('não era nossa');

        $aviso = AvisoDeVencimento::montar(3);

        $this->assertSame([$atrasada->descricao], $aviso->atrasadas->pluck('descricao')->all());
        $this->assertSame(1, $aviso->totalAtrasadas);
        $this->assertSame(10_000, $aviso->centavosAtrasadas);
        $this->assertSame([$hoje->descricao, $emTres->descricao], $aviso->aVencer->pluck('descricao')->all());
        $this->assertSame(5_000, $aviso->centavosAVencer);
        $this->assertSame(['hoje', 'em 3 dias'], $aviso->aVencer->pluck('quando')->all());
        $this->assertSame('há 5 dias', $aviso->atrasadas->first()['quando']);
        $this->assertSame('CPO Flow: 1 conta atrasada e 2 a vencer', $aviso->assunto());
        $this->assertFalse($aviso->vazio());
    }

    public function test_conta_sem_valor_entra_a_vencer_com_a_observacao(): void
    {
        $this->despesa('2026-12-16', ['valor_centavos' => null, 'situacao' => SituacaoDespesa::AguardandoValor]);

        $linha = AvisoDeVencimento::montar(1)->aVencer->sole();

        $this->assertSame('amanhã', $linha['quando']);
        $this->assertSame('aguardando valor', $linha['valor']);
        $this->assertSame('falta o valor', $linha['observacao']);
    }

    public function test_avisa_quem_pediu_e_marca_o_dia(): void
    {
        Notification::fake();
        $this->despesa('2026-12-14');
        $pediu = User::factory()->financeiro()->create(['aviso_vencimento_dias' => 3]);
        $naoPediu = User::factory()->financeiro()->create();
        $inativo = User::factory()->financeiro()->inativo()->create(['aviso_vencimento_dias' => 3]);
        $semPermissao = User::factory()->create(['aviso_vencimento_dias' => 3]);

        $this->artisan('cpo:avisar-vencimentos')->expectsOutput('Avisos enviados: 1.')->assertSuccessful();

        Notification::assertSentTo($pediu, AvisoDeVencimentos::class, function (AvisoDeVencimentos $aviso, array $canais) {
            return $canais === ['mail'] && $aviso->aviso->totalAtrasadas === 1 && $aviso->aviso->dias === 3;
        });
        Notification::assertNotSentTo([$naoPediu, $inativo, $semPermissao], AvisoDeVencimentos::class);
        $this->assertSame('2026-12-15', $pediu->fresh()->aviso_vencimento_enviado_em->toDateString());
    }

    public function test_nao_repete_no_mesmo_dia_e_volta_no_seguinte(): void
    {
        Notification::fake();
        $this->despesa('2026-12-16');
        $usuario = User::factory()->consulta()->create(['aviso_vencimento_dias' => 1]);

        $this->artisan('cpo:avisar-vencimentos')->assertSuccessful();
        $this->artisan('cpo:avisar-vencimentos')->expectsOutput('Avisos enviados: 0.')->assertSuccessful();
        Notification::assertSentToTimes($usuario, AvisoDeVencimentos::class, 1);

        $this->travelTo('2026-12-16 07:30:00');
        $this->artisan('cpo:avisar-vencimentos')->assertSuccessful();
        Notification::assertSentToTimes($usuario, AvisoDeVencimentos::class, 2);
    }

    public function test_sem_nada_para_contar_nao_manda_e_mail(): void
    {
        Notification::fake();
        $this->despesa('2026-12-30'); // além dos 15 dias
        $usuario = User::factory()->financeiro()->create(['aviso_vencimento_dias' => 7]);

        $this->artisan('cpo:avisar-vencimentos')->assertSuccessful();

        Notification::assertNothingSent();
        // O dia fica marcado: a próxima rodada só olha de novo amanhã.
        $this->assertNotNull($usuario->fresh()->aviso_vencimento_enviado_em);
    }

    public function test_cada_pessoa_recebe_a_sua_antecedencia(): void
    {
        Notification::fake();
        $this->despesa('2026-12-20');
        $curta = User::factory()->financeiro()->create(['aviso_vencimento_dias' => 1]);
        $longa = User::factory()->financeiro()->create(['aviso_vencimento_dias' => 7]);

        $this->artisan('cpo:avisar-vencimentos')->assertSuccessful();

        Notification::assertNotSentTo($curta, AvisoDeVencimentos::class);
        Notification::assertSentTo($longa, AvisoDeVencimentos::class, fn (AvisoDeVencimentos $aviso) => $aviso->aviso->totalAVencer === 1);
    }

    public function test_data_de_referencia_pela_opcao(): void
    {
        Notification::fake();
        $this->despesa('2026-12-22');
        $usuario = User::factory()->financeiro()->create(['aviso_vencimento_dias' => 1]);

        $this->artisan('cpo:avisar-vencimentos', ['--data' => '2026-12-21'])->assertSuccessful();

        Notification::assertSentTo($usuario, AvisoDeVencimentos::class, fn (AvisoDeVencimentos $aviso) => $aviso->aviso->aVencer->sole()['quando'] === 'amanhã');
    }

    public function test_e_mail_em_portugues_com_texto_do_cadastro_escapado(): void
    {
        $fornecedor = Fornecedor::factory()->create(['nome' => 'Fornecedor *Negrito*']);
        $despesa = $this->despesa('2026-12-12', [
            'descricao' => 'Conta [clique](https://golpe.test) | coluna <b>x</b>',
            'fornecedor_id' => $fornecedor->id,
            'valor_centavos' => 123_456,
        ]);
        $usuario = User::factory()->financeiro()->create(['name' => 'Ana', 'aviso_vencimento_dias' => 3]);

        $email = (new AvisoDeVencimentos(AvisoDeVencimento::montar(3)))->toMail($usuario);
        $html = (string) $email->render();

        $this->assertSame('CPO Flow: 1 conta atrasada', $email->subject);
        $this->assertStringContainsString('Olá, Ana!', $html);
        $this->assertStringContainsString('1 conta atrasada', $html);
        $this->assertStringContainsString("R\$\u{00A0}1.234,56", $html);
        $this->assertStringContainsString('12/12/2026, há 3 dias', $html);
        $this->assertStringContainsString(route('despesas.detalhe', $despesa->id), $html);
        $this->assertStringContainsString('Minha conta', $html);
        // Texto do cadastro não vira link, negrito, coluna nem HTML.
        $this->assertStringNotContainsString('href="https://golpe.test"', $html);
        $this->assertStringNotContainsString('<strong>Negrito</strong>', $html);
        $this->assertStringNotContainsString('<b>x</b>', $html);
        $this->assertStringContainsString('&lt;b&gt;x&lt;/b&gt;', $html);
        $corpo = strstr(strstr($html, '<tbody'), '</tbody>', true);
        $this->assertSame(3, substr_count($corpo, '<td'), 'uma linha com três colunas');
    }

    public function test_minha_conta_liga_muda_e_desliga_o_aviso(): void
    {
        $usuario = User::factory()->consulta()->create();
        $this->actingAs($usuario);

        $this->get('/minha-conta')->assertOk()->assertSee('Aviso de vencimento')->assertSee('Com 15 dias de antecedência');

        $this->post('/minha-conta/avisos', ['aviso_vencimento_dias' => '5'])
            ->assertRedirect('/minha-conta')
            ->assertSessionHas('status');
        $this->assertSame(5, $usuario->fresh()->aviso_vencimento_dias);

        $this->post('/minha-conta/avisos', ['aviso_vencimento_dias' => '4'])
            ->assertSessionHasErrors(['aviso_vencimento_dias'], null, 'avisos');
        $this->assertSame(5, $usuario->fresh()->aviso_vencimento_dias);

        $this->post('/minha-conta/avisos', ['aviso_vencimento_dias' => ''])->assertRedirect('/minha-conta');
        $this->assertNull($usuario->fresh()->aviso_vencimento_dias);

        // A mudança fica na trilha de ações.
        $this->assertDatabaseHas('activity_log', ['subject_id' => $usuario->id, 'subject_type' => User::class, 'event' => 'updated']);
    }

    public function test_quem_nao_ve_despesas_nao_tem_o_aviso(): void
    {
        $usuario = User::factory()->create();
        $this->actingAs($usuario);

        $this->get('/minha-conta')->assertOk()->assertDontSee('Aviso de vencimento');
        $this->post('/minha-conta/avisos', ['aviso_vencimento_dias' => '3'])->assertForbidden();
        $this->assertNull($usuario->fresh()->aviso_vencimento_dias);
    }
}
