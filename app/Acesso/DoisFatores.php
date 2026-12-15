<?php

namespace App\Acesso;

use App\Models\User;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PragmaRX\Google2FAQRCode\Google2FA;
use SensitiveParameter;

/**
 * Verificação em duas etapas por aplicativo autenticador (TOTP), usada pelas telas
 * de login, configuração e Minha conta.
 *
 * Segredo e códigos de recuperação ficam nas colunas app_authentication_* do usuário
 * (criptografadas; os códigos com hash), no mesmo formato de quando o 2FA era do
 * Filament: quem já tinha o 2FA configurado segue com o mesmo aplicativo e os mesmos
 * códigos. O código do aplicativo não vale duas vezes (nem um anterior ao último
 * aceito) e cada código de recuperação some depois de usado.
 */
class DoisFatores
{
    public const MARCA = 'CPO Flow';

    public const QUANTIDADE_DE_CODIGOS = 8;

    /** Tolerância de relógio: 8 passos de 30 segundos para trás e para frente. */
    private const JANELA = 8;

    public function __construct(private Google2FA $google2fa) {}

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
            && $this->confereSemRepetir((string) $usuario->getAppAuthenticationSecret(), $codigo);
    }

    /** Código de recuperação (uso único: sai da lista se conferir). */
    public function confereRecuperacao(User $usuario, #[SensitiveParameter] string $codigo): bool
    {
        $codigo = trim($codigo);

        if ($codigo === '') {
            return false;
        }

        return $this->comTrava('2fa:recuperacao:'.$usuario->getKey(), fn (): bool => DB::transaction(function () use ($usuario, $codigo): bool {
            /** @var User|null $travado */
            $travado = User::query()->whereKey($usuario->getKey())->lockForUpdate()->first();
            $restantes = [];
            $valeu = false;

            foreach ($travado?->getAppAuthenticationRecoveryCodes() ?? [] as $hash) {
                if (! $valeu && Hash::check($codigo, $hash)) {
                    $valeu = true;

                    continue;
                }

                $restantes[] = $hash;
            }

            if ($valeu) {
                $travado->saveAppAuthenticationRecoveryCodes($restantes);
                $usuario->setRawAttributes($travado->getAttributes(), true);
            }

            return $valeu;
        }));
    }

    public function novoSegredo(): string
    {
        return $this->google2fa->generateSecretKey(16);
    }

    /** QR code (data URI) para o aplicativo ler o segredo ainda não salvo. */
    public function qrCode(User $usuario, #[SensitiveParameter] string $segredo): string
    {
        $qr = $this->google2fa->getQRCodeInline(self::MARCA, $usuario->email, $segredo);

        return str_starts_with($qr, 'data:') ? $qr : 'data:image/svg+xml;base64,'.base64_encode($qr);
    }

    /** Confere o primeiro código lido do QR code, antes de salvar o segredo. */
    public function confereNovo(#[SensitiveParameter] string $segredo, #[SensitiveParameter] string $codigo): bool
    {
        $codigo = preg_replace('/\D/', '', $codigo) ?? '';

        return strlen($codigo) === 6 && $this->google2fa->verifyKey($segredo, $codigo, self::JANELA) === true;
    }

    /**
     * Salva o segredo e gera os códigos de recuperação.
     *
     * @return array<string> os códigos, para mostrar uma única vez
     */
    public function ativar(User $usuario, #[SensitiveParameter] string $segredo): array
    {
        $usuario->saveAppAuthenticationSecret($segredo);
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
        $usuario->saveAppAuthenticationSecret(null);
        $usuario->saveAppAuthenticationRecoveryCodes(null);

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
        $codigos = array_map(fn (): string => Str::random(10).'-'.Str::random(10), range(1, self::QUANTIDADE_DE_CODIGOS));
        $usuario->saveAppAuthenticationRecoveryCodes(array_map(fn (string $codigo): string => Hash::make($codigo), $codigos));

        return $codigos;
    }

    /**
     * Guarda o passo de tempo do último código aceito: depois dele, nem o mesmo código
     * nem um mais antigo valem (RFC 6238).
     */
    private function confereSemRepetir(#[SensitiveParameter] string $segredo, #[SensitiveParameter] string $codigo): bool
    {
        $chave = '2fa:ultimo-passo:'.hash('sha256', $segredo);

        return $this->comTrava($chave.':trava', function () use ($segredo, $codigo, $chave): bool {
            $ultimo = Cache::get($chave);
            $ultimo = is_numeric($ultimo) ? (int) $ultimo : $this->google2fa->getTimestamp() - self::JANELA - 1;

            $passo = $this->google2fa->verifyKeyNewer($segredo, $codigo, $ultimo, self::JANELA);

            if (! is_int($passo)) {
                return false;
            }

            Cache::forever($chave, $passo);

            return true;
        });
    }

    /**
     * @template T
     *
     * @param  callable(): T  $fazer
     * @return T
     */
    private function comTrava(string $nome, callable $fazer): mixed
    {
        $loja = Cache::getStore();

        if (! $loja instanceof LockProvider) {
            return $fazer();
        }

        return $loja->lock($nome, 60)->block(10, $fazer);
    }
}
