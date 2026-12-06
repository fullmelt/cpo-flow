<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthentication;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthenticationRecovery;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password', 'ativo'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use HasRoles;
    use InteractsWithAppAuthentication;
    use InteractsWithAppAuthenticationRecovery;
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
        ];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->ativo;
    }

    public function getActivitylogOptions(): LogOptions
    {
        // A senha e os segredos do 2FA ficam de fora: registramos só que mudaram
        // pelos eventos de acesso, nunca o valor.
        return LogOptions::defaults()
            ->useLogName('usuarios')
            ->logOnly(['name', 'email', 'ativo'])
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
