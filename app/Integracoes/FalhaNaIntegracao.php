<?php

namespace App\Integracoes;

use RuntimeException;

/**
 * O sistema de terceiros (ou o Banco Central) não respondeu como esperado.
 * A mensagem vai para a tela e para o histórico de importações; não ponha
 * credenciais nela.
 */
class FalhaNaIntegracao extends RuntimeException {}
