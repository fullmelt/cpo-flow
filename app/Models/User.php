<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use SensitiveParameter;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password', 'ativo', 'aviso_vencimento_dias'])]
#[Hidden(['password', 'remember_token', 'app_authentication_secret', 'app_authentication_recovery_codes'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use HasRoles;
    use LogsActivity;
    use Notifiable;

    /**
     * Mesmo padrão da coluna, para o model já nascer com o valor e a trilha
     * de ações não registrar uma "mudança" de vazio para ativo.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'ativo' => true,
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'ultimo_acesso_em' => 'datetime',
            'password' => 'hashed',
            'ativo' => 'boolean',
            'aviso_vencimento_dias' => 'integer',
            'aviso_vencimento_enviado_em' => 'date',
            'lembrete_aprovacao_enviado_em' => 'date',
            // 2FA (App\Acesso\DoisFatores): segredo do aplicativo e hashes dos códigos de recuperação.
            'app_authentication_secret' => 'encrypted',
            'app_authentication_recovery_codes' => 'encrypted:array',
        ];
    }

    public function getAppAuthenticationSecret(): ?string
    {
        return $this->app_authentication_secret;
    }

    public function saveAppAuthenticationSecret(#[SensitiveParameter] ?string $segredo): void
    {
        $this->app_authentication_secret = $segredo;
        $this->save();
    }

    /**
     * @return ?array<string>
     */
    public function getAppAuthenticationRecoveryCodes(): ?array
    {
        return $this->app_authentication_recovery_codes;
    }

    /**
     * @param  ?array<string>  $hashes  já com hash (Hash::make), nunca os códigos em si
     */
    public function saveAppAuthenticationRecoveryCodes(#[SensitiveParameter] ?array $hashes): void
    {
        $this->app_authentication_recovery_codes = $hashes;
        $this->save();
    }

    public function getActivitylogOptions(): LogOptions
    {
        // A senha e os segredos do 2FA ficam de fora: registramos só que mudaram
        // pelos eventos de acesso, nunca o valor.
        return LogOptions::defaults()
            ->useLogName('usuarios')
            ->logOnly(['name', 'email', 'ativo', 'aviso_vencimento_dias'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs();
    }

    public function perfil(): ?string
    {
        return $this->getRoleNames()->first();
    }

    /**
     * Cada pessoa tem um único perfil. A troca fica na trilha de ações com o
     * perfil anterior e o novo, porque o pacote de permissões não a registra.
     */
    public function definirPerfil(string $perfil): void
    {
        $anterior = $this->perfil();

        if ($anterior === $perfil) {
            return;
        }

        $this->syncRoles([$perfil]);

        activity('usuarios')
            ->performedOn($this)
            ->event('perfil_alterado')
            ->withProperties([
                'old' => ['perfil' => $anterior],
                'attributes' => ['perfil' => $perfil],
            ])
            ->log('perfil_alterado');
    }

    /**
     * @return HasMany<AuditoriaAcesso, $this>
     */
    public function acessos(): HasMany
    {
        return $this->hasMany(AuditoriaAcesso::class);
    }
}
