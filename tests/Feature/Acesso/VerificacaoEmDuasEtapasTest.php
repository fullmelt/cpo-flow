<?php

namespace Tests\Feature\Acesso;

use App\Acesso\DoisFatores;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/**
 * O 2FA sem o Filament: mesmo formato nas colunas do usuário, código que não vale
 * duas vezes e código de recuperação de uso único.
 */
class VerificacaoEmDuasEtapasTest extends TestCase
{
    private const SEGREDO = 'JBSWY3DPEHPK3PXP';

    public function test_codigo_do_aplicativo_vale_uma_vez_e_nenhum_anterior_vale_depois(): void
    {
        $usuario = User::factory()->create();
        $google2fa = app(Google2FA::class);
        $doisFatores = app(DoisFatores::class);
        $agora = (int) floor(time() / 30);

        $anterior = $google2fa->oathTotp(self::SEGREDO, $agora - 1);
        $atual = $google2fa->oathTotp(self::SEGREDO, $agora);

        $this->assertTrue($doisFatores->confere($usuario, $atual));
        $this->assertFalse($doisFatores->confere($usuario, $atual), 'o mesmo código não vale duas vezes');
        $this->assertFalse($doisFatores->confere($usuario, $anterior), 'nem um código mais antigo que o último aceito');
        $this->assertFalse($doisFatores->confere($usuario, '000000'));
        $this->assertFalse($doisFatores->confere($usuario, '12345'));
    }

    public function test_sem_2fa_nenhum_codigo_vale(): void
    {
        $usuario = User::factory()->semDoisFatores()->create();

        $this->assertFalse(app(DoisFatores::class)->ativo($usuario));
        $this->assertFalse(app(DoisFatores::class)->confere($usuario, app(Google2FA::class)->getCurrentOtp(self::SEGREDO)));
    }

    public function test_codigos_de_recuperacao_valem_uma_vez_e_ficam_so_com_hash(): void
    {
        $usuario = User::factory()->create();
        $doisFatores = app(DoisFatores::class);

        $codigos = $doisFatores->novosCodigos($usuario);
        $this->assertCount(DoisFatores::QUANTIDADE_DE_CODIGOS, $codigos);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{10}-[A-Za-z0-9]{10}$/', $codigos[0]);

        $guardados = $usuario->fresh()->getAppAuthenticationRecoveryCodes();
        $this->assertNotContains($codigos[0], $guardados);
        $this->assertTrue(Hash::check($codigos[0], $guardados[0]));

        $this->assertTrue($doisFatores->confereRecuperacao($usuario, " {$codigos[0]} "));
        $this->assertFalse($doisFatores->confereRecuperacao($usuario, $codigos[0]));
        $this->assertSame(DoisFatores::QUANTIDADE_DE_CODIGOS - 1, $doisFatores->codigosRestantes($usuario->fresh()));
        $this->assertTrue($doisFatores->confereRecuperacao($usuario->fresh(), $codigos[1]));
        $this->assertFalse($doisFatores->confereRecuperacao($usuario, 'inventado-qualquer'));
    }

    public function test_quem_configurou_no_sistema_antigo_continua_entrando(): void
    {
        // Como o Filament gravava: segredo e hashes (bcrypt) dos códigos, criptografados nas mesmas colunas.
        $usuario = User::factory()->create();
        $usuario->forceFill([
            'app_authentication_secret' => self::SEGREDO,
            'app_authentication_recovery_codes' => [Hash::make('abcdefghij-0123456789')],
        ])->save();

        $doisFatores = app(DoisFatores::class);
        $this->assertTrue($doisFatores->confere($usuario->fresh(), app(Google2FA::class)->getCurrentOtp(self::SEGREDO)));
        $this->assertTrue($doisFatores->confereRecuperacao($usuario->fresh(), 'abcdefghij-0123456789'));
    }

    public function test_qr_code_sai_como_imagem_e_segredo_nao_aparece_em_json(): void
    {
        $usuario = User::factory()->create(['email' => 'pessoa@unicpo.test']);
        $doisFatores = app(DoisFatores::class);

        $segredo = $doisFatores->novoSegredo();
        $this->assertMatchesRegularExpression('/^[A-Z2-7]{16}$/', $segredo);
        $this->assertStringStartsWith('data:image/', $doisFatores->qrCode($usuario, $segredo));

        $json = $usuario->fresh()->toJson();
        $this->assertStringNotContainsString('app_authentication', $json);
        $this->assertStringNotContainsString(self::SEGREDO, $json);
    }
}
