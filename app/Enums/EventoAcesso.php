<?php

namespace App\Enums;

enum EventoAcesso: string
{
    case Login = 'login';
    case LoginFalhou = 'login_falhou';
    case Logout = 'logout';
    case Bloqueio = 'bloqueio';
    case SenhaRedefinida = 'senha_redefinida';
    case SessaoEncerradaUsuarioInativo = 'sessao_encerrada_inativo';

    public function rotulo(): string
    {
        return match ($this) {
            self::Login => 'Login',
            self::LoginFalhou => 'Falha de login',
            self::Logout => 'Logout',
            self::Bloqueio => 'Bloqueio por tentativas',
            self::SenhaRedefinida => 'Senha redefinida',
            self::SessaoEncerradaUsuarioInativo => 'Sessão encerrada (usuário inativo)',
        };
    }

    public function cor(): string
    {
        return match ($this) {
            self::Login, self::Logout => 'gray',
            self::SenhaRedefinida => 'info',
            self::LoginFalhou => 'warning',
            self::Bloqueio, self::SessaoEncerradaUsuarioInativo => 'danger',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function opcoes(): array
    {
        $opcoes = [];

        foreach (self::cases() as $caso) {
            $opcoes[$caso->value] = $caso->rotulo();
        }

        return $opcoes;
    }
}
