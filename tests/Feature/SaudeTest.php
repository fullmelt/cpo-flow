<?php

namespace Tests\Feature;

use Tests\TestCase;

class SaudeTest extends TestCase
{
    public function test_rota_de_saude_responde(): void
    {
        $this->get('/up')->assertOk();
    }

    public function test_raiz_sem_login_vai_para_o_login(): void
    {
        $this->get('/')->assertRedirect('/antigo/login');
    }
}
