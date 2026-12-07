<?php

namespace App\Exceptions;

use DomainException;

/**
 * Regra de negócio violada (pagar despesa já paga, estornar duas vezes...).
 * A mensagem é mostrada ao usuário.
 */
class OperacaoInvalida extends DomainException {}
