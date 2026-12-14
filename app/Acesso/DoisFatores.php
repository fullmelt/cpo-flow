<?php

namespace App\Acesso;

use App\Models\User;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use SensitiveParameter;

/**
 * Verificação em duas etapas por aplicativo autenticador (TOTP), usada pelas telas
 * de login, configuração e Minha conta.
 *
 * O cálculo do código e a guarda dos códigos de recuperação continuam sendo os do
 * Filament (AppAuthentication), com os mesmos campos do usuário: quem já tinha o 2FA
 * configurado segue com o mesmo aplicativo. O código do aplicativo não vale duas
 * vezes e cada código de recuperação some depois de usado.
 */
class DoisFatores
{
    private AppAuthentication $app;

    public function __construct()
    {
        $this->app = AppAuthentication::make()->recoverable()->brandName('CPO Flow');
    }

    public function ativo(User $usuario): bool
    {
        return filled($usuario->getAppAuthenticationSecret());
    }

    /** Código de 6 dígitos do aplicativo, no login ou para confirmar uma troca. */
    public function confere(User $usuario, #[SensitiveParameter] string $codigo): bool
    {
        $codigo = preg_replace('/\D/', '', $codigo) ?? '';

        return $this->ativo($usuario)
            && strlen($codigo) === 6
            && $this->app->verifyCode($codigo, $usuario->getAppAuthenticationSecret(), shouldPreventCodeReuse: true);
    }

    /** Código de recuperação (uso único: sai da lista se conferir). */
    public function confereRecuperacao(User $usuario, #[SensitiveParameter] string $codigo): bool
    {
        $codigo = trim($codigo);

        return $codigo !== '' && $this->app->verifyRecoveryCode($codigo, $usuario);
    }

    public function novoSegredo(): string
    {
        return $this->app->generateSecret();
    }

    /** QR code (data URI) para o aplicativo ler o segredo ainda não salvo. */
    public function qrCode(#[SensitiveParameter] string $segredo): string
    {
        return $this->app->generateQrCodeDataUri($segredo);
    }

    /** Confere o primeiro código lido do QR code, antes de salvar o segredo. */
    public function confereNovo(#[SensitiveParameter] string $segredo, #[SensitiveParameter] string $codigo): bool
    {
        $codigo = preg_replace('/\D/', '', $codigo) ?? '';

        return strlen($codigo) === 6 && $this->app->verifyCode($codigo, $segredo);
    }

    /**
     * Salva o segredo e gera os códigos de recuperação.
     *
     * @return array<string> os códigos, para mostrar uma única vez
     */
    public function ativar(User $usuario, #[SensitiveParameter] string $segredo): array
    {
        $this->app->saveSecret($usuario, $segredo);
        $codigos = $this->gravarCodigos($usuario);

        activity('usuarios')->performedOn($usuario)->event('2fa_configurado')->log('2fa_configurado');

        return $codigos;
    }

    /**
     * Troca os códigos de recuperação; os antigos deixam de valer.
     *
     * @return array<string>
     */
    public function novosCodigos(User $usuario): array
    {
        $codigos = $this->gravarCodigos($usuario);

        activity('usuarios')->performedOn($usuario)->event('codigos_recuperacao_gerados')->log('codigos_recuperacao_gerados');

        return $codigos;
    }

    /** Apaga segredo e códigos: no próximo acesso a pessoa configura o aplicativo de novo. */
    public function desativar(User $usuario): void
    {
        $this->app->saveSecret($usuario, null);
        $this->app->saveRecoveryCodes($usuario, null);

        activity('usuarios')->performedOn($usuario)->event('2fa_redefinido')->log('2fa_redefinido');
    }

    public function codigosRestantes(User $usuario): int
    {
        return count($usuario->getAppAuthenticationRecoveryCodes() ?? []);
    }

    /**
     * @return array<string>
     */
    private function gravarCodigos(User $usuario): array
    {
        $codigos = $this->app->generateRecoveryCodes();
        $this->app->saveRecoveryCodes($usuario, $codigos);

        return $codigos;
    }
}
