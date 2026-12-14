<?php

namespace Database\Factories;

use App\Models\User;
use App\Support\Perfis;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    /**
     * Por padrão o usuário já tem o 2FA configurado; sem isso, o painel manda
     * qualquer acesso para a tela de configuração do autenticador.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('SenhaForte12345'),
            'ativo' => true,
            'app_authentication_secret' => 'JBSWY3DPEHPK3PXP',
            'app_authentication_recovery_codes' => null,
            'remember_token' => Str::random(10),
        ];
    }

    public function semDoisFatores(): static
    {
        return $this->state(fn () => ['app_authentication_secret' => null]);
    }

    public function inativo(): static
    {
        return $this->state(fn () => ['ativo' => false]);
    }

    public function administrador(): static
    {
        return $this->comPerfil(Perfis::ADMINISTRADOR);
    }

    public function financeiro(): static
    {
        return $this->comPerfil(Perfis::FINANCEIRO);
    }

    public function consulta(): static
    {
        return $this->comPerfil(Perfis::CONSULTA);
    }

    public function aprovador(): static
    {
        return $this->comPerfil(Perfis::APROVADOR);
    }

    private function comPerfil(string $perfil): static
    {
        return $this->afterCreating(fn (User $usuario) => $usuario->syncRoles([$perfil]));
    }
}
