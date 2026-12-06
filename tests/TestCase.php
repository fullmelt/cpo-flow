<?php

namespace Tests;

use App\Support\Perfis;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // O banco de teste nasce das migrations, que já criam os perfis; a chamada
        // garante o estado mesmo se o cache de permissões vier sujo de outro teste.
        Perfis::sincronizar();
    }
}
