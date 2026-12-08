<?php

namespace Tests\Feature;

use App\Models\User;
use Filament\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\App;
use Tests\TestCase;

/**
 * Garante que os textos do framework que chegam ao usuário (e-mail de
 * senha, páginas de erro, validação) saem em português.
 */
class TraducaoTest extends TestCase
{
    public function test_todas_as_regras_de_validacao_do_laravel_tem_traducao(): void
    {
        $ingles = require base_path('vendor/laravel/framework/src/Illuminate/Translation/lang/en/validation.php');
        $portugues = require lang_path('pt_BR/validation.php');

        $faltando = [];

        foreach ($ingles as $regra => $mensagem) {
            if ($regra === 'custom' || $regra === 'attributes') {
                continue;
            }

            if (! array_key_exists($regra, $portugues)) {
                $faltando[] = $regra;

                continue;
            }

            if (is_array($mensagem)) {
                foreach (array_keys($mensagem) as $tipo) {
                    if (! isset($portugues[$regra][$tipo])) {
                        $faltando[] = "{$regra}.{$tipo}";
                    }
                }
            }
        }

        $this->assertSame([], $faltando, 'Regras sem tradução em lang/pt_BR/validation.php');
    }

    public function test_email_de_redefinicao_de_senha_sai_em_portugues(): void
    {
        App::setLocale('pt_BR');

        $notificacao = new ResetPassword('token-de-teste');
        $notificacao->url = 'https://exemplo.test/redefinir';

        $mensagem = $notificacao->toMail(User::factory()->make());
        $html = (string) $mensagem->render();

        $this->assertSame('Redefina sua senha do CPO Flow', $mensagem->subject);
        $this->assertSame('Redefinir senha', $mensagem->actionText);

        foreach ([
            'Olá!',
            'pediram a redefinição da senha',
            'Este link vale por',
            'Se não foi você que pediu',
            'Atenciosamente,',
            'copie o endereço abaixo e cole no navegador',
            'Todos os direitos reservados.',
        ] as $trecho) {
            $this->assertStringContainsString($trecho, $html);
        }

        foreach (['Hello!', 'Regards', 'Reset Password', 'All rights reserved', 'trouble clicking'] as $ingles) {
            $this->assertStringNotContainsString($ingles, $html);
        }
    }

    public function test_pagina_nao_encontrada_em_portugues(): void
    {
        $this->get('/pagina-que-nao-existe')
            ->assertNotFound()
            ->assertSee('Página não encontrada')
            ->assertDontSee('Not Found');
    }

    public function test_mensagens_do_filament_sobrescritas_em_portugues(): void
    {
        App::setLocale('pt_BR');

        $this->assertSame('(obrigatório)', __('filament::components/required-mark.label'));
        $this->assertSame(
            'Não foi possível trocar o e-mail',
            __('filament-panels::auth/http/controllers/email-change-verification-controller.notifications.rejected.title'),
        );
    }
}
