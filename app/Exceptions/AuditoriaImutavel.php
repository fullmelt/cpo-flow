<?php

namespace App\Exceptions;

use LogicException;

class AuditoriaImutavel extends LogicException
{
    public function __construct()
    {
        parent::__construct('Registros de auditoria não podem ser alterados nem apagados.');
    }
}
