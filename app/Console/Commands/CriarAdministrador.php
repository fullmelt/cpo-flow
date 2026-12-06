<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Perfis;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

#[Signature('cpo:criar-admin {--nome= : Nome completo} {--email= : E-mail de acesso} {--senha= : Senha (evite: fica no histórico do terminal)}')]
#[Description('Cria um administrador, ou redefine a senha e o perfil de um e-mail que já existe')]
class CriarAdministrador extends Command
{
    public function handle(): int
    {
        Perfis::sincronizar();

        $nome = $this->option('nome') ?: text('Nome', required: true);
        $email = mb_strtolower(trim($this->option('email') ?: text('E-mail', required: true)));
        $senha = $this->option('senha') ?: password('Senha (mínimo 12 caracteres)', required: true);

        $validacao = Validator::make(
            ['nome' => $nome, 'email' => $email, 'senha' => $senha],
            ['nome' => ['required', 'string', 'max:255'], 'email' => ['required', 'email'], 'senha' => ['required', 'string', 'min:12']],
        );

        if ($validacao->fails()) {
            foreach ($validacao->errors()->all() as $erro) {
                $this->components->error($erro);
            }

            return self::FAILURE;
        }

        $usuario = User::firstWhere('email', $email);
        $existia = $usuario !== null;

        $usuario ??= new User(['email' => $email]);
        $usuario->fill(['name' => $nome, 'password' => $senha, 'ativo' => true])->save();
        $usuario->definirPerfil(Perfis::ADMINISTRADOR);

        $this->components->info($existia
            ? "Administrador {$email} atualizado. No próximo acesso, a pessoa entra com a nova senha."
            : "Administrador {$email} criado. No primeiro acesso, o sistema pede para configurar o 2FA.");

        return self::SUCCESS;
    }
}
